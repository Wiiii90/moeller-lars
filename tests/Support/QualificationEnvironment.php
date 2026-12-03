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

        // Identify the exact failed predicate without printing environment
        // values, credentials or arbitrary paths from the calling process.
        if ($parent === false) {
            throw new RuntimeException('Qualification runtime parent cannot be resolved.');
        }
        if ($root === false) {
            throw new RuntimeException('Qualification runtime cannot be resolved.');
        }
        if (dirname($root) !== $parent) {
            throw new RuntimeException('Qualification runtime is outside the canonical testing parent.');
        }
        if (! preg_match('/\Aconcurrency-[0-9a-f]{32}\z/', basename($root))) {
            throw new RuntimeException('Qualification runtime token is invalid.');
        }

        $file = $root.DIRECTORY_SEPARATOR.'.env.testing';
        if (is_link($file) || ! is_file($file) || ! is_readable($file) || realpath($file) !== $file || filesize($file) !== 0) {
            throw new RuntimeException('The isolated qualification environment file must be an empty regular file.');
        }

        // The runner supplies all values in the process environment. Never load
        // configuration or secrets from an application-root environment file.
        $app->useEnvironmentPath($root)->loadEnvironmentFrom('.env.testing');
    }
}
