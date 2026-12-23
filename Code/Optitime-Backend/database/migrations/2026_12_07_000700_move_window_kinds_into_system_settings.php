<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The database follows the ERD (asked on 7 December 2026): the kinds of
 * window a term is given are a setting.
 *
 * The ERD names a window's kind by a code (`semester_windows.type`) and keeps
 * what an installation sets in `system_settings`. The kinds (the system's own
 * and those academic affairs adds, with their names, whom they concern,
 * whether those are told, and whether they are still given) had a table of
 * their own; they are one setting now, `calendar.window_kinds`, a list in
 * their order, each keeping its id and code. A window's kind is checked by
 * the screens that give it, as it was before there was a table.
 *
 * Rolled back, the kinds go back to their own table, and a window's kind to
 * its foreign key.
 */
return new class extends Migration
{
    private const KEY = 'calendar.window_kinds';

    public function up(): void
    {
        $kinds = DB::table('window_kinds')->orderBy('sort_order')->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (object $kind) => [
                'id' => $kind->id,
                'code' => $kind->code,
                'name_ar' => $kind->name_ar,
                'name_en' => $kind->name_en,
                'about_ar' => $kind->about_ar,
                'about_en' => $kind->about_en,
                'audiences' => array_values(json_decode((string) $kind->audiences, true) ?: []),
                'announces' => (bool) $kind->announces,
                'is_builtin' => (bool) $kind->is_builtin,
                'is_active' => (bool) $kind->is_active,
                'sort_order' => (int) $kind->sort_order,
            ])->values()->all();

        DB::table('system_settings')->insert([
            'key' => self::KEY,
            'group' => 'calendar',
            'type' => 'list',
            'value' => json_encode($kinds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'is_public' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // By its column: SQLite drops a foreign key by nothing else.
        Schema::table('semester_windows', function (Blueprint $table) {
            $table->dropForeign(['type']);
        });
        Schema::dropIfExists('window_kinds');
    }

    public function down(): void
    {
        Schema::create('window_kinds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('name_ar', 120);
            $table->string('name_en', 120);
            $table->string('about_ar', 300)->nullable();
            $table->string('about_en', 300)->nullable();
            $table->json('audiences');
            $table->boolean('announces')->default(false);
            $table->boolean('is_builtin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        $kinds = json_decode((string) DB::table('system_settings')->where('key', self::KEY)->value('value'), true) ?: [];
        foreach ($kinds as $kind) {
            DB::table('window_kinds')->insert([
                'id' => $kind['id'],
                'code' => $kind['code'],
                'name_ar' => $kind['name_ar'],
                'name_en' => $kind['name_en'],
                'about_ar' => $kind['about_ar'] ?? null,
                'about_en' => $kind['about_en'] ?? null,
                'audiences' => json_encode(array_values($kind['audiences'] ?? [])),
                'announces' => (bool) ($kind['announces'] ?? false),
                'is_builtin' => (bool) ($kind['is_builtin'] ?? false),
                'is_active' => (bool) ($kind['is_active'] ?? true),
                'sort_order' => (int) ($kind['sort_order'] ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        DB::table('system_settings')->where('key', self::KEY)->delete();

        Schema::table('semester_windows', function (Blueprint $table) {
            $table->foreign('type')->references('code')->on('window_kinds')->restrictOnDelete();
        });
    }
};
