<?php

namespace App\Utils;

class VisualCalendarStatusExporter
{
    /**
     * Turns the grouped days into flat status rows: [date, user id, {topic: id} | {other: text}].
     *
     * Values without a mapping are skipped and reported as warnings.
     *
     * @param array<string, array<int, string>> $days
     *
     * @return list<array{0: string, 1: int, 2: array<string, int|string>}>
     */
    public static function buildRows(array $days, array $mapping, array &$warnings): array
    {
        $rows = [];

        foreach ($days as $date => $assignments) {
            foreach ($assignments as $userId => $value) {
                $entry = $mapping[(string) $value] ?? null;

                if ($entry === null) {
                    $warnings[] = 'Värdet "' . $value . '" saknar mappning för ' . $date;
                    continue;
                }

                if (($entry['type'] ?? null) === 'topic') {
                    $state = ['topic' => $entry['topic_id']];
                } elseif (($entry['type'] ?? null) === 'other') {
                    $state = ['other' => (string) ($entry['text'] ?? '')];
                } else {
                    $warnings[] = 'Värdet "' . $value . '" har en ogiltig mappning för ' . $date;
                    continue;
                }

                $rows[] = [$date, (int) $userId, $state];
            }
        }

        return $rows;
    }

    /**
     * @param list<array{0: string, 1: int, 2: array<string, int|string>}> $rows
     */
    public static function toJson(array $rows): string
    {
        return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
}
