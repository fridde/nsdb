<?php

namespace App\Utils;

use App\Entity\User;
use Carbon\Carbon;

class VisualCalendarOtherEventCollector
{
    public const array CSV_HEADER = [
        'Subject',
        'Start Date',
        'Start Time',
        'End Date',
        'End Time',
        'All Day Event',
        'Description',
        'Location',
    ];

    /**
     * Builds one calendar row per "other" category of a day; appends warnings to $warnings.
     *
     * @param array<int, User> $usersById
     *
     * @return list<list<string>>
     */
    public static function collect(Carbon $date, array $assignments, array $mapping, array $usersById, array &$warnings): array
    {
        $dateString = $date->format('Y-m-d');
        $rows = [];

        foreach (VisualCalendarDayAnalyzer::groupByValue($assignments) as $value => $userIds) {
            $entry = $mapping[$value] ?? null;

            if ($entry === null) {
                $warnings[] = 'Värdet "' . $value . '" saknar mappning för ' . $dateString;
                continue;
            }

            if (($entry['type'] ?? null) !== 'other') {
                continue;
            }

            $text = (string) ($entry['text'] ?? '');
            if (trim($text) === '') {
                continue;
            }

            $letters = [];
            $missingUser = false;
            foreach ($userIds as $userId) {
                $user = $usersById[$userId] ?? null;
                if (!$user instanceof User) {
                    $missingUser = true;
                    continue;
                }

                $letters[] = (string) $user->AcronymLetter;
            }

            if ($missingUser) {
                $warnings[] = 'En eller flera användare saknas för "' . $value . '" den ' . $dateString;
                continue;
            }

            if ($letters === []) {
                continue;
            }

            $rows[] = [
                '[' . implode('+', $letters) . '] ' . $text,
                $dateString,
                '08:00',
                $dateString,
                '16:30',
                'FALSE',
                '',
                '',
            ];
        }

        return $rows;
    }

    /**
     * @param list<list<string>> $rows
     */
    public static function toCsv(array $rows): string
    {
        $lines = [implode(',', self::CSV_HEADER)];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(self::escape(...), $row));
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Quotes a single field only when it contains one of the CSV special characters.
     */
    private static function escape(string $field): string
    {
        if (preg_match('/[",\n\r]/', $field) !== 1) {
            return $field;
        }

        return '"' . str_replace('"', '""', $field) . '"';
    }
}
