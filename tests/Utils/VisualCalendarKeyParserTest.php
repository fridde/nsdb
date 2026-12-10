<?php

namespace App\Tests\Utils;

use App\Entity\User;
use App\Utils\ExtendedCollection;
use App\Utils\VisualCalendarKeyParser;
use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class VisualCalendarKeyParserTest extends TestCase
{
    private function colleagues(): ExtendedCollection
    {
        $users = [];
        foreach (['F', 'Ja', 'Jo', 'L', 'M', 'P'] as $index => $acronym) {
            $user = new User();
            $user->id = $index + 1;
            $user->Acronym = $acronym;
            $users[] = $user;
        }

        return new ExtendedCollection($users);
    }

    public function testParseKeyStripsTheExtension(): void
    {
        self::assertSame(['week' => 3, 'code' => 28], VisualCalendarKeyParser::parseKey('03-28.jpg'));
        self::assertSame(['week' => 12, 'code' => 102], VisualCalendarKeyParser::parseKey('12-102.png'));
    }

    public function testResolvesKeyToDateAndColleague(): void
    {
        $entry = VisualCalendarKeyParser::resolve(
            '03-28.jpg',
            'blue-blue',
            Carbon::parse('2026-12-06'),
            $this->colleagues()->toArray()
        );

        self::assertSame('03-28.jpg', $entry['key']);
        self::assertSame('blue-blue', $entry['value']);
        self::assertSame(3, $entry['week']);
        self::assertSame(3, $entry['weekday']);
        self::assertSame('2027-01-21', $entry['date']);
        self::assertSame(21, $entry['day_of_year']);
        self::assertSame(5, $entry['person_index']);
        self::assertSame(6, $entry['user_id']);
        self::assertSame('P', $entry['user']);
    }

    public function testWeekdayAndPersonIndexFollowTheCode(): void
    {
        $cases = [
            ['03-0.jpg', '2027-01-18', 0, 0, 1],
            ['03-4.jpg', '2027-01-22', 4, 0, 1],
            ['03-5.jpg', '2027-01-18', 0, 1, 2],
            ['03-9.jpg', '2027-01-22', 4, 1, 2],
        ];

        foreach ($cases as [$key, $date, $weekday, $personIndex, $userId]) {
            $entry = VisualCalendarKeyParser::resolve(
                $key,
                'value',
                Carbon::parse('2026-12-06'),
                $this->colleagues()->toArray()
            );

            self::assertSame($date, $entry['date'], $key);
            self::assertSame($weekday, $entry['weekday'], $key);
            self::assertSame($personIndex, $entry['person_index'], $key);
            self::assertSame($userId, $entry['user_id'], $key);
        }
    }

    public function testParseSourceUsesTheGivenReferenceDate(): void
    {
        $entries = VisualCalendarKeyParser::parseSource(
            ['03-28.jpg' => 'blue-blue'],
            $this->colleagues(),
            Carbon::parse('2026-12-06')
        );

        self::assertCount(1, $entries);
        self::assertSame('2027-01-21', $entries[0]['date']);
        self::assertSame('blue-blue', $entries[0]['value']);
    }

    public function testInvalidKeysThrow(): void
    {
        foreach (['abc.jpg', '03.jpg', '03-28-01.jpg'] as $key) {
            $thrown = false;
            try {
                VisualCalendarKeyParser::parseKey($key);
            } catch (InvalidArgumentException) {
                $thrown = true;
            }
            self::assertTrue($thrown, 'Expected exception for ' . $key);
        }
    }

    public function testWeekOutOfRangeThrows(): void
    {
        foreach (['00-10.jpg', '54-10.jpg'] as $key) {
            $thrown = false;
            try {
                VisualCalendarKeyParser::parseKey($key);
            } catch (InvalidArgumentException) {
                $thrown = true;
            }
            self::assertTrue($thrown, 'Expected exception for ' . $key);
        }
    }

    public function testIsoWeek53RolloverThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        VisualCalendarKeyParser::resolve(
            '53-10.jpg',
            'value',
            Carbon::parse('2026-07-01'),
            $this->colleagues()->toArray()
        );
    }

    public function testPersonIndexBeyondTheColleagueListThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        VisualCalendarKeyParser::resolve(
            '03-30.jpg',
            'value',
            Carbon::parse('2026-12-06'),
            $this->colleagues()->toArray()
        );
    }

    public function testGroupByDateBuildsOneDictionaryPerDay(): void
    {
        $days = VisualCalendarKeyParser::groupByDate([
            ['key' => '03-28.jpg', 'value' => 'blue-blue', 'date' => '2027-01-19', 'user_id' => 223],
            ['key' => '03-24.jpg', 'value' => 'green-yellow', 'date' => '2027-01-19', 'user_id' => 219],
            ['key' => '03-26.jpg', 'value' => 'red-pink', 'date' => '2027-01-21', 'user_id' => 42],
        ]);

        self::assertSame(['2027-01-19', '2027-01-21'], array_keys($days));
        self::assertSame([223 => 'blue-blue', 219 => 'green-yellow'], $days['2027-01-19']);
        self::assertSame([42 => 'red-pink'], $days['2027-01-21']);
    }

    public function testGroupByDateSortsDatesAscending(): void
    {
        $days = VisualCalendarKeyParser::groupByDate([
            ['key' => 'b', 'value' => 'later', 'date' => '2027-02-01', 'user_id' => 1],
            ['key' => 'a', 'value' => 'earlier', 'date' => '2027-01-01', 'user_id' => 2],
        ]);

        self::assertSame(['2027-01-01', '2027-02-01'], array_keys($days));
    }

    public function testSameDateAndUserTwiceThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        VisualCalendarKeyParser::groupByDate([
            ['key' => '03-28.jpg', 'value' => 'blue-blue', 'date' => '2027-01-19', 'user_id' => 223],
            ['key' => '3-28.png', 'value' => 'green-yellow', 'date' => '2027-01-19', 'user_id' => 223],
        ]);
    }

    public function testGroupByDateWithEmptyInputReturnsEmptyArray(): void
    {
        self::assertSame([], VisualCalendarKeyParser::groupByDate([]));
    }
}
