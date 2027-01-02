<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            // Questions only, while the answer is being written. The answer goes on being written on the server
            // when the person leaves the page, so a page opened later has to be able to see how far it has got.
            // The time is renewed every second or two; a time that is no longer renewed means the work has died.
            $table->timestamp('working_at')->nullable();
            // The answer as far as it has been written.
            $table->longText('so_far')->nullable();
            // The last few lines of what the assistant said it was working on.
            $table->text('doing')->nullable();
            // Someone asked for this answer to be stopped. The request writing it sees this and stops.
            $table->boolean('stop_asked')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->dropColumn(['working_at', 'so_far', 'doing', 'stop_asked']));
    }
};
