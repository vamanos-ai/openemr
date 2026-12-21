<?php

/**
 * Recovered behaviour: a copay line reads COPAY with its date and is described as Cash.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:add-a-service-line R7 (copay line label).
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

final class FsLineCopayLineTest extends TestCase
{
    // Not a real code: a copay line looks up its code, so the test owns any rows under it.
    private const CODE = 'ZZA07';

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

    private function feeSheet(string $patientLevel = 'standard'): FeeSheet
    {
        // A FeeSheet without its constructor, which needs a patient, a visit and a session.
        $fs = (new ReflectionClass(FeeSheet::class))->newInstanceWithoutConstructor();
        $fs->patient_pricelevel = $patientLevel;
        return $fs;
    }

    /**
     * Pins fee-sheet:add-a-service-line R7.
     */
    public function testACopayLineReadsCopayWithItsDateAndCash(): void
    {
        $fs = $this->feeSheet();

        // The page passes a copay's date as its NDC info.
        $fs->addServiceLineItem(['codetype' => 'COPAY', 'code' => '', 'fee' => '20', 'ndc_info' => '2026-05-15']);

        $line = $fs->serviceitems[0] ?? [];
        self::assertSame(['COPAY (2026-05-15)', 'Cash'], [$line['codetype'] ?? null, $line['code_text'] ?? null]);
    }
}
