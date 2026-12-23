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
        preg_match_all('/^CREATE TABLE `(\w+)` .*?^\) ENGINE=[^;]+/msi', $ddl, $tables);
        $migrated = array_map(fn ($row) => array_values((array) $row)[0], DB::select('SHOW TABLES'));
        self::assertEqualsCanonicalizing($migrated, $tables[1]);
        foreach ($tables[1] as $index => $table) {
            $actual = DB::selectOne("SHOW CREATE TABLE `{$table}`")->{'Create Table'};
            self::assertSame($this->definition($actual), $this->definition($tables[0][$index]), $table);
        }

        self::assertDoesNotMatchRegularExpression('/^\s*(?:DROP|TRUNCATE|DELETE|REPLACE|UPDATE)\b/mi', $ddl);
        preg_match_all('/^\s*INSERT\s+INTO\s+`?(\w+)/mi', $ddl, $inserts);
        self::assertSame(['migrations'], $inserts[1]);
        preg_match_all("/\('(\w+)',\s*\d+\)/", $ddl, $history);
        self::assertEqualsCanonicalizing(DB::table('migrations')->pluck('migration')->all(), $history[1]);
    }

    private function definition(string $sql): string
    {
        // MySQL puede explicitar el juego de caracteres de la misma intercalación.
        // El siguiente identificador depende de los datos insertados en pruebas anteriores.
        $sql = str_replace(["\r\n", ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'], ["\n", ' COLLATE utf8mb4_unicode_ci'], $sql);

        $sql = preg_replace('/ AUTO_INCREMENT=\d+ /', ' ', $sql);

        // MySQL reordena índices al crear todas las claves a la vez. Se conserva el orden de las columnas.
        $lines = explode("\n", $sql);
        $keys = [];
        foreach ($lines as $index => $line) {
            if (preg_match('/^  (?:PRIMARY KEY|UNIQUE KEY|KEY|CONSTRAINT) /', $line)) {
                $keys[] = rtrim($line, ',');
                unset($lines[$index]);
            }
        }
        sort($keys);

        return implode("\n", [...$lines, ...$keys]);
    }
}
