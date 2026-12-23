<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * An employee number for every staff account — teachers and every other
 * employee — to sign in with, as a student signs in with a university number.
 *
 * The number is the plan's `employees.employee_number` ("EMP-000123"), taken
 * from the `employee` number sequence so two accounts made at the same moment
 * never share one. It is held on the account until human resources arrives
 * with its employee records, which will read it from there.
 *
 * Staff who already exist are numbered in the order they joined, and the
 * sequence carries on from the last of them. `down()` removes the numbers and
 * the sequence; nobody loses anything else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_number', 20)->nullable()->unique()->after('username');
        });

        $this->numberExistingStaff();
    }

    /** Staff without a number, in the order they joined; the sequence carries on after them. */
    private function numberExistingStaff(): void
    {
        $last = (int) DB::table('number_sequences')->where('key', 'employee')->where('period', 'all')->value('last_value');
        $staff = DB::table('users')->where('user_type', 'staff')->whereNull('employee_number')
            ->orderBy('created_at')->orderBy('id')->pluck('id');

        foreach ($staff as $id) {
            // A username that happens to read like a number is left to its owner.
            do {
                $last++;
                $number = sprintf('EMP-%06d', $last);
            } while (DB::table('users')->where('username', $number)->orWhere('employee_number', $number)->exists());

            DB::table('users')->where('id', $id)->update(['employee_number' => $number]);
        }

        $now = now();
        $exists = DB::table('number_sequences')->where('key', 'employee')->where('period', 'all')->exists();
        if ($exists) {
            DB::table('number_sequences')->where('key', 'employee')->where('period', 'all')
                ->update(['last_value' => $last, 'updated_at' => $now]);
        } else {
            DB::table('number_sequences')->insert([
                'id' => (string) Str::uuid(),
                'key' => 'employee',
                'period' => 'all',
                'prefix' => 'EMP',
                'last_value' => $last,
                'padding' => 6,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['employee_number']);
            $table->dropColumn('employee_number');
        });
        DB::table('number_sequences')->where('key', 'employee')->where('period', 'all')->delete();
    }
};
