<?php

/**
 * Recovered behaviour: Save asks about the patient's latest appointment on the visit date.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:appointment-status-after-save R1 (Save asks about the day's latest appointment).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Recovered;

use OpenEMR\Billing\FeeSheetAppointmentStatusPrompt;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../library/patient.inc.php';
require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsSaveApptOfferLatestTest extends TestCase
{
    // Not a real encounter, so the test owns its rows.
    private const ENCOUNTER = 987251;
    private const DATE = '2026-03-11';

    private FixtureManager $fixtureManager;
    private int $pid;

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
        QueryUtils::sqlStatementThrowException('DELETE FROM `billing` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        QueryUtils::sqlStatementThrowException('DELETE FROM `form_encounter` WHERE `pid` = ? AND `encounter` = ?', [$this->pid, self::ENCOUNTER]);
        $this->removeAppointments();
    }

    /**
     * Pins fee-sheet:appointment-status-after-save R1.
     */
    public function testSaveAsksAboutTheVisitDatesLatestAppointment(): void
    {
        // The later appointment is added first, so the lower id: only the start time picks it.
        $latest = $this->addAppointment('10:30:00', '>');
        $this->addAppointment('09:00:00', '@');

        $prompt = (new FeeSheetAppointmentStatusPrompt('$'))->appointmentFor($this->pid, self::DATE);

        self::assertSame($latest, $prompt?->eid);
    }
}
