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
}
