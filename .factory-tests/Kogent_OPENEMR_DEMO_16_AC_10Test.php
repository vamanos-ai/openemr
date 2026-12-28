<?php

/**
 * AC-10: Given procedure line 99213 on visit 987419 for a patient, when update_justify
 * runs for that line with patient 0 and visit 987499 (wrong patient and visit),
 * then the line's justification is not changed.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Forms\FeeSheet\Review\CodeInfo;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../interface/forms/fee_sheet/review/fee_sheet_queries.php';

final class Kogent_OPENEMR_DEMO_16_AC_10Test extends TestCase
{
    // Encounter ID not used by any other test.
    private const ENCOUNTER = 987419;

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
            [self::ENCOUNTER]
        );
    }

    /**
     * @param array<string, string|int|null> $row
     */
    private function addLine(int $encounter, array $row): int
    {
        $row += [
            'code_text' => 'test-fixture line', 'authorized' => 1, 'user' => 1, 'groupname' => 'Default',
            'activity' => 1, 'billed' => 0, 'provider_id' => 1, 'modifier' => '', 'units' => 1,
            'fee' => '0.00', 'ndc_info' => '', 'justify' => '', 'notecodes' => '',
        ];
        $row['pid'] = $this->pid;
        $row['encounter'] = $encounter;
        $columns = '`' . implode('`, `', array_keys($row)) . '`';
        $marks = implode(', ', array_fill(0, count($row), '?'));
        return (int) QueryUtils::sqlInsert(
            "INSERT INTO `billing` (`date`, $columns) VALUES (NOW(), $marks)",
            array_values($row)
        );
    }

    /**
     * When update_justify is called with a patient and visit that do not match the
     * billing line's own patient and visit, the justify field must remain unchanged.
     */
    public function testJustifyNotChangedWithWrongPatientAndVisit(): void
    {
        $line = $this->addLine(self::ENCOUNTER, ['code_type' => 'CPT4', 'code' => '99213', 'justify' => '']);

        // Wrong patient (0) and wrong visit (987499) — the line lives on pid=$this->pid / enc=987419.
        update_justify(0, 987499, [new CodeInfo('ZZ3.01', 'ICD10', 'Test first')], $line);

        $justify = QueryUtils::fetchSingleValue(
            'SELECT `justify` FROM `billing` WHERE `id` = ?',
            'justify',
            [$line]
        );
        self::assertSame('', $justify, 'justify must not change when the wrong patient and visit are supplied');
    }
}
