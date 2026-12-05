<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\Mentoring\MeetingOutOfAvailabilityException;
use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarGatewayContract;
use App\Services\MeetingAvailabilityService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MeetingAvailabilityServiceTest extends TestCase
{
    use RefreshDatabase;

    private function attachCoach(Certification $certification, User $coach): void
    {
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => User::factory()->admin()->create()->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
    }

    public function test_returns_60min_slots_for_active_availability(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = User::factory()->coach()->create();
        $this->attachCoach($certification, $coach);

        $date = Carbon::parse('2026-06-01'); // Monday (dayOfWeek=1)
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '12:00:00')->create();

        $slots = app(MeetingAvailabilityService::class)->slotsForCertification($certification, $date);

        // 09-10 / 10-11 / 11-12 の 3 枠
        $this->assertCount(3, $slots);
        $this->assertSame('2026-06-01T09:00:00+09:00', $slots->first()['slot_start']->toIso8601String());
        $this->assertSame(1, $slots->first()['available_coach_count']);
    }

    public function test_excludes_existing_reserved_meetings(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = User::factory()->coach()->create();
        $student = User::factory()->student()->create();
        $this->attachCoach($certification, $coach);

        $date = Carbon::parse('2026-06-01');
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '12:00:00')->create();
        // 10:00 にすでに予約あり
        Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => Carbon::parse('2026-06-01 10:00:00'),
        ]);

        $slots = app(MeetingAvailabilityService::class)->slotsForCertification($certification, $date);

        $times = $slots->map(fn (array $s) => $s['slot_start']->format('H:i'))->all();
        $this->assertEquals(['09:00', '11:00'], $times);
    }

    public function test_excludes_inactive_availability(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = User::factory()->coach()->create();
        $this->attachCoach($certification, $coach);

        $date = Carbon::parse('2026-06-01');
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '11:00:00')->inactive()->create();

        $slots = app(MeetingAvailabilityService::class)->slotsForCertification($certification, $date);

        $this->assertCount(0, $slots);
    }

    public function test_unions_multiple_coaches_into_available_count(): void
    {
        $certification = Certification::factory()->published()->create();
        $coachA = User::factory()->coach()->create();
        $coachB = User::factory()->coach()->create();
        $this->attachCoach($certification, $coachA);
        $this->attachCoach($certification, $coachB);

        $date = Carbon::parse('2026-06-01');
        CoachAvailability::factory()->forCoach($coachA)->onDay(1)->timeRange('09:00:00', '10:00:00')->create();
        CoachAvailability::factory()->forCoach($coachB)->onDay(1)->timeRange('09:00:00', '10:00:00')->create();

        $slots = app(MeetingAvailabilityService::class)->slotsForCertification($certification, $date);

        $this->assertCount(1, $slots);
        $this->assertSame(2, $slots->first()['available_coach_count']);
    }

    public function test_excludes_google_busy_time_for_connected_coach(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = User::factory()->coach()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $this->attachCoach($certification, $coach);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '12:00:00')->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('busyIntervals')
            ->once()
            ->withArgs(fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential))
            ->andReturn([[
                'start' => CarbonImmutable::parse('2026-06-01 10:00:00'),
                'end' => CarbonImmutable::parse('2026-06-01 11:00:00'),
            ]]);
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $slots = app(MeetingAvailabilityService::class)->slotsForCertification(
            $certification,
            Carbon::parse('2026-06-01'),
        );

        $this->assertSame(
            ['09:00', '11:00'],
            $slots->pluck('slot_start')->map->format('H:i')->all(),
        );
    }

    public function test_google_failure_falls_back_to_existing_availability(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = User::factory()->coach()->create();
        GoogleCalendarCredential::factory()->forCoach($coach)->create();
        $this->attachCoach($certification, $coach);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '10:00:00')->create();
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('busyIntervals')->once()->andThrow(new RuntimeException('failure'));
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $slots = app(MeetingAvailabilityService::class)->slotsForCertification(
            $certification,
            Carbon::parse('2026-06-01'),
        );

        $this->assertCount(1, $slots);
        $this->assertSame('09:00', $slots->first()['slot_start']->format('H:i'));
    }

    public function test_validate_slot_returns_only_coaches_without_google_conflict(): void
    {
        $certification = Certification::factory()->published()->create();
        $busyCoach = User::factory()->coach()->create();
        $freeCoach = User::factory()->coach()->create();
        $credential = GoogleCalendarCredential::factory()->forCoach($busyCoach)->create();
        $this->attachCoach($certification, $busyCoach);
        $this->attachCoach($certification, $freeCoach);
        foreach ([$busyCoach, $freeCoach] as $coach) {
            CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '12:00:00')->create();
        }
        $gateway = Mockery::mock(GoogleCalendarGatewayContract::class);
        $gateway->shouldReceive('busyIntervals')
            ->once()
            ->withArgs(fn (GoogleCalendarCredential $candidate): bool => $candidate->is($credential))
            ->andReturn([[
                'start' => CarbonImmutable::parse('2026-06-01 09:30:00'),
                'end' => CarbonImmutable::parse('2026-06-01 10:30:00'),
            ]]);
        $this->app->instance(GoogleCalendarGatewayContract::class, $gateway);

        $candidates = app(MeetingAvailabilityService::class)->validateSlot(
            $certification,
            Carbon::parse('2026-06-01 10:00:00'),
        );

        $this->assertSame([$freeCoach->id], $candidates->pluck('id')->all());
    }

    public function test_validate_slot_throws_when_outside_availability(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = User::factory()->coach()->create();
        $this->attachCoach($certification, $coach);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '10:00:00')->create();

        $this->expectException(MeetingOutOfAvailabilityException::class);

        // 月曜の枠は 09-10 のみ。15:00 は枠外
        app(MeetingAvailabilityService::class)->validateSlot($certification, Carbon::parse('2026-06-01 15:00:00'));
    }

    public function test_validate_slot_succeeds_when_in_availability(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = User::factory()->coach()->create();
        $this->attachCoach($certification, $coach);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '12:00:00')->create();

        // 例外が起きないことを確認
        app(MeetingAvailabilityService::class)->validateSlot($certification, Carbon::parse('2026-06-01 09:00:00'));
        $this->addToAssertionCount(1);
    }

    public function test_validate_slot_rejects_time_not_aligned_to_existing_60_minute_grid(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = User::factory()->coach()->create();
        $this->attachCoach($certification, $coach);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:30:00', '12:30:00')->create();

        $this->expectException(MeetingOutOfAvailabilityException::class);

        app(MeetingAvailabilityService::class)->validateSlot(
            $certification,
            Carbon::parse('2026-06-01 10:00:00'),
        );
    }
}
