<?php

/**
 * Recovered behaviour: the Justify dialog offers the diagnoses billed most often.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:justify-procedure-diagnoses R6 (the most billed diagnoses are offered).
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

final class FsReviewJustifyCommonDiagnosesTest extends TestCase
{
    // Not real encounters, so the test owns their rows.
    private const ENCOUNTERS = [987415];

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

    private function addLines(string $codeType, string $code, string $text, int $count): void
    {
        for ($n = 0; $n < $count; $n++) {
            $this->addLine(self::ENCOUNTERS[0], ['code_type' => $codeType, 'code' => $code, 'code_text' => $text]);
        }
    }

    /**
     * @param list<\OpenEMR\Forms\FeeSheet\Review\CodeInfo> $codes
     * @return list<string>
     */
    private static function codesOf(array $codes): array
    {
        return array_map(static fn($c): string => $c->code, $codes);
    }

    /**
     * Pins fee-sheet:justify-procedure-diagnoses R6.
     */
    public function testJustifyOffersTheMostBilledDiagnosesMostFirst(): void
    {
        // Counts high enough to rank above any other row on a test database.
        $this->addLines('ICD10', 'ZZ2.01', 'Test common one', 60);
        $this->addLines('CPT4', '99213', 'Office visit test', 60);
        $this->addLines('ICD10', 'ZZ2.02', 'Test common two', 59);
        // One code under two descriptions counts as two entries.
        $this->addLines('ICD10', 'ZZ2.05', 'Test pair A', 58);
        $this->addLines('ICD10', 'ZZ2.05', 'Test pair B', 57);
        for ($n = 10; $n < 19; $n++) {
            $this->addLines('ICD10', 'ZZ2.' . $n, 'Test filler', 50);
        }

        $common = common_diagnoses();

        self::assertCount(10, $common);
        self::assertSame(['ZZ2.01', 'ZZ2.02', 'ZZ2.05', 'ZZ2.05'], array_slice(self::codesOf($common), 0, 4));
        self::assertSame(['Test pair A', 'Test pair B'], [$common[2]->description, $common[3]->description]);
        self::assertNotContains('99213', self::codesOf($common));
    }
}
