<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The firm's cases. Everyone who can sign in sees all of them.
        Schema::create('legal_cases', function (Blueprint $table) {
            $table->id();
            // Who registered it. Kept for the record only.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->string('client')->default('');
            $table->string('authority')->default('');
            $table->string('number')->default('');
            // The workflow the case follows and its bundles of documents, as the screen keeps them.
            $table->longText('flow')->nullable();
            $table->longText('bundles')->nullable();
            $table->timestamps();
        });

        // Settings shared by the firm, one row each: the workflow templates, the working days.
        Schema::create('firm_settings', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->longText('value');
            $table->timestamps();
        });

        // A file can sit in a case folder. Such a file is not deleted when it is not in a chat.
        Schema::table('chat_files', function (Blueprint $table) {
            $table->unsignedBigInteger('legal_case_id')->nullable()->index();
        });

        // When a file came into a question with its case folder, the folder's name is kept beside it.
        Schema::table('chat_file_chat_message', function (Blueprint $table) {
            $table->string('folder')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_file_chat_message', fn (Blueprint $table) => $table->dropColumn('folder'));
        Schema::table('chat_files', fn (Blueprint $table) => $table->dropColumn('legal_case_id'));
        Schema::dropIfExists('firm_settings');
        Schema::dropIfExists('legal_cases');
    }
};
