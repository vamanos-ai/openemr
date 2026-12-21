<?php

/**
 * Recovered behaviour: a visit's product lines are its sales from stock, in the order they were saved; a sale of a product not dispensed here is not listed.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:products-sold-during-a-visit R10.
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

final class FsProductListsStockedSalesTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987310;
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
     * A sale already saved for the visit, as the fee sheet would have saved it.
     */
    private function addSale(int $drugId, int $inventoryId, int $quantity, string $fee): int
    {
        return (int) QueryUtils::sqlInsert(
            'INSERT INTO `drug_sales` (`drug_id`, `inventory_id`, `pid`, `encounter`, `sale_date`, `quantity`, `fee`, `pricelevel`, `selector`)'
            . " VALUES (?, ?, ?, ?, '2026-05-15', ?, ?, 'standard', ?)",
            [$drugId, $inventoryId, $this->pid, self::ENCOUNTER, $quantity, $fee, self::PACKAGE]
        );
    }

    /**
     * Pins fee-sheet:products-sold-during-a-visit R10.
     */
    public function testOnlySalesFromStockAreListed(): void
    {
        $this->addVisit('2026-05-15');
        $amoxicillin = $this->addDrug('Amoxicillin 500 mg', 10);
        $amoxicillinLot = $this->addLot($amoxicillin, 80);
        $ibuprofen = $this->addDrug('Ibuprofen 200 mg', 10);
        $ibuprofenLot = $this->addLot($ibuprofen, 80);
        $this->addSale($ibuprofen, $ibuprofenLot, 10, '8.00');
        $voucher = $this->addDrug('Travel vaccine voucher', 1, dispensable: 0);
        $this->addSale($voucher, 0, 1, '40.00');
        $this->addSale($amoxicillin, $amoxicillinLot, 20, '25.00');
        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        $fs->loadProductItems();

        self::assertCount(2, $fs->productitems);
        self::assertSame((string) $ibuprofen, (string) $fs->productitems[0]['hidden']['drug_id']);
        self::assertSame((string) $amoxicillin, (string) $fs->productitems[1]['hidden']['drug_id']);
    }
}
