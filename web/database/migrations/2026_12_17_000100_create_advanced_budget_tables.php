<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'budget_movement_links', 'budget_event_limits', 'budget_events',
        'budget_fund_entries', 'budget_fund_cycles', 'budget_funds',
    ];

    private const REFERENCES = ['categories', 'tags', 'movements'];

    public function up(): void
    {
        // MySQL 8.4 exige una clave única en ambos campos para comprobar también el proyecto.
        foreach (self::REFERENCES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unique(['id', 'project_id'], $name.'_budget_scope'));
        }

        Schema::create('budget_funds', function (Blueprint $table): void {
            $this->resource($table);
            $table->foreignId('category_id')->nullable();
            $table->foreignId('subcategory_id')->nullable();
            $this->scoped($table, 'category_id', 'categories');
            $this->scoped($table, 'subcategory_id', 'categories');
            $table->unsignedSmallInteger('interval_months')->nullable();
            $table->boolean('auto_renew')->default(false);
        });

        Schema::create('budget_fund_cycles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('fund_id');
            $this->scoped($table, 'fund_id', 'budget_funds');
            $table->date('start_month');
            $table->date('due_on');
            $table->unsignedBigInteger('target_cents');
            $table->unsignedBigInteger('opening_cents')->default(0);
            $table->unsignedBigInteger('monthly_cents')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['id', 'project_id']);
            $table->unique(['fund_id', 'start_month']);
            $table->index(['project_id', 'closed_at', 'due_on']);
        });

        Schema::create('budget_fund_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('cycle_id');
            $this->scoped($table, 'cycle_id', 'budget_fund_cycles');
            $table->enum('kind', ['scheduled', 'manual', 'release', 'leftover']);
            $table->unsignedBigInteger('amount_cents');
            $table->date('budget_month');
            // Los añadidos manuales pueden repetirse. Solo hay una cuota automática por mes y ciclo.
            $table->date('scheduled_month')->nullable()->virtualAs("IF(kind = 'scheduled', budget_month, NULL)");
            $table->unique(['cycle_id', 'scheduled_month'], 'fund_once_per_month');
            $table->uuid('request_id');
            $table->unique(['project_id', 'request_id']);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['project_id', 'budget_month', 'kind']);
        });

        Schema::create('budget_events', function (Blueprint $table): void {
            $this->resource($table);
            $table->foreignId('fund_id')->nullable();
            $this->scoped($table, 'fund_id', 'budget_funds');
            $table->foreignId('tag_id')->unique();
            $this->scoped($table, 'tag_id', 'tags');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('limit_cents');
            $table->timestamp('finished_at')->nullable();
            $table->index(['project_id', 'starts_on', 'ends_on']);
        });

        Schema::create('budget_event_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('event_id');
            $this->scoped($table, 'event_id', 'budget_events');
            $table->foreignId('category_id');
            $this->scoped($table, 'category_id', 'categories');
            $table->unsignedBigInteger('limit_cents');
            $table->unique(['event_id', 'category_id']);
            $table->timestamps();
        });

        Schema::create('budget_movement_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            // Un gasto puede tener fondo y evento a la vez. La devolución parte siempre del original.
            $table->foreignId('movement_id')->unique();
            $table->foreign(['movement_id', 'project_id'])->references(['id', 'project_id'])->on('movements')->cascadeOnDelete();
            $table->foreignId('cycle_id')->nullable();
            $this->scoped($table, 'cycle_id', 'budget_fund_cycles');
            $table->unsignedBigInteger('covered_cents')->default(0);
            $table->foreignId('event_id')->nullable();
            $this->scoped($table, 'event_id', 'budget_events');
            $table->foreignId('created_by_user_id')->constrained('users');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE budget_funds
            ADD CONSTRAINT fund_category CHECK (subcategory_id IS NULL OR category_id IS NOT NULL),
            ADD CONSTRAINT fund_recurrence CHECK ((interval_months IS NULL AND auto_renew = 0)
                OR (interval_months IS NOT NULL AND interval_months > 0))');
        DB::statement('ALTER TABLE budget_fund_cycles
            ADD CONSTRAINT fund_cycle_dates CHECK (DAY(start_month) = 1 AND due_on >= start_month),
            ADD CONSTRAINT fund_cycle_amounts CHECK (target_cents > 0 AND opening_cents <= target_cents
                AND (monthly_cents IS NULL OR monthly_cents > 0))');
        DB::statement('ALTER TABLE budget_fund_entries
            ADD CONSTRAINT fund_entry_amount CHECK (amount_cents > 0),
            ADD CONSTRAINT fund_entry_month CHECK (DAY(budget_month) = 1)');
        DB::statement('ALTER TABLE budget_events
            ADD CONSTRAINT budget_event_dates CHECK (ends_on >= starts_on),
            ADD CONSTRAINT budget_event_amount CHECK (limit_cents > 0)');
        DB::statement('ALTER TABLE budget_event_limits ADD CONSTRAINT event_category_amount CHECK (limit_cents > 0)');
        DB::statement('ALTER TABLE budget_movement_links
            ADD CONSTRAINT budget_link_target CHECK (cycle_id IS NOT NULL OR event_id IS NOT NULL),
            ADD CONSTRAINT budget_link_coverage CHECK (cycle_id IS NOT NULL OR covered_cents = 0)');
    }

    private function resource(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('project_id')->constrained();
        $table->string('name', 120);
        $table->char('color', 7);
        $table->string('icon', 40);
        $table->timestamp('first_used_at')->nullable();
        $table->timestamp('archived_at')->nullable();
        $table->foreignId('created_by_user_id')->constrained('users');
        $table->foreignId('updated_by_user_id')->constrained('users');
        $table->timestamps();
        $table->unique(['id', 'project_id']);
        $table->index(['project_id', 'archived_at', 'name']);
    }

    private function scoped(Blueprint $table, string $key, string $parent): void
    {
        $table->foreign([$key, 'project_id'])->references(['id', 'project_id'])->on($parent);
    }

    public function down(): void
    {
        // El DDL de MySQL confirma cada operación por separado. Verificar todo antes del primer DROP.
        foreach (self::TABLES as $name) {
            if (DB::table($name)->exists()) {
                throw new RuntimeException('Hay datos de fondos o eventos. Se cancela la reversión para conservarlos.');
            }
        }

        foreach (self::TABLES as $name) {
            Schema::drop($name);
        }
        foreach (self::REFERENCES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropUnique($name.'_budget_scope'));
        }
    }
};
