<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Verify expired token cleanup is scheduled without deleting application data.
 */
class TokenPruningScheduleTest extends TestCase
{
    /**
     * Cleanup is due daily at midnight with a 24-hour retention period.
     */
    public function test_expired_token_cleanup_is_due_daily_at_midnight(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'sanctum:prune-expired'));

        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertStringContainsString('sanctum:prune-expired --hours=24', $event->command);

        $this->travelTo(today());
        $this->assertTrue($event->isDue($this->app));

        $this->travelTo(now()->addMinute());
        $this->assertFalse($event->isDue($this->app));
    }
}
