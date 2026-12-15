<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['advance_allocations', 'advance_operations', 'advances', 'advance_parties', 'advance_preferences'];

    public function up(): void
    {
        // Una referencia externa no crea usuarios, permisos ni cuentas bancarias.
        Schema::create('advance_parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users');
            $table->timestamps();
            $table->unique(['project_id', 'name']);
            $table->unique(['id', 'project_id']);
        });

        Schema::create('advances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('party_id');
            $table->foreign(['party_id', 'project_id'])->references(['id', 'project_id'])->on('advance_parties');
            $table->foreignId('movement_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->foreignId('created_by_user_id')->constrained('users');
            $table->timestamps();
            $table->unique(['id', 'party_id']);
            $table->index(['project_id', 'party_id']);
        });

        Schema::create('advance_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('party_id');
            $table->foreign(['party_id', 'project_id'])->references(['id', 'project_id'])->on('advance_parties');
            $table->enum('kind', ['reimbursement', 'linked_income', 'contribution', 'difference_payment', 'assumed_expense']);
            $table->uuid('request_id');
            $table->unique(['project_id', 'request_id']);
            $table->foreignId('movement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contribution_id')->nullable();
            $table->date('occurred_on');
            $table->string('concept', 180);
            $table->unsignedBigInteger('amount_cents');
            $table->date('budget_month')->nullable();
            $table->foreignId('category_id')->nullable()->constrained();
            $table->foreignId('subcategory_id')->nullable()->constrained('categories');
            $table->foreignId('created_by_user_id')->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['id', 'party_id']);
            $table->foreign(['contribution_id', 'party_id'], 'advance_payment_parent')
                ->references(['id', 'party_id'])->on('advance_operations');
            $table->index(['project_id', 'occurred_on']);
            $table->index(['project_id', 'budget_month']);
        });

        Schema::create('advance_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('party_id');
            $table->foreignId('advance_id');
            $table->foreignId('operation_id');
            $table->unsignedBigInteger('amount_cents');
            $table->unique(['operation_id', 'advance_id']);
            // Las dos claves exigen que el adelanto y la operación sean de la misma entidad.
            $table->foreign(['advance_id', 'party_id'])->references(['id', 'party_id'])->on('advances')->cascadeOnDelete();
            $table->foreign(['operation_id', 'party_id'])->references(['id', 'party_id'])->on('advance_operations');
        });

        Schema::create('advance_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('user_id');
            $table->boolean('include_in_net_worth')->default(false);
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
            $table->foreign(['project_id', 'user_id'])->references(['project_id', 'user_id'])->on('project_members');
        });

        foreach (['advances', 'advance_operations', 'advance_allocations'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_positive CHECK (amount_cents > 0)");
        }
    }

    public function down(): void
    {
        // MySQL confirma los cambios DDL por separado. Revisar todas las tablas antes del primer DROP.
        foreach (self::TABLES as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Hay datos de adelantos o preferencias. Se cancela la reversión para conservarlos.');
            }
        }

        foreach (self::TABLES as $table) {
            Schema::drop($table);
        }
    }
};
