<?php

namespace Tests\Feature;

use App\Models\ScheduleGenerationJob;
use App\Models\Semester;
use App\Models\User;
use App\Scheduling\GeneticScheduler;
use App\Services\ScheduleGenerateService;
use Database\Seeders\SampleUniversitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A result that can actually be written down.
 *
 * The genetic scheduler starts its "best so far" at minus infinity so that the
 * first individual it scores beats it. On a problem large enough that building
 * the initial population used up the whole time budget, the search loop never
 * completed a generation, nothing ever replaced that sentinel, and it was
 * returned as the reported score. The timetable itself was fine — feasible, all
 * sessions placed — but the job died writing it to the database, because JSON
 * cannot spell infinity, and the coordinator was told generation had failed.
 *
 * So the thing worth holding is not that the search succeeds. It is that
 * whatever comes back is measured, and that a measurement can be stored.
 */
class ScheduleGeneticResultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SampleUniversitySeeder::class);
    }

    private function semesterId(): string
    {
        return (string) Semester::query()->where('is_active', true)->firstOrFail()->id;
    }

    /** Every float anywhere in the structure, with the path that reached it. */
    private function nonFinite(mixed $value, string $path = 'result'): array
    {
        if (is_float($value)) {
            return is_finite($value) ? [] : [$path];
        }
        if (! is_array($value)) {
            return [];
        }

        $found = [];
        foreach ($value as $key => $item) {
            $found = array_merge($found, $this->nonFinite($item, $path.'.'.$key));
        }

        return $found;
    }

    public function test_a_genetic_result_carries_no_number_json_cannot_hold(): void
    {
        // Squeezed hard on purpose: this is the state the bug needed, where the
        // search has no time to improve on its starting population.
        config(['optitime.genetic.max_seconds' => 0.35]);

        $result = (new ScheduleGenerateService)->generate(
            'genetic', $this->semesterId(), null, null, null, null, 11, null, null, null,
        );

        $this->assertSame(
            [],
            $this->nonFinite($result),
            'the result carries infinity or NaN, which cannot be stored',
        );
        $this->assertNotNull(
            json_encode($result),
            'the result cannot be encoded: '.json_last_error_msg(),
        );
    }

    public function test_the_reported_score_describes_the_timetable_returned(): void
    {
        config(['optitime.genetic.max_seconds' => 0.35]);

        $result = (new ScheduleGenerateService)->generate(
            'genetic', $this->semesterId(), null, null, null, null, 11, null, null, null,
        );

        $meta = $result['meta'];
        $this->assertIsFloat($meta['soft_penalty']);
        $this->assertGreaterThanOrEqual(0.0, $meta['soft_penalty']);
        $this->assertTrue(is_finite((float) $meta['fitness']));

        // A search that never ran a generation says so, instead of passing a
        // repaired random individual off as the outcome of a search.
        $this->assertArrayHasKey('ga_unoptimised', $meta);
        if ((int) $meta['generations'] === 0) {
            $this->assertTrue($meta['ga_unoptimised']);
        }
    }

    public function test_the_sentinels_never_leave_the_scheduler(): void
    {
        // Straight at the scheduler, with a budget that guarantees the search
        // loop cannot complete a single generation.
        $service = new ScheduleGenerateService;
        $ref = new \ReflectionClass($service);
        $call = function (string $method, array $args) use ($ref, $service) {
            $m = $ref->getMethod($method);
            $m->setAccessible(true);

            return $m->invokeArgs($service, $args);
        };

        $bundle = $call('resolveSettingsBundle', [null, null]);
        $settings = $bundle['settings'];
        $grid = (new \App\Scheduling\GridBuilder)->build($settings);
        $rooms = $call('resolveRooms', [null, null]);
        $roomById = [];
        foreach ($rooms as $room) {
            $roomById[$room->id] = $room;
        }
        $events = $call('eventsFromDatabase', [$this->semesterId(), null])['events'];
        $ctx = $call('buildSchedulingContext', [$grid, $events, null]);

        $ga = new GeneticScheduler(
            $settings, $events, $grid, $rooms, $roomById, $ctx,
            80, 200, 0.2, 0.8, 0.03, 2, 11,
        );
        $out = $ga->solve();

        $this->assertTrue(is_finite((float) $out['fitness']), 'fitness came back as a sentinel');
        $this->assertTrue(is_finite((float) $out['soft_penalty']), 'soft penalty came back as a sentinel');
        $this->assertCount(count($events), $out['assignments']);
    }

    public function test_a_finished_job_is_not_lost_to_a_number_it_cannot_store(): void
    {
        // Belt and braces: whatever produces a stray infinity, a computed week
        // is not thrown away over it.
        $user = User::query()->where('email', 'coordinator@optitime.local')->firstOrFail();
        $job = ScheduleGenerationJob::query()->create([
            'requested_by_user_id' => $user->id,
            'status' => 'running',
            'algorithm' => 'genetic',
            'semester_id' => $this->semesterId(),
            'request_payload' => [],
            'progress' => 50,
            'queued_at' => now(),
        ]);

        $storable = new \ReflectionMethod(\App\Console\Commands\ProcessScheduleGenerationJobs::class, 'storable');
        $storable->setAccessible(true);

        $payload = $storable->invoke(null, [
            'success' => true,
            'sessions' => [['day' => 'sun', 'start' => '08:00']],
            'meta' => ['fitness' => -INF, 'soft_penalty' => INF, 'nested' => ['bad' => NAN, 'good' => 1.5]],
        ]);

        $job->update(['status' => 'completed', 'result_payload' => $payload]);

        $saved = $job->fresh()->result_payload;
        $this->assertTrue($saved['success']);
        $this->assertCount(1, $saved['sessions']);
        $this->assertNull($saved['meta']['fitness']);
        $this->assertNull($saved['meta']['soft_penalty']);
        $this->assertNull($saved['meta']['nested']['bad']);
        $this->assertSame(1.5, $saved['meta']['nested']['good']);
    }

    public function test_the_whole_institution_still_generates_a_sound_week(): void
    {
        $result = (new ScheduleGenerateService)->generate(
            'genetic', $this->semesterId(), null, null, null, null, 11, null, null, null,
        );

        $this->assertTrue($result['success'], (string) ($result['reason'] ?? ''));
        $this->assertSame(0, (int) $result['meta']['hard_violations']);
        $this->assertNotEmpty($result['sessions']);
        $this->assertSame([], $this->nonFinite($result));
    }
}
