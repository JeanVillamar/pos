<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Offline stage 1: the CMS must not need the internet to render. No view, own script or
stylesheet may load an asset from an external host (CDN, Google Fonts, image hosts).
Third-party plugin JS is skipped: it only carries URLs inside strings/comments.
=============================================*/
class OfflineAssetsTest extends TestCase
{
    private const VIEWS = __DIR__ . '/../../cms/views';
    private const EXTERNAL = '#(?:\bsrc|\bhref)\s*=\s*["\']?\s*(?:https?:)?//|url\(\s*["\']?\s*(?:https?:)?//|@import\s+["\']?(?:https?:)?//#i';

    /** @return string[] */
    private function files(): array
    {
        $found = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::VIEWS, FilesystemIterator::SKIP_DOTS));

        foreach ($it as $file) {
            $path = $file->getPathname();
            $ext = strtolower($file->getExtension());
            $isPlugin = strpos($path, '/assets/plugins/') !== false;

            if ($ext === 'php' && !$isPlugin) {
                $found[] = $path;
            } elseif ($ext === 'js' && !$isPlugin) {
                $found[] = $path;
            } elseif ($ext === 'css') {
                $found[] = $path;
            }
        }

        return $found;
    }

    public function testNoExternalAssetIsReferenced(): void
    {
        $offenders = [];

        foreach ($this->files() as $path) {
            $code = (string)file_get_contents($path);
            // HTML comments hold documentation links, not assets
            $code = preg_replace('/<!--.*?-->/s', '', $code);

            if (preg_match_all(self::EXTERNAL, $code, $m)) {
                $offenders[] = str_replace(self::VIEWS . '/', '', $path) . ' (' . count($m[0]) . ')';
            }
        }

        $this->assertSame([], $offenders, 'External assets referenced: ' . implode(', ', $offenders));
    }

    public function testNoAssetPinsTheLocalDevHost(): void
    {
        foreach ($this->files() as $path) {
            $this->assertDoesNotMatchRegularExpression(
                '#(?:src|href)\s*=\s*["\']https?://(?:cms|api)\.pos\.com#i',
                (string)file_get_contents($path),
                $path
            );
        }
    }

    public function testTemplateUsesLocalIconsAndFavicon(): void
    {
        $tpl = (string)file_get_contents(self::VIEWS . '/template.php');

        $this->assertStringContainsString('/views/assets/plugins/bootstrap-icon/bootstrap-icons.min.css', $tpl);
        $this->assertDoesNotMatchRegularExpression('#fonts\.(googleapis|gstatic)\.com#', $tpl);
        $this->assertMatchesRegularExpression('#rel="icon"[^>]*href="/views/assets/img/#', $tpl);
    }

    public function testIconFontFilesExist(): void
    {
        $dir = self::VIEWS . '/assets/plugins/bootstrap-icon';
        $css = (string)file_get_contents($dir . '/bootstrap-icons.min.css');

        foreach (['woff2', 'woff'] as $ext) {
            $this->assertStringContainsString("fonts/bootstrap-icons.$ext", $css);
            $this->assertFileExists("$dir/fonts/bootstrap-icons.$ext");
            $this->assertGreaterThan(50000, filesize("$dir/fonts/bootstrap-icons.$ext"));
        }
    }

    public function testFaviconExists(): void
    {
        $this->assertFileExists(self::VIEWS . '/assets/img/favicon.svg');
    }
}
