<?php

/**
 * Recovered behaviour: Review's Add adds a procedure again when the visit already has it.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:review-past-visit-codes R7 (a procedure already on the visit is added again).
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
use OpenEMR\Forms\FeeSheet\Review\Procedure;
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../interface/forms/fee_sheet/review/fee_sheet_queries.php';

final class FsReviewCopyProcedureTwiceTest extends TestCase
{
    // Not real encounters, so the test owns their rows.
    private const ENCOUNTERS = [987407];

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
     * Pins fee-sheet:review-past-visit-codes R7.
     */
    public function testAddingAProcedureTheVisitHasAddsASecondLine(): void
    {
        $this->addLine(987407, ['code_type' => 'CPT4', 'code' => '99213', 'fee' => '75.00']);
        $proc = new Procedure('99213', 'CPT4', 'Office visit test', '75.00', '', '', '1', 12, '');

        create_procs($this->pid, 987407, [$proc]);

        $count = QueryUtils::fetchSingleValue(
            "SELECT COUNT(*) AS `n` FROM `billing` WHERE `encounter` = ? AND `code` = '99213' AND `activity` = 1",
            'n',
            [987407]
        );
        self::assertSame('2', (string) $count);
    }
}
