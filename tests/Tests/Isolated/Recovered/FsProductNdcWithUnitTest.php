<?php

/**
 * Recovered behaviour: a drug's NDC with its unit and quantity is written as N4, the NDC, three spaces, the unit and the quantity.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:drug-codes-take-ndc-and-units-from-inventory R2.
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
final class FsProductNdcWithUnitTest extends TestCase
{
    /**
     * Pins fee-sheet:drug-codes-take-ndc-and-units-from-inventory R2.
     */
    public function testTheNdcCarriesItsUnitAndQuantity(): void
    {
        $whole = HcpcsDrugDefaults::fromDrugRow(['ndc_number' => '0009-3073-01', 'billing_units' => '40', 'ndc_uom' => 'ML', 'ndc_quantity' => '1.000']);
        $half = HcpcsDrugDefaults::fromDrugRow(['ndc_number' => '00009307301', 'billing_units' => '20', 'ndc_uom' => 'ML', 'ndc_quantity' => '0.500']);

        self::assertSame('N40009-3073-01   ML1', $whole->ndcInfo);
        self::assertSame('N400009307301   ML0.5', $half->ndcInfo);
    }
}
