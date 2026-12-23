<?php

use App\Support\Organization\DepartmentCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deans, heads of department, and department codes of the plan's shape.
 *
 * A faculty now names its dean and a department its head. The column says who
 * leads; the permissions that go with it are a `dean` or `department_head`
 * role assignment scoped to that faculty or department, which the API keeps
 * in step with the column.
 *
 * A department code becomes two to four capital letters (SE, ACC), because
 * it will go into its students' university numbers. Codes already of that
 * shape are kept in capitals; the others are replaced by one made from the
 * English name, and the old code is kept in `legacy_code`, so a spreadsheet
 * written with it still finds the department and `down()` can put it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faculties', function (Blueprint $table) {
            $table->foreignUuid('dean_user_id')->nullable()->after('building_id')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->string('legacy_code', 50)->nullable()->after('code');
            $table->foreignUuid('head_user_id')->nullable()->after('name_en')
                ->constrained('users')->nullOnDelete();
        });

        $this->shortenDepartmentCodes();
    }

    public function down(): void
    {
        foreach (DB::table('departments')->whereNotNull('legacy_code')->get(['id', 'legacy_code']) as $row) {
            DB::table('departments')->where('id', $row->id)->update(['code' => $row->legacy_code]);
        }

        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('head_user_id');
            $table->dropColumn('legacy_code');
        });
        Schema::table('faculties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dean_user_id');
        });
    }

    private function shortenDepartmentCodes(): void
    {
        $rows = DB::table('departments')->orderBy('code')->get(['id', 'code', 'name_en']);

        // Codes that already fit are settled first, so a made-up one never
        // takes a code somebody chose.
        $taken = [];
        $pending = [];
        foreach ($rows as $row) {
            $upper = DepartmentCode::normalize($row->code);
            if (DepartmentCode::isValid($upper) && ! in_array($upper, $taken, true)) {
                $taken[] = $upper;
                if ($upper !== $row->code) {
                    DB::table('departments')->where('id', $row->id)->update([
                        'code' => $upper,
                        'legacy_code' => $row->code,
                    ]);
                }
            } else {
                $pending[] = $row;
            }
        }

        foreach ($pending as $row) {
            $code = DepartmentCode::suggest((string) $row->name_en, '', $taken);
            $taken[] = $code;
            DB::table('departments')->where('id', $row->id)->update([
                'code' => $code,
                'legacy_code' => $row->code,
            ]);
        }
    }
};
