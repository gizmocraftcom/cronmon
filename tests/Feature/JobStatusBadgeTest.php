<?php

namespace Tests\Feature;

use App\Http\Livewire\JobList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class JobStatusBadgeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_job_list_shows_a_labelled_status_for_each_job(): void
    {
        $user = User::factory()->create();
        $this->createRunningJob($user, ['name' => 'healthy-job']);
        $this->createAwolJob($user, ['name' => 'missing-job']);
        $this->createAwolJob($user, ['name' => 'quiet-job', 'is_silenced' => true]);

        $component = Livewire::actingAs($user)->test(JobList::class, ['source' => 'mine']);
        $component
            ->assertSeeInOrder(['Status', 'Name'])
            ->assertSeeHtml('fa-circle-check')
            ->assertSeeHtml('fa-triangle-exclamation')
            ->assertSeeHtml('fa-bell-slash')
            ->assertSee('Missed its check-in, alerts are being sent')
            ->assertSee('Missed its check-in, but alerts are silenced for this job')
            ->assertDontSeeHtml('animated');
        $component->set('filter', 'missing')
            ->assertSee('Missing')
            ->assertDontSee('Silenced');
    }

    #[Test]
    public function the_job_page_shows_the_status_badge(): void
    {
        $user = User::factory()->create();
        $ok = $this->createRunningJob($user, ['name' => 'healthy-job']);
        $missing = $this->createAwolJob($user, ['name' => 'missing-job']);
        $silenced = $this->createAwolJob($user, ['name' => 'quiet-job', 'is_silenced' => true]);

        $this->actingAs($user)->get(route('job.show', $ok->id))->assertOk()->assertSeeHtml('fa-circle-check')->assertDontSeeHtml('fa-triangle-exclamation');
        $this->actingAs($user)->get(route('job.show', $missing->id))->assertOk()->assertSeeHtml('fa-triangle-exclamation')->assertSee('Missing');
        $this->actingAs($user)->get(route('job.show', $silenced->id))->assertOk()->assertSeeHtml('fa-bell-slash')->assertSee('Silenced');
    }
}
