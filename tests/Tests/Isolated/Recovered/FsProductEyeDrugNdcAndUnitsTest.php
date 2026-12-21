<?php

/**
 * Recovered behaviour: the eye exam takes a drug code's NDC and units from the inventory drug related to it.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:eye-exam-lines-on-the-fee-sheet R5.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Recovered;

use OpenEMR\Billing\HcpcsDrugDefaults;
use OpenEMR\Forms\EyeMag\FeeSheetLine;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('isolated')]
final class FsProductEyeDrugNdcAndUnitsTest extends TestCase
{
    /**
     * Pins fee-sheet:eye-exam-lines-on-the-fee-sheet R5.
     */
    public function testADrugCodeTakesTheDrugsNdcAndUnits(): void
    {
        $line = FeeSheetLine::fromCharge(
            ['code_text' => 'Chloroprocaine ophthalmic gel, 1 mg', 'units' => '1', 'fee' => '0.80', 'modifier' => ''],
            new HcpcsDrugDefaults('N482667-0300-01   UN1', 800),
            ''
        );

        self::assertSame(800, $line->units);
        self::assertSame('N482667-0300-01   UN1', $line->ndcInfo);
    }
}
