<?php

/**
 * Recovered behaviour: a section the user folded starts folded on the user's next visit.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:code-choice-lists-and-sections R7 (a user's fold is remembered).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Recovered;

use OpenEMR\Billing\FeeSheetSections;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use PHPUnit\Framework\TestCase;

final class FsReviewFoldedSectionRememberedTest extends TestCase
{
    // Not real users, so the test owns their settings rows.
    private const USER = 987498;

    private mixed $previousUser;
    private ?string $previousDefault = null;

    protected function setUp(): void
    {
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        $this->previousUser = $session->get('authUserID');
        $session->set('authUserID', self::USER);
        $default = QueryUtils::fetchSingleValue(
            'SELECT `setting_value` FROM `user_settings` WHERE `setting_user` = 0 AND `setting_label` = ?',
            'setting_value',
            [FeeSheetSections::SELECT_CODE]
        );
        $this->previousDefault = is_string($default) ? $default : null;
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        QueryUtils::sqlStatementThrowException(
            'DELETE FROM `user_settings` WHERE `setting_user` = 0 AND `setting_label` = ?',
            [FeeSheetSections::SELECT_CODE]
        );
        if ($this->previousDefault !== null) {
            QueryUtils::sqlInsert(
                'INSERT INTO `user_settings` (`setting_user`, `setting_label`, `setting_value`) VALUES (0, ?, ?)',
                [FeeSheetSections::SELECT_CODE, $this->previousDefault]
            );
        }
        SessionWrapperFactory::getInstance()->getActiveSession()->set('authUserID', $this->previousUser);
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException('DELETE FROM `user_settings` WHERE `setting_user` = ?', [self::USER]);
    }

    private function saveSetting(int $user, string $section, string $value): void
    {
        QueryUtils::sqlStatementThrowException(
            'REPLACE INTO `user_settings` (`setting_user`, `setting_label`, `setting_value`) VALUES (?, ?, ?)',
            [$user, $section, $value]
        );
    }

    /**
     * Pins fee-sheet:code-choice-lists-and-sections R7.
     */
    public function testASectionTheUserFoldedStartsFolded(): void
    {
        $this->saveSetting(self::USER, FeeSheetSections::PRICE_LEVEL, '0');

        $sections = FeeSheetSections::forCurrentUser(false);

        self::assertTrue($sections->isCollapsed(FeeSheetSections::PRICE_LEVEL));
        self::assertFalse($sections->isCollapsed(FeeSheetSections::SELECT_CODE));
    }
}
