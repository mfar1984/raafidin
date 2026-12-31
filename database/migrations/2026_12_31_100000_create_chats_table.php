<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamp('asked_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12);
            $table->longText('content');
            // 0 is the part still sent to Claude; 1, 2, 3 are archived parts, oldest first.
            $table->unsignedSmallInteger('part')->default(0);
            $table->timestamp('archived_at')->nullable();
            // Answers only: how it ended, which model wrote it and what it used.
            $table->string('stop_reason', 40)->nullable();
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            // Set when the answer failed or was cut short. Such a turn is shown but not sent to Claude again.
            $table->string('error')->nullable();
            $table->timestamps();

            $table->index(['chat_id', 'part', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chats');
    }
};
