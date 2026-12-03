<?php

namespace Tests;

use App\Models\Cronjob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Support\Facades\DB;

class ApiTest extends TestCase
{
    public function test_pinging_a_jobs_uri_updates_its_last_run_field()
    {
        $user = User::factory()->create();
        $job = $this->createRunningJob($user);

        $this->get('/ping/'.$job->uuid)->assertOk();

        $jobCopy = $user->jobs()->first();
        $this->assertTrue($jobCopy->last_run->gt($job->last_run));
    }

    public function test_pinging_an_awol_jobs_uri_updates_its_status()
    {
        $user = User::factory()->create();
        $job = $this->createAwolJob($user);
        $this->assertTrue($job->isAwol());

        $this->get('/ping/'.$job->uuid)->assertOk();

        $job = $job->fresh();
        $this->assertFalse($job->isAwol());
    }

    public function test_pinging_a_nonexistant_uri_fails()
    {
        $this->get('/ping/hellokitty')->assertStatus(404);
    }
}
