<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The case details that go to Claude with a question now list every step of the workflow,
     * so they can be longer than a TEXT column holds.
     */
    public function up(): void
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->longText('context')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->text('context')->nullable()->change());
    }
};
