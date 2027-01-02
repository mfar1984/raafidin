<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the last check of a law against its publisher's website found.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laws', function (Blueprint $table) {
            // same: the publisher still has the file this text was taken from. changed: it does not. unknown: could not be checked.
            $table->string('check_state', 20)->nullable()->index();
            $table->string('check_note', 400)->nullable();
            $table->timestamp('checked_at')->nullable();
            // The publisher's file as the last check saw it: its address, its size and the date the publisher gives it.
            $table->json('check_seen')->nullable();
            // The publisher's file the text is taken to match, where that is no longer the one recorded with the law files:
            // set when the file's date is first seen, and when someone clears a mark after comparing the texts.
            $table->json('check_base')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('laws', function (Blueprint $table) {
            $table->dropIndex(['check_state']);
        });
        Schema::table('laws', function (Blueprint $table) {
            $table->dropColumn(['check_state', 'check_note', 'checked_at', 'check_seen', 'check_base']);
        });
    }
};
