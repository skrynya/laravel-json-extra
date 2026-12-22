<?php

namespace Skrynya\Laravel\JsonExtra;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\ServiceProvider;

final class JsonExtraServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Blueprint::macro('extra', function (): ColumnDefinition {
            /** @var Blueprint $this */
            return $this->json('extra')->nullable()->default('{}');
        });
    }
}
