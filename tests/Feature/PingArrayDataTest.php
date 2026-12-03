<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use App\Models\Cronjob;
use App\Models\User;
use Tests\TestCase;

/**
 * Bug condition exploration: array `data` on a logging job.
 *
 * Property 1: for a job with is_logging = true and array `data`, the ping
 * endpoint returns 200 and stores a ping whose data is json_encode(input).
 *
 * **Validates: Requirements 1.1, 1.2, 2.1, 2.2**
 */
class PingArrayDataTest extends TestCase
{
    private function loggingJob(): Cronjob
    {
        $user = User::create([
            'username' => 'pinger',
            'email' => 'pinger@example.com',
            'password' => bcrypt('secret'),
        ]);

        return $user->addNewJob(array_merge($this->jobData, ['is_logging' => true]));
    }

    private function assertLoggedAs(Cronjob $job, $response, $input): void
    {
        $response->assertOk();
        $this->assertSame(1, $job->pings()->count(), 'expected one stored ping');
        $this->assertSame(json_encode($input), $job->pings()->first()->data);
    }

    #[Test]
    public function list_array_in_query_string_is_logged_as_json()
    {
        $job = $this->loggingJob();

        $response = $this->get('/ping/'.$job->uuid.'?data[]=x');

        $this->assertLoggedAs($job, $response, ['x']);
    }

    #[Test]
    public function associative_array_in_query_string_is_logged_as_json()
    {
        $job = $this->loggingJob();

        $response = $this->get('/ping/'.$job->uuid.'?data[a]=x');

        $this->assertLoggedAs($job, $response, ['a' => 'x']);
    }

    #[Test]
    public function json_body_object_is_logged_as_json()
    {
        $job = $this->loggingJob();

        $response = $this->postJson('/ping/'.$job->uuid, ['data' => ['k' => 'v']]);

        $this->assertLoggedAs($job, $response, ['k' => 'v']);
    }

    #[Test]
    public function json_body_empty_array_is_logged_as_json()
    {
        $job = $this->loggingJob();

        $response = $this->postJson('/ping/'.$job->uuid, ['data' => []]);

        $this->assertLoggedAs($job, $response, []);
    }
}
