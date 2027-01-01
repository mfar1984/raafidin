<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The law library (the text of statutes, cut into provisions, for the assistant to look up and quote),
 * and what the firm and the assistant remember about a case between chats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laws', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 190)->unique();
            $table->string('title', 300);
            // "Act 136", "Cap. 81", "P.U. (A) 205/2012"; empty for the Constitution.
            $table->string('number', 80)->default('');
            $table->string('kind', 40);
            // Federal, Sarawak or Sabah.
            $table->string('place', 40)->default('Federal')->index();
            // What one provision is called: section, Article, Order and rule.
            $table->string('unit', 40)->default('section');
            // The date the text is current to, where the source says. Later amendments are not in it.
            $table->date('as_at')->nullable();
            // The date in the source's own words, where it gives a month and no day ("April 2012").
            $table->string('as_at_text', 60)->nullable();
            $table->string('edition', 300)->default('');
            $table->string('source', 300)->default('');
            $table->string('source_file', 300)->default('');
            $table->date('fetched_on')->nullable();
            $table->unsignedInteger('pieces')->default(0);
            // Tells an unchanged file from a changed one when the library is imported again.
            $table->string('mark', 64)->default('');
            $table->timestamps();
        });

        Schema::create('law_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('law_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            // "74", "O. 18 r. 19", "First Schedule (part 2)", "Form 16A".
            $table->string('number', 80);
            $table->string('heading', 500)->default('');
            $table->string('part', 500)->default('');
            $table->unsignedInteger('page')->default(0);
            $table->longText('body');
            $table->index(['law_id', 'position']);
            $table->index(['law_id', 'number']);
        });

        Schema::table('legal_cases', function (Blueprint $table) {
            // What is worth remembering about the case between chats: a list of short notes.
            $table->json('notes')->nullable();
        });

        Schema::table('chat_files', function (Blueprint $table) {
            // What the document is and what it shows, written by the assistant the first time it reads it.
            $table->text('digest')->nullable();
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            // On an answer: the provisions it read in the law library.
            $table->json('library')->nullable();
            // On a question: the cases the chat was about, also when none of their files came with it.
            $table->json('case_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', fn (Blueprint $table) => $table->dropColumn(['library', 'case_ids']));
        Schema::table('chat_files', fn (Blueprint $table) => $table->dropColumn('digest'));
        Schema::table('legal_cases', fn (Blueprint $table) => $table->dropColumn('notes'));
        Schema::dropIfExists('law_sections');
        Schema::dropIfExists('laws');
    }
};
