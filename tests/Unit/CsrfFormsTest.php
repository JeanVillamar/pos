<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Page POSTs without the session token are discarded by
template.php, so every POST form must print the token.
=============================================*/
class CsrfFormsTest extends TestCase
{
    private const VIEWS = __DIR__ . '/../../cms/views';

    public function testEveryPostFormSendsTheToken(): void
    {
        $forms = 0;
        $missing = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::VIEWS, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/assets/')) {
                continue;
            }

            preg_match_all('/<form\b[^>]*\bmethod\s*=\s*["\']?post\b.*?(?=<\/form>|<form\b|\z)/is', file_get_contents($file->getPathname()), $found);

            foreach ($found[0] as $form) {
                $forms++;

                if (!str_contains($form, 'CsrfController::field()')) {
                    $missing[] = substr($file->getPathname(), strlen(self::VIEWS));
                }
            }
        }

        $this->assertGreaterThanOrEqual(10, $forms);
        $this->assertSame([], $missing);
    }

    public function testTheTemplateChecksTheRequestBeforeUsingIt(): void
    {
        $template = file_get_contents(self::VIEWS . '/template.php');
        $session = strpos($template, 'SessionConfig::start()');
        $guard = strpos($template, 'CsrfController::guardPageRequest(');

        $this->assertIsInt($guard);
        $this->assertGreaterThan($session, $guard);
        $this->assertLessThan(strpos($template, 'CurlController::request('), $guard);
    }

    /* The notice says nothing changed, so no page or logout may run after it */
    public function testARejectedRequestStopsAtTheNotice(): void
    {
        $template = file_get_contents(self::VIEWS . '/template.php');
        $body = substr($template, strpos($template, '<body>'));

        $this->assertMatchesRegularExpression('/^<body>\s*<\?php if \(!\$trustedRequest\): \?>.*?<\/html>\s*<\?php return; endif \?>/s', $body);
        $this->assertLessThan(strpos($body, 'include '), strpos($body, 'return; endif'));
    }
}
