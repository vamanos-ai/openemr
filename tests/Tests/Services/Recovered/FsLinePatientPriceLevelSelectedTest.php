<?php

/**
 * Recovered behaviour: the patient's price level list selects the patient's level.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:price-levels-and-who-sees-prices R5 (patient's level selected).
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
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/../../../../library/FeeSheetHtml.class.php';

final class FsLinePatientPriceLevelSelectedTest extends TestCase
{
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
            "DELETE FROM `list_options` WHERE `list_id` = 'pricelevel' AND `option_id` = ?",
            [self::LEVEL]
        );
    }

    /**
     * Pins fee-sheet:price-levels-and-who-sees-prices R5.
     */
    public function testThePatientsLevelIsSelected(): void
    {
        // A second price level after Standard; a fresh install has only Standard.
        QueryUtils::sqlInsert(
            "INSERT INTO `list_options` (`list_id`, `option_id`, `title`, `seq`, `is_default`, `activity`)"
            . " VALUES ('pricelevel', ?, 'FsLine test-fixture', 90, 0, 1)",
            [self::LEVEL]
        );
        $fs = (new ReflectionClass(FeeSheetHtml::class))->newInstanceWithoutConstructor();
        $fs->patient_pricelevel = self::LEVEL;

        $html = $fs->generatePriceLevelSelector();

        self::assertStringContainsString("<option value='standard'>", $html);
        self::assertStringContainsString("<option value='fsline-b' selected>", $html);
    }
}
