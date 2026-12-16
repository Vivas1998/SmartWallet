<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['movement_favorites', 'movement_drafts', 'saved_movement_filters'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                $table->foreignId('project_id');
                $table->foreignId('user_id');
                $table->foreign(['project_id', 'user_id'])->references(['project_id', 'user_id'])->on('project_members');
                if ($name !== 'movement_drafts') {
                    $table->string('name', 120);
                }
                $table->json('payload');
                $table->unsignedInteger('revision')->default(1);
                $table->timestamps();
                $table->index(['project_id', 'user_id', 'updated_at', 'id'], $name.'_recent');
            });
        }
    }

    public function down(): void
    {
        // MySQL confirma cada DROP por separado. Comprobar las tres tablas primero.
        foreach (self::TABLES as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Hay favoritos, borradores o filtros guardados. Se cancela la reversión para conservarlos.');
            }
        }

        foreach (self::TABLES as $table) {
            Schema::drop($table);
        }
    }
};
