<?php

namespace App\Utils;

class VisualCalendarStatusDiffer
{
    /**
     * Compares the current status rows against the previously saved ones.
     *
     * Only dates present in $currentRows are compared; dates that only exist in
     * $previousRows are ignored, because the textarea is allowed to hold a subset
     * of the calendar. The current rows are treated as the newer data.
     *
     * @param list<array{0: string, 1: int, 2: array<string, int|string>}> $currentRows
     * @param list<array{0: string, 1: int, 2: array<string, int|string>}> $previousRows
     *
     * @return list<array{date: string, user_id: int, type: string, from: array<string, int|string>|null, to: array<string, int|string>|null}>
     */
    public static function diff(array $currentRows, array $previousRows): array
    {
        $current = self::index($currentRows);
        $previous = self::index($previousRows);

        $changes = [];
        foreach ($current as $date => $users) {
            $previousUsers = $previous[$date] ?? [];
            $userIds = array_keys($users + $previousUsers);
            sort($userIds);

            foreach ($userIds as $userId) {
                $before = $previousUsers[$userId] ?? null;
                $after = $users[$userId] ?? null;

                if ($after === null) {
                    $changes[] = self::change((string) $date, $userId, 'removed', $before, null);
                } elseif ($before === null) {
                    $changes[] = self::change((string) $date, $userId, 'added', null, $after);
                } elseif (self::stateKey($before) !== self::stateKey($after)) {
                    $changes[] = self::change((string) $date, $userId, 'changed', $before, $after);
                }
            }
        }

        return $changes;
    }

    /**
     * @return array<string, array<int, array<string, int|string>>>
     */
    private static function index(array $rows): array
    {
        $index = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) < 3 || !is_array($row[2])) {
                continue;
            }
            $index[(string) $row[0]][(int) $row[1]] = $row[2];
        }

        return $index;
    }

    /**
     * @param array<string, int|string> $state
     */
    private static function stateKey(array $state): string
    {
        if (array_key_exists('topic', $state)) {
            return 'topic:' . $state['topic'];
        }

        if (array_key_exists('other', $state)) {
            return 'other:' . $state['other'];
        }

        return 'unknown:' . json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<string, int|string>|null $from
     * @param array<string, int|string>|null $to
     *
     * @return array{date: string, user_id: int, type: string, from: array<string, int|string>|null, to: array<string, int|string>|null}
     */
    private static function change(string $date, int $userId, string $type, ?array $from, ?array $to): array
    {
        return [
            'date' => $date,
            'user_id' => $userId,
            'type' => $type,
            'from' => $from,
            'to' => $to,
        ];
    }
}
