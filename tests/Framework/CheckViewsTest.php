<?php

namespace Tests\Framework;

use PHPUnit\Framework\TestCase;

/**
 * Tests of the lint tools/check-views.php: escaped values pass, unescaped ones are reported.
 */
class CheckViewsTest extends TestCase
{
    /**
     * Runs the check on one view and returns its output, or null if the view passed.
     */
    private function check(string $view): ?string
    {
        $dir = sys_get_temp_dir() . '/check-views-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/test.view.php', $view);
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../tools/check-views.php') . ' '
                . escapeshellarg($dir) . ' 2>&1', $output, $exitCode);
        } finally {
            unlink($dir . '/test.view.php');
            rmdir($dir);
        }
        return $exitCode === 0 ? null : implode("\n", $output);
    }

    public function testSafeValuesPass(): void
    {
        foreach ([
            '<?= e($title) ?>',
            '<?= e( $post->getText() ); ?>',
            '<?= nl2br(e($text)) ?>',
            '<?= htmlspecialchars($x, ENT_QUOTES) ?>',
            '<?= $link->url("post.edit", ["id" => $id]) ?>',
            '<?= $link->asset("uploads/" . $image) ?>',
            '<?= $csrf->field() ?>',
            '<?= $contentHTML ?>',
            '<?= App\Configuration::APP_NAME ?>',
            '<?= (int)$page + 1 ?>',
            '<?= "text" . 5 ?>',
            '<?= isset($errors["text"]) ? " is-invalid" : "" ?>',
            '<?= $active ? e($a) : e($b) ?>',
            '<?= e($a) . " - " . e($b) ?>',
            '<?= e($a ?? "") ?>',
            '<?= $html /* safe */ ?>',
            '<?php echo e($a), " ", e($b); ?>',
            '<?php if ($x): ?><p><?= e($x) ?></p><?php endif; ?>',
        ] as $view) {
            $this->assertNull($this->check($view), $view);
        }
    }

    public function testUnescapedValuesAreReported(): void
    {
        foreach ([
            '<?= $title ?>',
            '<?= e($title) . $raw ?>',                  // only the start of the expression was checked before
            '<?= $raw . e($title) ?>',
            '<?= $active ? e($a) : $b ?>',
            '<?= $name ?: "anonymous" ?>',               // the condition is printed by ?:
            '<?= e($a) ?? $b ?>',
            '<?= "Hello $name" ?>',                      // a variable inside a string
            '<?= e($a), $b ?>',
            '<?= nl2br($text) ?>',
            '<?= e($a)($b) ?>',
            '<?= $link->url("x") . $raw ?>',
            '<?php echo $title; ?>',                     // echo was not checked before
            '<?php print $title; ?>',
            '<?php echo e($a), $b; ?>',
        ] as $view) {
            $this->assertNotNull($this->check($view), $view);
        }
    }

    public function testReportContainsFileAndLine(): void
    {
        $output = $this->check("<p>\n<?= e(\$ok) ?>\n<?= \$bad ?>\n</p>");
        $this->assertStringContainsString('test.view.php:3: $bad', $output);
        $this->assertStringContainsString('1 unescaped value(s) found', $output);
    }
}
