<?php

/**
 * A helper lint for the views: it finds printed values that are not escaped (a possible XSS vulnerability).
 *
 * Usage (in the project root):   php tools/check-views.php [directory]   (default: App/Views)
 *
 * The script reads the PHP tokens of every view and checks every printed expression: the short echo tag <?= ... ?>
 * and the statements echo and print. Expressions joined by "." (or "," in echo), both branches of a condition
 * ($x ? a : b) and both sides of "??" are checked separately, so e.g. <?= e($title) . $raw ?> is reported because
 * of $raw. Safe values are:
 * - values escaped by e(...) or htmlspecialchars(...), also nl2br(e(...)),
 * - URLs from $link->url(...) and $link->asset(...) (the LinkGenerator encodes all HTML special characters),
 * - the CSRF helpers $csrf->field() and $csrf->meta(), the page content in a layout ($contentHTML),
 * - string and number literals without variables, class constants (e.g. App\Configuration::APP_NAME), casts to
 *   a number ((int)$x, (float)$x).
 *
 * If a value is safe for another reason (e.g. HTML created by your own code), mark it by the block comment "safe"
 * inside the tag, e.g. <?= $html /* safe *\/ ?> (written without the backslash, it is here only because this text is
 * itself a comment). Use it only if you are sure the value does not contain data from users.
 *
 * IMPORTANT: this is a helper, not a proof that the views are safe. It does not know the context of the output: e()
 * is enough in the HTML text and in a quoted attribute, but not e.g. in a JavaScript code, in an unquoted attribute or
 * in an href with a URL entered by a user (javascript:...). It does not check printf(), output of other functions or
 * HTML created in controllers. Read the chapter about security in the documentation.
 *
 * The script ends with the exit code 1 if it finds an unescaped value, so it can be used in CI.
 */

$directory = realpath($argv[1] ?? __DIR__ . '/../App/Views');
if ($directory === false || !is_dir($directory)) {
    fwrite(STDERR, "Directory " . ($argv[1] ?? 'App/Views') . " does not exist.\n");
    exit(2);
}

/** Tokens without any meaning for the check. */
function isIgnorable(mixed $token): bool
{
    return is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
}

/** Text of a token. */
function text(mixed $token): string
{
    return is_array($token) ? $token[1] : $token;
}

/** Removes the ignorable tokens from the start and the end and the parentheses around the whole expression. */
function trimTokens(array $tokens): array
{
    while ($tokens !== [] && isIgnorable($tokens[0])) {
        array_shift($tokens);
    }
    while ($tokens !== [] && isIgnorable($tokens[count($tokens) - 1])) {
        array_pop($tokens);
    }
    if ($tokens !== [] && text($tokens[0]) === '(' && closingIndex($tokens, 0) === count($tokens) - 1) {
        return trimTokens(array_slice($tokens, 1, -1));
    }
    return array_values($tokens);
}

/** Index of the bracket closing the one at $open, or -1. */
function closingIndex(array $tokens, int $open): int
{
    $depth = 0;
    foreach (array_slice($tokens, $open, null, true) as $i => $token) {
        $t = text($token);
        if (in_array($t, ['(', '[', '{'], true) || (is_array($token) && $token[0] === T_CURLY_OPEN)) {
            $depth++;
        } elseif (in_array($t, [')', ']', '}'], true) && --$depth === 0) {
            return $i;
        }
    }
    return -1;
}

/** Splits the tokens by the operator(s) at the top level (outside of brackets). */
function splitTopLevel(array $tokens, array $operators): array
{
    $parts = [[]];
    $depth = 0;
    foreach ($tokens as $token) {
        $t = text($token);
        if (in_array($t, ['(', '[', '{'], true) || (is_array($token) && $token[0] === T_CURLY_OPEN)) {
            $depth++;
        } elseif (in_array($t, [')', ']', '}'], true)) {
            $depth--;
        } elseif ($depth === 0 && in_array($t, $operators, true)) {
            $parts[] = [];
            continue;
        }
        $parts[count($parts) - 1][] = $token;
    }
    return $parts;
}

/** Tells whether the tokens are the call name(...) of one of the functions, covering the whole expression. */
function isCallOf(array $tokens, array $names): bool
{
    $tokens = array_values(array_filter($tokens, fn($t) => !isIgnorable($t)));
    return count($tokens) >= 3 && is_array($tokens[0])
        && in_array(strtolower(ltrim($tokens[0][1], '\\')), $names, true)
        && text($tokens[1]) === '(' && closingIndex($tokens, 1) === count($tokens) - 1;
}

/** Tells whether the tokens are $variable->method(...) of one of the methods, covering the whole expression. */
function isMethodCall(array $tokens, string $variable, array $methods): bool
{
    $tokens = array_values(array_filter($tokens, fn($t) => !isIgnorable($t)));
    return count($tokens) >= 5 && text($tokens[0]) === $variable && is_array($tokens[1])
        && $tokens[1][0] === T_OBJECT_OPERATOR && in_array(text($tokens[2]), $methods, true)
        && text($tokens[3]) === '(' && closingIndex($tokens, 3) === count($tokens) - 1;
}

/** Tells whether a printed expression is safe (see the description at the top). */
function isSafe(array $tokens): bool
{
    $tokens = trimTokens($tokens);
    if ($tokens === []) {
        return true;
    }

    // Condition: $c ? a : b (only the branches are printed), $c ?: b (also the condition is printed)
    $question = splitTopLevel($tokens, ['?']);
    if (count($question) === 2) {
        $branches = splitTopLevel($question[1], [':']);
        if (trimTokens($branches[0]) === []) {
            return isSafe($question[0]) && isSafe($branches[1] ?? []);   // short ternary $a ?: $b
        }
        return count($branches) === 2 && isSafe($branches[0]) && isSafe($branches[1]);
    }
    if (count($question) > 2) {
        return false;   // nested conditions without parentheses
    }
    foreach ([['??'], ['.']] as $operators) {
        $parts = splitTopLevel($tokens, $operators);
        if (count($parts) > 1) {
            foreach ($parts as $part) {
                if (!isSafe($part)) {
                    return false;
                }
            }
            return true;
        }
    }

    $first = $tokens[0];
    $id = is_array($first) ? $first[0] : null;
    if (count($tokens) === 1 && in_array($id, [T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER], true)) {
        return true;    // a literal without variables
    }
    if (in_array($id, [T_INT_CAST, T_DOUBLE_CAST], true)) {
        return true;    // a number
    }
    if (count($tokens) === 1 && $id === T_VARIABLE && $first[1] === '$contentHTML') {
        return true;    // the content of the page in a layout, the views are checked separately
    }
    if (count($tokens) === 3 && in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STATIC], true)
        && is_array($tokens[1]) && $tokens[1][0] === T_DOUBLE_COLON
        && preg_match('/^[A-Z][A-Z0-9_]*$/', text($tokens[2]))) {
        return true;    // a class constant, e.g. App\Configuration::APP_NAME
    }
    if (isCallOf($tokens, ['e', 'htmlspecialchars'])) {
        return true;
    }
    if (isCallOf($tokens, ['nl2br'])) {
        $inner = array_values(array_filter($tokens, fn($t) => !isIgnorable($t)));
        return isCallOf(trimTokens(array_slice($inner, 2, -1)), ['e', 'htmlspecialchars']);
    }
    return isMethodCall($tokens, '$link', ['url', 'asset']) || isMethodCall($tokens, '$csrf', ['field', 'meta']);
}

/**
 * Finds the printed expressions in a PHP file: the content of <?= ... ?> and of the statements echo and print.
 *
 * @return array List of [line, tokens of the expression].
 */
function printedExpressions(string $content): array
{
    $tokens = token_get_all($content);
    $result = [];
    for ($i = 0, $count = count($tokens); $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token) || !in_array($token[0], [T_OPEN_TAG_WITH_ECHO, T_ECHO, T_PRINT], true)) {
            continue;
        }
        $line = $token[2];
        $expression = [];
        $depth = 0;
        for ($i++; $i < $count; $i++) {
            $t = text($tokens[$i]);
            if (in_array($t, ['(', '[', '{'], true) || (is_array($tokens[$i]) && $tokens[$i][0] === T_CURLY_OPEN)) {
                $depth++;
            } elseif (in_array($t, [')', ']', '}'], true)) {
                $depth--;
            }
            if ($depth < 0 || ($depth === 0 && $t === ';')
                || (is_array($tokens[$i]) && $tokens[$i][0] === T_CLOSE_TAG)) {
                break;
            }
            $expression[] = $tokens[$i];
        }
        $result[] = [$line, $expression];
    }
    return $result;
}

$problems = 0;
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    foreach (printedExpressions(file_get_contents($file->getPathname())) as [$line, $expression]) {
        $code = trim(implode('', array_map('text', $expression)));
        if (preg_match('~/\*\s*safe\s*\*/~', $code)) {
            continue;   // explicitly marked as safe
        }
        // Arguments of echo separated by commas are printed one after another
        foreach (splitTopLevel($expression, [',']) as $part) {
            if (!isSafe($part)) {
                $path = str_replace('\\', '/', $file->getPathname());
                echo "$path:$line: " . preg_replace('/\s+/', ' ', $code) . "\n";
                $problems++;
                break;
            }
        }
    }
}

if ($problems > 0) {
    echo "\n$problems unescaped value(s) found. Print values with e(), e.g. <?= e(\$post->getText()) ?>.\n";
    echo "The check is only a helper, it does not prove that the views are safe (see the description in the script).\n";
    exit(1);
}
echo "OK: no unescaped value found (the check is only a helper, see the description in the script).\n";
