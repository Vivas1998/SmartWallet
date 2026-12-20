<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE budget_fund_entries MODIFY kind
            ENUM('scheduled','manual','release','leftover','carry_out','carry_in') NOT NULL");
    }

    public function down(): void
    {
        if (DB::table('budget_fund_entries')->whereIn('kind', ['carry_out', 'carry_in'])->exists()) {
            throw new RuntimeException('Hay traspasos entre ciclos. No se pueden retirar sus tipos sin perder el historial.');
        }

        DB::statement("ALTER TABLE budget_fund_entries MODIFY kind ENUM('scheduled','manual','release','leftover') NOT NULL");
    }
};
