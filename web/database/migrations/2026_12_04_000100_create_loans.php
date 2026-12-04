<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users');
            $table->string('name', 100);
            $table->string('kind', 24);
            $table->string('lender', 100)->nullable();
            $table->text('notes')->nullable();
            $table->string('icon', 16);
            $table->string('color', 7);
            $table->foreignId('financial_account_id')->constrained();
            $table->foreignId('category_id')->constrained();
            $table->foreignId('subcategory_id')->nullable()->constrained('categories');
            $table->date('started_on');
            $table->unsignedBigInteger('original_cents');
            $table->unsignedBigInteger('opening_cents');
            $table->unsignedBigInteger('remaining_cents');
            $table->unsignedSmallInteger('months');
            $table->unsignedBigInteger('instalment_cents');
            $table->date('next_on')->nullable();
            $table->unsignedTinyInteger('anchor_day');
            $table->string('rate_type', 12);
            $table->unsignedInteger('rate_milli');
            $table->unsignedInteger('fee_milli')->default(0);
            $table->unsignedBigInteger('fixed_fee_cents')->default(0);
            $table->string('budget_mode', 12);
            $table->boolean('automatic')->default(false);
            $table->string('attention')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['automatic', 'next_on']);
        });

        Schema::table('movements', function (Blueprint $table): void {
            $table->foreignId('loan_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('loan_kind', 16)->nullable();
            $table->date('loan_due_on')->nullable();
            $table->unsignedBigInteger('principal_cents')->nullable();
            $table->unsignedBigInteger('interest_cents')->nullable();
            $table->unsignedBigInteger('fee_cents')->nullable();
            $table->unsignedBigInteger('budget_amount_cents')->nullable();
            $table->json('loan_context')->nullable();
            $table->unique(['loan_id', 'loan_due_on']);
        });
    }

    public function down(): void
    {
        if (DB::table('loans')->exists()) {
            throw new RuntimeException('Existen créditos. Conserva los datos y restaura una copia compatible antes de revertir.');
        }
        Schema::table('movements', function (Blueprint $table): void {
            $table->dropForeign(['loan_id']);
            $table->dropUnique(['loan_id', 'loan_due_on']);
            $table->dropColumn(['loan_id', 'loan_kind', 'loan_due_on', 'principal_cents', 'interest_cents', 'fee_cents', 'budget_amount_cents', 'loan_context']);
        });
        Schema::dropIfExists('loans');
    }
};
