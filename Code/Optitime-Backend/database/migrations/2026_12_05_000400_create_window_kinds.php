<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * The kinds of window a term is given, as a list the calendar's keepers add to
 * (App\Models\WindowKind).
 *
 * The kinds were nine names fixed in the code. The work the system does keeps
 * its kinds, and gains one: building the term's timetable. Beside them,
 * academic affairs can now name a kind of its own ("graduation projects handed
 * in", "transfer requests") and say whom it concerns: it is shown on their
 * calendars, and they are told when a window of it opens and the day before it
 * closes. Work the system does not do cannot be held to a window; that stays
 * with the kinds of its own work (App\Enums\WindowType::enforced()).
 *
 * A window names its kind by code, and the code has to be one of these (a
 * foreign key on `semester_windows.type`). The notices already sent of a
 * window opening or closing are given its kind's names, as the new ones carry
 * them. Rolled back, a window of a kind the fixed list did not have goes with
 * its kind.
 */
return new class extends Migration
{
    /** The system's own kinds, in the order a term meets them: [code, ar, en, about ar, about en, audiences, told]. */
    private const BUILT_IN = [
        ['availability', 'إدخال أوقات التفرغ', 'Entering availability', 'يُدخل فيها المدرّسون أوقات تفرغهم للفصل القادم.', 'Teachers enter their availability for the coming term.', ['teachers'], true],
        ['timetabling', 'إعداد الجداول', 'Building the timetable', 'يولّد فيها المنسقون جدول الفصل ويعدّلونه ويرسلونه للاعتماد.', "Coordinators generate the term's timetable, change it and send it for approval.", ['coordinators'], true],
        ['advising', 'الإرشاد الأكاديمي', 'Academic advising', 'يلتقي فيها الطلاب مرشديهم قبل التسجيل.', 'Students meet their advisers before registering.', ['students', 'teachers'], false],
        ['registration', 'التسجيل في المقررات', 'Registering for courses', 'يسجّل فيها الطلاب في شعب الجدول المنشور.', 'Students register in the published sections.', ['students'], false],
        ['add_drop', 'السحب والإضافة', 'Adding and dropping', 'يبدّل فيها الطلاب شعبهم في أول الدراسة.', 'Students change their sections early in the term.', ['students'], false],
        ['withdrawal', 'الانسحاب من المقررات', 'Withdrawing from courses', 'ينسحب فيها الطالب من مقرر دون أن يرسب فيه.', 'A student leaves a course without failing it.', ['students'], false],
        ['evaluation', 'تقييم المقررات', 'Evaluating courses', 'يقيّم فيها الطلاب مقرراتهم ومدرّسيهم.', 'Students evaluate their courses and teachers.', ['students', 'teachers'], false],
        ['grade_entry', 'رصد العلامات', 'Entering marks', 'تُرصد فيها العلامات وتُغلق كشوفها.', 'Marks are entered and their sheets closed.', ['exams_office'], true],
        ['grade_appeal', 'التظلم من العلامات', 'Appealing marks', 'يتظلّم فيها الطلاب من علاماتهم.', 'Students appeal their marks.', ['students'], false],
        ['graduation_application', 'التقدّم للتخرج', 'Applying to graduate', 'يتقدّم فيها المتوقَّع تخرجهم بطلباتهم.', 'Students expecting to graduate apply.', ['students'], false],
    ];

    /** The one kind of the system's own the fixed list did not have. */
    private const GAINED = 'timetabling';

    public function up(): void
    {
        Schema::create('window_kinds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // What a window names it by; the system's own kinds are known by theirs.
            $table->string('code', 30)->unique();
            $table->string('name_ar', 120);
            $table->string('name_en', 120);
            $table->string('about_ar', 300)->nullable();
            $table->string('about_en', 300)->nullable();
            // Whom it concerns: students, teachers, coordinators, the exams office.
            $table->json('audiences');
            // Whether they are told when a window of it opens and before it closes.
            $table->boolean('announces')->default(false);
            $table->boolean('is_builtin')->default(false);
            // Retired, it is offered for no new window; the ones it has stay.
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        $rows = [];
        foreach (self::BUILT_IN as $i => [$code, $ar, $en, $aboutAr, $aboutEn, $audiences, $told]) {
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'code' => $code,
                'name_ar' => $ar,
                'name_en' => $en,
                'about_ar' => $aboutAr,
                'about_en' => $aboutEn,
                'audiences' => json_encode($audiences),
                'announces' => $told,
                'is_builtin' => true,
                'is_active' => true,
                'sort_order' => $i + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('window_kinds')->insert($rows);

        Schema::table('semester_windows', function (Blueprint $table) {
            $table->foreign('type')->references('code')->on('window_kinds')->restrictOnDelete();
        });

        // The notices already sent name their window's kind, as new ones do.
        $names = collect(self::BUILT_IN)->keyBy(0);
        DB::table('notifications')
            ->whereIn('type', ['window_opened', 'window_closing'])
            ->orderBy('id')
            ->chunkById(500, function ($notices) use ($names) {
                foreach ($notices as $notice) {
                    $payload = json_decode((string) $notice->payload, true) ?: [];
                    $kind = $names->get($payload['window_type'] ?? '');
                    if ($kind === null || isset($payload['window_name'])) {
                        continue;
                    }
                    DB::table('notifications')->where('id', $notice->id)->update([
                        'payload' => json_encode($payload + ['window_name' => $kind[2], 'window_name_ar' => $kind[1]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                }
            });
    }

    public function down(): void
    {
        $fixed = collect(self::BUILT_IN)->pluck(0)->reject(fn (string $code) => $code === self::GAINED)->all();
        DB::table('semester_windows')->whereNotIn('type', $fixed)->delete();

        // By its column: SQLite drops a foreign key by nothing else.
        Schema::table('semester_windows', function (Blueprint $table) {
            $table->dropForeign(['type']);
        });
        Schema::dropIfExists('window_kinds');
    }
};
