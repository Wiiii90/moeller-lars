<?php

namespace Tests;

use App\Support\LocalPreviewDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Tests\Support\QualificationEnvironment;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $runtime = getenv('MOELLER_LARS_QUALIFICATION_RUNTIME');
        if ($runtime === false) {
            return parent::createApplication();
        }

        LocalPreviewDatabaseGuard::assertDisposableTestContext();

        $app = require Application::inferBasePath().'/bootstrap/app.php';
        QualificationEnvironment::configure($app, $runtime);

        // Preserve the framework's test lifecycle and cached-state hooks while
        // selecting the verified environment before the console kernel boots.
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        if (isset(CachedState::$cachedConfig, $this->traitsUsedByTest[WithCachedConfig::class])) {
            $this->markConfigCached($app);
        }
        if (isset(CachedState::$cachedRoutes, $this->traitsUsedByTest[WithCachedRoutes::class])) {
            $app->booting(fn () => $this->markRoutesCached($app));
        }
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        LocalPreviewDatabaseGuard::assertDisposableTestContext();

        parent::setUp();

        $this->withoutVite();
    }
}
