<?php

namespace Tests\Framework;

use PHPUnit\Framework\TestCase;

/**
 * Tests of the tool tools/routes.php that lists the actions of the application.
 */
class RoutesToolTest extends TestCase
{
    public function testListsOnlyActionsWithHttpMethodsAndWarnings(): void
    {
        $dir = sys_get_temp_dir() . '/routes-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/ArticleController.php', <<<'PHP'
            <?php
            namespace RoutesFixture;
            use Framework\Core\BaseController;
            use Framework\Http\AllowedMethods;
            use Framework\Http\Request;
            use Framework\Http\Responses\Response;
            class ArticleController extends BaseController
            {
                public function index(Request $request): Response { return $this->html(); }
                #[AllowedMethods('POST')]
                public function save(Request $request): Response { return $this->html(); }
                public function delete(Request $request): Response { return $this->html(); }
                public function helper(): string { return ''; }
                public function untyped(Request $request) { return null; }
                protected function hidden(Request $request): Response { return $this->html(); }
            }
            PHP);
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../tools/routes.php') . ' '
                . escapeshellarg($dir) . ' RoutesFixture 2>&1', $output, $exitCode);
        } finally {
            unlink($dir . '/ArticleController.php');
            rmdir($dir);
        }
        $output = implode("\n", $output);

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('?c=article ', $output);
        $this->assertStringContainsString('?c=article&a=save', $output);
        $this->assertStringContainsString('3 action(s). 1 marked by "!"', $output);
        foreach (explode("\n", $output) as $line) {
            if (str_contains($line, '::save()')) {
                $this->assertStringContainsString('POST', $line);
                $this->assertStringNotContainsString('!', $line);
            }
            if (str_contains($line, '::delete()')) {
                $this->assertStringContainsString('any', $line);
                $this->assertStringContainsString('!', $line);
            }
        }
        foreach (['helper', 'untyped', 'hidden'] as $notAction) {
            $this->assertStringNotContainsString("::$notAction()", $output);
        }
    }
}
