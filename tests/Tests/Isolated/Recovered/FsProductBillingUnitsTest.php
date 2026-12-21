<?php

/**
 * Recovered behaviour: a drug's Billing Units become the line's units; blank or zero gives no default.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:drug-codes-take-ndc-and-units-from-inventory R4.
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
final class FsProductBillingUnitsTest extends TestCase
{
    /**
     * Pins fee-sheet:drug-codes-take-ndc-and-units-from-inventory R4.
     */
    public function testBillingUnitsBecomeTheLinesUnits(): void
    {
        $forty = HcpcsDrugDefaults::fromDrugRow(['ndc_number' => '0009-3073-01', 'billing_units' => '40', 'ndc_uom' => 'ML', 'ndc_quantity' => '1.000']);
        $zero = HcpcsDrugDefaults::fromDrugRow(['ndc_number' => '0009-3073-01', 'billing_units' => '0', 'ndc_uom' => 'ML', 'ndc_quantity' => '1.000']);
        $blank = HcpcsDrugDefaults::fromDrugRow(['ndc_number' => '0009-3073-01', 'billing_units' => null, 'ndc_uom' => 'ML', 'ndc_quantity' => '1.000']);

        self::assertSame(40, $forty->units);
        self::assertNull($zero->units);
        self::assertNull($blank->units);
    }
}
