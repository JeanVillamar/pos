<?php

use PHPUnit\Framework\TestCase;

/* /%70os opens the POS page, so it must also trigger the stock refresh. */
class EncodedRouteTest extends TestCase
{
    public function testDynamicPageNeverComparesTheRawRouteSegment(): void
    {
        $source = file_get_contents(__DIR__ . '/../../cms/views/pages/dynamic/dynamic.php');

        $this->assertDoesNotMatchRegularExpression('/\$routesArray\[0\]\s*==/', $source);
        $this->assertStringContainsString('$routePage = rawurldecode($routesArray[0]);', $source);
        $this->assertStringContainsString('if($routePage == "pos" || $routePage == "productos"){', $source);
    }
}
