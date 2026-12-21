<?php

/**
 * Recovered behaviour: a user who may not see prices sees X in the price level list.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:price-levels-and-who-sees-prices R2 (price shown as X).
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
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/../../../../library/FeeSheetHtml.class.php';

final class FsLinePriceShownAsXTest extends TestCase
{
    // Not a real code, so the test owns its codes and prices rows.
    private const CODE = 'ZZA32';
    private const LEVEL = 'fsline-b';

    private ?string $authUser = null;

    protected function setUp(): void
    {
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        $user = $session->get('authUser');
        $this->authUser = is_string($user) ? $user : null;
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        if ($this->authUser === null) {
            $session->remove('authUser');
        } else {
            $session->set('authUser', $this->authUser);
        }
    }

    /**
     * No user signed in: tests/bootstrap.php runs globals.php with \$ignoreAuth, so no ACL allows anything.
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

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException(
            'DELETE FROM `prices` WHERE `pr_id` IN (SELECT `id` FROM `codes` WHERE `code` = ?)',
            [self::CODE]
        );
        QueryUtils::sqlStatementThrowException('DELETE FROM `codes` WHERE `code` = ?', [self::CODE]);
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `list_options` WHERE `list_id` = 'pricelevel' AND `option_id` = ?",
            [self::LEVEL]
        );
    }

    /**
     * A code priced 50.00 at Standard and 40.00 at a second level (a fresh install has only Standard).
     */
    private function addPricedCode(): int
    {
        QueryUtils::sqlInsert(
            "INSERT INTO `list_options` (`list_id`, `option_id`, `title`, `seq`, `is_default`, `activity`)"
            . " VALUES ('pricelevel', ?, 'FsLine test-fixture', 90, 0, 1)",
            [self::LEVEL]
        );
        $typeId = QueryUtils::fetchSingleValue("SELECT `ct_id` FROM `code_types` WHERE `ct_key` = 'CPT4'", 'ct_id');
        $id = (int) QueryUtils::sqlInsert(
            "INSERT INTO `codes` (`code_text`, `code`, `code_type`, `modifier`, `active`) VALUES ('Office visit', ?, ?, '', 1)",
            [self::CODE, $typeId]
        );
        foreach (['standard' => '50.00', self::LEVEL => '40.00'] as $level => $price) {
            QueryUtils::sqlInsert(
                "INSERT INTO `prices` (`pr_id`, `pr_selector`, `pr_level`, `pr_price`) VALUES (?, '', ?, ?)",
                [$id, $level, $price]
            );
        }
        return $id;
    }

    private function feeSheet(): FeeSheetHtml
    {
        // A fee sheet without its constructor, which needs a patient, a visit and a session.
        $fs = (new ReflectionClass(FeeSheetHtml::class))->newInstanceWithoutConstructor();
        $fs->patient_pricelevel = 'standard';
        return $fs;
    }

    /**
     * Pins fee-sheet:price-levels-and-who-sees-prices R2.
     */
    public function testAUserWhoMayNotSeePricesGetsTheStandInX(): void
    {
        $id = $this->addPricedCode();
        // The second level has no price for this code.
        QueryUtils::sqlStatementThrowException('DELETE FROM `prices` WHERE `pr_id` = ? AND `pr_level` = ?', [$id, self::LEVEL]);
        $this->signIn(null);

        $html = $this->feeSheet()->genPriceLevelSelect('bill[0][pricelevel]', ' ', $id, '', 'standard');

        self::assertStringContainsString("<option value='standard' id='prc_X' selected>", $html);
        self::assertStringContainsString("<option value='fsline-b' id='prc_0'>", $html);
    }
}
