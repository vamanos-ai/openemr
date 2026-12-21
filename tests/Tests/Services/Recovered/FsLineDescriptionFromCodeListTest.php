<?php

/**
 * Recovered behaviour: a new service line takes its description from the code list.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:add-a-service-line R1 (description from the code list).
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

final class FsLineDescriptionFromCodeListTest extends TestCase
{
    // Not a real CPT4 code, so the test owns its codes rows.
    private const CODE = 'ZZA01';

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
        QueryUtils::sqlStatementThrowException('DELETE FROM `codes` WHERE `code` = ?', [self::CODE]);
    }

    /**
     * Pins fee-sheet:add-a-service-line R1.
     */
    public function testANewLineTakesItsDescriptionFromTheCodeList(): void
    {
        $typeId = QueryUtils::fetchSingleValue("SELECT `ct_id` FROM `code_types` WHERE `ct_key` = 'CPT4'", 'ct_id');
        QueryUtils::sqlInsert(
            "INSERT INTO `codes` (`code_text`, `code`, `code_type`, `modifier`, `active`) VALUES (?, ?, ?, '', 1)",
            ['Office visit, established patient', self::CODE, $typeId]
        );
        $fs = (new ReflectionClass(FeeSheet::class))->newInstanceWithoutConstructor();
        $fs->patient_pricelevel = 'standard';

        $fs->addServiceLineItem(['codetype' => 'CPT4', 'code' => self::CODE]);

        self::assertSame('Office visit, established patient', $fs->serviceitems[0]['code_text'] ?? null);
    }
}
