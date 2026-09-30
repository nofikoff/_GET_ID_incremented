<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_logs', function (Blueprint $table) {
            // The key, not a foreign id: a request may name a project that is registered only later (ADR-006).
            // Binary like projects.key, so the visibility join compares byte for byte and uses the index.
            $table->string('project_key')->collation('utf8mb4_bin')->nullable()->after('user_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('api_logs', function (Blueprint $table) {
            $table->dropIndex(['project_key']);
            $table->dropColumn('project_key');
        });
    }
};
