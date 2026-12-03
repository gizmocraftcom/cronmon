<?php
namespace Tests\Feature;

use App\Http\Livewire\JobList;
use App\Models\Cronjob;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class JobListTest extends TestCase
{
    use RefreshDatabase;

    private function job(User $user, string $name, array $attrs = []): Cronjob
    {
        return Cronjob::factory()->create(array_merge(['user_id' => $user->id, 'name' => $name], $attrs));
    }

    #[Test]
    public function an_admin_sees_every_job_with_source_all()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create();
        $this->job($admin, 'Admin job');
        $this->job($other, 'Other job');

        Livewire::actingAs($admin)->test(JobList::class, ['source' => 'all'])
            ->assertSee('Admin job')
            ->assertSee('Other job');
    }

    #[Test]
    public function a_non_admin_cannot_mount_source_all()
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(JobList::class, ['source' => 'all'])->assertForbidden();
    }

    #[Test]
    public function an_unknown_source_is_rejected()
    {
        try {
            Livewire::actingAs(User::factory()->create())->test(JobList::class, ['source' => 'bogus']);
            $this->fail('Expected an exception for an unknown source.');
        } catch (\Throwable $e) {
            // Livewire may wrap the exception in a ViewException, so check the message.
            $this->assertStringContainsString('Unknown job list source [bogus]', $e->getMessage());
        }
    }

    #[Test]
    public function a_substring_filter_leaves_only_matching_jobs_and_an_empty_filter_lists_all()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->job($admin, 'Nightly backup');
        $this->job($admin, 'Weekly report');

        Livewire::actingAs($admin)->test(JobList::class, ['source' => 'all'])
            ->set('filter', 'backup')
            ->assertSee('Nightly backup')
            ->assertDontSee('Weekly report')
            ->set('filter', '')
            ->assertSee('Nightly backup')
            ->assertSee('Weekly report');
    }

    #[Test]
    public function the_filter_ignores_case_and_matches_the_name_only()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create(['username' => 'zebraowner']);
        $this->job($owner, 'Nightly backup', ['cron_schedule' => '5 4 * * *']);

        Livewire::actingAs($admin)->test(JobList::class, ['source' => 'all'])
            ->set('filter', 'nightly')
            ->assertSee('Nightly backup')
            ->set('filter', '  BACKUP ')
            ->assertSee('Nightly backup')
            ->set('filter', 'zebraowner')
            ->assertDontSee('Nightly backup')
            ->set('filter', '5 4 * * *')
            ->assertDontSee('Nightly backup')
            ->set('filter', 'Nightly')
            ->assertSee('Nightly backup');
    }

    #[Test]
    public function an_empty_result_shows_a_message_instead_of_an_empty_table()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->job($admin, 'Nightly backup');

        Livewire::actingAs($admin)->test(JobList::class, ['source' => 'all'])
            ->assertDontSee('No jobs match')
            ->set('filter', '<b>nothing</b>')
            ->assertSee('No jobs match "<b>nothing</b>".')
            ->assertDontSeeHtml('<b>nothing</b>')
            ->assertDontSee('Nightly backup');
    }

    #[Test]
    public function a_user_without_jobs_sees_that_there_are_none()
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(JobList::class, ['source' => 'mine'])
            ->assertSee('No jobs yet.');
    }

    #[Test]
    public function mine_shows_only_the_users_own_jobs()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->job($user, 'My job');
        $this->job($other, 'Their job');

        Livewire::actingAs($user)->test(JobList::class, ['source' => 'mine'])
            ->assertSee('My job')
            ->assertDontSee('Their job');
    }

    #[Test]
    public function team_jobs_shows_only_other_members_jobs_on_the_users_teams()
    {
        $user = User::factory()->create();
        $mate = User::factory()->create();
        $stranger = User::factory()->create();
        $team = Team::factory()->create();
        $team->addMember($user->id);
        $team->addMember($mate->id);
        $this->job($user, 'My job', ['team_id' => $team->id]);
        $this->job($mate, 'Team job', ['team_id' => $team->id]);
        $this->job($stranger, 'Stranger job');

        Livewire::actingAs($user)->test(JobList::class, ['source' => 'team-jobs'])
            ->assertSee('Team job')
            ->assertDontSee('My job')
            ->assertDontSee('Stranger job');
    }

    #[Test]
    public function the_user_source_is_allowed_for_admins_and_the_user_themselves_but_not_others()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->job($user, 'User job');

        Livewire::actingAs($admin)->test(JobList::class, ['source' => 'user', 'subjectId' => $user->id])
            ->assertOk()->assertSee('User job');
        Livewire::actingAs($user)->test(JobList::class, ['source' => 'user', 'subjectId' => $user->id])
            ->assertOk()->assertSee('User job');
        Livewire::actingAs($other)->test(JobList::class, ['source' => 'user', 'subjectId' => $user->id])
            ->assertForbidden();
    }

    #[Test]
    public function the_team_source_is_allowed_for_members_but_not_non_members()
    {
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $team = Team::factory()->create();
        $team->addMember($member->id);
        $this->job($member, 'Team member job', ['team_id' => $team->id]);

        Livewire::actingAs($member)->test(JobList::class, ['source' => 'team', 'subjectId' => $team->id])
            ->assertOk()->assertSee('Team member job');
        Livewire::actingAs($outsider)->test(JobList::class, ['source' => 'team', 'subjectId' => $team->id])
            ->assertForbidden();
    }

    #[Test]
    public function the_locked_source_cannot_be_changed_from_the_client()
    {
        $user = User::factory()->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($user)->test(JobList::class, ['source' => 'mine'])->set('source', 'all');
    }

    #[Test]
    public function the_admin_job_page_renders_the_filter_and_the_component()
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('job.index'))
            ->assertOk()
            ->assertSee('wire:model.live.debounce', false)
            // @phpstan-ignore method.notFound
            ->assertSeeLivewire('job-list');
    }
}
