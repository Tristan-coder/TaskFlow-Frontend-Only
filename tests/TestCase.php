<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Routing\Route;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $config = $app->make('config');
        if ($config->get('database.default') !== 'pgsql'
            || $config->get('database.connections.pgsql.database') !== 'taskflow_test'
            || $config->get('database.connections.pgsql.url')
            || ! $app->environment('testing')) {
            throw new \RuntimeException('Tests only run against the separate PostgreSQL taskflow_test database.');
        }

        return $app;
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        $trace = getenv('TASKFLOW_ROUTE_TRACE');
        $route = $this->app->make('request')->route();
        if (is_string($trace) && $trace !== '' && $route instanceof Route) {
            // Never record path parameters, body, headers, tokens, or verbose error messages.
            file_put_contents($trace, json_encode([
                'method' => strtoupper($method),
                'route' => $route->uri(),
                'status' => $response->getStatusCode(),
            ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        }

        return $response;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
