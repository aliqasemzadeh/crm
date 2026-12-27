<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

trait UsesHrSqliteDatabase
{
    protected function setUpHrSqliteDatabase(): void
    {
        $path = storage_path('framework/hr-testing.sqlite');

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        DB::disconnect('sqlite');
        DB::disconnect('mysql');
        DB::disconnect('voip');

        if (! file_exists($path)) {
            touch($path);
        }

        $sqlite = [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ];

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => array_merge(config('database.connections.sqlite'), $sqlite),
            'database.connections.mysql' => $sqlite,
            'database.connections.voip' => $sqlite,
        ]);

        DB::purge('sqlite');
        DB::purge('mysql');
        DB::purge('voip');
        DB::reconnect('sqlite');
        DB::setDefaultConnection('sqlite');

        Artisan::call('migrate:fresh', [
            '--force' => true,
            '--database' => 'sqlite',
        ]);
    }
}
