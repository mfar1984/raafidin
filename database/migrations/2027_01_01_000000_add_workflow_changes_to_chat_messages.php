<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            // Answers only: what the assistant changed in a case's workflow while writing this answer,
            // with the workflow as it was before, so the changes can be undone.
            $table->longText('workflow_changes')->nullable();
            // Answers only: how much of the conversation Claude held when the answer ended. An answer that changed
            // a workflow is written in several requests, so its input_tokens count the conversation more than once.
            $table->unsignedInteger('context_tokens')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->dropColumn(['workflow_changes', 'context_tokens']));
    }
};
