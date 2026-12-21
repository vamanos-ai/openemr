<?php

/**
 * Recovered behaviour: a price level picked on the fee sheet becomes the patient's price level.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:price-levels-and-who-sees-prices R6 (saved to the patient).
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
use OpenEMR\Tests\Fixtures\FixtureManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/../../../../library/FeeSheet.class.php';

final class FsLinePriceLevelSavedToPatientTest extends TestCase
{
    // Lane A's encounter range (987100-987199): only written in the audit note.
    private const ENCOUNTER = 987136;

    private FixtureManager $fixtureManager;
    private int $pid;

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
        QueryUtils::sqlStatementThrowException("UPDATE `patient_data` SET `pricelevel` = 'standard' WHERE `pid` = ?", [$this->pid]);
        // updatePriceLevel() writes a "Price level changed" audit row for the patient. Only a test
        // changes a fixture patient's price level, so these rows are the test's own.
        $logIds = QueryUtils::fetchTableColumn(
            "SELECT `id` FROM `log` WHERE `event` = 'fee-sheet' AND `patient_id` = ? AND `comments` IN (?, ?)",
            'id',
            [$this->pid, 'Price level changed', base64_encode('Price level changed')]
        );
        foreach ($logIds as $logId) {
            QueryUtils::sqlStatementThrowException('DELETE FROM `log_comment_encrypt` WHERE `log_id` = ?', [$logId]);
            QueryUtils::sqlStatementThrowException('DELETE FROM `log` WHERE `id` = ?', [$logId]);
        }
    }

    /**
     * Pins fee-sheet:price-levels-and-who-sees-prices R6.
     */
    public function testAPickedLevelIsSavedAsThePatientsLevel(): void
    {
        $fs = (new ReflectionClass(FeeSheet::class))->newInstanceWithoutConstructor();
        $fs->pid = $this->pid;
        $fs->encounter = self::ENCOUNTER;
        $fs->patient_pricelevel = 'standard';

        // An empty pick changes nothing.
        $fs->updatePriceLevel('');
        $afterEmpty = [$this->storedLevel(), $fs->getPriceLevel()];
        $fs->updatePriceLevel('fsline-b');

        self::assertSame(['standard', 'standard'], $afterEmpty);
        self::assertSame(['fsline-b', 'fsline-b'], [$this->storedLevel(), $fs->getPriceLevel()]);
    }

    private function storedLevel(): mixed
    {
        return QueryUtils::fetchSingleValue('SELECT `pricelevel` FROM `patient_data` WHERE `pid` = ?', 'pricelevel', [$this->pid]);
    }
}
