<?php
namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Guards against Tailwind 0.6 class names and Bulma/Bootstrap 3 classes
 * creeping back into the Blade views.
 *
 * Validates: Requirements 2.3, 2.6
 */
class ViewClassesTest extends TestCase
{
    private const COLORS = 'black|white|grey|gray|red|orange|yellow|green|teal|blue|indigo|purple|pink';

    private const COLOR_UTILS = 'text|bg|border|ring|divide|placeholder|from|via|to|fill|stroke|border-[trblxy]';

    /** Whole-token patterns (variant prefixes like hover:/md: are stripped first). */
    private function bannedPatterns(): array
    {
        $colors = self::COLORS;
        $utils = self::COLOR_UTILS;

        return [
            // Tailwind 0.6
            'tailwind 0.6 grey' => '/grey/',
            'tailwind 0.6 pin-*' => '/^pin(-|$)/',
            'tailwind 0.6 list-reset' => '/^list-reset$/',
            'tailwind 0.6 flex-grow/shrink' => '/^flex-(grow|shrink|no-grow|no-shrink)/',
            'tailwind 0.6 whitespace-no-wrap' => '/^whitespace-no-wrap$/',
            'tailwind 0.6 outline-none' => '/^outline-none$/',
            'tailwind 0.6 font-hairline' => '/^font-hairline$/',
            'tailwind 0.6 colour suffix' => "/^(($utils)-)?($colors)-(light|lighter|lightest|dark|darker|darkest)$/",
            'tailwind 0.6 unsuffixed colour' => "/^(($utils)-)?(orange|red|yellow|green|teal|blue|indigo|purple|pink)$/",
            // Bulma
            'bulma' => '/^(columns|column|control|tabs|notification|subtitle|icon)$/',
            'bulma is-*' => '/^is-/',
            'bulma has-*' => '/^has-/',
            // Bootstrap 3
            'bootstrap panel' => '/^panel(-|$)/',
            'bootstrap col-*' => '/^col-(xs|sm|md|lg)-/',
            'bootstrap offset' => '/^col-.*-offset-/',
            'bootstrap forms' => '/^(form-group|form-control|form-horizontal|control-label|help-block)$/',
            'bootstrap btn' => '/^btn(-|$)/',
            'bootstrap row' => '/^row$/',
        ];
    }

    private function viewFiles(): array
    {
        $root = realpath(__DIR__ . '/../../resources/views');
        $files = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = $file->getPathname();
            $rel = substr($path, strlen($root) + 1);
            if (!str_ends_with($rel, '.php')) {
                continue;
            }
            if (str_starts_with($rel, 'vendor/') || in_array($rel, ['errors/503.blade.php', 'welcome.blade.php'], true)) {
                continue;
            }
            $files[$rel] = $path;
        }
        ksort($files);

        return $files;
    }

    /** @return array<int, string[]> line number => tokens */
    private function classTokens(string $source): array
    {
        $found = [];
        // Attribute value: plain chars or {{ ... }} / {!! ... !!} blocks (which may contain quotes).
        $pattern = '/\bclass\s*=\s*(?:"((?:[^"{]|\{\{.*?\}\}|\{!!.*?!!\}|\{)*)"|\'((?:[^\'{]|\{\{.*?\}\}|\{!!.*?!!\}|\{)*)\')/s';
        if (!preg_match_all($pattern, $source, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return [];
        }
        foreach ($m as $match) {
            $value = ($match[1][1] ?? -1) >= 0 ? $match[1][0] : ($match[2][0] ?? '');
            $offset = ($match[1][1] ?? -1) >= 0 ? $match[1][1] : ($match[2][1] ?? 0);
            // Split on anything that cannot be part of a class token (quotes, braces, whitespace, operators).
            foreach (preg_split('/[^A-Za-z0-9_:\/.\-\[\]%!#]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $token) {
                $line = substr_count($source, "\n", 0, $offset) + 1;
                $found[$line][] = $token;
            }
        }

        return $found;
    }

    private function stripVariants(string $token): string
    {
        $pos = strrpos($token, ':');
        $base = $pos === false ? $token : substr($token, $pos + 1);

        return ltrim($base, '!-');
    }

    #[Test]
    public function views_contain_no_tailwind_0_6_or_legacy_framework_classes(): void
    {
        $violations = [];
        $files = $this->viewFiles();
        $this->assertNotEmpty($files);

        foreach ($files as $rel => $path) {
            foreach ($this->classTokens(file_get_contents($path)) as $line => $tokens) {
                foreach ($tokens as $token) {
                    $base = $this->stripVariants($token);
                    foreach ($this->bannedPatterns() as $reason => $regex) {
                        if (preg_match($regex, $base)) {
                            $violations[] = "resources/views/{$rel}:{$line} banned class '{$token}' ({$reason})";
                            break;
                        }
                    }
                }
            }
        }

        $this->assertSame([], $violations, "Banned classes found:\n" . implode("\n", $violations));
    }

    /**
     * Validates: Requirements 7.4, 7.5
     */
    #[Test]
    public function views_contain_no_font_awesome_4_classes(): void
    {
        $violations = [];

        foreach ($this->viewFiles() as $rel => $path) {
            foreach ($this->classTokens(file_get_contents($path)) as $line => $tokens) {
                foreach ($tokens as $token) {
                    $base = $this->stripVariants($token);
                    // FA4 base class `fa` on its own, or an outline icon name such as fa-bell-o.
                    if ($base === 'fa' || preg_match('/^fa-.+-o$/', $base)) {
                        $violations[] = "resources/views/{$rel}:{$line} Font Awesome 4 class '{$token}'";
                    }
                }
            }
        }

        $this->assertSame([], $violations, "Font Awesome 4 classes found:\n" . implode("\n", $violations));
    }

    /**
     * Validates: Requirements 7.4, 7.5
     */
    #[Test]
    public function sources_contain_no_font_awesome_cdn_urls(): void
    {
        $resources = realpath(__DIR__ . '/../../resources');
        $violations = [];

        foreach (['views', 'css', 'js'] as $dir) {
            $root = $resources . '/' . $dir;
            if (!is_dir($root)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $rel = substr($file->getPathname(), strlen($resources) + 1);
                if (str_starts_with($rel, 'views/vendor/')) {
                    continue;
                }
                $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];
                foreach ($lines as $i => $text) {
                    if (preg_match('~cdnjs\.cloudflare\.com|use\.fontawesome\.com|kit\.fontawesome\.com|(?:https?:)?//[^\s"\']*fontawesome~i', $text)) {
                        $violations[] = "resources/{$rel}:" . ($i + 1) . ' CDN URL';
                    }
                }
            }
        }

        $this->assertSame([], $violations, "CDN URLs found:\n" . implode("\n", $violations));
    }
}
