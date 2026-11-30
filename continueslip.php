#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * continueslip — le continue dans un switch est un break.
 * Zero-dependency CLI. Reads tokens only. Does not execute the scanned project.
 */

const CONTINUESLIP_SKIP_DIRS = ['vendor', 'node_modules', '.git'];
const CONTINUESLIP_EXTS = ['php', 'phtml', 'inc'];
const CONTINUESLIP_RANK = ['low' => 1, 'medium' => 2, 'high' => 3];

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    exit(continueslip_main($argv));
}

function continueslip_main(array $argv): int
{
    $opts = continueslip_parse_args($argv);
    if ($opts['error'] !== null) {
        fwrite(STDERR, $opts['error'] . PHP_EOL);
        return 2;
    }
    if ($opts['help']) {
        fwrite(STDOUT, continueslip_help($opts['lang']));
        return 0;
    }
    if ($opts['self']) {
        return continueslip_self_test();
    }
    if ($opts['prove']) {
        return continueslip_prove($opts['lang'], continueslip_color($opts));
    }
    if ($opts['paths'] === []) {
        fwrite(STDERR, continueslip_t($opts['lang'], 'need-path') . PHP_EOL);
        return 2;
    }

    $findings = [];
    foreach ($opts['paths'] as $path) {
        if (!file_exists($path)) {
            fwrite(STDERR, continueslip_t($opts['lang'], 'not-found', ['path' => $path]) . PHP_EOL);
            return 2;
        }
        foreach (continueslip_collect($path) as $file) {
            $code = continueslip_read($file);
            if ($code === null) {
                fwrite(STDERR, continueslip_t($opts['lang'], 'unreadable', ['path' => $file]) . PHP_EOL);
                continue;
            }
            foreach (continueslip_analyze($code) as $finding) {
                $finding['file'] = $file;
                $findings[] = $finding;
            }
        }
    }

    $findings = continueslip_filter($findings, $opts['min'], $opts['ignore']);
    continueslip_emit($findings, $opts);

    return $findings === [] ? 0 : 1;
}

/**
 * @return array{
 *   help: bool, prove: bool, self: bool, json: bool, noColor: bool,
 *   lang: string, min: string, ignore: list<string>, paths: list<string>,
 *   error: ?string
 * }
 */
function continueslip_parse_args(array $argv): array
{
    $opts = [
        'help' => false,
        'prove' => false,
        'self' => false,
        'json' => false,
        'noColor' => false,
        'lang' => continueslip_default_lang(),
        'min' => 'high',
        'ignore' => [],
        'paths' => [],
        'error' => null,
    ];

    $count = count($argv);
    for ($i = 1; $i < $count; $i++) {
        $arg = $argv[$i];
        if ($arg === '--') {
            for ($j = $i + 1; $j < $count; $j++) {
                $opts['paths'][] = $argv[$j];
            }
            break;
        }
        if ($arg === '--help' || $arg === '-h') {
            $opts['help'] = true;
            continue;
        }
        if ($arg === '--prove') {
            $opts['prove'] = true;
            continue;
        }
        if ($arg === '--self-test') {
            $opts['self'] = true;
            continue;
        }
        if ($arg === '--json') {
            $opts['json'] = true;
            continue;
        }
        if ($arg === '--no-color') {
            $opts['noColor'] = true;
            continue;
        }
        if ($arg === '--lang' || str_starts_with($arg, '--lang=')) {
            $value = continueslip_opt_value($argv, $i, '--lang');
            if ($value === null || !in_array($value, ['fr', 'en'], true)) {
                $opts['error'] = 'lang: fr|en';
                return $opts;
            }
            $opts['lang'] = $value;
            continue;
        }
        if ($arg === '--min' || str_starts_with($arg, '--min=')) {
            $value = continueslip_opt_value($argv, $i, '--min');
            if ($value === null || !isset(CONTINUESLIP_RANK[$value])) {
                $opts['error'] = 'min: high|medium|low';
                return $opts;
            }
            $opts['min'] = $value;
            continue;
        }
        if ($arg === '--ignore' || str_starts_with($arg, '--ignore=')) {
            $value = continueslip_opt_value($argv, $i, '--ignore');
            if ($value === null) {
                $opts['error'] = 'ignore: rule,rule';
                return $opts;
            }
            foreach (explode(',', $value) as $rule) {
                $rule = trim($rule);
                if ($rule !== '') {
                    $opts['ignore'][] = $rule;
                }
            }
            continue;
        }
        if (str_starts_with($arg, '-')) {
            $opts['error'] = 'unknown option: ' . $arg;
            return $opts;
        }
        $opts['paths'][] = $arg;
    }

    return $opts;
}

function continueslip_opt_value(array $argv, int &$i, string $name): ?string
{
    $arg = $argv[$i];
    $prefix = $name . '=';
    if (str_starts_with($arg, $prefix)) {
        return substr($arg, strlen($prefix));
    }
    if ($arg === $name) {
        $i++;
        return $argv[$i] ?? null;
    }

    return null;
}

function continueslip_default_lang(): string
{
    $lang = getenv('LC_ALL') ?: getenv('LC_MESSAGES') ?: getenv('LANG') ?: '';
    $lang = strtolower((string) $lang);

    return str_starts_with($lang, 'fr') ? 'fr' : 'en';
}

/**
 * @return list<string>
 */
function continueslip_collect(string $path): array
{
    if (is_file($path)) {
        return [ $path ];
    }
    if (in_array(basename($path), CONTINUESLIP_SKIP_DIRS, true)) {
        return [];
    }

    $out = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || !$file->isFile()) {
            continue;
        }
        $full = $file->getPathname();
        $parts = preg_split('#[\\\\/]#', $full) ?: [];
        $skip = false;
        foreach ($parts as $part) {
            if (in_array($part, CONTINUESLIP_SKIP_DIRS, true)) {
                $skip = true;
                break;
            }
        }
        if ($skip) {
            continue;
        }
        $ext = strtolower($file->getExtension());
        if (!in_array($ext, CONTINUESLIP_EXTS, true)) {
            continue;
        }
        $out[] = $full;
    }
    sort($out);

    return $out;
}

function continueslip_read(string $path): ?string
{
    if (!is_readable($path)) {
        return null;
    }
    $size = filesize($path);
    if ($size !== false && $size > 2_000_000) {
        return null;
    }
    $code = file_get_contents($path);
    if ($code === false || str_contains($code, "\0")) {
        return null;
    }

    return $code;
}

/**
 * @return list<array{
 *   rule: string, severity: string, line: int, snippet: string,
 *   writtenLevel: int, fixKind: string, fixLevel: int, loop: string, loopLine: int
 * }>
 */
function continueslip_analyze(string $code): array
{
    $tokens = token_get_all($code);
    $lines = preg_split('/\R/', $code) ?: [];
    $frames = [['structs' => [], 'endBrace' => null]];
    $findings = [];
    $brace = 0;
    $pending = null;
    $fnPending = false;
    $awaitDoWhile = false;
    $skippingDoWhile = false;
    $doWhileParens = 0;
    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        $id = is_array($token) ? $token[0] : null;
        $text = is_array($token) ? $token[1] : $token;

        if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT) {
            continue;
        }
        if ($id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
            $brace++;
            continue;
        }
        if ($skippingDoWhile) {
            if ($text === '(') {
                $doWhileParens++;
            } elseif ($text === ')' && $doWhileParens > 0) {
                $doWhileParens--;
            } elseif ($text === ';' && $doWhileParens === 0) {
                $skippingDoWhile = false;
            }
            continue;
        }
        if ($awaitDoWhile) {
            $awaitDoWhile = false;
            if ($id === T_WHILE) {
                $skippingDoWhile = true;
                $doWhileParens = 0;
                continue;
            }
        }
        if ($pending !== null && $pending['headerDone'] && $text !== '{' && $text !== ':') {
            $pending = null;
            $i--;
            continue;
        }
        if ($text === '(') {
            if ($pending !== null && !$pending['headerDone']) {
                $pending['parens']++;
            }
            continue;
        }
        if ($text === ')') {
            if ($pending !== null && !$pending['headerDone'] && $pending['parens'] > 0) {
                $pending['parens']--;
                if ($pending['parens'] === 0) {
                    $pending['headerDone'] = true;
                }
            }
            continue;
        }
        if ($text === '{') {
            $brace++;
            if ($pending !== null && $pending['headerDone']) {
                continueslip_push_struct($frames, [
                    'kind' => $pending['kind'],
                    'kw' => $pending['kw'],
                    'line' => $pending['line'],
                    'style' => 'brace',
                    'bodyBrace' => $brace,
                ]);
                $pending = null;
            } elseif ($fnPending) {
                $frames[] = ['structs' => [], 'endBrace' => $brace];
                $fnPending = false;
            }
            continue;
        }
        if ($text === '}') {
            $guard = 0;
            while ($guard++ < 64) {
                $fi = array_key_last($frames);
                $structs = $frames[$fi]['structs'];
                if ($structs !== []) {
                    $top = $structs[array_key_last($structs)];
                    if ($top['style'] === 'brace' && $top['bodyBrace'] === $brace) {
                        array_pop($structs);
                        $frames[$fi]['structs'] = $structs;
                        if ($top['kw'] === 'do') {
                            $awaitDoWhile = true;
                        }
                        continue;
                    }
                }
                if (count($frames) > 1 && $frames[$fi]['endBrace'] === $brace) {
                    array_pop($frames);
                    continue;
                }
                break;
            }
            $brace--;
            if ($brace < 0) {
                $brace = 0;
            }
            continue;
        }
        if ($text === ':') {
            if ($pending !== null && $pending['headerDone']) {
                continueslip_push_struct($frames, [
                    'kind' => $pending['kind'],
                    'kw' => $pending['kw'],
                    'line' => $pending['line'],
                    'style' => 'alt',
                    'bodyBrace' => null,
                ]);
                $pending = null;
            }
            continue;
        }
        if ($text === ';' && $fnPending) {
            $fnPending = false;
            continue;
        }
        if ($id === T_FUNCTION) {
            $fnPending = true;
            continue;
        }
        if ($id === T_CONTINUE) {
            $parsed = continueslip_continue_level($tokens, $i);
            if ($parsed !== null) {
                $lineNo = (int) $token[2];
                $snippet = trim((string) ($lines[$lineNo - 1] ?? ''));
                if (!str_contains($snippet, 'continueslip:ignore')) {
                    $finding = continueslip_judge(
                        $frames[array_key_last($frames)]['structs'],
                        $parsed,
                        $lineNo,
                        $snippet
                    );
                    if ($finding !== null) {
                        $findings[] = $finding;
                    }
                }
            }
            continue;
        }

        $kw = continueslip_loop_keyword($id);
        if ($kw !== null) {
            $lineNo = (int) $token[2];
            if ($kw === 'do') {
                $pending = [
                    'kind' => 'loop',
                    'kw' => 'do',
                    'line' => $lineNo,
                    'parens' => 0,
                    'headerDone' => true,
                ];
            } else {
                $pending = [
                    'kind' => $kw === 'switch' ? 'switch' : 'loop',
                    'kw' => $kw,
                    'line' => $lineNo,
                    'parens' => 0,
                    'headerDone' => false,
                ];
            }
            continue;
        }

        $endKw = continueslip_end_keyword($id);
        if ($endKw !== null) {
            $fi = array_key_last($frames);
            $structs = $frames[$fi]['structs'];
            if ($structs !== []) {
                $top = $structs[array_key_last($structs)];
                if ($top['style'] === 'alt' && $top['kw'] === $endKw) {
                    array_pop($structs);
                    $frames[$fi]['structs'] = $structs;
                }
            }
        }
    }

    return $findings;
}

/**
 * @param list<array{kind: string, kw: string, line: int, style: string, bodyBrace: ?int}> $structs
 * @return array{
 *   rule: string, severity: string, line: int, snippet: string,
 *   writtenLevel: int, fixKind: string, fixLevel: int, loop: string, loopLine: int
 * }|null
 */
function continueslip_judge(array $structs, int $level, int $line, string $snippet): ?array
{
    $base = [
        'line' => $line,
        'snippet' => $snippet,
        'writtenLevel' => $level,
        'loop' => '',
        'loopLine' => 0,
        'fixKind' => 'break',
        'fixLevel' => 1,
    ];
    if ($level < 1) {
        return array_merge($base, [
            'rule' => 'continue-level',
            'severity' => 'medium',
            'fixKind' => 'break',
            'fixLevel' => 1,
        ]);
    }
    $depth = count($structs);
    if ($level > $depth) {
        return null;
    }
    $targetIndex = $depth - $level;
    $target = $structs[$targetIndex];
    if ($target['kind'] !== 'switch') {
        return null;
    }

    $loopIndex = null;
    for ($k = $targetIndex - 1; $k >= 0; $k--) {
        if ($structs[$k]['kind'] === 'loop') {
            $loopIndex = $k;
            break;
        }
    }
    if ($loopIndex === null) {
        return array_merge($base, [
            'rule' => 'switch-break',
            'severity' => 'medium',
            'fixKind' => 'break',
            'fixLevel' => $level,
        ]);
    }

    return array_merge($base, [
        'rule' => 'switch-continue',
        'severity' => 'high',
        'fixKind' => 'continue',
        'fixLevel' => $depth - $loopIndex,
        'loop' => $structs[$loopIndex]['kw'],
        'loopLine' => $structs[$loopIndex]['line'],
    ]);
}

/**
 * @param array<int, array{structs: list<array<string, mixed>>, endBrace: ?int}> $frames
 * @param array{kind: string, kw: string, line: int, style: string, bodyBrace: ?int} $struct
 */
function continueslip_push_struct(array &$frames, array $struct): void
{
    $fi = array_key_last($frames);
    $frames[$fi]['structs'][] = $struct;
}

function continueslip_continue_level(array $tokens, int $index): ?int
{
    $count = count($tokens);
    $j = $index + 1;
    while ($j < $count && continueslip_ignorable($tokens[$j])) {
        $j++;
    }
    if ($j >= $count) {
        return 1;
    }
    $token = $tokens[$j];
    if (is_array($token) && $token[0] === T_LNUMBER && preg_match('/^\d+$/', $token[1]) === 1) {
        return (int) $token[1];
    }
    if ($token === '(') {
        $j++;
        while ($j < $count && continueslip_ignorable($tokens[$j])) {
            $j++;
        }
        if ($j >= $count || !is_array($tokens[$j]) || $tokens[$j][0] !== T_LNUMBER) {
            return null;
        }
        if (preg_match('/^\d+$/', $tokens[$j][1]) !== 1) {
            return null;
        }
        $level = (int) $tokens[$j][1];
        $j++;
        while ($j < $count && continueslip_ignorable($tokens[$j])) {
            $j++;
        }
        if ($j < $count && $tokens[$j] === ')') {
            return $level;
        }

        return null;
    }
    if ($token === ';' || $token === '}' || $token === ':' || $token === ',' || $token === ')') {
        return 1;
    }
    if (is_array($token)) {
        return null;
    }

    return 1;
}

function continueslip_ignorable(mixed $token): bool
{
    return is_array($token) && ($token[0] === T_WHITESPACE || $token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT);
}

function continueslip_loop_keyword(?int $id): ?string
{
    return match ($id) {
        T_FOREACH => 'foreach',
        T_FOR => 'for',
        T_WHILE => 'while',
        T_DO => 'do',
        T_SWITCH => 'switch',
        default => null,
    };
}

function continueslip_end_keyword(?int $id): ?string
{
    return match ($id) {
        T_ENDFOREACH => 'foreach',
        T_ENDFOR => 'for',
        T_ENDWHILE => 'while',
        T_ENDSWITCH => 'switch',
        default => null,
    };
}

/**
 * @param list<array<string, mixed>> $findings
 * @param list<string> $ignore
 * @return list<array<string, mixed>>
 */
function continueslip_filter(array $findings, string $min, array $ignore): array
{
    $floor = CONTINUESLIP_RANK[$min];
    $out = [];
    foreach ($findings as $finding) {
        if (in_array($finding['rule'], $ignore, true)) {
            continue;
        }
        $rank = CONTINUESLIP_RANK[$finding['severity']] ?? 0;
        if ($rank >= $floor) {
            $out[] = $finding;
        }
    }

    return $out;
}

function continueslip_fix_text(array $finding): string
{
    if ($finding['rule'] === 'continue-level') {
        return 'continue 1';
    }
    if ($finding['fixKind'] === 'break') {
        return $finding['fixLevel'] === 1 ? 'break' : 'break ' . $finding['fixLevel'];
    }

    return 'continue ' . $finding['fixLevel'];
}

function continueslip_written(array $finding): string
{
    $level = (int) $finding['writtenLevel'];

    return $level === 1 ? 'continue' : 'continue ' . $level;
}

/**
 * @param array<string, mixed> $finding
 */
function continueslip_detail(string $lang, array $finding): string
{
    $written = continueslip_written($finding);
    if ($finding['rule'] === 'switch-continue') {
        return continueslip_t($lang, 'switch-continue-detail', ['written' => $written]);
    }
    if ($finding['rule'] === 'switch-break') {
        return continueslip_t($lang, 'switch-break-detail', ['written' => $written]);
    }

    return continueslip_t($lang, 'continue-level-detail', ['written' => $written]);
}

/**
 * @param array<string, mixed> $finding
 */
function continueslip_fix_line(string $lang, array $finding): string
{
    $fix = continueslip_fix_text($finding);
    if ($finding['rule'] === 'switch-continue') {
        return continueslip_t($lang, 'switch-continue-fix', [
            'loop' => (string) $finding['loop'],
            'loopLine' => (string) $finding['loopLine'],
            'fix' => $fix,
        ]);
    }
    if ($finding['rule'] === 'switch-break') {
        return continueslip_t($lang, 'switch-break-fix', ['fix' => $fix]);
    }

    return continueslip_t($lang, 'continue-level-fix');
}

/**
 * @param list<array<string, mixed>> $findings
 * @param array<string, mixed> $opts
 */
function continueslip_emit(array $findings, array $opts): void
{
    if ($opts['json']) {
        $rows = [];
        foreach ($findings as $finding) {
            $rows[] = [
                'file' => continueslip_display_path((string) $finding['file']),
                'line' => $finding['line'],
                'rule' => $finding['rule'],
                'severity' => $finding['severity'],
                'message' => continueslip_detail($opts['lang'], $finding),
                'fix' => continueslip_fix_text($finding),
                'fix_detail' => continueslip_fix_line($opts['lang'], $finding),
            ];
        }
        fwrite(STDOUT, json_encode([
            'tool' => 'continueslip',
            'php' => PHP_VERSION,
            'min' => $opts['min'],
            'count' => count($rows),
            'findings' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);
        return;
    }

    $color = continueslip_color($opts);
    fwrite(STDOUT, continueslip_paint($color, '1', continueslip_t($opts['lang'], 'title')) . PHP_EOL);
    if ($findings === []) {
        fwrite(STDOUT, PHP_EOL . continueslip_t($opts['lang'], 'clean') . PHP_EOL);
        return;
    }

    $grouped = [];
    foreach ($findings as $finding) {
        $grouped[(string) $finding['file']][] = $finding;
    }
    foreach ($grouped as $file => $rows) {
        fwrite(STDOUT, PHP_EOL . continueslip_display_path($file) . PHP_EOL);
        foreach ($rows as $finding) {
            $sev = strtoupper((string) $finding['severity']);
            $sevPaint = $finding['severity'] === 'high' ? '31' : '33';
            $head = sprintf(
                '  %s  %-16s %4d  %s',
                continueslip_paint($color, $sevPaint, str_pad($sev, 6)),
                $finding['rule'],
                $finding['line'],
                $finding['snippet']
            );
            fwrite(STDOUT, $head . PHP_EOL);
            fwrite(STDOUT, '          ' . continueslip_detail($opts['lang'], $finding) . PHP_EOL);
            fwrite(STDOUT, '          → ' . continueslip_fix_line($opts['lang'], $finding) . PHP_EOL);
        }
    }
    fwrite(STDOUT, PHP_EOL . continueslip_t($opts['lang'], 'summary', ['count' => (string) count($findings)]) . PHP_EOL);
}

function continueslip_color(array $opts): bool
{
    if ($opts['noColor'] || $opts['json']) {
        return false;
    }
    if (getenv('NO_COLOR') !== false && getenv('NO_COLOR') !== '') {
        return false;
    }

    return function_exists('stream_isatty') && stream_isatty(STDOUT);
}

function continueslip_paint(bool $on, string $code, string $text): string
{
    if (!$on) {
        return $text;
    }

    return "\033[" . $code . 'm' . $text . "\033[0m";
}

function continueslip_display_path(string $path): string
{
    $cwd = getcwd();
    if (is_string($cwd) && $cwd !== '') {
        $prefix = rtrim($cwd, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (str_starts_with($path, $prefix)) {
            return substr($path, strlen($prefix));
        }
    }

    return $path;
}

function continueslip_prove(string $lang, bool $color): int
{
    $loose = continueslip_run_sample('continue;');
    $fixed = continueslip_run_sample('continue 2;');
    $looseOut = trim($loose[1]);
    $fixedOut = trim($fixed[1]);
    $ok = $loose[0] === 0
        && $fixed[0] === 0
        && $looseOut === '["ok","banned","ok2"]'
        && $fixedOut === '["ok","ok2"]';

    $warning = '';
    if (str_contains($loose[2], 'targeting switch')) {
        $warning = 'Warning: "continue" targeting switch is equivalent to "break". Did you mean to use "continue 2"?';
    }

    $title = continueslip_t($lang, 'prove-title', ['php' => PHP_VERSION]);
    fwrite(STDOUT, continueslip_paint($color, '1', $title) . PHP_EOL . PHP_EOL);
    fwrite(STDOUT, continueslip_t($lang, 'prove-code') . PHP_EOL . PHP_EOL);
    if ($warning !== '') {
        fwrite(STDOUT, $warning . PHP_EOL . PHP_EOL);
    }
    fwrite(STDOUT, '  continue    → ' . $looseOut . PHP_EOL);
    fwrite(STDOUT, '  continue 2  → ' . $fixedOut . PHP_EOL . PHP_EOL);
    fwrite(STDOUT, continueslip_t($lang, $ok ? 'prove-ok' : 'prove-bad') . PHP_EOL);

    return $ok ? 0 : 1;
}

/**
 * @return array{0: int, 1: string, 2: string}
 */
function continueslip_run_sample(string $jump): array
{
    $code = <<<'PHP'
$sent = [];
foreach (['ok', 'banned', 'ok2'] as $user) {
    switch ($user) {
        case 'banned':
            __JUMP__
    }
    $sent[] = $user;
}
echo json_encode($sent), PHP_EOL;
PHP;
    $code = str_replace('__JUMP__', $jump, $code);
    $file = tempnam(sys_get_temp_dir(), 'continueslip');
    if ($file === false) {
        return [2, '', 'tempnam failed'];
    }
    $phpFile = $file . '.php';
    file_put_contents($phpFile, "<?php\n" . $code);
    $result = continueslip_proc([
        PHP_BINARY,
        '-d', 'display_errors=stderr',
        '-d', 'error_reporting=E_ALL',
        $phpFile,
    ]);
    @unlink($phpFile);
    @unlink($file);

    return $result;
}

/**
 * @param list<string> $command
 * @return array{0: int, 1: string, 2: string}
 */
function continueslip_proc(array $command): array
{
    $proc = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($proc)) {
        return [2, '', 'proc_open failed'];
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($proc), $stdout === false ? '' : $stdout, $stderr === false ? '' : $stderr];
}

function continueslip_self_test(): int
{
    $failures = [];
    $fail = static function (string $message) use (&$failures): void {
        $failures[] = $message;
        fwrite(STDERR, 'FAIL ' . $message . PHP_EOL);
    };

    $root = __DIR__;
    $buggy = $root . '/examples/buggy.php';
    $safe = $root . '/examples/safe.php';
    $fixed = $root . '/examples/fixed.php';
    $medium = $root . '/examples/medium.php';
    $vendor = $root . '/examples/vendor/trap.php';

    continueslip_expect_exact($buggy, 'high', [
        '12 switch-continue high continue 2',
        '33 switch-continue high continue 2',
        '50 switch-continue high continue 2',
        '70 switch-continue high continue 2',
        '92 switch-continue high continue 3',
        '115 switch-continue high continue 2',
        '137 switch-continue high continue 2',
    ], $fail);
    continueslip_expect_exact($medium, 'medium', [
        '9 switch-break medium break',
        '21 switch-break medium break',
    ], $fail);
    continueslip_expect_exact($medium, 'high', [], $fail);

    $safeFindings = continueslip_analyze((string) file_get_contents($safe));
    if ($safeFindings !== []) {
        $fail('safe.php flagged ' . continueslip_dump($safeFindings));
    }
    $fixedFindings = continueslip_analyze((string) file_get_contents($fixed));
    if ($fixedFindings !== []) {
        $fail('fixed.php flagged ' . continueslip_dump($fixedFindings));
    }
    $selfFindings = continueslip_analyze((string) file_get_contents(__FILE__));
    if ($selfFindings !== []) {
        $fail('scanner flagged itself ' . continueslip_dump($selfFindings));
    }

    $dirFindings = [];
    foreach (continueslip_collect($root . '/examples') as $file) {
        if (str_contains($file, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
            $fail('vendor walked: ' . $file);
        }
        foreach (continueslip_analyze((string) file_get_contents($file)) as $finding) {
            $finding['file'] = $file;
            $dirFindings[] = $finding;
        }
    }
    $dirHigh = continueslip_filter($dirFindings, 'high', []);
    $buggyHigh = continueslip_filter(
        array_map(static function (array $finding) use ($buggy): array {
            $finding['file'] = $buggy;
            return $finding;
        }, continueslip_analyze((string) file_get_contents($buggy))),
        'high',
        []
    );
    if (count($dirHigh) !== count($buggyHigh)) {
        $fail('examples/ high count ' . count($dirHigh) . ' != buggy ' . count($buggyHigh));
    }

    $directVendor = continueslip_analyze((string) file_get_contents($vendor));
    if (count($directVendor) !== 1 || $directVendor[0]['rule'] !== 'switch-continue') {
        $fail('explicit vendor file should still scan, got ' . continueslip_dump($directVendor));
    }

    continueslip_expect_snippets($fail);

    $proofLoose = continueslip_run_sample('continue;');
    $proofFixed = continueslip_run_sample('continue 2;');
    if (trim($proofLoose[1]) !== '["ok","banned","ok2"]') {
        $fail('proof continue stdout ' . trim($proofLoose[1]));
    }
    if (!str_contains($proofLoose[2], 'targeting switch')) {
        $fail('proof continue missing warning: ' . $proofLoose[2]);
    }
    if (trim($proofFixed[1]) !== '["ok","ok2"]') {
        $fail('proof continue 2 stdout ' . trim($proofFixed[1]));
    }
    if (str_contains($proofFixed[2], 'Warning')) {
        $fail('continue 2 warned: ' . $proofFixed[2]);
    }

    [$fixedCode, $fixedOut, $fixedErr] = continueslip_proc([PHP_BINARY, $fixed]);
    if ($fixedCode !== 0 || trim($fixedOut) !== '["ok","ok2"]') {
        $fail('examples/fixed.php output ' . trim($fixedOut) . ' err ' . $fixedErr);
    }

    [$bugCode, $bugOut, $bugErr] = continueslip_proc([PHP_BINARY, __FILE__, '--no-color', '--lang=en', $buggy]);
    if ($bugCode !== 1 || !str_contains($bugOut, 'switch-continue') || $bugErr !== '') {
        $fail('cli buggy exit ' . $bugCode . ' err ' . $bugErr);
    }
    [$safeCode] = continueslip_proc([PHP_BINARY, __FILE__, '--no-color', $safe]);
    if ($safeCode !== 0) {
        $fail('cli safe exit ' . $safeCode);
    }
    [$medCode] = continueslip_proc([PHP_BINARY, __FILE__, '--no-color', $medium]);
    if ($medCode !== 0) {
        $fail('cli medium default exit ' . $medCode);
    }
    [$medAll, $medOut] = continueslip_proc([PHP_BINARY, __FILE__, '--no-color', '--min=medium', $medium]);
    if ($medAll !== 1 || !str_contains($medOut, 'switch-break')) {
        $fail('cli medium --min=medium exit ' . $medAll);
    }
    [$ignoredCode] = continueslip_proc([PHP_BINARY, __FILE__, '--no-color', '--ignore=switch-continue', $buggy]);
    if ($ignoredCode !== 0) {
        $fail('cli ignore exit ' . $ignoredCode);
    }
    [$jsonCode, $jsonOut] = continueslip_proc([PHP_BINARY, __FILE__, '--json', '--no-color', $buggy]);
    $json = json_decode($jsonOut, true);
    if ($jsonCode !== 1 || !is_array($json) || ($json['count'] ?? -1) !== count($buggyHigh)) {
        $fail('json count ' . ($json['count'] ?? 'null'));
    }
    [$frCode, $frOut] = continueslip_proc([PHP_BINARY, __FILE__, '--no-color', '--lang=fr', $buggy]);
    if ($frCode !== 1 || !str_contains($frOut, 'vise le switch')) {
        $fail('lang fr missing detail');
    }
    [$proveCode, $proveOut] = continueslip_proc([PHP_BINARY, __FILE__, '--prove', '--no-color', '--lang=en']);
    if ($proveCode !== 0 || !str_contains($proveOut, '["ok","banned","ok2"]') || !str_contains($proveOut, '["ok","ok2"]')) {
        $fail('prove exit ' . $proveCode);
    }
    [$helpCode] = continueslip_proc([PHP_BINARY, __FILE__, '--help']);
    if ($helpCode !== 0) {
        $fail('help exit ' . $helpCode);
    }
    [$usageCode] = continueslip_proc([PHP_BINARY, __FILE__]);
    if ($usageCode !== 2) {
        $fail('usage exit ' . $usageCode);
    }
    [$badCode] = continueslip_proc([PHP_BINARY, __FILE__, '--nope']);
    if ($badCode !== 2) {
        $fail('unknown option exit ' . $badCode);
    }

    if ($failures !== []) {
        fwrite(STDERR, count($failures) . " failure(s)\n");
        return 1;
    }
    fwrite(STDOUT, "continueslip: self-test ok\n");

    return 0;
}

function continueslip_expect_exact(string $path, string $min, array $want, callable $fail): void
{
    $findings = continueslip_filter(continueslip_analyze((string) file_get_contents($path)), $min, []);
    $got = [];
    foreach ($findings as $finding) {
        $got[] = $finding['line'] . ' ' . $finding['rule'] . ' ' . $finding['severity'] . ' ' . continueslip_fix_text($finding);
    }
    if ($got !== $want) {
        $fail($path . ' [' . $min . "]\n  got:  " . implode(' | ', $got) . "\n  want: " . implode(' | ', $want));
    }
}

function continueslip_expect_snippets(callable $fail): void
{
    $cases = [
        'interpolation' => [
            <<<'PHP'
<?php
$s = "{$b}";
foreach ($a as $b) {
    switch ($b) {
        case 1:
            continue;
    }
}
PHP,
            ['6 switch-continue high continue 2'],
        ],
        'over-level' => [
            <<<'PHP'
<?php
foreach ($a as $b) {
    switch ($b) {
        case 1:
            continue 5;
    }
}
PHP,
            [],
        ],
        'comment-and-string' => [
            <<<'PHP'
<?php
foreach ($a as $b) {
    switch ($b) {
        case 1:
            // continue;
            $s = "continue;";
            break;
    }
}
PHP,
            [],
        ],
        'inner-loop' => [
            <<<'PHP'
<?php
switch ($mode) {
    case 'all':
        foreach ($rows as $row) {
            if ($row === 'skip') {
                continue;
            }
        }
        break;
}
PHP,
            [],
        ],
        'continue-zero' => [
            <<<'PHP'
<?php
switch ($n) {
    case 0:
        continue 0;
}
PHP,
            ['4 continue-level medium continue 1'],
        ],
        'nested-switch' => [
            <<<'PHP'
<?php
foreach ($items as $item) {
    switch ($item) {
        case 'x':
            switch ($item) {
                case 'x':
                    continue 2;
            }
    }
}
PHP,
            ['7 switch-continue high continue 3'],
        ],
        'closure' => [
            <<<'PHP'
<?php
foreach ($rows as $row) {
    $fn = function () use ($row) {
        switch ($row) {
            case 'skip':
                continue;
        }
    };
}
PHP,
            ['6 switch-break medium break'],
        ],
        'crlf' => [
            "<?php\r\nforeach (\$a as \$b) {\r\n    switch (\$b) {\r\n        case 1:\r\n            continue;\r\n    }\r\n}\r\n",
            ['5 switch-continue high continue 2'],
        ],
        'alt' => [
            <<<'PHP'
<?php
foreach ($users as $user):
    switch ($user):
        case 'banned':
            continue;
    endswitch;
endforeach;
PHP,
            ['5 switch-continue high continue 2'],
        ],
        'do-while' => [
            <<<'PHP'
<?php
do {
    switch ($user) {
        case 'banned':
            continue;
    }
} while ($again);
PHP,
            ['5 switch-continue high continue 2'],
        ],
        'paren-level' => [
            <<<'PHP'
<?php
foreach ($users as $user) {
    switch ($user) {
        case 'banned':
            continue (2);
    }
}
PHP,
            [],
        ],
    ];

    foreach ($cases as $name => [$code, $want]) {
        $got = [];
        foreach (continueslip_analyze($code) as $finding) {
            $got[] = $finding['line'] . ' ' . $finding['rule'] . ' ' . $finding['severity'] . ' ' . continueslip_fix_text($finding);
        }
        if ($got !== $want) {
            $fail($name . "\n  got:  " . implode(' | ', $got) . "\n  want: " . implode(' | ', $want));
        }
    }
}

/**
 * @param list<array<string, mixed>> $findings
 */
function continueslip_dump(array $findings): string
{
    $parts = [];
    foreach ($findings as $finding) {
        $parts[] = ($finding['line'] ?? '?') . ':' . $finding['rule'] . ':' . continueslip_fix_text($finding);
    }

    return implode(', ', $parts);
}

function continueslip_help(string $lang): string
{
    return continueslip_t($lang, 'help');
}

function continueslip_t(string $lang, string $key, array $vars = []): string
{
    $catalog = continueslip_catalog();
    $text = $catalog[$lang][$key] ?? $catalog['en'][$key] ?? $key;
    foreach ($vars as $name => $value) {
        $text = str_replace('{' . $name . '}', (string) $value, $text);
    }

    return $text;
}

/**
 * @return array<string, array<string, string>>
 */
function continueslip_catalog(): array
{
    return [
        'fr' => [
            'title' => 'continueslip — le continue qui ne saute pas la boucle',
            'need-path' => 'Indique un fichier ou un dossier, ou lance --prove.',
            'not-found' => 'Introuvable : {path}',
            'unreadable' => 'Illisible : {path}',
            'clean' => 'Aucun continue ne vise un switch.',
            'summary' => '{count} finding(s). Code de sortie 1.',
            'switch-continue-detail' => '{written} vise le switch, pas la boucle. PHP le traite comme un break : le code placé après le switch tourne encore.',
            'switch-continue-fix' => 'Pour sauter cette itération de {loop} (ligne {loopLine}) : {fix}.',
            'switch-break-detail' => '{written} dans un switch équivaut à break. Il n\'y a pas de boucle autour, dans cette fonction.',
            'switch-break-fix' => 'Écris {fix}. Même effet, et le warning disparaît.',
            'continue-level-detail' => '{written} n\'est pas un niveau valide. continue 0 est une erreur fatale.',
            'continue-level-fix' => 'Écris break, ou continue avec un entier ≥ 1.',
            'prove-title' => 'Preuve, sur ce PHP {php}',
            'prove-code' => "  foreach (['ok', 'banned', 'ok2'] as \$user) {\n      switch (\$user) {\n          case 'banned':\n              continue;\n      }\n      \$sent[] = \$user;\n  }",
            'prove-ok' => 'banned est dans la liste. continue 2 le retire. Le continue seul n\'a pas sauté la boucle.',
            'prove-bad' => 'Ce PHP ne reproduit pas le bug attendu. Résultat ci-dessus.',
            'help' => <<<'TXT'
continueslip — le continue qui ne saute pas la boucle

Usage :
  php continueslip.php --prove
  php continueslip.php --self-test
  php continueslip.php [options] <fichier-ou-dossier>...

Options :
  --lang=fr|en     Langue des messages (défaut : en, ou fr si LANG commence par fr)
  --json           Sortie JSON
  --min=high       Seuil : high (défaut), medium, low
  --ignore=regle   Tait des règles, séparées par des virgules
  --no-color       Pas d'ANSI
  --prove          Montre le bug sur ce PHP
  --self-test      Joue les fixtures du dépôt
  -h, --help

Code de sortie : 0 rien à signaler, 1 finding, 2 usage.
Une ligne avec le commentaire continueslip:ignore est sautée.
Dossiers ignorés : vendor/, node_modules/, .git/.

TXT,
        ],
        'en' => [
            'title' => 'continueslip — the continue that does not skip the loop',
            'need-path' => 'Give a file or directory, or run --prove.',
            'not-found' => 'Not found: {path}',
            'unreadable' => 'Unreadable: {path}',
            'clean' => 'No continue targets a switch.',
            'summary' => '{count} finding(s). Exit code 1.',
            'switch-continue-detail' => '{written} targets the switch, not the loop. PHP treats it as break, so code after the switch still runs.',
            'switch-continue-fix' => 'To skip this {loop} iteration (line {loopLine}): {fix}.',
            'switch-break-detail' => '{written} inside a switch is a break. There is no surrounding loop in this function.',
            'switch-break-fix' => 'Write {fix}. Same effect, and the warning goes away.',
            'continue-level-detail' => '{written} is not a valid level. continue 0 is a fatal error.',
            'continue-level-fix' => 'Write break, or continue with an integer ≥ 1.',
            'prove-title' => 'Proof, on this PHP {php}',
            'prove-code' => "  foreach (['ok', 'banned', 'ok2'] as \$user) {\n      switch (\$user) {\n          case 'banned':\n              continue;\n      }\n      \$sent[] = \$user;\n  }",
            'prove-ok' => 'banned is still in the list. continue 2 removes it. A bare continue did not skip the loop.',
            'prove-bad' => 'This PHP does not reproduce the expected bug. See the result above.',
            'help' => <<<'TXT'
continueslip — the continue that does not skip the loop

Usage:
  php continueslip.php --prove
  php continueslip.php --self-test
  php continueslip.php [options] <file-or-directory>...

Options:
  --lang=fr|en     Message language (default: en, or fr when LANG starts with fr)
  --json           JSON output
  --min=high       Threshold: high (default), medium, low
  --ignore=rule    Comma-separated rules to silence
  --no-color       No ANSI
  --prove          Show the bug on this PHP
  --self-test      Run the repository fixtures
  -h, --help

Exit code: 0 clean, 1 finding, 2 usage.
A line with the comment continueslip:ignore is skipped.
Ignored directories: vendor/, node_modules/, .git/.

TXT,
        ],
    ];
}
