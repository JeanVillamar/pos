<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/escape.helper.php';

class EscapeHelperTest extends TestCase
{
    public function testEscapesDecodedImgTagFromClientAddress(): void
    {
        $address = urldecode('%3Cimg%20src%3D%22http%3A%2F%2F127.0.0.1%3A9%2F%22%3E');

        $out = pos_html($address);

        $this->assertStringNotContainsString('<', $out);
        $this->assertSame('&lt;img src=&quot;http://127.0.0.1:9/&quot;&gt;', $out);
    }

    public function testEscapesSingleQuotesAndNull(): void
    {
        $this->assertSame('a&#039;b', pos_html("a'b"));
        $this->assertSame('', pos_html(null));
    }

    public function testUrlKeepsWebAndRelativeLinks(): void
    {
        $this->assertSame('https://example.com/a.png', pos_url('https://example.com/a.png'));
        $this->assertSame('http://127.0.0.1:8000/views/assets/files/a.png', pos_url('http://127.0.0.1:8000/views/assets/files/a.png'));
        $this->assertSame('/views/assets/files/a.png', pos_url('/views/assets/files/a.png'));
        $this->assertSame('certificados/a.p12', pos_url('certificados/a.p12'));
        $this->assertSame('?page=2', pos_url('?page=2'));
    }

    public function testUrlRejectsScriptSchemesEvenWhenObfuscated(): void
    {
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', " \tjava\nscript:alert(1)", 'data:text/html,<script>', 'vbscript:x', '&#106;avascript:alert(1)', 'java&#x09;script:alert(1)'] as $bad) {
            $this->assertSame('#', pos_url($bad), $bad);
        }
    }

    public function testUrlEscapesAttributeBreakingCharacters(): void
    {
        $out = pos_url('/a" onmouseover="alert(1)');

        $this->assertStringNotContainsString('"', $out);
        $this->assertSame('/a&quot; onmouseover=&quot;alert(1)', $out);
    }

    public function testJsonAttrIsSafeInAnyAttributeQuoteAndDecodesBack(): void
    {
        $payload = ['t' => '</script><img src=x onerror=alert(1)> \' " &'];
        $out = pos_json_attr($payload);

        foreach (['<', '>', '"', "'"] as $char) {
            $this->assertStringNotContainsString($char, $out);
        }
        $this->assertSame($payload, json_decode(html_entity_decode($out, ENT_QUOTES, 'UTF-8'), true));
    }

    public function testJsonScriptCannotCloseTheScriptBlock(): void
    {
        $payload = ['t' => '</script><script>alert(1)</script> \' & "'];
        $out = pos_json_script($payload);

        $this->assertStringNotContainsString('<', $out);
        $this->assertStringNotContainsString('>', $out);
        $this->assertStringNotContainsString("'", $out);
        $this->assertStringNotContainsString('&', $out);
        $this->assertSame($payload, json_decode($out, true));
        $this->assertSame('null', pos_json_script(null));
    }

    public function testCssValueAllowsColorsOnly(): void
    {
        $this->assertSame('#aabbcc', pos_css_value('#aabbcc'));
        $this->assertSame('rgb(1, 2, 3)', pos_css_value('rgb(1, 2, 3)'));
        $this->assertSame('red', pos_css_value('red'));
        $this->assertSame('', pos_css_value('red;background:url(http://evil/x)'));
        $this->assertSame('', pos_css_value('"><script>'));
    }

    public function testCssUrlStaysInsideOneQuotedUrlToken(): void
    {
        $css = htmlspecialchars_decode(pos_css_url("https://example.test/a');display:none;/*\\ \"b"), ENT_QUOTES);

        $this->assertDoesNotMatchRegularExpression('/[\'"();\\\\\s]/', $css);
        $this->assertStringStartsWith('https://example.test/a%27%29%3B', $css);

        $this->assertSame('/views/assets/files/fondo%20(1).webp', str_replace(['%28', '%29'], ['(', ')'], pos_css_url('/views/assets/files/fondo (1).webp')));
        $this->assertSame('https://example.test/a%20b?x=1&amp;y=2', pos_css_url('https://example.test/a%20b?x=1&y=2'));
        $this->assertSame('#', pos_css_url('javascript:alert(1)'));
    }

    public function testBackgroundImagesUseTheCssHelper(): void
    {
        foreach (['login/login.php', '404/404.php'] as $view) {
            $source = file_get_contents(__DIR__ . '/../../cms/views/pages/' . $view);

            $this->assertStringContainsString('pos_css_url($admin->back_admin)', $source, $view);
        }
    }
}
