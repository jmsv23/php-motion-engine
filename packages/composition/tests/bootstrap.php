<?php

declare(strict_types=1);

// Finds the Composer autoloader whether this package is installed on its own,
// developed in the monorepo, or installed into a host project.
$candidates = [
    getenv('MOTION_AUTOLOAD') ?: null,
    __DIR__ . '/../vendor/autoload.php',              // package on its own
    __DIR__ . '/../../../vendor/autoload.php',        // monorepo root
    __DIR__ . '/../../../autoload.php',               // vendor/jmfenixdev/<package>/tests
    __DIR__ . '/../../../../../vendor/autoload.php',  // monorepo checked out in <host>/packages/
];
foreach ($candidates as $candidate) {
    if ($candidate !== null && is_file($candidate)) {
        $loader = require $candidate;
        break;
    }
}
if (!isset($loader) || !$loader instanceof \Composer\Autoload\ClassLoader) {
    fwrite(STDERR, "Composer autoloader not found. Run composer install.\n");
    exit(1);
}
// A host project's autoloader doesn't know this package's autoload-dev.
$loader->addPsr4('JmFenixDev\\MotionComposition\\Tests\\', __DIR__);
