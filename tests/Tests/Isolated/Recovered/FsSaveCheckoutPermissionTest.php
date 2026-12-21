<?php

/**
 * Recovered behaviour: who the fee sheet offers Save and Checkout to on an IPPF site.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:copays-close-and-reopen R8 (checkout only for super administrators and users who may bill).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Recovered;

use OpenEMR\Billing\IppfCheckoutPermission;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('isolated')]
final class FsSaveCheckoutPermissionTest extends TestCase
{
    /**
     * Pins fee-sheet:copays-close-and-reopen R8.
     */
    public function testOnlyAUserWhoMayBillIsOfferedCheckout(): void
    {
        $only = static fn (string $aco): IppfCheckoutPermission => new IppfCheckoutPermission(
            static fn (string $section, string $value): bool => "$section/$value" === $aco
        );

        self::assertTrue($only('admin/super')->canCheckout());
        self::assertTrue($only('acct/bill')->canCheckout());
        self::assertFalse($only('acct/disc')->canCheckout());
    }
}
