<?php

namespace App\Utils;

use App\Entity\Topic;
use Carbon\Carbon;

class VisualCalendarVisitPlanner
{
    /**
     * Builds the visits to create for one day.
     *
     * Overrides are keyed "Y-m-d|topicId" and take precedence over the calculated number.
     *
     * @return list<array{date: string, topic_id: int, nr_of_visits: int, user_ids: list<int>}>
     */
    public static function planDay(Carbon $date, array $assignments, array $mapping, array $topicsById, array $overrides, array &$warnings): array
    {
        $dateString = $date->format('Y-m-d');
        $plan = [];

        foreach (VisualCalendarDayAnalyzer::groupByValue($assignments) as $value => $userIds) {
            $entry = $mapping[$value] ?? null;

            if ($entry === null) {
                $warnings[] = 'Värdet "' . $value . '" saknar mappning för ' . $dateString;
                continue;
            }

            if (($entry['type'] ?? null) !== 'topic') {
                continue;
            }

            $topic = $topicsById[$entry['topic_id']] ?? null;
            if (!$topic instanceof Topic) {
                $warnings[] = 'Ämnet med id ' . $entry['topic_id'] . ' finns inte för ' . $dateString;
                continue;
            }

            $overrideKey = $dateString . '|' . $topic->id;
            if (array_key_exists($overrideKey, $overrides)) {
                $nrOfVisits = max(0, (int) $overrides[$overrideKey]);
            } else {
                $perGroup = $topic->ColleaguesPerGroup;
                if ($perGroup === null || $perGroup <= 0) {
                    $warnings[] = 'Ämnet "' . $topic->ShortName . '" saknar ColleaguesPerGroup för ' . $dateString;
                    continue;
                }

                $nrOfVisits = (int) round(count($userIds) / $perGroup);
            }

            $plan[] = [
                'date' => $dateString,
                'topic_id' => $topic->id,
                'nr_of_visits' => $nrOfVisits,
                'user_ids' => array_map('intval', $userIds),
            ];
        }

        return $plan;
    }
}
