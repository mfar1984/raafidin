<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The firm's case bank: the court decisions it relies on, each with the point it is used for, which side it
 * helps, and whether a lawyer has checked it against the law report. An answer keeps what it read there and added.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authorities', function (Blueprint $table) {
            $table->id();
            $table->string('name', 300);
            $table->string('citation', 200)->default('');
            // The name and citation without spaces, punctuation or capitals: the same case is not kept twice.
            $table->string('mark', 190)->index();
            $table->string('court', 120)->default('');
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('issue', 200);
            $table->text('holding');
            $table->text('passages')->nullable();
            $table->text('notes')->nullable();
            $table->string('side', 12)->default('both');
            $table->string('added_by', 120);
            $table->boolean('by_assistant')->default(false);
            $table->string('checked_by', 120)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->json('bank')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn('bank');
        });
        Schema::dropIfExists('authorities');
    }
};
