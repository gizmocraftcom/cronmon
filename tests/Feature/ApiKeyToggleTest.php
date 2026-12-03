<?php
namespace Tests\Feature;

use App\Http\Livewire\ApiKeyToggle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApiKeyToggleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_key_is_hidden_by_default_shown_after_one_toggle_and_hidden_after_two()
    {
        $user = User::factory()->create(['api_key' => 'my-secret-key']);

        Livewire::actingAs($user)->test(ApiKeyToggle::class)
            ->assertDontSee('my-secret-key')
            ->assertSee('Show')
            ->call('toggle')
            ->assertSee('my-secret-key')
            ->assertSee('Hide')
            ->call('toggle')
            ->assertDontSee('my-secret-key');
    }

    #[Test]
    public function another_users_key_never_appears()
    {
        $user = User::factory()->create(['api_key' => 'my-secret-key']);
        User::factory()->create(['api_key' => 'their-secret-key']);

        Livewire::actingAs($user)->test(ApiKeyToggle::class)
            ->assertDontSee('their-secret-key')
            ->call('toggle')
            ->assertSee('my-secret-key')
            ->assertDontSee('their-secret-key');
    }

    #[Test]
    public function an_admin_viewing_another_users_page_does_not_see_their_api_key()
    {
        $admin = User::factory()->create(['is_admin' => true, 'api_key' => 'admin-secret-key']);
        $user = User::factory()->create(['api_key' => 'their-secret-key']);

        $this->actingAs($admin)->get(route('user.show', $user->id))
            ->assertOk()
            ->assertDontSee('their-secret-key')
            ->assertDontSee('admin-secret-key')
            ->assertSee('hidden');
    }
}
