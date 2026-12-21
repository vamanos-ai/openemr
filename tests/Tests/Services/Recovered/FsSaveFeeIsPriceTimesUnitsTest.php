<?php

/**
 * Recovered behaviour: the fee saved on a line is its price times its units.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:save-billing-lines R2 (fee is price times units).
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
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../library/patient.inc.php';
require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsSaveFeeIsPriceTimesUnitsTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987202;
    private const DATE = '2026-03-10';

    private FixtureManager $fixtureManager;
    private int $pid;

    private function addVisit(int $provider = 1, int $supervisor = 0, string $taxonomy = ''): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `form_encounter` (`date`, `pid`, `encounter`, `provider_id`, `supervisor_id`, `provider_taxonomy`)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
            [self::DATE . ' 00:00:00', $this->pid, self::ENCOUNTER, $provider, $supervisor, $taxonomy]
        );
    }

    /**
     * A fresh install has no CPT4 codes (they are licensed), so the test adds the ones it saves.
     */
    private function addCode(string $code): void
    {
        global $code_types;
        QueryUtils::sqlInsert(
            "INSERT INTO `codes` (`code_text`, `code`, `code_type`, `active`) VALUES ('test-fixture', ?, ?, 1)",
            [$code, $code_types['CPT4']['id']]
        );
    }

    /** @var array<string, mixed> */
    private array $sessionBefore = [];

    private function setSession(string $key, mixed $value): void
    {
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        if (!array_key_exists($key, $this->sessionBefore)) {
            $this->sessionBefore[$key] = $session->get($key);
        }
        $session->set($key, $value);
    }

    private function restoreSession(): void
    {
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        foreach ($this->sessionBefore as $key => $value) {
            if ($value === null) {
                $session->remove($key);
            } else {
                $session->set($key, $value);
            }
        }
        $this->sessionBefore = [];
    }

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
        $this->restoreSession();
        $this->cleanUp();
        $this->fixtureManager->removePatientFixtures();
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException('DELETE FROM `billing` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        QueryUtils::sqlStatementThrowException('DELETE FROM `form_encounter` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        QueryUtils::sqlStatementThrowException("DELETE FROM `codes` WHERE `code_text` = 'test-fixture' AND `code` IN ('99213', '99214')");
    }

    /**
     * Pins fee-sheet:save-billing-lines R2.
     */
    public function testTheFeeIsThePriceTimesTheUnits(): void
    {
        // A user who may see prices (admin), so the price typed on the line is the one used.
        $this->setSession('authUser', 'admin');
        $this->addVisit();
        $this->addCode('99213');
        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        $bill = [['code_type' => 'CPT4', 'code' => '99213', 'units' => '3', 'price' => '60.00', 'justify' => '']];
        $prod = [];
        $fs->save($bill, $prod);

        $fee = QueryUtils::fetchSingleValue(
            'SELECT `fee` FROM `billing` WHERE `pid` = ? AND `encounter` = ? AND `activity` = 1',
            'fee',
            [$this->pid, self::ENCOUNTER]
        );
        self::assertSame('180.00', (string) $fee);
    }
}
