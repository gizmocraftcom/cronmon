<?php

namespace Tests\Feature;

use App\Models\Cronjob;
use App\Models\Team;
use App\Models\Template;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The job and template forms only save their own, validated fields, and only
 * accept teams the user may assign.
 */
class FormFieldProtectionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function jobForm(array $overrides = []): array
    {
        return array_merge([
            'name' => 'protected-job',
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
    public function a_user_cannot_put_a_job_into_a_team_they_are_not_on(): void
    {
        $user = User::factory()->create();
        $foreignTeam = Team::factory()->create();

        $this->actingAs($user)->from(route('job.create'))
            ->post(route('job.store'), $this->jobForm(['team_id' => $foreignTeam->id]))
            ->assertSessionHasErrors('team_id');
        $this->assertSame(0, Cronjob::count());

        $job = $this->createRunningJob($user, ['name' => 'mine']);
        $this->actingAs($user)->from(route('job.edit', $job->id))
            ->post(route('job.update', $job->id), $this->jobForm(['name' => 'mine', 'team_id' => $foreignTeam->id]))
            ->assertSessionHasErrors('team_id');
        $this->assertNull($job->fresh()?->team_id);
    }

    #[Test]
    public function a_user_can_put_a_job_into_their_own_team(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user->id);

        $this->actingAs($user)
            ->post(route('job.store'), $this->jobForm(['team_id' => $team->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame($team->id, Cronjob::firstOrFail()->team_id);
    }

    #[Test]
    public function the_job_form_ignores_owner_uuid_and_last_run_from_regular_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->post(route('job.store'), $this->jobForm([
            'user_id' => $other->id,
            'uuid' => 'chosen-uuid',
            'last_run' => '2000-01-01 00:00:00',
        ]))->assertSessionHasNoErrors();
        $job = Cronjob::firstOrFail();
        $this->assertSame($user->id, $job->user_id);
        $this->assertNotSame('chosen-uuid', $job->uuid);
        $this->assertNotSame('2000', $job->last_run?->format('Y'));

        $uuid = $job->uuid;
        $this->actingAs($user)->post(route('job.update', $job->id), $this->jobForm([
            'user_id' => $other->id,
            'uuid' => 'chosen-uuid',
            'last_run' => '2000-01-01 00:00:00',
        ]))->assertSessionHasNoErrors();
        $job->refresh();
        $this->assertSame($user->id, $job->user_id);
        $this->assertSame($uuid, $job->uuid);
        $this->assertNotSame('2000', $job->last_run?->format('Y'));
    }

    #[Test]
    public function an_admin_can_assign_any_team_and_a_team_member_keeps_the_current_team(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($member->id);
        $job = $this->createRunningJob($member, ['name' => 'team-job', 'team_id' => $team->id]);
        $otherTeam = Team::factory()->create();

        $this->actingAs($admin)->post(route('job.update', $job->id), $this->jobForm([
            'name' => 'team-job', 'team_id' => $otherTeam->id,
        ]))->assertSessionHasNoErrors();
        $this->assertSame($otherTeam->id, $job->fresh()?->team_id);

        $job->update(['team_id' => $team->id]);
        $this->actingAs($member)->post(route('job.update', $job->id), $this->jobForm([
            'name' => 'team-job', 'team_id' => $team->id,
        ]))->assertSessionHasNoErrors();
        $this->assertSame($team->id, $job->fresh()?->team_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function templateForm(int $teamId): array
    {
        return [
            'name' => 'protected-template',
            'grace' => 5,
            'grace_units' => 'minute',
            'period' => 1,
            'period_units' => 'hour',
            'team_id' => $teamId,
        ];
    }

    #[Test]
    public function a_user_cannot_put_a_template_into_a_team_they_are_not_on(): void
    {
        $user = User::factory()->create();
        $foreignTeam = Team::factory()->create();

        $this->actingAs($user)->from(route('template.create'))
            ->post(route('template.store'), $this->templateForm($foreignTeam->id))
            ->assertSessionHasErrors('team_id');
        $this->assertSame(0, Template::count());

        $template = Template::factory()->create(['user_id' => $user->id, 'team_id' => null]);
        $this->actingAs($user)->from(route('template.edit', $template->id))
            ->post(route('template.update', $template->id), $this->templateForm($foreignTeam->id))
            ->assertSessionHasErrors('team_id');
        $this->assertNull($template->fresh()?->team_id);
    }

    #[Test]
    public function choosing_no_team_on_the_template_form_clears_the_team(): void
    {
        $user = User::factory()->create();
        $team = Team::factory()->create();
        $team->members()->attach($user->id);
        $template = Template::factory()->create(['user_id' => $user->id, 'team_id' => $team->id]);

        $this->actingAs($user)->post(route('template.update', $template->id), $this->templateForm(-1))
            ->assertSessionHasNoErrors();
        $this->assertNull($template->fresh()?->team_id);
    }
}
