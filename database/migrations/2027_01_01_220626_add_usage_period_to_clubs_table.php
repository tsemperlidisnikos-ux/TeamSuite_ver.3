<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->date('usage_starts_on')->nullable()->after('is_active');
            $table->date('usage_ends_on')->nullable()->after('usage_starts_on');
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn(['usage_starts_on', 'usage_ends_on']);
        });
    }
};
