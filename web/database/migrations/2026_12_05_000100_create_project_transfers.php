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
        Schema::create('project_transfer_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('target_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('authorized_by')->constrained('users')->restrictOnDelete();
            $table->string('concept', 180);
            $table->unsignedBigInteger('amount_cents');
            $table->string('frequency', 16);
            $table->date('start_on');
            $table->unsignedTinyInteger('anchor_day');
            $table->date('ends_on')->nullable();
            $table->date('next_occurrence_on')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamps();
            $table->index(['paused_at', 'next_occurrence_on']);
        });

        Schema::table('movements', function (Blueprint $table): void {
            $table->uuid('transfer_pair')->nullable();
            $table->enum('transfer_side', ['sent', 'received'])->nullable();
            $table->foreignId('transfer_series_id')->nullable()->constrained('project_transfer_series')->restrictOnDelete();
            $table->unique(['transfer_pair', 'transfer_side']);
            $table->unique(['transfer_series_id', 'occurred_on', 'transfer_side'], 'transfer_occurrence_unique');
            $table->index(['project_id', 'transfer_side', 'occurred_on']);
        });
    }

    public function down(): void
    {
        if (DB::table('movements')->whereNotNull('transfer_pair')->exists() || DB::table('project_transfer_series')->exists()) {
            throw new RuntimeException('Hay transferencias vinculadas. Restaura una copia anterior para conservar la integridad de los saldos.');
        }

        Schema::table('movements', function (Blueprint $table): void {
            $table->dropForeign(['transfer_series_id']);
            $table->dropUnique('transfer_occurrence_unique');
            $table->dropUnique(['transfer_pair', 'transfer_side']);
            $table->dropIndex(['project_id', 'transfer_side', 'occurred_on']);
            $table->dropColumn(['transfer_pair', 'transfer_side', 'transfer_series_id']);
        });
        Schema::dropIfExists('project_transfer_series');
    }
};
