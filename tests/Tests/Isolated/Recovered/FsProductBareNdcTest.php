<?php

/**
 * Recovered behaviour: without a known NDC unit and a quantity above zero, the drug's NDC is used bare.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:drug-codes-take-ndc-and-units-from-inventory R3.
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
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('isolated')]
final class FsProductBareNdcTest extends TestCase
{
    /**
     * Pins fee-sheet:drug-codes-take-ndc-and-units-from-inventory R3.
     */
    public function testTheNdcIsBareWithoutAKnownUnitAndAQuantity(): void
    {
        $noUnit = HcpcsDrugDefaults::fromDrugRow(['ndc_number' => '0009-3073-01', 'billing_units' => null, 'ndc_uom' => '', 'ndc_quantity' => null]);
        $unknownUnit = HcpcsDrugDefaults::fromDrugRow(['ndc_number' => '0009-3073-01', 'billing_units' => '40', 'ndc_uom' => 'XX', 'ndc_quantity' => '1.000']);
        $zeroQuantity = HcpcsDrugDefaults::fromDrugRow(['ndc_number' => '0009-3073-01', 'billing_units' => '40', 'ndc_uom' => 'ML', 'ndc_quantity' => '0.000']);

        self::assertSame('0009-3073-01', $noUnit->ndcInfo);
        self::assertSame('0009-3073-01', $unknownUnit->ndcInfo);
        self::assertSame('0009-3073-01', $zeroQuantity->ndcInfo);
    }
}
