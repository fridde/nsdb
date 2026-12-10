<?php

namespace App\Tests\Utils;

use App\Utils\VisualCalendarStatusDiffer;
use PHPUnit\Framework\TestCase;

class VisualCalendarStatusDifferTest extends TestCase
{
    public function testItReportsAddedAndRemovedUsers(): void
    {
        $changes = VisualCalendarStatusDiffer::diff(
            [
                ['2026-05-03', 255, ['topic' => 14]],
                ['2026-05-03', 260, ['topic' => 14]],
            ],
            [
                ['2026-05-03', 260, ['topic' => 14]],
                ['2026-05-03', 232, ['topic' => 14]],
            ]
        );

        self::assertSame([
            ['date' => '2026-05-03', 'user_id' => 232, 'type' => 'removed', 'from' => ['topic' => 14], 'to' => null],
            ['date' => '2026-05-03', 'user_id' => 255, 'type' => 'added', 'from' => null, 'to' => ['topic' => 14]],
        ], $changes);
    }

    public function testItReportsChangedTopicsAndOtherTexts(): void
    {
        $changes = VisualCalendarStatusDiffer::diff(
            [
                ['2026-05-03', 255, ['topic' => 15]],
                ['2026-05-03', 260, ['other' => 'Teambuilding']],
                ['2026-05-03', 261, ['topic' => 14]],
            ],
            [
                ['2026-05-03', 255, ['topic' => 14]],
                ['2026-05-03', 260, ['other' => 'Utflykt']],
                ['2026-05-03', 261, ['other' => 'Teambuilding']],
            ]
        );

        self::assertSame([
            [
                'date' => '2026-05-03',
                'user_id' => 255,
                'type' => 'changed',
                'from' => ['topic' => 14],
                'to' => ['topic' => 15],
            ],
            [
                'date' => '2026-05-03',
                'user_id' => 260,
                'type' => 'changed',
                'from' => ['other' => 'Utflykt'],
                'to' => ['other' => 'Teambuilding'],
            ],
            [
                'date' => '2026-05-03',
                'user_id' => 261,
                'type' => 'changed',
                'from' => ['other' => 'Teambuilding'],
                'to' => ['topic' => 14],
            ],
        ], $changes);
    }

    public function testUnchangedRowsProduceNoChanges(): void
    {
        $changes = VisualCalendarStatusDiffer::diff(
            [['2026-05-03', 255, ['topic' => 14]]],
            [['2026-05-03', 255, ['topic' => 14]]]
        );

        self::assertSame([], $changes);
    }

    public function testDatesOnlyPresentInThePreviousDataAreIgnored(): void
    {
        $changes = VisualCalendarStatusDiffer::diff(
            [['2026-05-03', 255, ['topic' => 14]]],
            [
                ['2026-05-03', 255, ['topic' => 14]],
                ['2026-04-01', 255, ['topic' => 14]],
                ['2026-04-01', 232, ['other' => 'Teambuilding']],
            ]
        );

        self::assertSame([], $changes);
    }

    public function testAnEmptyCurrentDatasetProducesNoChanges(): void
    {
        $changes = VisualCalendarStatusDiffer::diff(
            [],
            [['2026-05-03', 255, ['topic' => 14]]]
        );

        self::assertSame([], $changes);
    }

    public function testMalformedPreviousRowsAreSkipped(): void
    {
        $changes = VisualCalendarStatusDiffer::diff(
            [['2026-05-03', 255, ['topic' => 14]]],
            [
                ['2026-05-03'],
                ['2026-05-03', 255, 'not-a-state'],
                ['2026-05-03', 232, ['topic' => 14]],
            ]
        );

        self::assertSame([
            ['date' => '2026-05-03', 'user_id' => 232, 'type' => 'removed', 'from' => ['topic' => 14], 'to' => null],
            ['date' => '2026-05-03', 'user_id' => 255, 'type' => 'added', 'from' => null, 'to' => ['topic' => 14]],
        ], $changes);
    }
}
