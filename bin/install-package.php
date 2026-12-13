<?php

declare(strict_types=1);

/*
 * Installs the dependencies of one package of this repository on its own,
 * the way a user requiring only that package would get them.
 *
 * Usage: php bin/install-package.php <path> [composer update options...]
 *
 * The other packages of this repository are not on Packagist yet: they are
 * resolved from their local directories, as 2.x-dev. The package's own
 * composer.json is left untouched: the install reads a generated copy,
 * composer.standalone.json.
 */

$root = dirname(__DIR__);

/** @var array{autoload: array{psr-4: array<string, string>}} $global */
$global = readJson($root.'/composer.json');

$path = $argv[1] ?? throw new InvalidArgumentException('Usage: php bin/install-package.php <path> [composer update options...].');
$options = array_slice($argv, 2);

$directory = realpath($root.'/'.$path);

if (false === $directory || false === is_file($directory.'/composer.json')) {
    throw new InvalidArgumentException("No composer.json found in {$path}.");
}

$command = ['composer', 'update', '--no-interaction', '--no-progress', ...$options];

if ($directory === $root) {
    run($command);
}

$json = readJson($directory.'/composer.json');

$repositories = [];

foreach ($global['autoload']['psr-4'] as $packagePath) {
    $packageDirectory = realpath($root.'/'.$packagePath);

    if (false === $packageDirectory || $packageDirectory === $directory) {
        continue;
    }

    /** @var array{name: string} $package */
    $package = readJson($packageDirectory.'/composer.json');

    $repositories[] = [
        'type' => 'path',
        'url' => relativePath($directory, $packageDirectory),
        'options' => [
            'versions' => [$package['name'] => '2.x-dev'],
        ],
    ];
}

$json['repositories'] = $repositories;
$json['minimum-stability'] = 'dev';
$json['prefer-stable'] = true;

file_put_contents(
    $directory.'/composer.standalone.json',
    json_encode($json, flags: \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES),
);

chdir($directory);
putenv('COMPOSER=composer.standalone.json');
run($command);

/**
 * @return array<string, mixed>
 */
function readJson(string $file): array
{
    /** @var array<string, mixed> $json */
    return json_decode(
        (string) file_get_contents($file),
        true,
        flags: \JSON_THROW_ON_ERROR,
    );
}

/**
 * @param list<string> $command
 */
function run(array $command): never
{
    passthru(implode(' ', array_map('escapeshellarg', $command)), $code);

    exit($code);
}

function relativePath(string $from, string $to): string
{
    $fromParts = explode('/', trim($from, '/'));
    $toParts = explode('/', trim($to, '/'));

    while ([] !== $fromParts && [] !== $toParts && $fromParts[0] === $toParts[0]) {
        array_shift($fromParts);
        array_shift($toParts);
    }

    return str_repeat('../', count($fromParts)).implode('/', $toParts);
}
