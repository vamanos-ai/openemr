<?php

/**
 * Recovered behaviour: with automatic status updates on, Save sets the visit date's appointment to In exam room.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:appointment-status-after-save R8 (Save moves the appointment to In exam room).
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
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../library/patient.inc.php';
require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsSaveApptInExamRoomTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987258;
    private const DATE = '2026-03-18';

    private FixtureManager $fixtureManager;
    private int $pid;
    private mixed $todayBefore = null;

    private function addVisit(int $provider = 1, int $supervisor = 0, string $taxonomy = ''): void
    {
        QueryUtils::sqlInsert(
            'INSERT INTO `form_encounter` (`date`, `pid`, `encounter`, `provider_id`, `supervisor_id`, `provider_taxonomy`)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
            [self::DATE . ' 00:00:00', $this->pid, self::ENCOUNTER, $provider, $supervisor, $taxonomy]
        );
    }

    private function addAppointment(string $startTime, string $status): int
    {
        return QueryUtils::sqlInsert(
            'INSERT INTO `openemr_postcalendar_events` (`pc_catid`, `pc_multiple`, `pc_aid`, `pc_pid`, `pc_title`, `pc_eventDate`,'
            . " `pc_startTime`, `pc_apptstatus`, `pc_recurrtype`) VALUES (5, 0, 1, ?, 'test-fixture', ?, ?, ?, 0)",
            [(string) $this->pid, self::DATE, $startTime, $status]
        );
    }

    private function removeAppointments(): void
    {
        QueryUtils::sqlStatementThrowException(
            'DELETE FROM `patient_tracker_element` WHERE `pt_tracker_id` IN (SELECT `id` FROM `patient_tracker` WHERE `pid` = ? AND `apptdate` = ?)',
            [$this->pid, self::DATE]
        );
        QueryUtils::sqlStatementThrowException('DELETE FROM `patient_tracker` WHERE `pid` = ? AND `apptdate` = ?', [$this->pid, self::DATE]);
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `openemr_postcalendar_events` WHERE `pc_pid` = ? AND `pc_title` = 'test-fixture' AND `pc_eventDate` = ?",
            [(string) $this->pid, self::DATE]
        );
    }

    private function appointmentStatus(int $eid): string
    {
        $status = QueryUtils::fetchSingleValue('SELECT `pc_apptstatus` FROM `openemr_postcalendar_events` WHERE `pc_eid` = ?', 'pc_apptstatus', [$eid]);
        return is_string($status) ? $status : '';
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

    /** @var array<string, mixed> */
    private array $globalsBefore = [];

    private function setGlobal(string $key, mixed $value): void
    {
        $bag = OEGlobalsBag::getInstance();
        if (!array_key_exists($key, $this->globalsBefore)) {
            $this->globalsBefore[$key] = $bag->get($key);
        }
        $bag->set($key, $value);
    }

    private function restoreGlobals(): void
    {
        foreach ($this->globalsBefore as $key => $value) {
            OEGlobalsBag::getInstance()->set($key, $value);
        }
        $this->globalsBefore = [];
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
        $this->restoreGlobals();
        $GLOBALS['today'] = $this->todayBefore;
        $this->cleanUp();
        $this->fixtureManager->removePatientFixtures();
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException('DELETE FROM `billing` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        QueryUtils::sqlStatementThrowException('DELETE FROM `form_encounter` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        $this->removeAppointments();
    }

    /**
     * Pins fee-sheet:appointment-status-after-save R8.
     */
    public function testSaveSetsTheAppointmentToInExamRoom(): void
    {
        $this->setGlobal('gbl_auto_update_appt_status', '1');
        $this->setSession('authUser', 'admin');
        // "Today" is the visit date, and the visit already exists, so no encounter is created.
        $this->todayBefore = $GLOBALS['today'] ?? null;
        $GLOBALS['today'] = self::DATE;
        $this->addVisit();
        $eid = $this->addAppointment('10:30:00', '@');

        updateAppointmentStatus($this->pid, self::DATE, '<');

        self::assertSame('<', $this->appointmentStatus($eid));
    }
}
