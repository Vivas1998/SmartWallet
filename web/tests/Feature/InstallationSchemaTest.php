<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InstallationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_installation_ddl_lists_the_migrated_tables_and_only_seeds_migration_history(): void
    {
        // The installer targets the main database. Read its SQL without running it here.
        $ddl = file_get_contents(database_path('ddl/smartwallet.mysql.sql'));
        self::assertIsString($ddl);
        preg_match_all('/^CREATE TABLE `(\w+)`/mi', $ddl, $tables);
        $migrated = array_map(fn ($row) => array_values((array) $row)[0], DB::select('SHOW TABLES'));
        self::assertEqualsCanonicalizing($migrated, $tables[1]);

        self::assertDoesNotMatchRegularExpression('/^\s*(?:DROP|TRUNCATE|DELETE|REPLACE|UPDATE)\b/mi', $ddl);
        preg_match_all('/^\s*INSERT\s+INTO\s+`?(\w+)/mi', $ddl, $inserts);
        self::assertSame(['migrations'], $inserts[1]);
        preg_match_all("/\('(\w+)',\s*\d+\)/", $ddl, $history);
        self::assertEqualsCanonicalizing(DB::table('migrations')->pluck('migration')->all(), $history[1]);
    }
}
