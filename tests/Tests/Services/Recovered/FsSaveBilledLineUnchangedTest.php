<?php

/**
 * Recovered behaviour: a save does not change a line that is already billed.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:stale-save-guard R7 (a billed line is not changed).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Recovered;

use FeeSheet;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../library/patient.inc.php';
require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsSaveBilledLineUnchangedTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987227;
    private const DATE = '2026-03-10';

    private FixtureManager $fixtureManager;
    private int $pid;

    private function addVisit(int $provider = 1, int $supervisor = 0, string $taxonomy = ''): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `form_encounter` (`date`, `pid`, `encounter`, `provider_id`, `supervisor_id`, `provider_taxonomy`)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
            [self::DATE . ' 00:00:00', $this->pid, self::ENCOUNTER, $provider, $supervisor, $taxonomy]
        );
    }

    private function addLine(string $code, int $units, string $fee, int $billed = 0): int
    {
        return QueryUtils::sqlInsert(
            'INSERT INTO `billing` (`date`, `code_type`, `code`, `pid`, `provider_id`, `authorized`, `encounter`, `billed`, `activity`, `units`, `fee`, `justify`)'
            . " VALUES (NOW(), 'CPT4', ?, ?, 1, 1, ?, ?, 1, ?, ?, '')",
            [$code, $this->pid, self::ENCOUNTER, $billed, $units, $fee]
        );
    }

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
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        $this->fixtureManager->removePatientFixtures();
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException('DELETE FROM `billing` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        QueryUtils::sqlStatementThrowException('DELETE FROM `form_encounter` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
    }

    /**
     * Pins fee-sheet:stale-save-guard R7.
     */
    public function testABilledLineIsNotChangedBySave(): void
    {
        $this->addVisit();
        // The page was drawn before the line was billed, so it posts the line as editable.
        $id = $this->addLine('99213', 1, '100.00', 1);
        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        $bill = [['id' => (string) $id, 'code_type' => 'CPT4', 'code' => '99213', 'units' => '3']];
        $prod = [];
        $fs->save($bill, $prod);

        $units = QueryUtils::fetchSingleValue('SELECT `units` FROM `billing` WHERE `id` = ?', 'units', [$id]);
        self::assertSame('1', (string) $units);
    }
}
