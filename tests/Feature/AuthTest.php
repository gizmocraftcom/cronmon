<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'hellokitty';

    private function makeUser(): User
    {
        return User::factory()->create([
            'username' => 'testuser',
            'email' => 'test@example.com',
            'password' => bcrypt(self::PASSWORD),
        ]);
    }

    #[Test]
    public function login_form_is_displayed(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Username or Email')
            ->assertSee('Password')
            ->assertSee('Log in');
    }

    #[Test]
    public function a_user_can_login_with_username(): void
    {
        $user = $this->makeUser();

        $this->post('/login', ['login' => 'testuser', 'password' => self::PASSWORD])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertOk()->assertSee('Your jobs');
    }

    #[Test]
    public function a_user_can_login_with_email(): void
    {
        $user = $this->makeUser();

        $this->post('/login', ['login' => 'test@example.com', 'password' => self::PASSWORD])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertOk()->assertSee('Your jobs');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function loginIdentifiers(): array
    {
        return ['username' => ['testuser'], 'email' => ['test@example.com']];
    }

    #[Test]
    #[DataProvider('loginIdentifiers')]
    public function login_with_wrong_password_fails(string $login): void
    {
        $this->makeUser();

        $this->from(route('login'))
            ->post('/login', ['login' => $login, 'password' => 'wrong-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors();

        $this->assertGuest();
    }

    #[Test]
    public function a_guest_visiting_home_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }
}
