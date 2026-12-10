<?php

namespace App\Utils;

use App\Entity\Topic;
use Carbon\Carbon;

class VisualCalendarDayAnalyzer
{
    private const array WEEKDAYS = ['måndag', 'tisdag', 'onsdag', 'torsdag', 'fredag'];

    /**
     * Groups user ids by their value: {1:'A', 2:'A', 3:'B'} -> ['A' => [1, 2], 'B' => [3]].
     */
    public static function groupByValue(array $assignments): array
    {
        $result = [];
        foreach ($assignments as $userId => $value) {
            $result[$value][] = $userId;
        }

        return $result;
    }

    /**
     * Returns the adjustments needed for one day; appends warnings to $warnings.
     */
    public static function analyze(Carbon $date, array $assignments, array $mapping, array $topicsById, array &$warnings): array
    {
        $week = $date->isoWeek;
        $weekday = $date->dayOfWeekIso - 1;
        $label = self::dateLabel($date);

        $adjustments = [];
        foreach (self::groupByValue($assignments) as $value => $userIds) {
            $entry = $mapping[$value] ?? null;

            if ($entry === null) {
                $warnings[] = 'Värdet "' . $value . '" saknar mappning för ' . $date->format('Y-m-d');
                continue;
            }

            if (($entry['type'] ?? null) !== 'topic') {
                continue;
            }

            $topic = $topicsById[$entry['topic_id']] ?? null;
            if (!$topic instanceof Topic) {
                $warnings[] = 'Ämnet med id ' . $entry['topic_id'] . ' finns inte för ' . $date->format('Y-m-d');
                continue;
            }

            $perGroup = $topic->ColleaguesPerGroup;
            if ($perGroup === null || $perGroup <= 0) {
                $warnings[] = 'Ämnet "' . $topic->ShortName . '" saknar ColleaguesPerGroup för ' . $date->format('Y-m-d');
                continue;
            }

            $userCount = count($userIds);
            $ratio = $userCount / $perGroup;
            $nearest = (int) round($ratio);

            if (abs($ratio - $nearest) <= 0.1 + 1e-9) {
                continue;
            }

            $adjustments[] = [
                'date' => $date->format('Y-m-d'),
                'week' => $week,
                'weekday' => $weekday,
                'label' => $label,
                'topic_id' => $topic->id,
                'topic' => self::topicLabel($topic),
                'user_count' => $userCount,
                'colleagues_per_group' => $perGroup,
                'suggested' => $nearest,
            ];
        }

        return $adjustments;
    }

    /**
     * Formats a day as "v<week> <weekday>", e.g. "v12 måndag".
     */
    public static function dateLabel(Carbon $date): string
    {
        $weekday = $date->dayOfWeekIso - 1;

        return 'v' . $date->isoWeek . ' ' . (self::WEEKDAYS[$weekday] ?? '');
    }

    public static function topicLabel(Topic $topic): string
    {
        return $topic->ShortName;
    }
}
