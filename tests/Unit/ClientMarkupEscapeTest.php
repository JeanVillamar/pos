<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Stored values that end in markup outside the escaped views: the POS price
input and the templates that the CMS scripts build from JSON or attributes.
=============================================*/
class ClientMarkupEscapeTest extends TestCase
{
    private const CMS = __DIR__ . '/../../cms/';
    private const JS = self::CMS . 'views/assets/js/';

    public function testPriceInputNameEscapesTheSku(): void
    {
        foreach (['ajax/pos.ajax.php', 'views/pages/dynamic/custom/panel/modules/list.php'] as $file) {
            $source = file_get_contents(self::CMS . $file);

            $this->assertSame(1, preg_match('/name="precios\[(.+?)\]"/', $source, $match), $file);
            $this->assertStringContainsString('pos_html(', $match[1], $file);
        }
    }

    public function testBulkSelectBuildsItsOptionsAsText(): void
    {
        $source = file_get_contents(self::JS . 'dynamic-tables/dynamic-tables.js');

        $this->assertStringNotContainsString('<option value="${e}">', $source);
        $this->assertStringContainsString('$("<option>").val(e).text(e)', $source);
    }

    public function testRelationOptionsAreBuiltAsText(): void
    {
        $source = file_get_contents(self::JS . 'dynamic-forms/dynamic-forms.js');

        $this->assertStringNotContainsString('<option value="${Object.values(e)[0]}">', $source);
    }

    public function testObjectAndJsonFieldsAreSerializedWithJsonStringify(): void
    {
        $source = file_get_contents(self::JS . 'dynamic-forms/dynamic-forms.js');

        $this->assertSame(1, preg_match('/function fncPairsToJson\(.*?\n\}/s', $source, $match));
        $this->assertSame(2, substr_count($match[0], 'JSON.stringify('));
        $this->assertStringNotContainsString('.replace(/"/g', $source);
    }

    public function testModuleEditorEscapesEveryColumnValue(): void
    {
        $this->assertDoesNotMatchRegularExpression('/\$\{e\./', file_get_contents(self::JS . 'modules/modules.js'));
    }

    public function testEscapeHelperNeutralizesMarkup(): void
    {
        $source = file_get_contents(self::JS . 'alerts/alerts.js');
        $this->assertSame(1, preg_match('/function fncEscapeHtml\(value\)\{.*?\n\}/s', $source, $match));

        $this->assertStringContainsString('.replace(/&/g, "&amp;")', $match[0]);
        foreach (['&lt;', '&gt;', '&quot;', '&#039;'] as $entity) {
            $this->assertStringContainsString($entity, $match[0]);
        }
    }
}
