<?php

use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first seeder stored each system role's code as its Arabic name ("admin")
 * and gave every role the same colour. Those placeholders are replaced with
 * real names and distinct colours; anything an administrator set is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (RbacCatalogue::PRESENTATION as $code => [$nameAr, $nameEn, $color]) {
            $role = DB::table('roles')->where('code', $code)->first();
            if (! $role) {
                continue;
            }

            $changes = [];
            if (in_array(strtolower(trim((string) $role->name_ar)), ['', $code], true)) {
                $changes['name_ar'] = $nameAr;
            }
            if (in_array(strtolower(trim((string) $role->name_en)), ['', $code], true)) {
                $changes['name_en'] = $nameEn;
            }
            if (strtolower((string) $role->sidebar_color) === '#4361ee') {
                $changes['sidebar_color'] = $color;
            }

            if ($changes !== []) {
                DB::table('roles')->where('id', $role->id)->update($changes + ['updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Presentation only; nothing to undo.
    }
};
