<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE project_members MODIFY role ENUM('owner','administrator','member','reader') NOT NULL");
        $this->convertDelegates('owner', 'administrator');
    }

    public function down(): void
    {
        if (DB::table('project_members')->where('role', 'reader')->exists()) {
            throw new RuntimeException('Hay lectores. Revisa sus permisos antes de volver a una versión sin acceso de lectura.');
        }
        $this->convertDelegates('administrator', 'owner');
        DB::statement("ALTER TABLE project_members MODIFY role ENUM('owner','member') NOT NULL");
    }

    private function convertDelegates(string $before, string $after): void
    {
        DB::transaction(function () use ($before, $after): void {
            $members = DB::table('project_members as m')->join('projects as p', 'p.id', '=', 'm.project_id')
                ->whereColumn('m.user_id', '!=', 'p.creator_user_id')->where('m.role', $before)
                ->select('m.id', 'm.project_id', 'm.user_id')->lockForUpdate()->get();

            foreach ($members as $member) {
                DB::table('project_members')->where('id', $member->id)->update(['role' => $after, 'updated_at' => now()]);
                DB::table('audit_logs')->insert([
                    'project_id' => $member->project_id, 'actor_user_id' => null, 'subject_type' => 'member',
                    'subject_id' => $member->id, 'action' => 'updated', 'created_at' => now(),
                    'before_values' => json_encode(['user_id' => $member->user_id, 'role' => $before], JSON_THROW_ON_ERROR),
                    'after_values' => json_encode(['user_id' => $member->user_id, 'role' => $after], JSON_THROW_ON_ERROR),
                ]);
            }
        });
    }
};
