<?php

/**
 * Recovered behaviour: problems linked to the visit come first in the Justify dialog, marked as chosen.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:justify-procedure-diagnoses R3 (the visit's problems come first, ticked).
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
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../interface/forms/fee_sheet/review/fee_sheet_queries.php';

final class FsReviewJustifyVisitProblemsFirstTest extends TestCase
{
    // Not real encounters, so the test owns their rows.
    private const ENCOUNTERS = [987412];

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

    private function linkProblem(int $problem, int $encounter): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `issue_encounter` (`pid`, `list_id`, `encounter`, `resolved`) VALUES (?, ?, ?, 0)',
            [$this->pid, $problem, $encounter]
        );
    }

    /**
     * @param list<\OpenEMR\Forms\FeeSheet\Review\CodeInfo> $codes
     * @return list<string>
     */
    private static function codesOf(array $codes): array
    {
        return array_map(static fn($c): string => $c->code, $codes);
    }

    /**
     * Pins fee-sheet:justify-procedure-diagnoses R3.
     */
    public function testProblemsLinkedToTheVisitComeFirstAndAreMarked(): void
    {
        $this->addVisit(987412, '2026-03-10');
        $this->addProblem('ICD10:ZZ1.01', 'Test older problem', '2026-01-01');
        $linked = $this->addProblem('ICD10:ZZ1.02', 'Test visit problem', '2026-01-01');
        $this->linkProblem($linked, 987412);

        $offered = issue_diagnoses($this->pid, 987412);

        self::assertSame(['ZZ1.02', 'ZZ1.01'], self::codesOf($offered));
        self::assertSame([true, false], [$offered[0]->selected, $offered[1]->selected]);
    }
}
