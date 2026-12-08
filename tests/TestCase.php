<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tes memakai RefreshDatabase (migrate:fresh). Kalau config di-cache
     * (php artisan config:cache), nilai DB dari phpunit.xml diabaikan dan tes
     * akan menghapus database asli. Karena itu koneksi tes dipaksa ke SQLite
     * in-memory, dan tes dihentikan bila ternyata bukan itu.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        $app->make('db')->purge('sqlite');

        $default = config('database.default');
        $database = config("database.connections.{$default}.database");

        if ($default !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Tes dihentikan: koneksi database tes bukan sqlite :memory: ({$default}: {$database}). Database asli tidak boleh disentuh."
            );
        }

        return $app;
    }
}
