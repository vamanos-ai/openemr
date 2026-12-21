<?php

/**
 * Recovered behaviour: edits sent back for a saved line are matched to it by its id.
 *
 * Characterization test. It pins what the code does today, not what it should
 * do. One test per file, so a pin names one class and one method.
 * Pins fee-sheet:add-a-service-line R10 (edits matched by line id).
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Kogent feature recovery
 * @copyright Copyright (c) 2026 Kogent
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Recovered;

use OpenEMR\Billing\FeeSheetPostedLine;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('isolated')]
final class FsLinePostedEditsMatchByIdTest extends TestCase
{
    /**
     * Pins fee-sheet:add-a-service-line R10.
     */
    public function testEditsAreMatchedToTheSavedLineByItsId(): void
    {
        // The first line the page sent back: saved line 9, now 3 units.
        $posted = ['id' => '9', 'units' => '3', 'justify' => 'ICD10|E11.9'];

        self::assertSame($posted, FeeSheetPostedLine::forSavedLine($posted, 'id', 9));
        // The visit's first saved line is line 11 (the page was drawn for another visit).
        self::assertNull(FeeSheetPostedLine::forSavedLine($posted, 'id', 11));
    }
}
