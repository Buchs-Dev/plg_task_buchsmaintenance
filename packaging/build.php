<?php

/**
 * Builds and validates the installable ZIP.
 *
 *   php packaging/build.php            # version from the manifest
 *   php packaging/build.php 0.2.0      # fails unless the manifest says 0.2.0 (used by the release workflow)
 *
 * Output: dist/plg_task_buchsmaintenance-<version>.zip and dist/plg_task_buchsmaintenance.zip (+ .sha256)
 */

declare(strict_types=1);

$root      = \dirname(__DIR__);
$pluginDir = $root . '/plugins/task/buchsmaintenance';
$manifest  = $pluginDir . '/buchsmaintenance.xml';
$errors    = [];

function fail(array $errors): never
{
    fwrite(STDERR, "Build failed:\n - " . implode("\n - ", $errors) . "\n");
    exit(1);
}

// 1. Manifest
libxml_use_internal_errors(true);
$xml = simplexml_load_file($manifest);

if ($xml === false) {
    fail(array_map(static fn ($e) => 'Manifest XML: ' . trim($e->message), libxml_get_errors()));
}

$version = (string) $xml->version;

if (!preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/', $version)) {
    $errors[] = "Manifest version '$version' is not semantic";
}

if (isset($argv[1]) && ltrim($argv[1], 'v') !== $version) {
    $errors[] = "Requested version {$argv[1]} does not match manifest version $version";
}

if ((string) $xml['type'] !== 'plugin' || (string) $xml['group'] !== 'task' || (string) $xml['method'] !== 'upgrade') {
    $errors[] = 'Manifest must be type="plugin" group="task" method="upgrade"';
}

foreach ($xml->files->children() as $node) {
    $path = $pluginDir . '/' . (string) $node;

    if (($node->getName() === 'folder' && !is_dir($path)) || ($node->getName() === 'filename' && !is_file($path))) {
        $errors[] = 'Manifest lists missing ' . $node->getName() . ': ' . (string) $node;
    }
}

foreach ([(string) $xml->scriptfile, 'services/provider.php', 'src/Extension/Buchsmaintenance.php'] as $required) {
    if ($required !== '' && !is_file($pluginDir . '/' . $required)) {
        $errors[] = "Missing required file $required";
    }
}

foreach ($xml->xpath('//sql/file') ?: [] as $sql) {
    if (!is_file($pluginDir . '/' . (string) $sql)) {
        $errors[] = 'Missing SQL file ' . (string) $sql;
    }
}

$schemaFiles = glob($pluginDir . '/sql/updates/*/' . $version . '.sql') ?: [];

if (\count($schemaFiles) !== 2) {
    $errors[] = "Expected sql/updates/{mysql,postgresql}/$version.sql (Joomla records the schema version from it)";
}

// 2. Language files: same keys in every language
$reference = null;

foreach (glob($pluginDir . '/language/*/plg_task_buchsmaintenance.ini') ?: [] as $ini) {
    $keys = parse_ini_file($ini, false, INI_SCANNER_RAW);

    if ($keys === false) {
        $errors[] = "Invalid INI: $ini";
        continue;
    }

    $keys = array_keys($keys);
    sort($keys);
    $reference ??= $keys;

    if ($keys !== $reference) {
        $errors[] = 'Language keys differ in ' . basename(\dirname($ini));
    }
}

// 3. PHP syntax
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pluginDir, FilesystemIterator::SKIP_DOTS));

foreach ($iterator as $file) {
    if ($file->getExtension() === 'php') {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $code);

        if ($code !== 0) {
            $errors[] = 'PHP syntax: ' . $file->getPathname();
        }
    }

    if ($file->getExtension() === 'xml' && simplexml_load_file($file->getPathname()) === false) {
        $errors[] = 'Invalid XML: ' . $file->getPathname();
    }
}

if ($errors) {
    fail($errors);
}

// 4. ZIP (manifest at archive root, as Joomla's installer expects)
@mkdir($root . '/dist', 0o755, true);
$versioned = $root . "/dist/plg_task_buchsmaintenance-$version.zip";
$latest    = $root . '/dist/plg_task_buchsmaintenance.zip';

@unlink($versioned);
$zip = new ZipArchive();

if ($zip->open($versioned, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fail(["Cannot create $versioned"]);
}

$files = [];

foreach ($iterator as $file) {
    if ($file->isFile() && $file->getFilename() !== '.DS_Store') {
        $files[] = substr($file->getPathname(), \strlen($pluginDir) + 1);
    }
}

sort($files);

foreach ($files as $relative) {
    $zip->addFile($pluginDir . '/' . $relative, $relative);
    $zip->setMtimeName($relative, 315532800); // fixed timestamp for reproducible archives
}

$zip->close();

// 5. Verify layout
$check = new ZipArchive();
$check->open($versioned);

for ($required = ['buchsmaintenance.xml', 'services/provider.php', 'script.php'], $i = 0; $i < \count($required); $i++) {
    if ($check->locateName($required[$i]) === false) {
        fail(["ZIP is missing {$required[$i]} at its root"]);
    }
}

$check->close();
copy($versioned, $latest);

$sha = hash_file('sha256', $versioned);
file_put_contents($versioned . '.sha256', $sha . '  ' . basename($versioned) . "\n");

echo "Built $versioned (" . \count($files) . " files)\nsha256 $sha\n";
