<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The list pages render real HTML tables (thead/tbody, th scope="col") rather than div grids.
 */
class TableMarkupTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function pages(): array
    {
        return [
            'home job list' => ['home', ['Name', 'Schedule', 'Last Run', 'URI']],
            'admin job list' => ['job.index', ['Name', 'Schedule', 'Last Run', 'Owner', 'Team']],
            'my account teams and jobs' => ['profile.show', ['Name', 'Members', 'Schedule', 'URI']],
            'users' => ['user.index', ['Username', 'Email', 'No. Jobs', 'Is Admin?']],
            'teams' => ['team.index', ['Name', 'No. Members', 'No. Jobs']],
            'templates' => ['template.index', ['Name', 'Schedule', 'Owner', 'Team', 'POST URI']],
            'team members' => ['teammember.edit', ['Name', 'Email', 'Remove?']],
            'team jobs' => ['team.show', ['Name', 'Schedule', 'Last Run', 'URI']],
            'user jobs' => ['user.show', ['Name', 'Schedule', 'Last Run', 'URI']],
        ];
    }

    /**
     * @param  list<string>  $headers
     */
    #[Test]
    #[DataProvider('pages')]
    public function list_pages_render_html_tables(string $route, array $headers): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $team = Team::factory()->create(['name' => 'Ops team']);
        $team->members()->attach($admin->id);
        $this->createRunningJob($admin, ['name' => 'nightly-backup', 'team_id' => $team->id]);

        $parameters = match ($route) {
            'teammember.edit', 'team.show' => [$team->id],
            'user.show' => [$admin->id],
            default => [],
        };

        $response = $this->actingAs($admin)->get(route($route, $parameters));

        $response->assertOk();
        $response->assertSee('<table class="data-table">', false);
        $response->assertSee('<thead>', false);
        $response->assertSee('<tbody>', false);
        foreach ($headers as $header) {
            $response->assertSee('<th scope="col"', false);
            $response->assertSeeText($header);
        }
        $this->assertStringNotContainsString('md:flex md:flex-row hidden', $response->getContent() ?: '');
    }
}
