<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseIsolationTest extends TestCase
{
    public function test_automatic_tests_use_only_the_isolated_database(): void
    {
        $database = DB::scalar('SELECT DATABASE()');

        $this->assertSame('testing', app()->environment());
        $this->assertSame('smartwallet_test', $database);
        $this->assertStringEndsWith('_test', $database);
    }

    public function test_container_is_separate_from_the_development_database_and_private_environment(): void
    {
        if (getenv('DB_HOST') !== 'mysql_test' || ! is_file('/opt/test-entrypoint.sh')) {
            $this->markTestSkipped('Comprobación específica del contenedor de pruebas.');
        }
        $this->assertSame('', file_get_contents(base_path('.env')));
        $this->assertSame('mysql', gethostbyname('mysql'));
        $this->assertNotSame('mysql_test', gethostbyname('mysql_test'));
    }
}
