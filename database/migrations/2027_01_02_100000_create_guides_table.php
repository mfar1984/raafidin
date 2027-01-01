<?php

use App\Models\Guide;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The firm's drafting guides, with the first drafts that come with the application (database/guides).
 * The firm reads them, corrects them and adds its own on the Drafting guides screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('title', 200);
            $table->string('use_when', 400)->default('');
            $table->text('body');
            $table->string('checked_by', 120)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        foreach (glob(database_path('guides/*.md')) ?: [] as $file) {
            $guide = Guide::parse((string) file_get_contents($file));

            if ($guide) {
                DB::table('guides')->insert($guide + [
                    'key' => Str::slug(preg_replace('/^\d+-/', '', basename($file, '.md'))),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('guides');
    }
};
