<?php
namespace Tests\Feature;

use App\Http\Livewire\JobTabs;
use App\Models\Cronjob;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class JobTabsTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): User
    {
        $user = User::factory()->create();
        $mate = User::factory()->create();
        $team = Team::factory()->create();
        $team->addMember($user->id);
        $team->addMember($mate->id);
        Cronjob::factory()->create(['user_id' => $user->id, 'name' => 'Own job']);
        Cronjob::factory()->create(['user_id' => $mate->id, 'team_id' => $team->id, 'name' => 'Shared job']);

        return $user;
    }

    #[Test]
    public function the_initial_tab_shows_only_the_users_own_jobs()
    {
        Livewire::actingAs($this->fixture())->test(JobTabs::class)
            ->assertSet('activeTab', 'mine')
            ->assertSee('Own job')
            ->assertDontSee('Shared job');
    }

    #[Test]
    public function selecting_team_jobs_shows_only_the_team_jobs()
    {
        Livewire::actingAs($this->fixture())->test(JobTabs::class)
            ->call('selectTab', 'team-jobs')
            ->assertSet('activeTab', 'team-jobs')
            ->assertSee('Shared job')
            ->assertDontSee('Own job');
    }

    #[Test]
    public function an_unknown_tab_falls_back_to_your_jobs()
    {
        Livewire::actingAs($this->fixture())->test(JobTabs::class)
            ->call('selectTab', 'team-jobs')
            ->call('selectTab', 'nonsense')
            ->assertSet('activeTab', 'mine')
            ->assertSee('Own job')
            ->assertDontSee('Shared job');
    }
}
