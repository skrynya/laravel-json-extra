<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Skrynya\Laravel\JsonExtra\JsonExtraServiceProvider;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [JsonExtraServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        if (($url = getenv('JSON_EXTRA_TEST_PG_URL')) !== false) {
            if (parse_url($url, PHP_URL_PATH) !== '/json_extra_test') {
                throw new \RuntimeException('Use a dedicated json_extra_test database.');
            }
            $app['config']->set('database.default', 'json_extra_test');
            $app['config']->set('database.connections.json_extra_test', [
                'driver' => 'pgsql', 'url' => $url, 'prefix' => '',
            ]);

            return;
        }

        $app['config']->set('database.default', 'json_extra_test');
        $app['config']->set('database.connections.json_extra_test', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]);
    }

    protected function tearDown(): void
    {
        if (getenv('JSON_EXTRA_TEST_PG_URL') !== false) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('JSON_EXTRA_TEST_PG_URL') !== false) {
            DB::beginTransaction();
        }

        foreach (['records', 'groups'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->extra();
            });
        }

        Schema::create('group_record', function (Blueprint $table): void {
            $table->unsignedBigInteger('group_id');
            $table->unsignedBigInteger('record_id');
            $table->extra();
            $table->primary(['group_id', 'record_id']);
        });
    }
}
