<?php

namespace App\Tests\Security\Key;

use App\Security\Key\Key;
use App\Tests\Support\ClockTrait;
use PHPUnit\Framework\TestCase;

class KeyTest extends TestCase
{
    use ClockTrait;

    public function testIsValidTypeForAllKnownTypes(): void
    {
        foreach ([
                     Key::TYPE_ANON,
                     Key::TYPE_COOKIE,
                     Key::TYPE_LOGIN,
                     Key::TYPE_CRON,
                     Key::TYPE_URL,
                 ] as $type) {
            $key = Key::create()->setType($type);
            $this->assertTrue($key->isValidType(), $type . ' should be a valid type');
        }
    }

    public function testIsValidTypeForUnknownTypes(): void
    {
        $this->assertFalse(Key::create()->isValidType());
        $this->assertFalse((new Key(''))->isValidType());
        $this->assertFalse((new Key('x'))->isValidType());
    }

    public function testIsTypeComparesTheTypeExactly(): void
    {
        $key = Key::create()->setType(Key::TYPE_URL);

        $this->assertTrue($key->isType(Key::TYPE_URL));
        $this->assertFalse($key->isType(Key::TYPE_LOGIN));
    }

    public function testSetSaltGeneratesAFiveCharacterSalt(): void
    {
        $key = Key::create()->setSalt();

        $this->assertNotNull($key->salt);
        $this->assertSame(5, strlen($key->salt));
    }

    public function testSetSaltKeepsAGivenSalt(): void
    {
        $this->assertSame('abcde', Key::create()->setSalt('abcde')->salt);
    }

    public function testGetHashLengthPerType(): void
    {
        $this->assertSame(64, (new Key(Key::TYPE_ANON))->getHashLength());
        $this->assertSame(64, (new Key(Key::TYPE_COOKIE))->getHashLength());
        $this->assertSame(16, (new Key(Key::TYPE_CRON))->getHashLength());
        $this->assertSame(8, (new Key(Key::TYPE_URL))->getHashLength());
        $this->assertSame(8, (new Key(Key::TYPE_LOGIN))->getHashLength());
    }

    /**
     * Documents the current behaviour: TYPE_LOGIN is missing from getAllTypes(),
     * which is what the ApiKeyVoter supports.
     */
    public function testGetAllTypesOmitsLogin(): void
    {
        $types = Key::getAllTypes();

        $this->assertSame([Key::TYPE_ANON, Key::TYPE_COOKIE, Key::TYPE_CRON, Key::TYPE_URL], $types);
        $this->assertNotContains(Key::TYPE_LOGIN, $types);
    }

    public function testGetDayFiveHoursAgoShiftsTheDayAtFiveInTheMorning(): void
    {
        $this->freezeTime('2026-03-10 04:59:59');
        $this->assertSame(68, Key::getDayFiveHoursAgo()); // 2026-03-09

        $this->freezeTime('2026-03-10 05:00:00');
        $this->assertSame(69, Key::getDayFiveHoursAgo()); // 2026-03-10
    }

    public function testGetHalfAYearAgoReturnsTheYearOfTheDateHalfAYearAgo(): void
    {
        $this->freezeTime('2026-03-10 12:00:00');
        $this->assertSame(2025, Key::getHalfAYearAgo());

        $this->freezeTime('2026-08-01 12:00:00');
        $this->assertSame(2026, Key::getHalfAYearAgo());
    }
}
