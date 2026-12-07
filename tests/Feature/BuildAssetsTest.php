<?php
namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Checks the Vite build output (icons, fonts, bell animation).
 * Skipped when `npm run build` has not been run.
 *
 * Validates: Requirements 7.4, 7.5, 7.7
 */
class BuildAssetsTest extends TestCase
{
    /** @return array{0: array<string, mixed>, 1: string} manifest and built CSS */
    private function builtAssets(): array
    {
        $manifestPath = public_path('build/manifest.json');
        if (!is_file($manifestPath)) {
            $this->markTestSkipped('public/build/manifest.json not found; run "npm run build" to enable this test.');
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest, 'manifest.json is not valid JSON');
        $this->assertArrayHasKey('resources/css/app.css', $manifest, 'CSS entry missing from manifest');

        $file = $manifest['resources/css/app.css']['file'] ?? null;
        $this->assertIsString($file);
        $cssPath = public_path('build/' . $file);
        $this->assertFileExists($cssPath);

        return [$manifest, (string) file_get_contents($cssPath)];
    }

    #[Test]
    public function built_css_contains_font_awesome_rules(): void
    {
        [, $css] = $this->builtAssets();

        foreach (['.fa-solid', '.fa-regular', '.fa-bell', '.fa-check', '@font-face'] as $needle) {
            $this->assertStringContainsString($needle, $css, "Built CSS lacks {$needle}");
        }
    }

    #[Test]
    public function manifest_lists_woff2_files_for_solid_and_regular(): void
    {
        [$manifest] = $this->builtAssets();

        $files = [];
        foreach ($manifest as $entry) {
            $files[] = $entry['file'] ?? '';
            foreach ($entry['assets'] ?? [] as $asset) {
                $files[] = $asset;
            }
        }

        foreach (['fa-solid', 'fa-regular'] as $style) {
            $matches = array_filter($files, fn ($f) => str_contains($f, $style) && str_ends_with($f, '.woff2'));
            $this->assertNotEmpty($matches, "No {$style} .woff2 file in manifest");
            foreach ($matches as $f) {
                $this->assertFileExists(public_path('build/' . $f));
            }
        }
    }

    #[Test]
    public function built_css_contains_the_job_status_badge_styles(): void
    {
        [, $css] = $this->builtAssets();

        foreach (['.fa-circle-check', '.fa-bell-slash', '.fa-triangle-exclamation', '.bg-green-50', '.bg-red-50', 'motion-safe\\:animate-pulse', '@keyframes pulse', 'prefers-reduced-motion'] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
        $this->assertStringNotContainsString('@keyframes flip', $css);
        $this->assertStringNotContainsString('@keyframes tada', $css);
    }
}
