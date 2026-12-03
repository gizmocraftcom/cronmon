<?php
namespace Tests\Feature;

use App\Http\Livewire\ApiKeyToggle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    // Was UiTest::test_a_user_can_edit_their_account
    #[Test]
    public function a_user_can_edit_their_account()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('My account');

        $this->actingAs($user)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('My details')
            ->assertSee(route('profile.edit'), false);

        // "Edit my details" heading is now "Edit User" in the Blade markup.
        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Edit User')
            ->assertSee('name="username"', false)
            ->assertSee('name="email"', false)
            ->assertSee('Update');

        $this->actingAs($user)->post(route('profile.update'), [
            'username' => 'FOFOFOFOF',
            'email' => 'yourehavingalaugh@example.com',
        ])->assertRedirect(route('profile.show'));

        $this->actingAs($user)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('My details')
            ->assertSee('FOFOFOFOF')
            ->assertSee('yourehavingalaugh');

        $this->assertSame('FOFOFOFOF', $user->fresh()->username);
        $this->assertSame('yourehavingalaugh@example.com', $user->fresh()->email);
    }

    // Was UiTest::test_a_user_can_silence_their_account
    #[Test]
    public function a_user_can_silence_their_account()
    {
        $user = User::factory()->create(['is_silenced' => false]);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Edit User')
            ->assertSee('name="is_silenced"', false);

        $this->actingAs($user)->post(route('profile.update'), [
            'username' => $user->username,
            'email' => $user->email,
            'is_silenced' => '1',
        ])->assertRedirect(route('profile.show'));


        // The old test matched the raw heading markup; the label is unchanged.
        $this->actingAs($user)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('My details')
            ->assertSeeInOrder(['Silenced Alarms?', 'Yes']);
    }

    // Was UiTest::test_a_user_can_generate_an_api_key
    #[Test]
    public function a_user_can_generate_an_api_key()
    {
        $user = User::factory()->create(['api_key' => null]);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Edit User')
            ->assertSee('name="new_api_key"', false);

        $this->actingAs($user)->post(route('profile.update'), [
            'username' => $user->username,
            'email' => $user->email,
            'new_api_key' => '1',
        ])->assertRedirect(route('profile.show'));

        $key = $user->fresh()->api_key;
        $this->assertNotNull($key);
        $this->assertSame(64, strlen($key));

        // Profile page shows the toggle, but never the key itself in the HTML.
        $this->actingAs($user)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('My details')
            ->assertSee('Api Key')
            ->assertDontSee($key);

        Livewire::actingAs($user->fresh())->test(ApiKeyToggle::class)
            ->assertDontSee($key)
            ->call('toggle')
            ->assertSee($key);
    }

    #[Test]
    public function the_new_api_key_checkbox_left_unchecked_keeps_the_existing_key()
    {
        $user = User::factory()->create(['api_key' => 'existing-key']);

        $this->actingAs($user)->post(route('profile.update'), [
            'username' => $user->username,
            'email' => $user->email,
            'new_api_key' => '0',
        ])->assertRedirect(route('profile.show'));


        $this->assertSame('existing-key', $user->fresh()->api_key);
    }
}
