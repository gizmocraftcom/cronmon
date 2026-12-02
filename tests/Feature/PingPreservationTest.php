<?php

namespace Tests\Feature;

use App\Models\Cronjob;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Preservation: behavior for non-array `data` must be identical before and
 * after the fix. Property-style tests use a seeded generator (no PBT library
 * is installed), so failures are reproducible.
 *
 * **Validates: Requirements 3.1, 3.2, 3.3, 3.4**
 */
class PingPreservationTest extends TestCase
{
    private const SEED = 20240607;
    private const ITERATIONS = 25;

    private function job(bool $logging): Cronjob
    {
        $user = User::firstOrCreate(['username' => 'pinger'], [
            'email' => 'pinger@example.com',
            'password' => bcrypt('secret'),
        ]);

        $job = $user->addNewJob(array_merge($this->jobData, ['is_logging' => $logging]));
        $job->last_run = Carbon::now()->subHours(3);
        $job->save();

        return $job->fresh();
    }

    /** Random non-empty string without leading/trailing whitespace (safe for HTTP middleware). */
    private function randomString(): string
    {
        $pool = ['a', 'b', 'Z', '0', '7', ' ', '-', '_', '.', '/', '{', '}', '[', ']', '"', ':', ',', 'é', 'ü', '日'];
        $len = mt_rand(1, 24);
        $s = '';
        for ($i = 0; $i < $len; $i++) {
            $s .= $pool[mt_rand(0, count($pool) - 1)];
        }
        $s = trim($s);

        return $s === '' ? 'x' : $s;
    }

    private function jsonLookingStrings(): array
    {
        return ['["x"]', '{"a":"x"}', '[]', '{}', 'null', '123', 'true'];
    }

    /** @test */
    public function ping_without_data_updates_last_run_and_stores_null()
    {
        $job = $this->job(true);
        $before = $job->last_run;

        $this->get('/ping/'.$job->uuid)->assertOk();

        $job->refresh();
        $this->assertTrue($job->last_run->gt($before));
        $this->assertSame(1, $job->pings()->count());
        $this->assertNull($job->pings()->first()->data);
    }

    /** @test */
    public function random_string_data_is_stored_unchanged_via_get_and_post()
    {
        mt_srand(self::SEED);

        for ($i = 0; $i < self::ITERATIONS; $i++) {
            $input = $this->randomString();
            $job = $this->job(true);

            if ($i % 2 === 0) {
                $this->get('/ping/'.$job->uuid.'?'.http_build_query(['data' => $input]))->assertOk();
            } else {
                $this->postJson('/ping/'.$job->uuid, ['data' => $input])->assertOk();
            }

            $this->assertSame(1, $job->pings()->count(), "iteration $i");
            $this->assertSame($input, $job->pings()->first()->data, "iteration $i");
        }
    }

    /** @test */
    public function json_looking_strings_are_not_reencoded()
    {
        foreach ($this->jsonLookingStrings() as $input) {
            $job = $this->job(true);

            $this->get('/ping/'.$job->uuid.'?'.http_build_query(['data' => $input]))->assertOk();

            $this->assertSame($input, $job->pings()->first()->data, $input);
        }
    }

    /** @test */
    public function logging_and_data_type_combinations_log_only_when_logging_enabled()
    {
        mt_srand(self::SEED);

        for ($i = 0; $i < self::ITERATIONS; $i++) {
            $logging = (bool) mt_rand(0, 1);
            $type = ['none', 'string', 'array'][mt_rand(0, 2)];
            $job = $this->job($logging);
            $before = $job->last_run;

            // Array data is only requested for non-logging jobs (the bug condition is excluded).
            if ($type === 'array' && $logging) {
                $type = 'string';
            }

            $query = '';
            if ($type === 'string') {
                $query = '?'.http_build_query(['data' => $this->randomString()]);
            } elseif ($type === 'array') {
                $query = '?'.http_build_query(['data' => [$this->randomString(), 'k' => $this->randomString()]]);
            }

            $this->get('/ping/'.$job->uuid.$query)->assertOk();

            $job->refresh();
            $this->assertTrue($job->last_run->gt($before), "last_run, iteration $i");
            $this->assertSame($logging ? 1 : 0, $job->pings()->count(), "iteration $i ($type, logging=".(int) $logging.')');
        }
    }

    /** @test */
    public function logging_disabled_creates_no_ping_for_array_and_string_data()
    {
        $job = $this->job(false);
        $before = $job->last_run;

        $this->get('/ping/'.$job->uuid.'?data[]=x')->assertOk();
        $this->get('/ping/'.$job->uuid.'?data[a]=x')->assertOk();
        $this->get('/ping/'.$job->uuid.'?data=hello')->assertOk();
        $this->postJson('/ping/'.$job->uuid, ['data' => ['k' => 'v']])->assertOk();

        $job->refresh();
        $this->assertTrue($job->last_run->gt($before));
        $this->assertSame(0, $job->pings()->count());
    }

    /** @test */
    public function unknown_uuids_return_404_json()
    {
        mt_srand(self::SEED);

        for ($i = 0; $i < 10; $i++) {
            $uuid = bin2hex(random_bytes(8)).'-'.mt_rand();
            $query = $i % 2 ? '?data[]=x' : '?data=hello';

            $this->get('/ping/'.$uuid.$query)
                ->assertStatus(404)
                ->assertExactJson(['errors' => 'Job not found', 'status' => 404]);
        }

        $this->postJson('/ping/does-not-exist', ['data' => 'x'])
            ->assertStatus(404)
            ->assertExactJson(['errors' => 'Job not found', 'status' => 404]);
    }

    /** @test */
    public function direct_ping_calls_with_no_argument_null_or_string()
    {
        $job = $this->job(true);
        $before = $job->last_run;

        $job->ping();
        $job->ping(null);
        $job->ping('text');
        mt_srand(self::SEED);
        $strings = [];
        for ($i = 0; $i < self::ITERATIONS; $i++) {
            $strings[] = $s = $this->randomString();
            $job->ping($s);
        }

        $this->assertTrue($job->fresh()->last_run->gt($before));

        $stored = $job->pings()->orderBy('id')->pluck('data')->all();
        $this->assertCount(3 + self::ITERATIONS, $stored);
        $this->assertSame('', $stored[0]);
        $this->assertNull($stored[1]);
        $this->assertSame('text', $stored[2]);
        $this->assertSame($strings, array_slice($stored, 3));
    }

    /** @test */
    public function direct_ping_with_logging_disabled_creates_no_ping()
    {
        $job = $this->job(false);

        $job->ping();
        $job->ping('text');
        $job->ping(['x']);

        $this->assertSame(0, $job->pings()->count());
    }
}
