<?php

/**
 * Recovered behaviour: a visit with no provider shows the patient's own provider when the user is not a provider.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:save-billing-lines R12 (no visit provider: the patient's provider).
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

final class FsSaveFindProviderTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987212;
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
    }

    /**
     * Pins fee-sheet:save-billing-lines R12.
     */
    public function testAVisitWithNoProviderShowsThePatientsProvider(): void
    {
        // The logged-in user is not a provider, so the patient's provider is the fallback.
        $this->setSession('userauthorized', 0);
        $this->addVisit(0);
        QueryUtils::sqlStatementThrowException('UPDATE `patient_data` SET `providerID` = 8 WHERE `pid` = ?', [$this->pid]);

        $fs = new FeeSheet($this->pid, self::ENCOUNTER);

        self::assertSame(8, $fs->provider_id);
    }
}
