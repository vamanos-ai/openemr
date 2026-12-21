<?php

/**
 * Recovered behaviour: with more than one warehouse, a product line that names none gets the user's default warehouse.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:product-stock-and-warehouse R5.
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
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../library/patient.inc.php';
require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsProductDefaultWarehouseTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987325;
    // Every product, lot and sale the test adds is named or numbered with this mark.
    private const MARK = 'test-fixture';
    private const PACKAGE = 'fsp-package';

    private FixtureManager $fixtureManager;
    private int $pid;
    // A test-only user, so no real user's default warehouse is changed.
    private const USER = 'fsp-test-user';

    private mixed $authUser = null;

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
        $this->authUser = SessionWrapperFactory::getInstance()->getActiveSession()->get('authUser');
        QueryUtils::sqlStatementThrowException('DELETE FROM `users` WHERE `username` = ?', [self::USER]);
    }

    protected function tearDown(): void
    {
        SessionWrapperFactory::getInstance()->getActiveSession()->set('authUser', $this->authUser);
        QueryUtils::sqlStatementThrowException('DELETE FROM `users` WHERE `username` = ?', [self::USER]);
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

    /**
     * A test warehouse or price level; its id starts with "fsp-" so cleanUp() finds it.
     */
    private function addListOption(string $listId, string $optionId, string $title, int $seq, string $notes = ''): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `list_options` (`list_id`, `option_id`, `title`, `seq`, `notes`, `activity`) VALUES (?, ?, ?, ?, ?, 1)',
            [$listId, $optionId, $title, $seq, $notes]
        );
    }

    /**
     * Pins fee-sheet:product-stock-and-warehouse R5.
     */
    public function testALineWithNoWarehouseGetsTheUsersDefault(): void
    {
        $this->addListOption('warehouse', 'fsp-annex', 'Annex', 10);
        QueryUtils::sqlInsert(
            "INSERT INTO `users` (`username`, `fname`, `lname`, `active`, `default_warehouse`) VALUES (?, 'test-fixture', 'FsProduct', 0, 'fsp-annex')",
            [self::USER]
        );
        SessionWrapperFactory::getInstance()->getActiveSession()->set('authUser', self::USER);
        $this->addVisit('2026-05-15');
        $drugId = $this->addDrug('Amoxicillin 500 mg', 10);
        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        $fs->addProductLineItem(['drug_id' => $drugId, 'selector' => self::PACKAGE, 'units' => 1, 'fee' => '12.50'], false);

        self::assertSame('fsp-annex', $fs->productitems[0]['warehouse']);
    }
}
