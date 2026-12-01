<?php

namespace Tests\Support;

use Illuminate\Foundation\Application;
use RuntimeException;

final class QualificationEnvironment
{
    public static function configure(Application $app, string $runtime): void
    {
        $parent = realpath($app->basePath('storage/framework/testing'));
        $root = realpath($runtime);

        if ($parent === false || $root === false || dirname($root) !== $parent
            || ! preg_match('/\Aconcurrency-[0-9a-f]{32}\z/', basename($root))) {
            throw new RuntimeException('An explicitly isolated qualification runtime is required.');
        }

        $file = $root.DIRECTORY_SEPARATOR.'.env.testing';
        if (! is_file($file) || ! is_readable($file) || realpath($file) !== $file || filesize($file) !== 0) {
            throw new RuntimeException('The isolated qualification environment file must be an empty regular file.');
        }

        // The runner supplies all values in the process environment. Never load
        // configuration or secrets from an application-root environment file.
        $app->useEnvironmentPath($root)->loadEnvironmentFrom('.env.testing');
    }
}
