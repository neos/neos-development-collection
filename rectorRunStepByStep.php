<?php

declare(strict_types=1);

/**
 * Execute command and return Exit-Code, stdout und stderr.
 *
 * @param list<string>          $command
 * @param array<string, string> $extraEnv
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function run(array $command, array $extraEnv = []): array
{
    $env = array_merge(getenv(), $extraEnv);

    $process = proc_open(
        $command,
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        $env,
    );

    if (!is_resource($process)) {
        die('could not execute: ' . implode(' ', $command));
    }

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [
        'exitCode' => proc_close($process),
        'stdout'   => (string) $stdout,
        'stderr'   => (string) $stderr,
    ];
}


/**
 * Liefert die geänderten Dateien laut `git status --porcelain`.
 *
 * @return list<string>
 */
function changedFiles(): array
{
    $result = run(['git', 'status', '--porcelain']);

    return array_values(array_filter(explode("\n", $result['stdout'])));
}


/**
 * Baut die Commit-Message für ein Level.
 *
 * @param array<string, int> $rules
 */
function buildCommitMessage(string $title, array $rules, int $fileCount): string
{
    $lines   = [];
    $lines[] = 'RECTOR - ' . $title;
    $lines[] = '';
    $lines[] = "applied rules";
    $lines[] = '';

    if ($rules === []) {
        $lines[] = '- (no rules in result)';
    }

    foreach ($rules as $rule => $count) {
        $lines[] = '- ' . $rule . " ({$count}x)";
    }

    $lines[] = '';
    $lines[] = "changed files: {$fileCount}";

    return implode("\n", $lines) . "\n";
}


/**
 * Zählt, wie oft jede Rector-Regel angewendet wurde.
 * Ergebnis ist absteigend nach Häufigkeit sortiert.
 *
 * @return array<string, int>  Regel-Klasse => Anzahl
 */
function appliedRules(array $rectorOutput): array
{
    $counts = [];

    foreach ($rectorOutput['file_diffs'] ?? [] as $fileDiff) {
        foreach ($fileDiff['applied_rectors'] ?? [] as $rule) {
            $counts[$rule] = ($counts[$rule] ?? 0) + 1;
        }
    }

    uksort($counts, fn (string $a, string $b) => [$counts[$b], $a] <=> [$counts[$a], $b]);

    return $counts;
}


function executeStep(string $title, array $envVars) {
    echo '--- rector ' . $title . ' --- ' . PHP_EOL;
    foreach ($envVars as $name => $value) {
        echo ' - ' . $name . ' = ' . json_encode($value) . PHP_EOL;
    }

    // rector
    $result = run(
        [
            '../../bin/rector', 'process',
            "--config=rectorStepConfig.php",
            '--output-format=json',
            '--no-progress-bar',
            '--clear-cache',
        ],
        $envVars
    );

    // cs fixer
    run([
        '../../bin/php-cs-fixer', 'fix'
    ]);

    $output = json_decode($result['stdout'], true);

    if (!is_array($output)) {
        die ("no valid json response: " . $result['stdout'] . PHP_EOL);
    }

    if ($result['exitCode'] !== 0) {
        die ("exit because of error error:" . $result['stderr'] . ' output:' . $result['stdout']);
    }

    $files = changedFiles();
    if ($files === []) {
        echo (" >> no changes");
        return;
    }

    // Commit mit Liste der angewendeten Regeln erstellen
    $message = buildCommitMessage($title, appliedRules($output), count($files));

    run(['git', 'add', '-A']);
    $commit = run(['git', 'commit', '--quiet', '-m', $message]);

    if ($commit['exitCode'] !== 0) {
        die("commit failed");
    }

    echo '--- rector run end --- ' . PHP_EOL;
}

$envVars = [
    'RECTOR_PHP_SET' => null,
    'RECTOR_DEAD_CODE_LEVEL' => null,
    'RECTOR_CUSTOM_SET_LEVEL' => null,
];

$phpLevels = range(1,30);
$phpSets = ['php53','php54','php56', 'php70', 'php71', 'php72', 'php73', 'php74', 'php74', 'php80', 'php81', 'php82', 'php83', 'php84'];
foreach ($phpSets as $phpSet) {
    $envVars['RECTOR_PHP_SET'] = $phpSet;
    executeStep('PHP-Set: ' . $phpSet, $envVars);
}

$deadCodeLevels = range(0, 70);
foreach ($deadCodeLevels as $deadCodeLevel) {
    $envVars['RECTOR_DEAD_CODE_LEVEL'] = $deadCodeLevel;
    executeStep('DeadCodeLevel: ' . $deadCodeLevel , $envVars);
}

$customSetLevels = range(0, 2);
foreach ($customSetLevels as $customSetLevel) {
    $envVars['RECTOR_CUSTOM_SET_LEVEL'] = $customSetLevel;
    executeStep( 'CustomSetLevel: ' . $customSetLevel , $envVars);
}





