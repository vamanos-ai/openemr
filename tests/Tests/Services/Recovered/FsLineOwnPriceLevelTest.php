<?php

/**
 * Recovered behaviour: a line with its own price level is priced at that level.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:price-a-service-line R4 (line's own level).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Recovered;

use FeeSheet;
use OpenEMR\Common\Database\QueryUtils;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsLineOwnPriceLevelTest extends TestCase
{
    // Not a real code, so the test owns its codes and prices rows.
    private const CODE = 'ZZA24';
    private const LEVEL = 'fsline-b';

    protected function setUp(): void
    {
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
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

    private function addCode(string $type, string $text, int $active = 1, string $modifier = ''): int
    {
        $typeId = QueryUtils::fetchSingleValue('SELECT `ct_id` FROM `code_types` WHERE `ct_key` = ?', 'ct_id', [$type]);
        return (int) QueryUtils::sqlInsert(
            'INSERT INTO `codes` (`code_text`, `code`, `code_type`, `modifier`, `active`) VALUES (?, ?, ?, ?, ?)',
            [$text, self::CODE, $typeId, $modifier, $active]
        );
    }

    private function addPrice(int $codeId, string $level, string $price): void
    {
        QueryUtils::sqlInsert(
            "INSERT INTO `prices` (`pr_id`, `pr_selector`, `pr_level`, `pr_price`) VALUES (?, '', ?, ?)",
            [$codeId, $level, $price]
        );
    }

    /**
     * A second price level after Standard. A fresh install has only Standard.
     */
    private function addPriceLevel(?string $notes = null): void
    {
        QueryUtils::sqlInsert(
            "INSERT INTO `list_options` (`list_id`, `option_id`, `title`, `seq`, `is_default`, `notes`, `activity`)"
            . " VALUES ('pricelevel', ?, 'FsLine test-fixture', 90, 0, ?, 1)",
            [self::LEVEL, $notes]
        );
    }

    private function feeSheet(string $patientLevel = 'standard'): FeeSheet
    {
        // A FeeSheet without its constructor, which needs a patient, a visit and a session.
        $fs = (new ReflectionClass(FeeSheet::class))->newInstanceWithoutConstructor();
        $fs->patient_pricelevel = $patientLevel;
        return $fs;
    }

    /**
     * Pins fee-sheet:price-a-service-line R4.
     */
    public function testALineWithItsOwnLevelIsPricedAtThatLevel(): void
    {
        $this->addPriceLevel();
        $id = $this->addCode('CPT4', 'Office visit');
        $this->addPrice($id, 'standard', '50.00');
        $this->addPrice($id, self::LEVEL, '40.00');
        $fs = $this->feeSheet('standard');

        $fs->addServiceLineItem(['codetype' => 'CPT4', 'code' => self::CODE, 'pricelevel' => self::LEVEL]);

        self::assertSame('40.00', $fs->serviceitems[0]['fee'] ?? null);
        self::assertSame(self::LEVEL, $fs->serviceitems[0]['pricelevel'] ?? null);
    }
}
