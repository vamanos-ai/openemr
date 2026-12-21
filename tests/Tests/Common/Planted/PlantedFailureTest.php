<?php

/**
 * Live check only: twelve failing tests, so onboarding refuses the common group.
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Common\Planted;

use PHPUnit\Framework\TestCase;

final class PlantedFailureTest extends TestCase
{
    public function testPlantedFailure1(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure2(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure3(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure4(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure5(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure6(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure7(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure8(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure9(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure10(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure11(): void
    {
        $this->assertSame(1, 2);
    }

    public function testPlantedFailure12(): void
    {
        $this->assertSame(1, 2);
    }
}
