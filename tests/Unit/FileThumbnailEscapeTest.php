<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/template.controller.php';

/*=============================================
Stored file links/types are admin-controlled data rendered into the file
manager thumbnails; they must not be able to leave their attribute or
smuggle a javascript: URL.
=============================================*/
class FileThumbnailEscapeTest extends TestCase
{
    private function file(string $link, string $type = 'image/png'): stdClass
    {
        return (object) [
            'type_file' => $type,
            'extension_file' => 'png',
            'link_file' => $link,
            'id_folder_file' => 1,
            'thumbnail_vimeo_file' => '',
        ];
    }

    public function testImageLinkCannotBreakOutOfTheAttribute(): void
    {
        foreach (['returnThumbnailList', 'returnThumbnailGrid'] as $method) {
            $html = TemplateController::$method($this->file('/a.png" onerror="alert(1)'));

            $this->assertStringNotContainsString('" onerror="', $html, $method);
            $this->assertStringContainsString('onerror=&quot;alert(1)', $html, $method);
        }
    }

    public function testJavascriptLinkIsNeutralised(): void
    {
        foreach (['returnThumbnailList', 'returnThumbnailGrid'] as $method) {
            $html = TemplateController::$method($this->file('javascript:alert(1)'));

            $this->assertStringNotContainsString('javascript:', $html, $method);
        }
    }

    public function testNormalLinkRendersUnchanged(): void
    {
        $html = TemplateController::returnThumbnailList($this->file('http://127.0.0.1:8000/views/assets/files/x.png'));

        $this->assertStringContainsString('src="http://127.0.0.1:8000/views/assets/files/x.png"', $html);
    }
}
