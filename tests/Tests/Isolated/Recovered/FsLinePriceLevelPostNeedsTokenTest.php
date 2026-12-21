<?php

/**
 * Recovered behaviour: a fee sheet post that changes the price level needs the security token.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:price-levels-and-who-sees-prices R7 (price level change needs the token).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Recovered;

use OpenEMR\Billing\FeeSheetCsrfGate;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

#[Group('isolated')]
final class FsLinePriceLevelPostNeedsTokenTest extends TestCase
{
    /**
     * Pins fee-sheet:price-levels-and-who-sees-prices R7.
     */
    public function testAPostThatChangesThePriceLevelNeedsTheToken(): void
    {
        $priceLevelChange = FeeSheetCsrfGate::requiresToken(new InputBag(['running_as_ajax' => '1', 'pricelevel' => 'standard']));
        $refresh = FeeSheetCsrfGate::requiresToken(new InputBag(['running_as_ajax' => '1']));

        self::assertSame([true, false], [$priceLevelChange, $refresh]);
    }
}
