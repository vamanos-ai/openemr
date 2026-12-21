<?php

/**
 * Recovered behaviour: a user without a billing permission may not see prices.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:price-levels-and-who-sees-prices R1 (prices hidden).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Recovered;

use FeeSheetHtml;
use OpenEMR\Common\Session\SessionWrapperFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/../../../../library/FeeSheetHtml.class.php';

final class FsLinePricesHiddenWithoutPermissionTest extends TestCase
{
    private ?string $authUser = null;

    protected function setUp(): void
    {
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        $user = $session->get('authUser');
        $this->authUser = is_string($user) ? $user : null;
    }

    protected function tearDown(): void
    {
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        if ($this->authUser === null) {
            $session->remove('authUser');
        } else {
            $session->set('authUser', $this->authUser);
        }
    }

    /**
     * admin is the superuser the development and CI installs create; every ACL check allows it.
     * With no user signed in (tests/bootstrap.php runs globals.php with $ignoreAuth), no ACL allows anything.
     */
    private function signIn(?string $user): void
    {
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        if ($user === null) {
            $session->remove('authUser');
        } else {
            $session->set('authUser', $user);
        }
    }

    private function feeSheet(): FeeSheetHtml
    {
        // A fee sheet without its constructor, which needs a patient, a visit and a session.
        $fs = (new ReflectionClass(FeeSheetHtml::class))->newInstanceWithoutConstructor();
        $fs->patient_pricelevel = 'standard';
        return $fs;
    }

    /**
     * Pins fee-sheet:price-levels-and-who-sees-prices R1.
     */
    public function testAUserWithoutABillingPermissionMayNotSeePrices(): void
    {
        $this->signIn('admin');
        $admin = $this->feeSheet()->pricesAuthorized();
        $this->signIn(null);
        $nobody = $this->feeSheet()->pricesAuthorized();

        self::assertSame([true, false], [$admin, $nobody]);
    }
}
