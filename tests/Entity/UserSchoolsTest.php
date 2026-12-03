<?php

namespace App\Tests\Entity;

use App\Entity\School;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

class UserSchoolsTest extends TestCase
{
    private function school(string $id): School
    {
        $school = new School();
        $school->id = $id;

        return $school;
    }

    private function user(School $primary, School ...$extra): User
    {
        $user = new User();
        $user->School = $primary;
        foreach ($extra as $school) {
            $user->addExtraSchool($school);
        }

        return $user;
    }

    public function testSchoolsListsPrimaryFirst(): void
    {
        $user = $this->user($this->school('a'), $this->school('b'), $this->school('c'));

        $this->assertSame(['a', 'b', 'c'], array_map(fn(School $s) => $s->id, $user->Schools));
    }

    public function testHasAccessToPrimaryAndExtraButNotOthers(): void
    {
        $user = $this->user($this->school('a'), $this->school('b'));

        $this->assertTrue($user->hasAccessToSchool($this->school('a')));
        $this->assertTrue($user->hasAccessToSchool($this->school('b')));
        $this->assertFalse($user->hasAccessToSchool($this->school('c')));
    }

    public function testAddExtraSchoolIgnoresPrimaryAndDuplicates(): void
    {
        $user = $this->user($this->school('a'));
        $user->addExtraSchool($this->school('a'));
        $user->addExtraSchool($this->school('b'));
        $user->addExtraSchool($this->school('b'));

        $this->assertCount(1, $user->getExtraSchools());
        $this->assertCount(2, $user->Schools);
    }

    public function testRemoveExtraSchool(): void
    {
        $user = $this->user($this->school('a'), $this->school('b'));
        $user->removeExtraSchool($this->school('b'));
        $user->removeExtraSchool($this->school('x'));

        $this->assertFalse($user->hasAccessToSchool($this->school('b')));
        $this->assertTrue($user->hasAccessToSchool($this->school('a')));
    }

    public function testHasSameSchoolAsWithoutExtraSchools(): void
    {
        $a1 = $this->user($this->school('a'));
        $a2 = $this->user($this->school('a'));
        $b = $this->user($this->school('b'));

        $this->assertTrue($a1->hasSameSchoolAs($a2));
        $this->assertFalse($a1->hasSameSchoolAs($b));
    }

    public function testHasSameSchoolAsViaExtraSchoolInEitherDirection(): void
    {
        $multi = $this->user($this->school('a'), $this->school('b'));
        $b = $this->user($this->school('b'));
        $c = $this->user($this->school('c'));

        $this->assertTrue($multi->hasSameSchoolAs($b));
        $this->assertTrue($b->hasSameSchoolAs($multi));
        $this->assertFalse($multi->hasSameSchoolAs($c));
        $this->assertFalse($c->hasSameSchoolAs($multi));
    }

    public function testHasSameSchoolAsWhenOnlyExtraSchoolsOverlap(): void
    {
        $u1 = $this->user($this->school('a'), $this->school('x'));
        $u2 = $this->user($this->school('b'), $this->school('x'));

        $this->assertTrue($u1->hasSameSchoolAs($u2));
    }
}
