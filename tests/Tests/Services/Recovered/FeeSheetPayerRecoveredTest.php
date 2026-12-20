<?php

/**
 * Recovered behaviour: the payer a fee sheet writes on a visit's new billing rows.
 *
 * Characterization tests. They pin what the code does today, not what it should
 * do: FeeSheet takes the payer of the patient's primary policy with the newest
 * effective date, whatever the visit date (upstream PR #16554 says that is a bug).
 * Each test names the recovered requirement it pins.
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
use OpenEMR\Common\Uuid\UuidRegistry;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../library/patient.inc.php';
require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FeeSheetPayerRecoveredTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987661;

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
        $uuids = QueryUtils::fetchTableColumn(
            "SELECT `uuid` FROM `insurance_data` WHERE `pid` = ? AND `plan_name` = 'test-fixture' AND `uuid` IS NOT NULL",
            'uuid',
            [$this->pid]
        );
        foreach ($uuids as $uuid) {
            QueryUtils::sqlStatementThrowException(
                "DELETE FROM `uuid_registry` WHERE `table_name` = 'insurance_data' AND `uuid` = ?",
                [$uuid]
            );
        }
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `insurance_data` WHERE `pid` = ? AND `plan_name` = 'test-fixture'",
            [$this->pid]
        );
        QueryUtils::sqlStatementThrowException('DELETE FROM `billing` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        QueryUtils::sqlStatementThrowException('DELETE FROM `form_encounter` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        QueryUtils::sqlStatementThrowException("DELETE FROM `codes` WHERE `code_text` = 'test-fixture'");
    }

    /**
     * A fresh install has no CPT4 codes (they are licensed), so the test adds the one it saves.
     */
    private function addCode(string $code): void
    {
        global $code_types;
        QueryUtils::sqlInsert(
            "INSERT INTO `codes` (`code_text`, `code`, `code_type`, `active`) VALUES ('test-fixture', ?, ?, 1)",
            [$code, $code_types['CPT4']['id']]
        );
    }

    private function addPolicy(string $type, string $provider, string $start, ?string $end): void
    {
        $uuid = (new UuidRegistry(['table_name' => 'insurance_data']))->createUuid();
        QueryUtils::sqlInsert(
            "INSERT INTO `insurance_data` (`uuid`, `pid`, `type`, `provider`, `date`, `date_end`, `plan_name`)"
            . " VALUES (?, ?, ?, ?, ?, ?, 'test-fixture')",
            [$uuid, $this->pid, $type, $provider, $start, $end]
        );
    }

    private function addVisit(string $date): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `form_encounter` (`date`, `pid`, `encounter`, `provider_id`) VALUES (?, ?, ?, 1)',
            [$date . ' 09:00:00', $this->pid, self::ENCOUNTER]
        );
    }

    /**
     * Pins fee-sheet:payer-on-new-billing-rows R1 (flagged: today's behaviour, maybe wrong).
     */
    public function testPayerIsTheNewestPrimaryPolicyWhateverTheVisitDate(): void
    {
        $this->addPolicy('primary', '101', '2026-01-01', '2026-06-30');
        $this->addPolicy('primary', '202', '2026-07-01', null);
        $this->addVisit('2026-05-15');

        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        self::assertSame('202', (string) $fs->payer_id);
    }

    /**
     * Pins fee-sheet:payer-on-new-billing-rows R2.
     */
    public function testPayerIsEmptyWhenThePatientHasNoPrimaryPolicy(): void
    {
        $this->addPolicy('secondary', '303', '2026-01-01', null);
        $this->addVisit('2026-05-15');

        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        self::assertNull($fs->payer_id);
    }

    /**
     * Pins fee-sheet:payer-on-new-billing-rows R3.
     */
    public function testANewBillingRowGetsTheFeeSheetPayer(): void
    {
        $this->addPolicy('primary', '101', '2026-01-01', null);
        $this->addVisit('2026-05-15');
        $this->addCode('99214');
        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        $bill = [['code_type' => 'CPT4', 'code' => '99214', 'auth' => '1', 'units' => '1', 'price' => '100.00', 'justify' => '']];
        $prod = [];
        $fs->save($bill, $prod);

        $payer = QueryUtils::fetchSingleValue(
            'SELECT `payer_id` FROM `billing` WHERE `pid` = ? AND `encounter` = ? AND `activity` = 1',
            'payer_id',
            [$this->pid, self::ENCOUNTER]
        );
        self::assertSame('101', (string) $payer);
    }
}
