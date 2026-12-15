<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/escape.helper.php';

/*=============================================
The browser decodes HTML entities before running an inline handler, so
pos_html() inside a quoted JS string does not stop a quote from closing
it. JS arguments must go through pos_json_attr().
=============================================*/
class InlineHandlerEscapeTest extends TestCase
{
    private const FORMS = __DIR__ . '/../../cms/views/pages/dynamic/tables/manage/blocks/forms/';

    private function renderObjectForm(array $stored): string
    {
        $module = (object)['columns' => [(object)['title_column' => 'extra_product', 'alias_column' => 'Extra', 'type_column' => 'object', 'matrix_column' => '']]];
        $data = ['extra_product' => urlencode(json_encode($stored))];
        $i = 0;

        ob_start();
        include self::FORMS . 'object.php';

        return ob_get_clean();
    }

    public function testStoredObjectKeyCannotCloseTheJavascriptString(): void
    {
        $key = "x');alert(document.domain);//";
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $this->renderObjectForm([$key => 'v']));

        $handlers = [];
        foreach ($dom->getElementsByTagName('button') as $button) {
            $handlers[] = $button->getAttribute('onclick');
        }

        $this->assertContains('removeObject("extra_product",' . json_encode('_' . $key) . ',event)', $handlers);
    }

    public function testNoInlineHandlerQuotesAnHtmlEscapedValue(): void
    {
        $offenders = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../cms/views/pages', FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (file($file->getPathname()) as $n => $line) {
                if (preg_match('/\son\w+="[^"]*pos_html\(/', $line)) {
                    $offenders[] = $file->getFilename() . ':' . ($n + 1);
                }
            }
        }

        $this->assertSame([], $offenders);
    }

    public function testChartCanvasIdComesFromTheModuleId(): void
    {
        $source = file_get_contents(__DIR__ . '/../../cms/views/pages/dynamic/graphics/graphics.php');

        $this->assertSame(3, substr_count($source, 'chart-<?php echo (int)$module->id_module ?>'));
    }
}
