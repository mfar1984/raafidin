<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // admin, partner or staff.
            $table->string('role', 20)->default('staff');
            $table->boolean('active')->default(true);
            // Two-step verification: the key the authenticator app holds, and the single-use recovery codes. Both encrypted.
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_codes')->nullable();
            $table->timestamp('two_factor_at')->nullable();
            // The last 30-second step a code was accepted for, so one code cannot be used twice.
            $table->unsignedBigInteger('two_factor_step')->nullable();
        });

        // Whoever was added first looks after the app.
        $first = DB::table('users')->min('id');
        if ($first) {
            DB::table('users')->where('id', $first)->update(['role' => 'admin']);
        }

        // The people added to a case. Only used when the firm limits case folders to them.
        Schema::create('legal_case_user', function (Blueprint $table) {
            $table->foreignId('legal_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['legal_case_id', 'user_id']);
        });

        // One line for each answer Claude wrote. Kept apart from the chats, so that the month's spending
        // stays right after a chat is deleted.
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 10, 6)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        // The answers written before this table existed.
        foreach (DB::table('chat_messages')->join('chats', 'chats.id', '=', 'chat_messages.chat_id')
            ->where('chat_messages.role', 'assistant')->whereNotNull('chat_messages.input_tokens')
            ->orderBy('chat_messages.id')
            ->get(['chats.user_id', 'chat_messages.model', 'chat_messages.input_tokens', 'chat_messages.output_tokens', 'chat_messages.cost_usd', 'chat_messages.created_at']) as $row) {
            DB::table('ai_usage')->insert((array) $row);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
        Schema::dropIfExists('legal_case_user');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'active', 'two_factor_secret', 'two_factor_codes', 'two_factor_at', 'two_factor_step']);
        });
    }
};
