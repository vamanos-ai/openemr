<?php

/**
 * Recovered behaviour: a change to another visit's lines leaves this visit's checksum alone.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:stale-save-guard R3 (another visit does not change the checksum).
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

final class FsSaveChecksumOtherVisitTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987223;
    private const DATE = '2026-03-10';
    private const OTHER_ENCOUNTER = 987224;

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
        QueryUtils::sqlStatementThrowException('DELETE FROM `billing` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::OTHER_ENCOUNTER]);
    }

    /**
     * Pins fee-sheet:stale-save-guard R3.
     */
    public function testALineOfAnotherVisitDoesNotChangeTheChecksum(): void
    {
        $this->addVisit();
        $this->addLine('99213', 1, '100.00');
        $other = QueryUtils::sqlInsert(
            'INSERT INTO `billing` (`date`, `code_type`, `code`, `pid`, `provider_id`, `authorized`, `encounter`, `billed`, `activity`, `units`, `fee`)'
            . " VALUES (NOW(), 'CPT4', '99214', ?, 1, 1, ?, 0, 1, 1, '150.00')",
            [$this->pid, self::OTHER_ENCOUNTER]
        );
        $fs = new FeeSheet($this->pid, self::ENCOUNTER);
        $before = $fs->visitChecksum();

        QueryUtils::sqlStatementThrowException('UPDATE `billing` SET `units` = 3 WHERE `id` = ?', [$other]);

        self::assertSame($before, $fs->visitChecksum());
    }
}
