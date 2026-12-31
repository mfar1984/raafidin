<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            // How Claude gets it: pdf, image, or text (Word, Excel, PowerPoint and text files, read into text).
            $table->string('kind', 10);
            $table->unsignedBigInteger('size');
            // The file as uploaded, in private storage.
            $table->string('path');
            // What is sent to Claude: the same file, or a version made from it (the text, or a smaller picture).
            $table->string('sent_path');
            $table->string('sent_mime', 60);
            $table->unsignedBigInteger('sent_size');
            $table->unsignedInteger('pages')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_file_chat_message', function (Blueprint $table) {
            $table->foreignId('chat_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chat_file_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->primary(['chat_message_id', 'chat_file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_file_chat_message');
        Schema::dropIfExists('chat_files');
    }
};
