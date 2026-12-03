<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Catches a stale or missing Livewire script, e.g. an old published copy
 * under public/vendor/livewire shadowing the package route.
 */
class LivewireAssetsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function livewire_script_url_from_the_page_is_served_as_javascript(): void
    {
        $user = User::factory()->create();
        $html = $this->actingAs($user)->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<script[^>]+src="([^"]*livewire[^"]*\.js[^"]*)"#', (string) $html);
        preg_match('#<script[^>]+src="([^"]*livewire[^"]*\.js[^"]*)"#', (string) $html, $m);
        $path = parse_url(html_entity_decode($m[1]), PHP_URL_PATH);
        $query = parse_url(html_entity_decode($m[1]), PHP_URL_QUERY);

        $response = $this->get($path . ($query ? '?' . $query : ''));

        $response->assertOk();
        $this->assertStringContainsString('javascript', (string) $response->headers->get('Content-Type'));
    }

    #[Test]
    public function no_published_livewire_copy_shadows_the_package(): void
    {
        $this->assertDirectoryDoesNotExist(public_path('vendor/livewire'));
    }
}
