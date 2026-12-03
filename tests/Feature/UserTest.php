<?php

namespace Tests\Feature;

use App\Models\Cronjob;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    // Old: test_an_admin_can_add_a_new_user
    #[Test]
    public function test_an_admin_can_add_a_new_user()
    {
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true]);

        // Text changed: "Current users" is now "Current Users".
        $this->actingAs($admin)->get(route('user.index'))
            ->assertOk()
            ->assertSee('Current Users')
            ->assertSee($admin->username)
            ->assertDontSee('HELLOKITTY')
            ->assertSee('Add user');

        $this->actingAs($admin)->get(route('user.create'))
            ->assertOk()
            ->assertSee('Create new user')
            ->assertSee('name="username"', false)
            ->assertSee('name="email"', false);

        $this->actingAs($admin)
            ->post(route('user.store'), ['username' => 'HELLOKITTY', 'email' => 'test@test.com'])
            ->assertRedirect(route('user.index'));

        $this->actingAs($admin)->get(route('user.index'))
            ->assertOk()
            ->assertSee('Current Users')
            ->assertSee('HELLOKITTY')
            ->assertSee('test@test.com');

        $newUser = User::where('username', 'HELLOKITTY')->first();
        $this->assertNotNull($newUser);
        Notification::assertSentTo([$newUser], ResetPasswordNotification::class);
    }

    // Old: test_an_admin_can_delete_another_user
    #[Test]
    public function test_an_admin_can_delete_another_user()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        $this->createRunningJob($user);

        $this->actingAs($admin)->get(route('user.index'))
            ->assertOk()
            ->assertSee('Current Users')
            ->assertSee($user->username);

        // Text changed: the edit page heading is "Edit User" (was "Edit user" link then "Delete user" button).
        $this->actingAs($admin)->get(route('user.show', $user->id))
            ->assertOk()
            ->assertSee('Edit user');
        $this->actingAs($admin)->get(route('user.edit', $user->id))
            ->assertOk()
            ->assertSee('Delete user');

        $this->actingAs($admin)->post(route('user.destroy', $user->id))
            ->assertRedirect(route('user.index'));

        $this->actingAs($admin)->get(route('user.index'))
            ->assertOk()
            ->assertSee('Current Users')
            ->assertDontSee($user->username);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertSame(0, Cronjob::where('user_id', $user->id)->count());
    }

    // Old: test_an_admin_can_generate_a_password_reset_for_a_user
    #[Test]
    public function test_an_admin_can_generate_a_password_reset_for_a_user()
    {
        Notification::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee('Reset users password');

        // Text changed: label is now "Reset users password?" and the button "Update user".
        $this->actingAs($admin)->get(route('user.edit', $user->id))
            ->assertOk()
            ->assertSee('Reset users password')
            ->assertSee('name="reset_password"', false)
            ->assertSee('Update user');

        $this->actingAs($admin)->post(route('user.update', $user->id), [
            'username' => $user->username,
            'email' => $user->email,
            'reset_password' => 1,
        ])->assertRedirect(route('user.index'));

        Notification::assertSentTo([$user], ResetPasswordNotification::class);
    }

    // Old: test_a_regular_user_cannot_access_admin_routes (user-route part)
    #[Test]
    public function test_a_regular_user_cannot_access_admin_user_routes()
    {
        Notification::fake();
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get(route('user.index'))->assertRedirect('/');
        $this->actingAs($user)->get(route('user.create'))->assertRedirect('/');
        $this->actingAs($user)->get(route('user.show', $other->id))->assertRedirect('/');
        $this->actingAs($user)->get(route('user.edit', $other->id))->assertRedirect('/');
        $this->actingAs($user)
            ->post(route('user.store'), ['username' => 'HELLOKITTY', 'email' => 'test@test.com'])
            ->assertRedirect('/');
        $this->actingAs($user)->post(route('user.update', $other->id), [
            'username' => 'changed', 'email' => 'changed@test.com', 'reset_password' => 1,
        ])->assertRedirect('/');
        $this->actingAs($user)->post(route('user.destroy', $other->id))->assertRedirect('/');

        $this->assertDatabaseHas('users', ['id' => $other->id, 'username' => $other->username]);
        $this->assertDatabaseMissing('users', ['username' => 'HELLOKITTY']);
        Notification::assertNothingSent();
    }

    #[Test]
    public function the_admin_user_form_only_saves_its_own_fields(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['api_key' => 'original-key']);
        $passwordHash = $user->password;

        $this->actingAs($admin)->post(route('user.update', $user->id), [
            'username' => 'renamed',
            'email' => 'renamed@example.test',
            'is_admin' => 0,
            'is_silenced' => 1,
            'new_api_key' => 0,
            'api_key' => 'injected-key',
            'password' => 'injected-password',
        ])->assertRedirect(route('user.index'));

        $user->refresh();
        $this->assertSame('renamed', $user->username);
        $this->assertTrue((bool) $user->is_silenced);
        $this->assertSame('original-key', $user->api_key);
        $this->assertSame($passwordHash, $user->password);
    }

    #[Test]
    public function an_admin_can_remove_admin_rights_from_another_user_but_not_from_themselves(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('user.update', $other->id), [
            'username' => $other->username, 'email' => $other->email, 'is_admin' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $other->fresh()?->is_admin);

        $this->actingAs($admin)->from(route('user.edit', $admin->id))->post(route('user.update', $admin->id), [
            'username' => $admin->username, 'email' => $admin->email, 'is_admin' => 0,
        ])->assertSessionHasErrors('is_admin');
        $this->assertTrue((bool) $admin->fresh()?->is_admin);
    }

    #[Test]
    public function an_admin_can_regenerate_another_users_api_key(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['api_key' => 'leaked-key']);

        $this->actingAs($admin)->post(route('user.update', $user->id), [
            'username' => $user->username, 'email' => $user->email, 'new_api_key' => 0,
        ]);
        $this->assertSame('leaked-key', $user->fresh()?->api_key);

        $this->actingAs($admin)->post(route('user.update', $user->id), [
            'username' => $user->username, 'email' => $user->email, 'new_api_key' => 1,
        ]);
        $newKey = $user->fresh()?->api_key;
        $this->assertNotSame('leaked-key', $newKey);
        $this->assertSame(64, strlen((string) $newKey));
    }

    #[Test]
    public function creating_a_user_ignores_fields_that_are_not_on_the_form(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('user.store'), [
            'username' => 'newbie',
            'email' => 'newbie@example.test',
            'is_admin' => 0,
            'is_silenced' => 0,
            'new_api_key' => 0,
            'api_key' => 'injected-key',
        ])->assertRedirect(route('user.index'));

        $user = User::where('username', 'newbie')->firstOrFail();
        $this->assertFalse((bool) $user->is_admin);
        $this->assertNull($user->api_key);
    }

    #[Test]
    public function password_reset_tokens_are_not_written_to_the_log(): void
    {
        Notification::fake();
        $log = \Illuminate\Support\Facades\Log::spy();
        $user = User::factory()->create(['email' => 'reset@example.test']);

        $user->sendResetLink();

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->assertNotEmpty($token);
        $log->shouldHaveReceived('info')
            ->with('Sent a password reset link to reset@example.test')
            ->once();
        $log->shouldNotHaveReceived('info', [\Mockery::on(fn ($message) => str_contains((string) $message, (string) $token))]);
    }
}
