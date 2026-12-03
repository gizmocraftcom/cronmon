<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use App\Models\Cronjob;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CronjobApiCrudTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function we_can_create_a_new_cronjob_entry_via_an_api_call()
    {
        $this->withoutExceptionHandling();
        $user = User::factory()->create(['api_key' => 'hello']);

        $response = $this->postJson(route('api.cronjob.update'), [
            'api_key' => 'hello',
            'schedule' => '* * * * *',
            'name' => 'my amazing task',
        ]);

        $response->assertOk();
        $job = Cronjob::first();
        $this->assertTrue($job->user->is($user));
        $this->assertEquals('my amazing task', $job->name);
        $this->assertEquals('* * * * *', $job->cron_schedule);
    }

    #[Test]
    public function we_can_update_an_existing_cronjob_entry_via_an_api_call()
    {
        $this->withoutExceptionHandling();
        $user = User::factory()->create(['api_key' => 'hello']);
        $job = Cronjob::factory()->create(['name' => 'fred', 'cron_schedule' => '*/15 * * * *', 'user_id' => $user->id]);

        $response = $this->postJson(route('api.cronjob.update'), [
            'api_key' => 'hello',
            'schedule' => '* * * * *',
            'name' => 'fred',
        ]);

        $response->assertOk();
        $job = Cronjob::first();
        $this->assertTrue($job->user->is($user));
        $this->assertEquals('fred', $job->name);
        $this->assertEquals('* * * * *', $job->cron_schedule);
    }

    #[Test]
    public function the_api_call_can_optionally_include_the_grace_team_and_period()
    {
        // $this->withoutExceptionHandling();
        $user = User::factory()->create(['api_key' => 'hello']);
        $team = Team::factory()->create(['name' => 'my team']);
        $team->addMember($user->id);

        $response = $this->postJson(route('api.cronjob.update'), [
            'api_key' => 'hello',
            'schedule' => '* * * * *',
            'name' => 'my amazing task',
            'team' => 'my team',
            'grace' => 5,
            'grace_units' => 'minute',
            'period' => 3,
            'period_units' => 'hour',
        ]);

        $response->assertJsonMissingValidationErrors();
        $response->assertOk();
        $job = Cronjob::first();
        $this->assertTrue($job->user->is($user));
        $this->assertEquals('my amazing task', $job->name);
        $this->assertEquals('* * * * *', $job->cron_schedule);
        $this->assertTrue($job->team->is($team));
        $this->assertEquals(5, $job->grace);
        $this->assertEquals('minute', $job->grace_units);
        $this->assertEquals(3, $job->period);
        $this->assertEquals('hour', $job->period_units);
    }

    #[Test]
    public function we_must_pass_either_a_schedule_or_period()
    {
        // $this->withoutExceptionHandling();
        $user = User::factory()->create(['api_key' => 'hello']);

        $response = $this->postJson(route('api.cronjob.update'), [
                'api_key' => 'hello',
                'schedule' => '',
                'name' => 'my amazing task',
                'period' => '',
                'period_units' => '',
            ]);

        $response->assertJsonValidationErrors(['schedule', 'period', 'period_units']);

        $response = $this->postJson(route('api.cronjob.update'), [
                'api_key' => 'hello',
                'schedule' => '',
                'name' => 'my amazing task',
                'period' => '1',
                'period_units' => 'hour',
            ]);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('cronjobs', [
            'user_id' => $user->id,
            'name' => 'my amazing task',
            'cron_schedule' => null,
            'period' => 1,
            'period_units' => 'hour',
        ]);

        $response = $this->postJson(route('api.cronjob.update'), [
                'api_key' => 'hello',
                'schedule' => '1 * * * *',
                'name' => 'my amazing task',
                'period' => '',
                'period_units' => '',
            ]);

        $response->assertOk();
        $response->assertJsonMissingValidationErrors();
        $this->assertDatabaseHas('cronjobs', ['name' => 'my amazing task', 'cron_schedule' => '1 * * * *']);
    }

    #[Test]
    public function a_non_string_schedule_is_a_validation_error_not_a_server_error()
    {
        User::factory()->create(['api_key' => 'hello']);

        $this->postJson(route('api.cronjob.update'), [
            'api_key' => 'hello',
            'schedule' => ['1 * * * *'],
            'name' => 'my amazing task',
        ])->assertUnprocessable()->assertJsonValidationErrors(['schedule']);

        $this->assertDatabaseMissing('cronjobs', ['name' => 'my amazing task']);
    }

    #[Test]
    public function data_passed_in_the_request_must_be_valid()
    {
        // $this->withoutExceptionHandling();
        $user = User::factory()->create(['api_key' => 'hello']);
        $team = Team::factory()->create(['name' => 'my team']);
        $job = Cronjob::factory()->create(['user_id' => $user->id]);

        $response = $this->postJson(route('api.cronjob.update'), [
            'api_key' => 'hello',
            'schedule' => 'whatever',
            'name' => 'my amazing task',
            'team' => 'other team',
            'grace' => 'hi',
            'grace_units' => 'some time',
            'period' => 'victorian',
            'period_units' => 'millimeters',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['schedule', 'team', 'grace', 'grace_units', 'period', 'period_units']);
    }

    #[Test]
    public function we_cannot_add_a_job_to_a_team_we_are_not_part_of()
    {
        // $this->withoutExceptionHandling();
        $user = User::factory()->create(['api_key' => 'hello']);
        $job = Cronjob::factory()->create(['user_id' => $user->id]);
        $team = Team::factory()->create(['name' => 'the A team']);

        $response = $this->postJson(route('api.cronjob.update'), [
            'api_key' => 'hello',
            'schedule' => '* * * * *',
            'name' => 'my amazing task',
            'team' => 'the A team',
        ]);

        $response->assertStatus(404);
        $job = Cronjob::first();
        $this->assertNull($job->team_id);
    }

    #[Test]
    public function there_is_an_artisan_command_to_populate_the_cronjob_entries()
    {
        Http::fake([
            'example.com/*' => Http::response(['job' => []]),
        ]);

        $this->artisan('cronmon:discover http://example.com/ hello')
            ->expectsOutput('"Cronmon cronmon:checkjobs" Success')
            ->expectsOutput('"Cronmon cronmon:truncatepings" Success')
            ->assertExitCode(0);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'http://example.com/'
            && $request->isJson()
            && $request['name'] === 'Cronmon cronmon:checkjobs'
            && is_string($request['schedule'])
            && $request['api_key'] === 'hello');
        Http::assertSent(fn (Request $request) => $request['name'] === 'Cronmon cronmon:truncatepings');
    }

    #[Test]
    public function the_artisan_command_reports_failed_api_calls()
    {
        Http::fake([
            'example.com/*' => Http::response([], 422),
        ]);

        $this->artisan('cronmon:discover http://example.com/ hello')
            ->expectsOutput('"Cronmon cronmon:checkjobs" Failed : Unprocessable Entity')
            ->expectsOutput('"Cronmon cronmon:truncatepings" Failed : Unprocessable Entity')
            ->assertExitCode(0);
    }

    #[Test]
    public function we_can_get_the_details_of_a_job_via_http()
    {
        $user = User::factory()->create();
        $job = Cronjob::factory()->create();

        $response = $this->getJson(route('api.cronjob.show', $job->uuid));

        $response->assertOk();
        $response->assertJson([
            'data' => $job->toArray(),
        ]);
    }

    #[Test]
    public function the_api_cannot_change_another_users_job_and_creates_the_callers_own_instead(): void
    {
        $owner = User::factory()->create();
        $caller = User::factory()->create(['api_key' => 'caller-key']);
        $theirs = Cronjob::factory()->create(['name' => 'backup', 'cron_schedule' => '0 1 * * *', 'user_id' => $owner->id, 'team_id' => null]);

        $this->postJson(route('api.cronjob.update'), [
            'api_key' => 'caller-key',
            'name' => 'backup',
            'schedule' => '*/5 * * * *',
        ])->assertOk();

        $this->assertSame('0 1 * * *', $theirs->fresh()?->cron_schedule);
        $this->assertDatabaseHas('cronjobs', ['name' => 'backup', 'user_id' => $caller->id, 'cron_schedule' => '*/5 * * * *']);
        $this->assertSame(2, Cronjob::where('name', 'backup')->count());
    }

    #[Test]
    public function a_team_member_can_update_a_team_job_via_the_api(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create(['api_key' => 'member-key']);
        $team = Team::factory()->create();
        $team->members()->attach([$owner->id, $member->id]);
        $job = Cronjob::factory()->create(['name' => 'team-backup', 'cron_schedule' => '0 1 * * *', 'user_id' => $owner->id, 'team_id' => $team->id]);

        $this->postJson(route('api.cronjob.update'), [
            'api_key' => 'member-key',
            'name' => 'team-backup',
            'schedule' => '0 2 * * *',
        ])->assertOk();

        $job->refresh();
        $this->assertSame('0 2 * * *', $job->cron_schedule);
        $this->assertSame($owner->id, $job->user_id);
        $this->assertSame($team->id, $job->team_id);
        $this->assertSame(1, Cronjob::where('name', 'team-backup')->count());
    }

    #[Test]
    public function the_api_prefers_the_callers_own_job_over_a_team_or_other_job_with_the_same_name(): void
    {
        $caller = User::factory()->create(['api_key' => 'caller-key', 'is_admin' => true]);
        $teammate = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach([$caller->id, $teammate->id]);
        $other = Cronjob::factory()->create(['name' => 'dup', 'cron_schedule' => '0 1 * * *', 'user_id' => User::factory()->create()->id, 'team_id' => null]);
        $teamJob = Cronjob::factory()->create(['name' => 'dup', 'cron_schedule' => '0 1 * * *', 'user_id' => $teammate->id, 'team_id' => $team->id]);
        $own = Cronjob::factory()->create(['name' => 'dup', 'cron_schedule' => '0 1 * * *', 'user_id' => $caller->id, 'team_id' => null]);

        $this->postJson(route('api.cronjob.update'), ['api_key' => 'caller-key', 'name' => 'dup', 'schedule' => '0 3 * * *'])->assertOk();
        $this->assertSame('0 3 * * *', $own->fresh()?->cron_schedule);
        $this->assertSame('0 1 * * *', $teamJob->fresh()?->cron_schedule);
        $this->assertSame('0 1 * * *', $other->fresh()?->cron_schedule);

        $own->delete();
        $this->postJson(route('api.cronjob.update'), ['api_key' => 'caller-key', 'name' => 'dup', 'schedule' => '0 4 * * *'])->assertOk();
        $this->assertSame('0 4 * * *', $teamJob->fresh()?->cron_schedule);
        $this->assertSame('0 1 * * *', $other->fresh()?->cron_schedule);
    }

    #[Test]
    public function an_admin_can_update_any_job_via_the_api_like_in_the_web_app(): void
    {
        $owner = User::factory()->create();
        User::factory()->create(['api_key' => 'admin-key', 'is_admin' => true]);
        $job = Cronjob::factory()->create(['name' => 'someones-job', 'cron_schedule' => '0 1 * * *', 'user_id' => $owner->id, 'team_id' => null]);

        $this->postJson(route('api.cronjob.update'), ['api_key' => 'admin-key', 'name' => 'someones-job', 'schedule' => '0 5 * * *'])->assertOk();

        $this->assertSame('0 5 * * *', $job->fresh()?->cron_schedule);
        $this->assertSame($owner->id, $job->fresh()?->user_id);
        $this->assertSame(1, Cronjob::where('name', 'someones-job')->count());
    }
}
