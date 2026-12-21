<?php

/**
 * Recovered behaviour: a Review swap choice whose code has no price at the price level.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:review-past-visit-codes R10 (a choice with no price says Not Specified).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Recovered;

use OpenEMR\Common\Database\QueryUtils;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../interface/forms/fee_sheet/review/fee_sheet_options_queries.php';

final class FsReviewChoiceWithoutPriceTest extends TestCase
{
    // Not a real HCPCS code, and a category no real list uses.
    private const CODE = 'ZZ903';
    private const CATEGORY = 'FsReview no price';

    private int $codeId = 0;

    protected function setUp(): void
    {
        $this->cleanUp();
        $this->codeId = (int) QueryUtils::sqlInsert(
            "INSERT INTO `codes` (`code_text`, `code`, `code_type`, `modifier`, `active`)"
            . " VALUES ('test-fixture', ?, (SELECT `ct_id` FROM `code_types` WHERE `ct_key` = 'HCPCS'), '', 1)",
            [self::CODE]
        );
        QueryUtils::sqlInsert(
            "INSERT INTO `fee_sheet_options` (`fs_category`, `fs_option`, `fs_codes`) VALUES (?, 'no price', ?)",
            [self::CATEGORY, 'HCPCS|' . self::CODE . '|']
        );
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException('DELETE FROM `fee_sheet_options` WHERE `fs_category` = ?', [self::CATEGORY]);
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `prices` WHERE `pr_id` IN (SELECT `id` FROM `codes` WHERE `code` = ? AND `code_text` = 'test-fixture')",
            [self::CODE]
        );
        QueryUtils::sqlStatementThrowException("DELETE FROM `codes` WHERE `code` = ? AND `code_text` = 'test-fixture'", [self::CODE]);
    }

    /**
     * Pins fee-sheet:review-past-visit-codes R10.
     */
    public function testAChoiceWithNoPriceAtTheLevelSaysNotSpecified(): void
    {
        $choices = array_values(array_filter(
            load_fee_sheet_options('standard'),
            static fn(\fee_sheet_option $option): bool => $option->category === self::CATEGORY
        ));

        self::assertCount(1, $choices);
        self::assertSame(self::CODE, $choices[0]->code);
        self::assertSame('Not Specified', $choices[0]->price);
    }
}
