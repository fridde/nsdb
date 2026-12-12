<?php

namespace App\Tests\Entity;

use App\Entity\Location;
use App\Entity\School;
use PHPUnit\Framework\TestCase;

class SchoolBusRuleTest extends TestCase
{
    private function school(int $busRule = 0): School
    {
        $school = new School();
        $school->BusRule = $busRule;

        return $school;
    }

    private function location(int $id): Location
    {
        $location = new Location();
        $location->id = $id;

        return $location;
    }

    public function testAddLocationSetsTheBit(): void
    {
        $school = $this->school();

        $school->addLocationToBusRule($this->location(0));
        $this->assertSame(1, $school->BusRule);

        $school->addLocationToBusRule($this->location(2));
        $this->assertSame(5, $school->BusRule);
    }

    public function testAddingTheSameLocationTwiceIsIdempotent(): void
    {
        $school = $this->school();

        $school->addLocationToBusRule($this->location(1));
        $school->addLocationToBusRule($this->location(1));
        $school->addLocationToBusRule($this->location(1));

        $this->assertSame(2, $school->BusRule);
    }

    public function testRemoveLocationClearsTheBit(): void
    {
        $school = $this->school(7);

        $school->removeLocationFromBusRule($this->location(1));

        $this->assertSame(5, $school->BusRule);
    }

    public function testRemoveLocationOnAnUnsetBitTogglesItOn(): void
    {
        // Pins the XOR-based implementation: removing a location that is not
        // part of the rule actually adds it. Kept as documentation of current behaviour.
        $school = $this->school(0);

        $school->removeLocationFromBusRule($this->location(2));

        $this->assertSame(4, $school->BusRule);
    }

    public function testUpdateBusRuleSetsBothBitsAtOnce(): void
    {
        $school = $this->school();

        $school->updateBusRule($this->location(0), true);
        $this->assertSame(1, $school->BusRule);

        $school->updateBusRule($this->location(2), true);
        $this->assertSame(5, $school->BusRule);

        $school->updateBusRule($this->location(0), false);
        $this->assertSame(4, $school->BusRule);

        $school->updateBusRule($this->location(1), true);
        $this->assertSame(6, $school->BusRule);
    }

    public function testLocationsAreIndependent(): void
    {
        $school = $this->school(2);

        $school->addLocationToBusRule($this->location(3));
        $school->removeLocationFromBusRule($this->location(1));

        $this->assertSame(8, $school->BusRule);
    }

    public function testNeedsBusIsFalseWhenTheLocationIsNotPartOfTheRule(): void
    {
        $this->assertFalse($this->school(0)->needsBus($this->location(0)));
        $this->assertTrue($this->school(1)->needsBus($this->location(0)));
        $this->assertTrue($this->school(4)->needsBus($this->location(2)));
        $this->assertFalse($this->school(4)->needsBus($this->location(1)));
    }

    public function testNeedsBusWithoutALocationIsFalse(): void
    {
        $this->assertFalse($this->school(7)->needsBus(null));
    }
}
