<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_assets', function (Blueprint $table) {
            $table->binary('file_data')->nullable()->after('file_path');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE project_assets MODIFY file_data LONGBLOB NULL');
        }
    }

    public function down(): void
    {
        Schema::table('project_assets', function (Blueprint $table) {
            $table->dropColumn('file_data');
        });
    }
};
