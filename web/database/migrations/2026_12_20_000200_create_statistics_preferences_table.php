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
        Schema::create('statistics_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('user_id');
            $table->json('targets');
            $table->json('fixed_category_ids');
            $table->json('fixed_recurrence_ids');
            $table->json('liquid_account_ids')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
            $table->foreign(['project_id', 'user_id'], 'statistics_membership_fk')
                ->references(['project_id', 'user_id'])->on('project_members');
        });
    }

    public function down(): void
    {
        if (DB::table('statistics_preferences')->exists()) {
            throw new RuntimeException('Hay preferencias de estadísticas. Se cancela la reversión para conservarlas.');
        }

        Schema::drop('statistics_preferences');
    }
};
