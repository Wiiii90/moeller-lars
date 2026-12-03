<?php

namespace Tests;

use App\Support\LocalPreviewDatabaseGuard;
use Tests\Support\QualifiedLaravelTestCase;

abstract class TestCase extends QualifiedLaravelTestCase
{
    protected function setUp(): void
    {
        LocalPreviewDatabaseGuard::assertDisposableTestContext();

        parent::setUp();

        $this->withoutVite();
    }
}
