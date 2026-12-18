<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('categories', 'requires_nominative')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->boolean('requires_nominative')->default(false)->after('is_tax_deductible');
            });
        }

        // Sebelumnya hanya akun 5-201 (Jamuan & Entertainment) yang wajib nominatif.
        DB::table('categories')->where('code', '5-201')->update(['requires_nominative' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('categories', 'requires_nominative')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropColumn('requires_nominative');
            });
        }
    }
};
