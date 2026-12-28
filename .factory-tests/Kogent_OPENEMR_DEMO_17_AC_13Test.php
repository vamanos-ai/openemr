<?php

/**
 * AC-13: Given a visit for a patient, and a problem 'Gout' coded ZZ5.07 belonging to another
 * patient, when update_issues saves diagnosis ZZ5.07 'Test gout' naming that problem, then
 * that problem is not linked to the visit and its title remains 'Gout'.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Forms\FeeSheet\Review\CodeInfo;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../interface/forms/fee_sheet/review/fee_sheet_queries.php';

final class Kogent_OPENEMR_DEMO_17_AC_13Test extends TestCase
{
    // A large encounter ID not used by any other factory test.
    private const ENCOUNTER = 987442;

    // A pid value that is not a real patient in the fixture set.
    private const OTHER_PID = 987443;

    private FixtureManager $fixtureManager;
    private int $pid;
    private mixed $previousUser;

    protected function setUp(): void
    {
        $this->fixtureManager = new FixtureManager();
        $this->fixtureManager->installPatientFixtures();
        $pid = QueryUtils::fetchSingleValue(
            "SELECT `pid` FROM `patient_data` WHERE `pubpid` LIKE ? ORDER BY `pid` LIMIT 1",
            'pid',
            [FixtureManager::PATIENT_FIXTURE_PUBPID_PREFIX . '%']
        );
        if (!is_numeric($pid)) {
            self::fail('patient fixture not found');
        }
        $this->pid = (int) $pid;
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        $this->previousUser = $session->get('authUserID');
        $session->set('authUserID', 1);
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        $this->fixtureManager->removePatientFixtures();
        SessionWrapperFactory::getInstance()->getActiveSession()->set('authUserID', $this->previousUser);
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `billing` WHERE `encounter` = ?",
            [self::ENCOUNTER]
        );
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `form_encounter` WHERE `encounter` = ?",
            [self::ENCOUNTER]
        );
        $uuids = QueryUtils::fetchTableColumn(
            'SELECT `uuid` FROM `issue_encounter` WHERE `pid` = ? AND `encounter` = ? AND `uuid` IS NOT NULL',
            'uuid',
            [$this->pid, self::ENCOUNTER]
        );
        foreach ($uuids as $uuid) {
            QueryUtils::sqlStatementThrowException(
                "DELETE FROM `uuid_registry` WHERE `table_name` = 'issue_encounter' AND `uuid` = ?",
                [$uuid]
            );
        }
        QueryUtils::sqlStatementThrowException(
            'DELETE FROM `issue_encounter` WHERE `pid` = ? AND `encounter` = ?',
            [$this->pid, self::ENCOUNTER]
        );
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `lists` WHERE `pid` = ?",
            [self::OTHER_PID]
        );
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `lists_touch` WHERE `pid` = ? AND `type` = 'medical_problem'",
            [$this->pid]
        );
    }

    private function addVisit(int $encounter, string $date): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `form_encounter` (`date`, `pid`, `encounter`, `provider_id`) VALUES (?, ?, ?, 1)',
            [$date . ' 09:00:00', $this->pid, $encounter]
        );
    }

    private function addProblemForPatient(int $pid, string $diagnosis, string $title): int
    {
        return (int) QueryUtils::sqlInsert(
            "INSERT INTO `lists` (`date`, `type`, `pid`, `diagnosis`, `title`, `begdate`, `enddate`)"
            . " VALUES (NOW(), 'medical_problem', ?, ?, ?, NULL, NULL)",
            [$pid, $diagnosis, $title]
        );
    }

    /**
     * When update_issues is called with a db_id that points to a problem owned by a
     * different patient, the problem must not be linked to the visit and must not be renamed.
     */
    public function testUpdateIssuesDoesNotLinkOrRenameCrossPatientProblem(): void
    {
        $this->addVisit(self::ENCOUNTER, '2026-01-01');

        // Create problem 'Gout' belonging to OTHER_PID (a different patient).
        $otherProblemId = $this->addProblemForPatient(self::OTHER_PID, 'ICD10:ZZ5.07', 'Gout');

        // Name that problem explicitly via db_id, as the fee sheet does when the user picks one.
        $diag = new CodeInfo('ZZ5.07', 'ICD10', 'Test gout');
        $diag->db_id = (string) $otherProblemId;

        update_issues($this->pid, self::ENCOUNTER, [$diag]);

        $linkCount = QueryUtils::fetchSingleValue(
            'SELECT COUNT(*) AS `n` FROM `issue_encounter` WHERE `pid` = ? AND `encounter` = ?',
            'n',
            [$this->pid, self::ENCOUNTER]
        );
        self::assertSame('0', (string) $linkCount, 'A problem belonging to another patient must not be linked to the visit');

        $title = QueryUtils::fetchSingleValue(
            'SELECT `title` FROM `lists` WHERE `id` = ?',
            'title',
            [$otherProblemId]
        );
        self::assertSame('Gout', $title, 'A problem belonging to another patient must not be renamed');
    }
}
