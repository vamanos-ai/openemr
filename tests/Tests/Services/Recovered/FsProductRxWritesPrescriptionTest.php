<?php

/**
 * Recovered behaviour: saving a new product line marked Rx writes a prescription for the quantity sold and links it to the sale.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:products-sold-during-a-visit R11.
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
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../library/patient.inc.php';
require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsProductRxWritesPrescriptionTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987311;
    // Every product, lot and sale the test adds is named or numbered with this mark.
    private const MARK = 'test-fixture';
    private const PACKAGE = 'fsp-package';

    private FixtureManager $fixtureManager;
    private int $pid;

    protected function setUp(): void
    {
        $this->fixtureManager = new FixtureManager();
        $this->fixtureManager->installPatientFixtures();
        $pid = QueryUtils::fetchSingleValue(
            "SELECT `pid` FROM `patient_data` WHERE `pubpid` LIKE ? ORDER BY `pid` LIMIT 1",
            'pid',
            [FixtureManager::PATIENT_FIXTURE_PUBPID_PREFIX . '%']
        );
        if (!is_numeric($pid)) {
            self::fail('patient fixture not found');
        }
        $this->pid = (int) $pid;
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        $this->fixtureManager->removePatientFixtures();
    }

    private function cleanUp(): void
    {
        $drugIds = QueryUtils::fetchTableColumn(
            "SELECT `drug_id` FROM `drugs` WHERE `name` LIKE 'test-fixture FsProduct %'",
            'drug_id'
        );
        foreach ($drugIds as $drugId) {
            foreach (['drug_sales', 'prescriptions'] as $table) {
                $uuids = QueryUtils::fetchTableColumn(
                    "SELECT `uuid` FROM `$table` WHERE `drug_id` = ? AND `uuid` IS NOT NULL",
                    'uuid',
                    [$drugId]
                );
                foreach ($uuids as $uuid) {
                    QueryUtils::sqlStatementThrowException(
                        'DELETE FROM `uuid_registry` WHERE `table_name` = ? AND `uuid` = ?',
                        [$table, $uuid]
                    );
                }
                QueryUtils::sqlStatementThrowException("DELETE FROM `$table` WHERE `drug_id` = ?", [$drugId]);
            }
            QueryUtils::sqlStatementThrowException('DELETE FROM `drug_inventory` WHERE `drug_id` = ?', [$drugId]);
            QueryUtils::sqlStatementThrowException('DELETE FROM `drug_templates` WHERE `drug_id` = ?', [$drugId]);
            QueryUtils::sqlStatementThrowException('DELETE FROM `prices` WHERE `pr_id` = ?', [(string) $drugId]);
            QueryUtils::sqlStatementThrowException('DELETE FROM `drugs` WHERE `drug_id` = ?', [$drugId]);
        }
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `list_options` WHERE `list_id` IN ('warehouse', 'pricelevel') AND `option_id` LIKE 'fsp-%'"
        );
        QueryUtils::sqlStatementThrowException('DELETE FROM `form_encounter` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
    }

    private function addVisit(string $date): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `form_encounter` (`date`, `pid`, `encounter`, `provider_id`) VALUES (?, ?, ?, 1)',
            [$date . ' 09:00:00', $this->pid, self::ENCOUNTER]
        );
    }

    /**
     * A product with one template (package) of $packageSize stock units.
     */
    private function addDrug(string $name, int $packageSize, int $dispensable = 1, int $allowCombining = 0): int
    {
        $drugId = (int) QueryUtils::sqlInsert(
            'INSERT INTO `drugs` (`name`, `dispensable`, `allow_combining`, `active`) VALUES (?, ?, ?, 1)',
            [self::MARK . ' FsProduct ' . $name, $dispensable, $allowCombining]
        );
        QueryUtils::sqlInsert(
            'INSERT INTO `drug_templates` (`drug_id`, `selector`, `quantity`) VALUES (?, ?, ?)',
            [$drugId, self::PACKAGE, $packageSize]
        );
        return $drugId;
    }

    private function addLot(int $drugId, int $onHand, ?string $expiration = null, string $warehouse = 'onsite'): int
    {
        return (int) QueryUtils::sqlInsert(
            'INSERT INTO `drug_inventory` (`drug_id`, `lot_number`, `expiration`, `on_hand`, `warehouse_id`) VALUES (?, ?, ?, ?, ?)',
            [$drugId, self::MARK, $expiration, $onHand, $warehouse]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sales(): array
    {
        /** @var list<array<string, mixed>> */
        return QueryUtils::fetchRecords(
            'SELECT `sale_id`, `drug_id`, `inventory_id`, `prescription_id`, `quantity`, `fee`, `sale_date` FROM `drug_sales`'
            . ' WHERE `pid` = ? AND `encounter` = ? ORDER BY `sale_id`',
            [$this->pid, self::ENCOUNTER]
        );
    }

    /**
     * Pins fee-sheet:products-sold-during-a-visit R11.
     */
    public function testAProductLineMarkedRxWritesAPrescription(): void
    {
        $this->addVisit('2026-05-15');
        $drugId = $this->addDrug('Amoxicillin 500 mg', 10);
        $this->addLot($drugId, 100);
        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        $bill = [];
        $prod = [['drug_id' => (string) $drugId, 'selector' => self::PACKAGE, 'sale_id' => '', 'units' => '2', 'price' => '12.50', 'pricelevel' => 'standard', 'warehouse' => 'onsite', 'rx' => '1']];
        $fs->save($bill, $prod);

        $rxId = (int) $this->sales()[0]['prescription_id'];
        self::assertGreaterThan(0, $rxId);
        $rx = QueryUtils::querySingleRow('SELECT `patient_id`, `drug_id`, `drug`, `quantity` FROM `prescriptions` WHERE `id` = ?', [$rxId]);
        self::assertIsArray($rx);
        self::assertSame($this->pid, (int) $rx['patient_id']);
        self::assertSame($drugId, (int) $rx['drug_id']);
        self::assertSame('test-fixture FsProduct Amoxicillin 500 mg', $rx['drug']);
        self::assertSame('20', (string) $rx['quantity']);
    }
}
