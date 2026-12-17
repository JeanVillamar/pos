<?php

use PHPUnit\Framework\TestCase;

/* router.php only exists for php -S: under Apache a page has what index.php and template.php load */
final class PageDependenciesTest extends TestCase
{
    public function testTheTemplateLoadsTheGuardItsPagesUse(): void
    {
        $cms = __DIR__ . '/../../cms';
        $template = file_get_contents("$cms/views/template.php");
        $require = strpos($template, 'controllers/ajaxguard.controller.php');

        $this->assertStringContainsString('AjaxGuard::', file_get_contents("$cms/views/pages/dynamic/dynamic.php"));
        $this->assertNotFalse($require);
        $this->assertLessThan(strpos($template, 'include "pages/'), $require);
    }
}
