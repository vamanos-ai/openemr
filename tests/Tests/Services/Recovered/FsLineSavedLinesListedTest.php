<?php

/**
 * Recovered behaviour: a visit form lists the visit's saved billing lines.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:add-a-service-line R8 (saved lines listed).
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

final class FsLineSavedLinesListedTest extends TestCase
{
    // Lane A's encounter range (987100-987199): not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987108;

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
    }

    private function addBillingRow(string $code, string $justify, int $activity): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `billing` (`date`, `code_type`, `code`, `pid`, `encounter`, `code_text`, `fee`, `units`, `justify`,'
            . " `activity`, `authorized`, `billed`, `provider_id`, `modifier`, `ndc_info`, `pricelevel`)"
            . " VALUES ('2026-05-15 09:00:00', 'CPT4', ?, ?, ?, 'Office visit', '75.00', 1, ?, ?, 1, 0, 1, '', '', 'standard')",
            [$code, $this->pid, self::ENCOUNTER, $justify, $activity]
        );
    }

    /**
     * Pins fee-sheet:add-a-service-line R8.
     */
    public function testTheVisitsActiveLinesAreListedWithTheirDiagnoses(): void
    {
        $this->addBillingRow('ZZA08', 'ICD10|E11.9:ICD10|I10:', 1);
        $this->addBillingRow('ZZA09', '', 0);
        $fs = (new ReflectionClass(FeeSheet::class))->newInstanceWithoutConstructor();
        $fs->pid = $this->pid;
        $fs->encounter = self::ENCOUNTER;
        $fs->patient_pricelevel = 'standard';
        $fs->ALLOW_COPAYS = true;

        $fs->loadServiceItems();

        $lines = array_map(fn(array $li): array => [$li['code'], $li['justify']], $fs->serviceitems);
        self::assertSame([['ZZA08', 'ICD10|E11.9,ICD10|I10']], $lines);
    }
}
