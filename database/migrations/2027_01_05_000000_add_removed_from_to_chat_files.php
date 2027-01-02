<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_files', function (Blueprint $table) {
            // A file the assistant took out of a case folder is kept for a while, so that it can be put back:
            // the case it was in, and when it was taken out. After that it is deleted for good.
            $table->unsignedBigInteger('removed_from')->nullable()->index();
            $table->timestamp('removed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_files', function (Blueprint $table) {
            $table->dropIndex(['removed_from']);
            $table->dropColumn(['removed_from', 'removed_at']);
        });
    }
};
