<?php

/**
 * AC-13: When the past visit belongs to another patient, the Review dialog shows none of its codes.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../interface/forms/fee_sheet/review/fee_sheet_queries.php';

final class Kogent_OPENEMR_DEMO_15_AC_13Test extends TestCase
{
    // A large encounter ID not used by any other test.
    private const OTHER_ENCOUNTER = 987430;

    // A pid that is not a real patient in the fixture set.
    private const OTHER_PID = 987439;

    private FixtureManager $fixtureManager;
    private int $pid;
    private mixed $previousUser;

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
        $session = SessionWrapperFactory::getInstance()->getActiveSession();
        $this->previousUser = $session->get('authUserID');
        $session->set('authUserID', 1);
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        $this->fixtureManager->removePatientFixtures();
        SessionWrapperFactory::getInstance()->getActiveSession()->set('authUserID', $this->previousUser);
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `billing` WHERE `encounter` = ?",
            [self::OTHER_ENCOUNTER]
        );
    }

    /**
     * @param array<string, string|int|null> $row
     */
    private function addBillingRow(int $pid, int $encounter, array $row): void
    {
        $row += [
            'pid' => $pid, 'encounter' => $encounter,
            'code_text' => 'fixture', 'authorized' => 1, 'user' => 1, 'groupname' => 'Default',
            'activity' => 1, 'billed' => 0, 'provider_id' => 1, 'modifier' => '', 'units' => 1,
            'fee' => '0.00', 'ndc_info' => '', 'justify' => '', 'notecodes' => '',
        ];
        $columns = '`' . implode('`, `', array_keys($row)) . '`';
        $marks = implode(', ', array_fill(0, count($row), '?'));
        QueryUtils::sqlInsert(
            "INSERT INTO `billing` (`date`, $columns) VALUES (NOW(), $marks)",
            array_values($row)
        );
    }

    /**
     * When the past visit's pid differs from the patient being reviewed, the
     * Review dialog must show none of its codes.
     */
    public function testReviewShowsNoCodesWhenThePastVisitBelongsToAnotherPatient(): void
    {
        // A CPT4 procedure belonging to OTHER_PID on encounter OTHER_ENCOUNTER.
        $this->addBillingRow(self::OTHER_PID, self::OTHER_ENCOUNTER, [
            'code_type' => 'CPT4',
            'code' => '99213',
        ]);

        // Query as $this->pid (a different patient) for that same encounter.
        $diagnoses = [];
        $procedures = [];
        fee_sheet_items($this->pid, self::OTHER_ENCOUNTER, $diagnoses, $procedures);

        self::assertEmpty(
            $procedures,
            'Review must not return procedures from an encounter that belongs to another patient'
        );
        self::assertEmpty(
            $diagnoses,
            'Review must not return diagnoses from an encounter that belongs to another patient'
        );
    }
}
