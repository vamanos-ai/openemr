<?php

/**
 * Recovered behaviour: a chosen diagnosis links the matching problem to the visit.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:diagnoses-and-problem-list R4 (a matching problem is linked to the visit).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Recovered;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Forms\FeeSheet\Review\CodeInfo;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../interface/forms/fee_sheet/review/fee_sheet_queries.php';

final class FsReviewProblemLinkedToVisitTest extends TestCase
{
    // Not real encounters, so the test owns their rows.
    private const ENCOUNTERS = [987423];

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
        $in = implode(',', array_fill(0, count(self::ENCOUNTERS), '?'));
        QueryUtils::sqlStatementThrowException("DELETE FROM `billing` WHERE `encounter` IN ($in)", self::ENCOUNTERS);
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `form_encounter` WHERE `pid` = ? AND `encounter` IN ($in)",
            array_merge([$this->pid], self::ENCOUNTERS)
        );
        // Problems the test adds are marked test-fixture; problems the code adds carry a ZZ code.
        $uuids = QueryUtils::fetchTableColumn(
            'SELECT `uuid` FROM `issue_encounter` WHERE `pid` = ? AND `uuid` IS NOT NULL',
            'uuid',
            [$this->pid]
        );
        foreach ($uuids as $uuid) {
            QueryUtils::sqlStatementThrowException(
                "DELETE FROM `uuid_registry` WHERE `table_name` = 'issue_encounter' AND `uuid` = ?",
                [$uuid]
            );
        }
        QueryUtils::sqlStatementThrowException('DELETE FROM `issue_encounter` WHERE `pid` = ?', [$this->pid]);
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `lists` WHERE `pid` = ? AND (`comments` = 'test-fixture' OR `diagnosis` LIKE 'ICD10:ZZ%')",
            [$this->pid]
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

    private function addProblem(string $diagnosis, string $title, ?string $begdate = null, ?string $enddate = null, string $type = 'medical_problem'): int
    {
        return (int) QueryUtils::sqlInsert(
            "INSERT INTO `lists` (`date`, `type`, `pid`, `diagnosis`, `title`, `begdate`, `enddate`, `comments`)"
            . " VALUES (NOW(), ?, ?, ?, ?, ?, ?, 'test-fixture')",
            [$type, $this->pid, $diagnosis, $title, $begdate, $enddate]
        );
    }

    /**
     * Pins fee-sheet:diagnoses-and-problem-list R4.
     */
    public function testAMatchingProblemActiveOnTheVisitDateIsLinked(): void
    {
        // Active on the visit date but ended since, so "active today" would not match it.
        $this->addVisit(987423, '2019-06-01');
        $problem = $this->addProblem('ICD10:ZZ5.01', 'Test gout', '2019-01-01', '2020-01-01');
        $this->addProblem('ICD10:ZZ5.01', 'Test gout, later', '2099-01-01');

        update_issues($this->pid, 987423, [new CodeInfo('ZZ5.01', 'ICD10', 'Test gout')]);

        $links = QueryUtils::fetchTableColumn('SELECT `list_id` FROM `issue_encounter` WHERE `pid` = ? AND `encounter` = ?', 'list_id', [$this->pid, 987423]);
        self::assertSame([(string) $problem], array_map('strval', $links));
    }
}
