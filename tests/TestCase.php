<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tes tidak bergantung pada hasil build Vite (public/build) yang tidak selalu tersedia.
        $this->withoutVite();
    }
}
