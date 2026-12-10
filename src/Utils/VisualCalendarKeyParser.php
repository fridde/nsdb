<?php

namespace App\Utils;

use App\Entity\User;
use Carbon\Carbon;
use InvalidArgumentException;

class VisualCalendarKeyParser
{
    /**
     * Splits a key like "03-28.jpg" into week and code.
     *
     * @return array{week: int, code: int}
     */
    public static function parseKey(string $key): array
    {
        $stem = pathinfo($key, PATHINFO_FILENAME);

        if (!preg_match('/^(\d{1,2})-(\d{1,3})$/', $stem, $matches)) {
            throw new InvalidArgumentException('Ogiltig nyckel: ' . $key);
        }

        $week = (int) $matches[1];
        $code = (int) $matches[2];

        if ($week < 1 || $week > 53) {
            throw new InvalidArgumentException('Ogiltig vecka i nyckeln: ' . $key);
        }

        return ['week' => $week, 'code' => $code];
    }

    /**
     * Turns a key and its value into a calendar entry with date and colleague.
     */
    public static function resolve(string $key, string $value, Carbon $reference, array $colleagues): array
    {
        $parsed = self::parseKey($key);
        $week = $parsed['week'];
        $code = $parsed['code'];

        $weekday = $code % 5;
        $personIndex = intdiv($code, 5);

        $year = $reference->copy()->addMonths(6)->year;
        $date = $reference->copy()->setISODate($year, $week, $weekday + 1)->startOfDay();

        if ($date->isoWeek() !== $week || $date->isoWeekYear() !== $year) {
            throw new InvalidArgumentException('Vecka ' . $week . ' finns inte i år ' . $year . ': ' . $key);
        }

        if (!array_key_exists($personIndex, $colleagues)) {
            throw new InvalidArgumentException('Ingen kollega med personindex ' . $personIndex . ' för nyckeln ' . $key);
        }

        /** @var User $user */
        $user = $colleagues[$personIndex];

        return [
            'key' => $key,
            'value' => $value,
            'week' => $week,
            'weekday' => $weekday,
            'date' => $date->format('Y-m-d'),
            'day_of_year' => $date->dayOfYear,
            'person_index' => $personIndex,
            'user_id' => $user->id,
            'user' => $user->Acronym,
        ];
    }

    /**
     * Parses all key/value pairs of the pasted source JSON.
     */
    public static function parseSource(array $source, ExtendedCollection $colleagues, ?Carbon $today = null): array
    {
        $reference = $today ?? Carbon::today();
        $colleagueList = array_values($colleagues->toArray());

        $entries = [];
        foreach ($source as $key => $value) {
            $entries[] = self::resolve((string) $key, (string) $value, $reference, $colleagueList);
        }

        return $entries;
    }

    /**
     * Groups entries by date into [date => [user id => value]].
     */
    public static function groupByDate(array $entries): array
    {
        $result = [];
        $seen = [];

        foreach ($entries as $entry) {
            $date = $entry['date'];
            $userId = $entry['user_id'];

            if (isset($seen[$date][$userId])) {
                throw new InvalidArgumentException(
                    'Samma datum och person två gånger: ' . $seen[$date][$userId] . ' och ' . $entry['key']
                );
            }

            $seen[$date][$userId] = $entry['key'];
            $result[$date][$userId] = $entry['value'];
        }

        ksort($result);

        return $result;
    }
}
