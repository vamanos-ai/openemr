<?php

/**
 * Recovered behaviour: a visit form marks a code that is already on the visit.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:add-a-service-line R9 (code already on the visit).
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
use ReflectionClass;

require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsLineCodeAlreadyOnVisitTest extends TestCase
{
    // Lane A's encounter range (987100-987199): not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987109;
    // Not real CPT4 codes, so the test owns their codes rows.
    private const CODE = 'ZZA10';
    private const REMOVED_CODE = 'ZZA12';

    private FixtureManager $fixtureManager;
    private int $pid;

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
        QueryUtils::sqlStatementThrowException('DELETE FROM `codes` WHERE `code` IN (?, ?)', [self::CODE, self::REMOVED_CODE]);
    }

    private function addCodeWithLine(string $code, int $activity): void
    {
        $typeId = QueryUtils::fetchSingleValue("SELECT `ct_id` FROM `code_types` WHERE `ct_key` = 'CPT4'", 'ct_id');
        QueryUtils::sqlInsert(
            "INSERT INTO `codes` (`code_text`, `code`, `code_type`, `modifier`, `active`) VALUES ('Office visit', ?, ?, '', 1)",
            [$code, $typeId]
        );
        QueryUtils::sqlInsert(
            "INSERT INTO `billing` (`date`, `code_type`, `code`, `pid`, `encounter`, `code_text`, `fee`, `units`, `activity`, `authorized`, `billed`)"
            . " VALUES ('2026-05-15 09:00:00', 'CPT4', ?, ?, ?, 'Office visit', '75.00', 1, ?, 1, 0)",
            [$code, $this->pid, self::ENCOUNTER, $activity]
        );
    }

    /**
     * Pins fee-sheet:add-a-service-line R9.
     */
    public function testACodeWithAnActiveLineOnTheVisitIsMarked(): void
    {
        $this->addCodeWithLine(self::CODE, 1);
        // A line that was removed from the visit (activity 0).
        $this->addCodeWithLine(self::REMOVED_CODE, 0);
        $fs = (new ReflectionClass(FeeSheet::class))->newInstanceWithoutConstructor();
        $fs->pid = $this->pid;
        $fs->encounter = self::ENCOUNTER;

        $value = $fs->genCodeSelectorValue('CPT4:' . self::CODE . ':');
        $marked = $fs->code_is_in_fee_sheet;
        $fs->genCodeSelectorValue('CPT4:' . self::REMOVED_CODE . ':');

        self::assertSame('["CPT4","ZZA10"]', $value);
        self::assertSame([true, false], [$marked, $fs->code_is_in_fee_sheet]);
    }
}
