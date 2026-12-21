<?php

/**
 * Recovered behaviour: what the Review dialog shows of a past visit's lines.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:review-past-visit-codes R3 (a past visit's procedures with their details).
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
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../interface/forms/fee_sheet/review/fee_sheet_queries.php';

final class FsReviewPastProceduresShownTest extends TestCase
{
    // Not real encounters, so the test owns their rows.
    private const ENCOUNTERS = [987403];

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
        $in = implode(',', array_fill(0, count(self::ENCOUNTERS), '?'));
        QueryUtils::sqlStatementThrowException("DELETE FROM `billing` WHERE `encounter` IN ($in)", self::ENCOUNTERS);
        QueryUtils::sqlStatementThrowException(
            "DELETE FROM `form_encounter` WHERE `pid` = ? AND `encounter` IN ($in)",
            array_merge([$this->pid], self::ENCOUNTERS)
        );
    }

    /**
     * A billing line on a visit, as the fee sheet stores it; $row overrides the defaults.
     *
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
     * Pins fee-sheet:review-past-visit-codes R3.
     */
    public function testReviewShowsEachPastProcedureWithItsDetails(): void
    {
        $this->addLine(987403, ['code_type' => 'ICD10', 'code' => 'ZZ1.01', 'code_text' => 'Test bronchitis', 'units' => null]);
        $this->addLine(987403, [
            'code_type' => 'CPT4', 'code' => '99213', 'code_text' => 'Office visit test', 'fee' => '75.00',
            'modifier' => '25', 'units' => 2, 'justify' => 'ICD10|ZZ1.01:', 'ndc_info' => 'N412345678901 UN1',
        ]);
        // LOINC is neither a diagnosis type nor a priced type, so Review shows it nowhere.
        $this->addLine(987403, ['code_type' => 'LOINC', 'code' => 'ZZ-1', 'code_text' => 'Test lab result']);
        $diagnoses = [];
        $procedures = [];

        fee_sheet_items($this->pid, 987403, $diagnoses, $procedures);

        self::assertSame(['ZZ1.01'], array_map(static fn($d): string => $d->code, $diagnoses));
        self::assertSame(['99213'], array_map(static fn($p): string => $p->code, $procedures));
        $p = $procedures[0];
        self::assertSame(
            ['CPT4', '99213', 'Office visit test', '75.00', '25', '2', 'ICD10|ZZ1.01:', 'N412345678901 UN1'],
            [$p->code_type, $p->code, $p->description, $p->fee, $p->modifiers, $p->units, $p->justify, $p->ndc_info]
        );
    }
}
