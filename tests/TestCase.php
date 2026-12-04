<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach the network: Apple, Google and APNs calls must be faked.
        Http::preventStrayRequests();

        // Pages render without a compiled Vite manifest.
        $this->withoutVite();
    }
}
