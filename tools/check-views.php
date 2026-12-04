<?php

/**
 * Checks that the views escape every printed value (protection against XSS).
 *
 * Usage (in the project root):   php tools/check-views.php [directory]   (default: App/Views)
 *
 * It finds every short echo tag <?= ... ?> whose value is not escaped by e() and is not one of the known safe values:
 * - URLs and assets from $link ($link->url(...), $link->asset(...)),
 * - the CSRF helpers ($csrf->field(), $csrf->meta()) and the page content in a layout ($contentHTML),
 * - class constants (e.g. App\Configuration::APP_NAME), integer casts ((int)$x),
 * - a condition choosing between two string literals ($x ? 'a' : 'b').
 *
 * If a value is safe for another reason (e.g. HTML created by your own code), mark it by the block comment "safe"
 * inside the tag, e.g. <?= $html /* safe *\/ ?> (written without the backslash, it is here only because this text is
 * itself a comment). Use it only if you are sure the value does not contain data from users.
 *
 * The script ends with the exit code 1 if it finds an unescaped value, so it can be used in CI.
 */

$directory = realpath($argv[1] ?? __DIR__ . '/../App/Views');
if ($directory === false || !is_dir($directory)) {
    fwrite(STDERR, "Directory " . ($argv[1] ?? 'App/Views') . " does not exist.\n");
    exit(2);
}

$safePatterns = [
    '/^e\(/',                                                       // e($value)
    '/^nl2br\(\s*e\(/',                                             // nl2br(e($text))
    '/^\$link->(url|asset)\(/',                                     // URLs created by the framework
    '/^\$csrf->(field|meta)\(\)$/',                                 // CSRF helpers
    '/^\$contentHTML$/',                                            // content of the page in a layout
    '/^\\\\?[A-Za-z_][\w\\\\]*::[A-Z][A-Z0-9_]*$/',                 // class constant, e.g. App\Configuration::APP_NAME
    '/^\(int\)\s*\$/',                                              // integer cast
    '/^[^?]+\?\s*\'[^\']*\'\s*:\s*\'[^\']*\'$/',                    // $condition ? 'literal' : 'literal' (only literals are printed)
    '/\/\*\s*safe\s*\*\//',                                         // explicitly marked as safe
];

$problems = 0;
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $content = file_get_contents($file->getPathname());
    preg_match_all('/<\?=(.*?)\?>/s', $content, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[1] as [$expression, $offset]) {
        $expression = rtrim(trim($expression), "; \t\n\r");
        foreach ($safePatterns as $pattern) {
            if (preg_match($pattern, $expression)) {
                continue 2;
            }
        }
        $line = substr_count($content, "\n", 0, $offset) + 1;
        $path = str_replace('\\', '/', $file->getPathname());
        echo "$path:$line: <?= $expression ?>\n";
        $problems++;
    }
}

if ($problems > 0) {
    echo "\n$problems unescaped value(s) found. Print values with e(), e.g. <?= e(\$post->getText()) ?>.\n";
    exit(1);
}
echo "OK: all values in the views are escaped.\n";
