<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views render via @vite (see resources/views/layouts/*), which needs a
        // compiled public/build/manifest.json. Tests don't build frontend assets
        // (nor does CI), so bypass the manifest lookup here.
        $this->withoutVite();
    }
}
