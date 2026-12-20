<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_fund_cycles', function (Blueprint $table): void {
            $table->date('processed_through_month')->nullable();
            $table->unsignedTinyInteger('anchor_day')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('budget_fund_cycles')->whereNotNull('processed_through_month')->orWhereNotNull('anchor_day')->exists()) {
            throw new RuntimeException('Hay ciclos con programación guardada. Se cancela la reversión para conservarla.');
        }
        Schema::table('budget_fund_cycles', function (Blueprint $table): void {
            $table->dropColumn(['processed_through_month', 'anchor_day']);
        });
    }
};
