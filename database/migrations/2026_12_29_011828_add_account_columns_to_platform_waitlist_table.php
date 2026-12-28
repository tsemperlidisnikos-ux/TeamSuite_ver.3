<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_waitlist', function (Blueprint $table) {
            $table->foreignUuid('club_id')->nullable()->after('notes')->constrained('clubs')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->after('club_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('platform_waitlist', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropConstrainedForeignId('club_id');
        });
    }
};
