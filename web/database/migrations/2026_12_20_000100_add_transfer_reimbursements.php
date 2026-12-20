<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ORIGINAL = "'reimbursement','linked_income','contribution','difference_payment','assumed_expense'";

    public function up(): void
    {
        // El emisor conserva solo el cargo local, sin la ficha privada del destino.
        DB::statement('ALTER TABLE advance_operations
            MODIFY kind ENUM('.self::ORIGINAL.",'transfer_sent','transfer_received') NOT NULL,
            MODIFY party_id BIGINT UNSIGNED NULL,
            ADD CONSTRAINT advance_transfer_party CHECK ((kind = 'transfer_sent') = (party_id IS NULL))");
    }

    public function down(): void
    {
        if (DB::table('advance_operations')->whereIn('kind', ['transfer_sent', 'transfer_received'])->exists()) {
            throw new RuntimeException('Hay reembolsos entre proyectos en el historial. Se conservan los datos.');
        }

        DB::statement('ALTER TABLE advance_operations DROP CHECK advance_transfer_party,
            MODIFY party_id BIGINT UNSIGNED NOT NULL, MODIFY kind ENUM('.self::ORIGINAL.') NOT NULL');
    }
};
