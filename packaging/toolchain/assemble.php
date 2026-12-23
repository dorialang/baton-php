<?php

declare(strict_types=1);

/**
 * Combines verified components into an installed Doria toolchain directory.
 *
 * This runs no component, so one host can assemble every target.
 */

use Doria\Baton\Application;

$repositoryRoot = dirname(__DIR__, 2);
require "{$repositoryRoot}/vendor/autoload.php";

$options = getopt('', ['target:', 'components:', 'runtime:', 'output:', 'baton-commit:']);
foreach (['target', 'components', 'runtime', 'output', 'baton-commit'] as $name) {
    if (!is_string($options[$name] ?? null) || $options[$name] === '') {
        fail("Pass --{$name}.");
    }
}
/** @var array{target: string, components: string, runtime: string, output: string, baton-commit: string} $options */
$target = $options['target'];
if (preg_match('/^(windows|linux|macos)-(x86_64|aarch64)$/', $target, $match) !== 1) {
    fail("Unsupported toolchain target: {$target}");
}
[, $platform, $architecture] = $match;
$suffix = $platform === 'windows' ? '.exe' : '';
$components = $options['components'];
$runtime = $options['runtime'];
$output = $options['output'];
if (file_exists($output)) {
    fail("The output directory already exists: {$output}");
}

$pins = readJson(__DIR__ . '/components.json')['components'];
$version = Application::VERSION;

$identity = readJson("{$components}/doriac.json");
expectSame($version, $identity['toolchainVersion'] ?? null, 'doriac version');
expectSame($target, $identity['target'] ?? null, 'doriac target');
expectSame($pins['doriac']['commit'], $identity['commit'] ?? null, 'doriac commit');

$languageServer = trim(readText("{$components}/doria-lsp.txt"));
if (!str_ends_with($languageServer, "(Doria {$version})")) {
    fail("doria-lsp does not belong to toolchain {$version}: {$languageServer}");
}

$runtimeManifest = readJson("{$runtime}/private-runtime/runtime.json");
expectSame($target, $runtimeManifest['target'] ?? null, 'private runtime target');
$php = "{$runtime}/private-runtime/bin/php{$suffix}";
expectSame($runtimeManifest['binary']['sha256'] ?? null, hash_file('sha256', $php), 'private runtime digest');

foreach (['doriac', 'doria-lsp'] as $name) {
    install("{$components}/{$name}{$suffix}", "{$output}/bin/{$name}{$suffix}", 0o755);
}
foreach (glob("{$components}/*.dll") ?: [] as $library) {
    install($library, "{$output}/bin/" . basename($library), 0o644);
}
$launcher = $platform === 'windows' ? 'baton.cmd' : 'baton';
install("{$repositoryRoot}/packaging/launchers/{$launcher}", "{$output}/bin/{$launcher}", 0o755);

$private = "{$output}/libexec/doria";
install("{$runtime}/baton.phar", "{$private}/baton.phar", 0o644);
install($php, "{$private}/php/bin/php{$suffix}", 0o755);
install("{$runtime}/private-runtime/runtime.json", "{$private}/php/runtime.json", 0o644);
installTree("{$runtime}/private-runtime/LICENSES", "{$private}/php/LICENSES");

installTree("{$repositoryRoot}/templates", "{$output}/share/doria/templates");
install("{$repositoryRoot}/LICENSE", "{$output}/LICENSE", 0o644);
installTree("{$components}/LICENSES", "{$output}/LICENSES");
installTree("{$runtime}/LICENSES", "{$output}/LICENSES");
install("{$runtime}/baton-dependencies.json", "{$output}/LICENSES/baton-dependencies.json", 0o644);

$manifest = [
    'schema' => 1,
    'toolchainVersion' => $version,
    'channel' => str_ends_with($version, '-canary')
        ? 'canary'
        : (str_ends_with($version, '-rc') ? 'rc' : 'stable'),
    'platform' => $platform,
    'architecture' => $architecture,
    'batonCommit' => $options['baton-commit'],
    'components' => [],
];
foreach (['doriac', 'doria-lsp'] as $name) {
    $path = "bin/{$name}{$suffix}";
    $manifest['components'][$name] = [
        'version' => $version,
        'path' => $path,
        'sha256' => hash_file('sha256', "{$output}/{$path}"),
        'commit' => $pins[$name]['commit'],
    ];
}
$json = json_encode(
    $manifest,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
) . "\n";
if (file_put_contents("{$output}/toolchain.json", $json) === false) {
    fail('Could not write toolchain.json.');
}
fwrite(STDOUT, "Doria toolchain: {$output}" . PHP_EOL);

function install(string $source, string $destination, int $mode): void
{
    $directory = dirname($destination);
    if (!is_dir($directory) && !mkdir($directory, 0o755, true)) {
        fail("Could not create {$directory}");
    }
    if (!is_file($source) || !copy($source, $destination) || !chmod($destination, $mode)) {
        fail("Could not install {$source} as {$destination}");
    }
}

function installTree(string $source, string $destination): void
{
    if (!is_dir($source)) {
        fail("Missing directory: {$source}");
    }
    /** @var iterable<SplFileInfo> $entries */
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
    );
    foreach ($entries as $entry) {
        $relative = substr($entry->getPathname(), strlen($source) + 1);
        install($entry->getPathname(), "{$destination}/{$relative}", 0o644);
    }
}

function readText(string $path): string
{
    $text = @file_get_contents($path);

    return $text === false ? fail("Could not read {$path}") : $text;
}

/** @return array<string, mixed> */
function readJson(string $path): array
{
    $value = json_decode(readText($path), true, 64, JSON_THROW_ON_ERROR);

    return is_array($value) ? $value : fail("{$path} is not a JSON object.");
}

function expectSame(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        fail("Unexpected {$label}: expected " . json_encode($expected) . ', found ' . json_encode($actual));
    }
}

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
