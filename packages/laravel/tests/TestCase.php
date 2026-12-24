<?php

namespace AlignEx\Laravel\Tests;

use AlignEx\Laravel\AlignExServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [AlignExServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $this->app['config']->set('alignex.base_url', 'https://alignex.example.test');
        $this->app['config']->set('alignex.client_token', 'client-id.client-secret');
    }
}
