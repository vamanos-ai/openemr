<?php

/**
 * Recovered behaviour: a billed drug line shows its NDC as stored.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:ndc-on-service-lines R5 (billed line NDC as stored).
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
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsLineBilledNdcShownAsStoredTest extends TestCase
{
    // Not a real code, so the test owns its codes and prices rows.
    private const CODE = 'ZZA45';

    protected function setUp(): void
    {
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException(
            'DELETE FROM `prices` WHERE `pr_id` IN (SELECT `id` FROM `codes` WHERE `code` = ?)',
            [self::CODE]
        );
        QueryUtils::sqlStatementThrowException('DELETE FROM `codes` WHERE `code` = ?', [self::CODE]);
    }

    private function addCode(string $type, string $text, int $active = 1, string $modifier = ''): int
    {
        $typeId = QueryUtils::fetchSingleValue('SELECT `ct_id` FROM `code_types` WHERE `ct_key` = ?', 'ct_id', [$type]);
        return (int) QueryUtils::sqlInsert(
            'INSERT INTO `codes` (`code_text`, `code`, `code_type`, `modifier`, `active`) VALUES (?, ?, ?, ?, ?)',
            [$text, self::CODE, $typeId, $modifier, $active]
        );
    }

    private function feeSheet(string $patientLevel = 'standard'): FeeSheet
    {
        // A FeeSheet without its constructor, which needs a patient, a visit and a session.
        $fs = (new ReflectionClass(FeeSheet::class))->newInstanceWithoutConstructor();
        $fs->patient_pricelevel = $patientLevel;
        return $fs;
    }

    /**
     * Pins fee-sheet:ndc-on-service-lines R5.
     */
    public function testABilledDrugLineShowsItsNdcAsStored(): void
    {
        $this->addCode('HCPCS', 'Injection, 1 mg');
        $fs = $this->feeSheet();

        $fs->addServiceLineItem([
            'codetype' => 'HCPCS', 'code' => self::CODE, 'id' => 7, 'billed' => 1,
            'fee' => '10.00', 'ndc_info' => 'N400409487201   ML2',
        ]);

        $line = $fs->serviceitems[0] ?? [];
        self::assertSame('N400409487201   ML2', $line['ndc_info'] ?? null);
        self::assertArrayNotHasKey('ndcnum', $line);
    }
}
