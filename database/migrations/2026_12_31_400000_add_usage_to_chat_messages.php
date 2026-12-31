<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            // Of input_tokens, how many were read from the cache (cheap) and how many were written to it.
            $table->unsignedInteger('cache_read_tokens')->nullable();
            $table->unsignedInteger('cache_write_tokens')->nullable();
            // What the answer cost at the list price on the day, in US dollars. Null when the price is not known.
            $table->decimal('cost_usd', 10, 6)->nullable();
            // Questions only: the details of a case whose folder came with the question (client, role, workflow), as Claude was told them.
            $table->text('context')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->dropColumn(['cache_read_tokens', 'cache_write_tokens', 'cost_usd', 'context']));
    }
};
