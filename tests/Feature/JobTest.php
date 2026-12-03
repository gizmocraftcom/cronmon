<?php
namespace Tests\Feature;

use App\Models\Cronjob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ported from tests/BrowserKit/UiTest.php. BrowserKit's visit/click/type/press
 * flow is replaced by GETting the form page and then POSTing the same field
 * names the form uses.
 */
class JobTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Form fields as submitted by job/partials/form.blade.php.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function formData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'TESTJOB',
            'period' => 1,
            'period_units' => 'day',
            'cron_schedule' => '',
            'grace' => 30,
            'grace_units' => 'minute',
            'email' => '',
            'fallback_email' => '',
            'team_id' => -1,
            'notes' => '',
            'is_silenced' => 0,
            'is_logging' => 0,
        ], $overrides);
    }

    #[Test]
    public function a_job_submitted_without_a_team_is_personal_and_an_update_without_a_team_keeps_it()
    {
        $user = User::factory()->create();
        $team = \App\Models\Team::factory()->create();
        $team->members()->attach($user->id);

        $data = $this->formData(['name' => 'NO-TEAM-FIELD']);
        unset($data['team_id']);

        $this->actingAs($user)->post(route('job.store'), $data)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));
        $job = Cronjob::where('name', 'NO-TEAM-FIELD')->firstOrFail();
        $this->assertNull($job->team_id);

        $job->update(['team_id' => $team->id]);
        $this->actingAs($user)->post(route('job.update', $job->id), $data)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));
        $this->assertSame($team->id, $job->fresh()?->team_id);
    }

    #[Test]
    public function a_user_can_see_their_jobs()
    {
        $user = User::factory()->create();
        $job1 = $this->createRunningJob($user, ['name' => 'First job']);
        $job2 = $this->createRunningJob($user, ['name' => 'Second job']);

        // The old test visited job.index, which redirects non-admins to the home page.
        $this->actingAs($user)->get(route('job.index'))->assertRedirect('/');
        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Your jobs')
            // @phpstan-ignore method.notFound
            ->assertSeeLivewire('job-tabs')
            ->assertSee($job1->name)
            ->assertSee($job1->getLastRun())
            ->assertSee($job2->name)
            ->assertSee($job2->getLastRun());
    }

    #[Test]
    public function a_user_can_create_a_valid_job()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertDontSee('TESTJOB')
            ->assertSee('Add job')
            ->assertSee(route('job.create'), false);
        $this->actingAs($user)->get(route('job.create'))
            ->assertOk()
            ->assertSee('Add new job')
            ->assertSee('Friendly name')
            ->assertSee('Runs Every')
            ->assertSee('Grace Period')
            ->assertSee('name="fallback_email"', false)
            ->assertSee('Create new job');

        $this->actingAs($user)
            ->post(route('job.store'), $this->formData([
                'name' => 'TESTJOB',
                'period' => 1,
                'period_units' => 'day',
                'grace' => 30,
                'grace_units' => 'minute',
                'fallback_email' => 'fallback@example.com',
            ]))
            ->assertRedirect(route('home'));

        $job = Cronjob::first();
        $this->assertNotNull($job);
        $this->assertEquals('TESTJOB', $job->name);
        $this->assertEquals('fallback@example.com', $job->fallback_email);
        $this->assertEquals($user->id, $job->user_id);
        $this->assertEquals('day', $job->period_units);
        $this->assertEquals('minute', $job->grace_units);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Your jobs')
            ->assertSee('TESTJOB');
    }

    #[Test]
    public function a_user_can_edit_an_existing_job()
    {
        $user = User::factory()->create();
        $job = $this->createRunningJob($user);
        $this->actingAs($user)->get(route('home'))
            ->assertSee($job->name)
            ->assertSee(route('job.show', $job->id), false);
        $this->actingAs($user)->get(route('job.show', $job->id))
            ->assertOk()
            ->assertSee('Edit job')
            ->assertSee(route('job.edit', $job->id), false);
        $this->actingAs($user)->get(route('job.edit', $job->id))
            ->assertOk()
            ->assertSee('Edit job '.$job->name)
            ->assertSee('name="is_silenced"', false)
            ->assertSee('Update');

        $this->actingAs($user)
            ->post(route('job.update', $job->id), $this->formData([
                'name' => 'ALLOFYOURCRONSAREBELONGTOUS',
                'period' => $job->period + 5,
                'period_units' => $job->period_units,
                'grace' => $job->grace,
                'grace_units' => $job->grace_units,
                'is_silenced' => 1,
            ]))
            ->assertRedirect(route('home'));

        $fresh = $job->fresh();
        $this->assertNotNull($fresh);
        $this->assertEquals('ALLOFYOURCRONSAREBELONGTOUS', $fresh->name);
        $this->assertEquals($job->period + 5, $fresh->period);
        $this->assertTrue((bool) $fresh->is_silenced);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Your jobs')
            ->assertDontSee($job->name)
            ->assertSee('ALLOFYOURCRONSAREBELONGTOUS')
            ->assertSee('Every '.($job->period + 5));
    }

    #[Test]
    public function a_user_can_view_a_job()
    {
        $user = User::factory()->create();
        $job = $this->createRunningJob($user);
        $this->actingAs($user)->get(route('home'))
            ->assertSee($job->name)
            ->assertSee(route('job.show', $job->id), false);
        $this->actingAs($user)->get(route('job.show', $job->id))
            ->assertOk()
            ->assertSee($job->name)
            ->assertSee($job->getSchedule());
    }

    #[Test]
    public function a_user_can_delete_a_job()
    {
        $user = User::factory()->create();
        $job = $this->createRunningJob($user);
        $this->actingAs($user)->get(route('home'))->assertSee($job->name);
        $this->actingAs($user)->get(route('job.edit', $job->id))
            ->assertOk()
            ->assertSee('Delete job')
            ->assertSee(route('job.destroy', $job->id), false);

        $this->actingAs($user)
            ->post(route('job.destroy', $job->id))
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('cronjobs', ['id' => $job->id]);
        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Your jobs')
            ->assertDontSee($job->name);
    }

    #[Test]
    public function admin_can_see_all_jobs()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $job = $this->createRunningJob($user);
        $this->actingAs($admin)->get(route('home'))
            ->assertOk()
            ->assertSee(route('job.index'), false);
        $this->actingAs($admin)->get(route('job.index'))
            ->assertOk()
            ->assertSee('All jobs')
            // @phpstan-ignore method.notFound
            ->assertSeeLivewire('job-list')
            ->assertSee($job->name);
    }

    #[Test]
    public function user_cannot_create_two_jobs_with_the_same_name()
    {
        $user = User::factory()->create();
        $job1 = $this->createRunningJob($user, ['name' => 'First job']);
        $job2 = $this->createRunningJob($user, ['name' => 'Second job']);

        $this->actingAs($user)->get(route('job.edit', $job2->id))->assertOk();
        $this->actingAs($user)
            ->from(route('job.edit', $job2->id))
            ->followingRedirects()
            ->post(route('job.update', $job2->id), $this->formData(['name' => $job1->name]))
            ->assertSee('The name has already been taken');
        $this->assertEquals('Second job', $job2->fresh()?->name);

        $this->actingAs($user)->get(route('job.create'))->assertOk();
        $this->actingAs($user)
            ->from(route('job.create'))
            ->followingRedirects()
            ->post(route('job.store'), $this->formData(['name' => $job1->name]))
            ->assertSee('The name has already been taken');
        $this->assertEquals(2, Cronjob::count());
    }

    #[Test]
    public function different_users_can_create_jobs_with_the_same_name_as_another_user()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $job1 = $this->createRunningJob($user1);

        $this->actingAs($user2)->get(route('job.create'))->assertOk();
        $this->actingAs($user2)
            ->from(route('job.create'))
            ->post(route('job.store'), $this->formData(['name' => $job1->name]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertEquals(1, Cronjob::where('user_id', $user2->id)->where('name', $job1->name)->count());
        $this->actingAs($user2)->get(route('home'))
            ->assertDontSee('The name has already been taken')
            ->assertSee($job1->name);
    }

    #[Test]
    public function user_can_regenerate_a_uuid()
    {
        $user = User::factory()->create();
        $job = $this->createRunningJob($user, ['is_silenced' => true]);

        $this->actingAs($user)->get(route('job.edit', $job->id))
            ->assertOk()
            ->assertSee('is_silenced')
            ->assertSee('name="regenerate_uuid"', false);
        $this->actingAs($user)
            ->post(route('job.update', $job->id), $this->formData([
                'name' => $job->name,
                'period' => $job->period,
                'period_units' => $job->period_units,
                'grace' => $job->grace,
                'grace_units' => $job->grace_units,
                'is_silenced' => 1,
                'regenerate_uuid' => 1,
            ]))
            ->assertRedirect(route('home'));

        $this->actingAs($user)->get(route('home'))->assertDontSee($job->uuid);
        $updatedJob = $job->fresh();
        $this->assertNotNull($updatedJob);
        $this->assertNotEquals($job->uuid, $updatedJob->uuid);
    }

    #[Test]
    public function an_admin_can_change_job_owner()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $job = $this->createRunningJob($user1);

        $this->actingAs($admin)->get(route('user.show', $user1->id))
            ->assertOk()
            ->assertSee($job->name);
        $this->actingAs($admin)->get(route('job.edit', $job->id))
            ->assertOk()
            ->assertSee('name="user_id"', false)
            ->assertSee($user2->username);
        $this->actingAs($admin)
            ->post(route('job.update', $job->id), $this->formData([
                'name' => $job->name,
                'user_id' => $user2->id,
                'is_silenced' => 1,
            ]))
            ->assertRedirect(route('home'));

        $this->assertEquals($user2->id, $job->fresh()?->user_id);
        $this->actingAs($admin)->get(route('user.show', $user1->id))
            ->assertOk()
            ->assertDontSee($job->name);
        $this->actingAs($admin)->get(route('user.show', $user2->id))
            ->assertOk()
            ->assertSee($job->name);
    }

    #[Test]
    public function a_job_which_is_set_to_log_runs_shows_its_ping_history()
    {
        $user = User::factory()->create();
        $job = $this->createRunningJob($user);
        $job->is_logging = true;
        $job->save();
        $job->ping('somedatawhatIposted');
        $ping = $job->pings()->first();
        $this->assertNotNull($ping);

        $this->actingAs($user)->get(route('job.show', $job->id))
            ->assertOk()
            ->assertSee('Run history')
            ->assertSee('somedatawhatIposted')
            ->assertSee($ping->created_at->format('d/m/Y H:i'));
    }

    #[Test]
    public function a_regular_user_cannot_view_or_edit_another_users_job()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $job = $this->createRunningJob($user2);

        $this->actingAs($user1)->get(route('job.show', $job->id))->assertForbidden();
        $this->actingAs($user1)->get(route('job.edit', $job->id))->assertForbidden();
        $this->actingAs($user1)->post(route('job.update', $job->id))->assertForbidden();
        $this->actingAs($user1)->post(route('job.destroy', $job->id))->assertForbidden();
        $this->assertDatabaseHas('cronjobs', ['id' => $job->id, 'name' => $job->name]);
    }

    #[Test]
    public function a_regular_user_cannot_access_admin_routes()
    {
        $user = User::factory()->create();
        $this->createRunningJob($user);

        $this->actingAs($user)->get(route('user.show', $user->id))->assertRedirect('/');
        $this->actingAs($user)->get(route('job.index'))->assertRedirect('/');
    }

    #[Test]
    public function a_user_can_add_notes_to_a_cronjob()
    {
        $user = User::factory()->create();
        $job = $this->createRunningJob($user);
        $this->actingAs($user)->get(route('job.show', $job->id))
            ->assertOk()
            ->assertSee('Notes')
            ->assertDontSee('WPWPWPWPWPWP');
        $this->actingAs($user)->get(route('job.edit', $job->id))
            ->assertOk()
            ->assertSee('name="notes"', false);

        $this->actingAs($user)
            ->post(route('job.update', $job->id), $this->formData([
                'name' => $job->name,
                'period' => $job->period,
                'period_units' => $job->period_units,
                'grace' => $job->grace,
                'grace_units' => $job->grace_units,
                'notes' => 'WPWPWPWPWPWP',
            ]))
            ->assertRedirect(route('home'));

        $this->assertEquals('WPWPWPWPWPWP', $job->fresh()?->notes);
        $this->actingAs($user)->get(route('job.show', $job->id))
            ->assertOk()
            ->assertSee('Notes')
            ->assertSee('WPWPWPWPWPWP');
    }
}
