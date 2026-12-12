<?php

namespace App\Tests\Support;

use Carbon\Carbon;

/**
 * Freezes the Carbon clock for a test and guarantees it is reset afterwards.
 */
trait ClockTrait
{
    protected function freezeTime(string $dateTime): Carbon
    {
        $now = Carbon::parse($dateTime);
        Carbon::setTestNow($now);

        return $now;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }
}
