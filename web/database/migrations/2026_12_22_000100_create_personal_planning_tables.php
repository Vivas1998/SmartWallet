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
        Schema::create('dashboard_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('user_id');
            $table->json('blocks');
            $table->json('indicators');
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
            $table->foreign(['project_id', 'user_id'], 'dashboard_membership_fk')
                ->references(['project_id', 'user_id'])->on('project_members');
        });

        Schema::create('financial_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('user_id');
            $table->string('name', 100);
            $table->date('start_month');
            $table->unsignedTinyInteger('duration_months');
            $table->json('reference');
            $table->json('changes');
            $table->timestamps();
            $table->index(['project_id', 'user_id', 'updated_at'], 'scenario_owner_updated');
            $table->foreign(['project_id', 'user_id'], 'scenario_membership_fk')
                ->references(['project_id', 'user_id'])->on('project_members');
        });

        DB::statement('ALTER TABLE financial_scenarios
            ADD CONSTRAINT scenario_month CHECK (DAY(start_month) = 1),
            ADD CONSTRAINT scenario_duration CHECK (duration_months BETWEEN 1 AND 120)');
    }

    public function down(): void
    {
        if (DB::table('financial_scenarios')->exists() || DB::table('dashboard_preferences')->exists()) {
            throw new RuntimeException('Hay escenarios o preferencias personales. Se cancela la reversión para conservarlos.');
        }

        Schema::drop('financial_scenarios');
        Schema::drop('dashboard_preferences');
    }
};
