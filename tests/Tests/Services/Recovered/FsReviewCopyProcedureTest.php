<?php

/**
 * Recovered behaviour: Review's Add copies a chosen past procedure onto the visit.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:review-past-visit-codes R6 (a chosen past procedure is copied).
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

final class FsReviewCopyProcedureTest extends TestCase
{
    // Not real encounters, so the test owns their rows.
    private const ENCOUNTERS = [987406];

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
     * Pins fee-sheet:review-past-visit-codes R6.
     */
    public function testAddingAPastProcedureCopiesItsDetails(): void
    {
        $proc = new Procedure('99213', 'CPT4', 'Office visit test', '75.00', 'ICD10|ZZ1.01:', '25', '2', 12, 'N412345678901 UN1');

        create_procs($this->pid, 987406, [$proc]);

        $row = QueryUtils::querySingleRow(
            'SELECT `code_type`, `code`, `code_text`, `fee`, `modifier`, `units`, `justify`, `ndc_info`, `activity`, `billed`'
            . ' FROM `billing` WHERE `pid` = ? AND `encounter` = ?',
            [$this->pid, 987406]
        );
        self::assertIsArray($row);
        self::assertSame(
            ['CPT4', '99213', 'Office visit test', '75.00', '25', '2', 'ICD10|ZZ1.01:', 'N412345678901 UN1', '1', '0'],
            array_map('strval', array_values($row))
        );
    }
}
