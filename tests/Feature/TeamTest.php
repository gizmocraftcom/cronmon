<?php

namespace Tests\Feature;

use App\Http\Livewire\JobList;
use App\Http\Livewire\JobTabs;
use App\Models\Cronjob;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * HTTP flows for teams. Model-level behaviour (membership, deletion) lives in
 * Tests\TeamTest. Ported from tests/BrowserKit/BrowserKitTeamTest.php.
 */
class TeamTest extends TestCase
{
    use RefreshDatabase;

    private function runningJob(User $user, array $attrs = []): Cronjob
    {
        return Cronjob::factory()->create(array_merge([
            'user_id' => $user->id,
            'name' => 'hellothere',
            'last_run' => now()->subMinutes(2),
        ], $attrs));
    }

    /** Form payload for job.update, using the Blade field names. */
    private function jobForm(Cronjob $job, array $overrides = []): array
    {
        return array_merge([
            'name' => $job->name,
            'period' => $job->period,
            'period_units' => $job->period_units,
            'grace' => $job->grace,
            'grace_units' => $job->grace_units,
            'email' => '',
            'team_id' => -1,
        ], $overrides);
    }

    // Old: test_a_user_can_associate_a_job_with_a_team
    #[Test]
    public function a_user_can_associate_a_job_with_a_team()
    {
        $user = User::factory()->create();
        $team = Team::factory()->make();
        $job = $this->runningJob($user);
        $user->teams()->save($team);

        $this->actingAs($user)->get(route('job.show', $job->id))
            ->assertOk()
            ->assertDontSee($team->name);

        // The old test selected the team in the edit form; check the option is offered.
        $this->actingAs($user)->get(route('job.edit', $job->id))
            ->assertOk()
            ->assertSee('name="team_id"', false)
            ->assertSee('value="'.$team->id.'"', false)
            ->assertSee($team->name);

        $this->actingAs($user)
            ->post(route('job.update', $job->id), $this->jobForm($job, ['team_id' => $team->id]))
            ->assertRedirect(route('home'));

        $this->actingAs($user)->get(route('job.show', $job->id))
            ->assertOk()
            ->assertSee($team->name);
        $this->assertSame($team->id, $job->fresh()->team_id);
    }

    // Old: test_a_user_can_edit_a_job_which_is_allocated_to_one_of_their_teams
    #[Test]
    public function a_user_can_edit_a_job_allocated_to_one_of_their_teams()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach([$user1->id, $user2->id]);
        $job = $this->runningJob($user1, ['team_id' => $team->id]);

        // Text changed: "Edit job <name>" is unchanged.
        $this->actingAs($user2)->get(route('job.edit', $job->id))
            ->assertOk()
            ->assertSee('Edit job '.$job->name);

        $this->actingAs($user2)
            ->post(route('job.update', $job->id), $this->jobForm($job, ['name' => 'QPQPQPQP', 'team_id' => $team->id]))
            ->assertRedirect(route('home'));

        // Changed: the job lists are Livewire components in tabs, and a team job
        // owned by someone else is on the "Team jobs" tab, not "Your jobs".
        $this->actingAs($user2)->get(route('home'))
            ->assertOk()
            ->assertSee('Your jobs')
            ->assertSee('Team jobs');
        Livewire::actingAs($user2)->test(JobTabs::class)
            ->call('selectTab', 'team-jobs')
            ->assertSet('activeTab', 'team-jobs');
        Livewire::actingAs($user2)->test(JobList::class, ['source' => 'team-jobs'])
            ->assertSee('QPQPQPQP');
        $this->assertSame('QPQPQPQP', $job->fresh()->name);
        $this->assertSame($user1->id, $job->fresh()->user_id);
    }

    // Old: test_a_user_can_add_and_remove_members_to_a_team
    #[Test]
    public function a_user_can_add_and_remove_members_to_a_team()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $user3 = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach([$user1->id, $user2->id]);

        $this->actingAs($user1)->get(route('team.show', $team->id))
            ->assertOk()
            ->assertSee($user1->username)
            ->assertSee($user2->username)
            ->assertDontSee($user3->username);

        // Text changed: the member form now has "Update members" instead of "Update".
        $this->actingAs($user1)->get(route('teammember.edit', $team->id))
            ->assertOk()
            ->assertSee('Update members')
            ->assertSee('name="remove['.$user2->id.']"', false)
            ->assertSee('name="add"', false);

        $this->actingAs($user1)
            ->post(route('teammember.update', $team->id), [
                'remove' => [$user2->id => $user2->id],
                'add' => $user3->id,
            ])
            ->assertRedirect(route('team.show', $team->id));

        $this->actingAs($user1)->get(route('team.show', $team->id))
            ->assertOk()
            ->assertSee($user3->username)
            ->assertDontSee($user2->username);
        $this->assertTrue($user3->onTeam($team));
        $this->assertFalse($user2->fresh()->onTeam($team));
    }

    // Old: test_a_user_cant_alter_a_team_they_are_not_on
    #[Test]
    public function a_user_cant_alter_a_team_they_are_not_on()
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $user3 = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach([$user1->id, $user2->id]);

        $this->actingAs($user3)->get(route('team.show', $team->id))->assertForbidden();
        $this->actingAs($user3)->get(route('team.edit', $team->id))->assertForbidden();
        $this->actingAs($user3)->get(route('teammember.edit', $team->id))->assertForbidden();

        // Write routes are covered too, which the old test did not do.
        $name = $team->name;
        $this->actingAs($user3)->post(route('team.update', $team->id), ['name' => 'Hijacked'])->assertForbidden();
        $this->actingAs($user3)
            ->post(route('teammember.update', $team->id), ['add' => $user3->id])
            ->assertForbidden();
        $this->actingAs($user3)->delete(route('team.delete', $team->id))->assertForbidden();

        $this->assertSame($name, $team->fresh()->name);
        $this->assertFalse($user3->onTeam($team));
    }

    // Old: test_an_admin_can_view_all_teams
    #[Test]
    public function an_admin_can_view_all_teams()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $team1 = Team::factory()->create();
        $team2 = Team::factory()->create();

        // The old test clicked the "Teams" navbar link; check the link exists, then follow it.
        $this->actingAs($admin)->get(route('job.index'))
            ->assertOk()
            ->assertSee('Teams')
            ->assertSee(route('team.index'), false);

        $this->actingAs($admin)->get(route('team.index'))
            ->assertOk()
            ->assertSee('All teams')
            ->assertSee($team1->name)
            ->assertSee($team2->name);
    }

    // New: team/show lists the team's jobs through the Livewire job-list (source=team).
    #[Test]
    public function team_show_lists_the_team_jobs_for_members_only()
    {
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($member->id);
        $this->runningJob($member, ['name' => 'teamjobxyz', 'team_id' => $team->id]);
        $this->runningJob($member, ['name' => 'privatejobxyz']);

        $this->actingAs($member)->get(route('team.show', $team->id))
            ->assertOk()
            ->assertSee('Team Jobs')
            ->assertSee('teamjobxyz')
            ->assertDontSee('privatejobxyz');
        $this->actingAs($outsider)->get(route('team.show', $team->id))->assertForbidden();
    }

    // New: team create, rename and delete flows (no BrowserKit equivalent).
    #[Test]
    public function a_user_can_create_rename_and_delete_a_team()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('team.create'))
            ->assertOk()
            ->assertSee('Add new team')
            ->assertSee('name="name"', false)
            ->assertSee('Create new team');

        $response = $this->actingAs($user)->post(route('team.store'), ['name' => 'Ops crew']);
        $team = Team::where('name', 'Ops crew')->firstOrFail();
        $response->assertRedirect(route('team.show', $team->id));
        $this->assertTrue($user->onTeam($team));

        $this->actingAs($user)->get(route('team.edit', $team->id))
            ->assertOk()
            ->assertSee('Edit team')
            ->assertSee('Delete team');
        $this->actingAs($user)->post(route('team.update', $team->id), ['name' => 'Ops crew 2'])
            ->assertRedirect(route('team.show', $team->id));
        $this->assertSame('Ops crew 2', $team->fresh()->name);

        $this->actingAs($user)->delete(route('team.delete', $team->id))->assertRedirect(route('home'));
        $this->assertNull(Team::find($team->id));
    }
}
