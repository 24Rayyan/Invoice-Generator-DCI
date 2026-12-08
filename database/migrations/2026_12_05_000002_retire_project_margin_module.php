<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laporan Margin Proyek digabung ke Manajemen Proyek. Role yang sebelumnya
     * punya akses margin diberi akses Manajemen Proyek agar tidak kehilangan fitur.
     */
    public function up(): void
    {
        if (! Schema::hasTable('modules') || ! Schema::hasTable('role_has_modules')) {
            return;
        }

        $marginId = DB::table('modules')->where('key', 'project_margin')->value('id');
        if (! $marginId) {
            return;
        }

        $projectsId = DB::table('modules')->where('key', 'projects')->value('id');
        if ($projectsId) {
            foreach (DB::table('role_has_modules')->where('module_id', $marginId)->pluck('role_id') as $roleId) {
                DB::table('role_has_modules')->insertOrIgnore([
                    'role_id' => $roleId,
                    'module_id' => $projectsId,
                ]);
            }
        }

        DB::table('role_has_modules')->where('module_id', $marginId)->delete();
        DB::table('modules')->where('id', $marginId)->delete();
    }

    public function down(): void
    {
        // Akses yang sudah dilebur tidak dikembalikan otomatis.
    }
};
