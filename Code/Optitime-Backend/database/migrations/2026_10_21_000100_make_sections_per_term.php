<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 4: sections belong to a term.
 *
 * v1's sections belonged to a course and served every term. The plan's
 * `sections` belong to a term and its offering, with a component (theory,
 * lab, tutorial), a number, a theory section a lab or tutorial is tied to,
 * a delivery mode and language, restrictions (programmes, years, gender), a
 * status (planned, open, closed, cancelled) and notes; and each teacher on a
 * section has a role (primary, co-instructor, assistant) and a load share.
 *
 * The data moves so that no lecture changes:
 * - a section goes to the term whose timetables use it; one used by several
 *   terms' timetables stays with the latest (the current one first) and is
 *   copied for each of the others, whose lectures follow the copy;
 * - a section no timetable uses goes to the current term (else the latest);
 * - each is tied to its course's offering in that term, when there is one;
 * - its component comes from its kind (a lab section is a lab, any other
 *   theory), and it is numbered in its term and course: 01, 02… for theory,
 *   L1, L2… for labs;
 * - its status follows its term's phase: planned while the term is planned
 *   or timetabled, open during registration, closed after;
 * - the first teacher on a section is its primary teacher, any other a
 *   co-instructor; each counts in full (a share of 1).
 *
 * v1's names were unique within a course; they are now unique within a
 * course's term. Rolled back, sections of one course sharing a name are
 * merged back into the oldest, with their teachers and lectures.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_sections', function (Blueprint $table) {
            // The course's key leans on the (course, name) unique index; it
            // gets one of its own before that index is replaced.
            $table->index('course_id', 'course_sections_course_id_index');
        });

        Schema::table('course_sections', function (Blueprint $table) {
            $table->foreignUuid('semester_id')->nullable()->after('course_id')->constrained('semesters')->cascadeOnDelete();
            $table->foreignUuid('course_offering_id')->nullable()->after('semester_id')->constrained('course_offerings')->nullOnDelete();
            $table->string('component', 10)->default('theory')->after('section_type');
            $table->string('section_number', 5)->nullable()->after('component');
            $table->foreignUuid('parent_section_id')->nullable()->after('section_number')->constrained('course_sections')->nullOnDelete();
            $table->string('delivery_mode', 15)->default('in_person');
            $table->string('language', 5)->default('ar');
            $table->json('restrictions')->nullable();
            $table->string('status', 15)->default('planned');
            $table->text('cancelled_reason')->nullable();
            $table->text('notes')->nullable();
        });

        Schema::table('course_section_instructors', function (Blueprint $table) {
            $table->string('role', 15)->default('primary');
            $table->decimal('load_share', 4, 2)->default(1);
        });

        // A section several terms used is copied under its own name for each
        // of them, so v1's one name per course goes before the data moves.
        Schema::table('course_sections', function (Blueprint $table) {
            $table->dropUnique(['course_id', 'section_name']);
        });

        $this->attachToTerms();

        Schema::table('course_sections', function (Blueprint $table) {
            $table->unique(['semester_id', 'course_id', 'section_name'], 'course_sections_term_course_name_unique');
            $table->unique(['semester_id', 'course_id', 'component', 'section_number'], 'course_sections_term_course_number_unique');
            $table->index(['semester_id', 'status'], 'course_sections_term_status_index');
        });
    }

    public function down(): void
    {
        $this->mergeByName();

        Schema::table('course_sections', function (Blueprint $table) {
            $table->dropForeign(['parent_section_id']);
            $table->dropForeign(['semester_id']);
            $table->dropForeign(['course_offering_id']);
        });
        Schema::table('course_sections', function (Blueprint $table) {
            $table->dropUnique('course_sections_term_course_name_unique');
            $table->dropUnique('course_sections_term_course_number_unique');
            $table->dropIndex('course_sections_term_status_index');
        });
        Schema::table('course_sections', function (Blueprint $table) {
            $table->dropColumn([
                'semester_id', 'course_offering_id', 'component', 'section_number', 'parent_section_id',
                'delivery_mode', 'language', 'restrictions', 'status', 'cancelled_reason', 'notes',
            ]);
        });
        Schema::table('course_sections', function (Blueprint $table) {
            $table->unique(['course_id', 'section_name']);
        });
        Schema::table('course_sections', function (Blueprint $table) {
            $table->dropIndex('course_sections_course_id_index');
        });

        Schema::table('course_section_instructors', function (Blueprint $table) {
            $table->dropColumn(['role', 'load_share']);
        });
    }

    /** Every section to its term, as the timetables use it. */
    private function attachToTerms(): void
    {
        $terms = DB::table('semesters')->get(['id', 'start_date', 'status', 'is_active'])->keyBy(fn ($t) => (string) $t->id);
        if ($terms->isEmpty()) {
            return;
        }
        $startOf = fn (string $id): string => (string) ($terms[$id]->start_date ?? '');
        $current = $terms->first(fn ($t) => (bool) $t->is_active)
            ?? $terms->sortByDesc(fn ($t) => (string) $t->start_date)->first();
        $currentId = (string) $current->id;

        $offeringOf = [];
        foreach (DB::table('course_offerings')->get(['id', 'course_id', 'semester_id']) as $offering) {
            $offeringOf[$offering->course_id.'|'.$offering->semester_id] = (string) $offering->id;
        }
        $planTerm = DB::table('semester_schedule_plans')->pluck('semester_id', 'id')->map(fn ($id) => (string) $id)->all();

        // Which terms each teacher-on-a-section's lectures are in.
        $assignmentTerms = [];
        foreach (DB::table('schedule_sessions')->select('section_instructor_id', 'schedule_plan_id')->distinct()->get() as $row) {
            $term = $planTerm[(string) $row->schedule_plan_id] ?? null;
            if ($term !== null) {
                $assignmentTerms[(string) $row->section_instructor_id][$term] = true;
            }
        }
        $assignments = DB::table('course_section_instructors')->orderBy('created_at')->orderBy('id')->get()
            ->groupBy(fn ($a) => (string) $a->section_id);

        $sections = DB::table('course_sections')->orderBy('created_at')->orderBy('id')->get();
        $now = Carbon::now();
        foreach ($sections as $section) {
            $id = (string) $section->id;
            $own = $assignments[$id] ?? collect();
            $used = [];
            foreach ($own as $assignment) {
                $used += $assignmentTerms[(string) $assignment->id] ?? [];
            }
            $used = array_keys($used);
            usort($used, fn ($a, $b) => strcmp($startOf($b), $startOf($a)));
            $home = $used === [] ? $currentId : (in_array($currentId, $used, true) ? $currentId : $used[0]);

            DB::table('course_sections')->where('id', $id)->update([
                'semester_id' => $home,
                'course_offering_id' => $offeringOf[$section->course_id.'|'.$home] ?? null,
                'component' => $section->section_type === 'lab' ? 'lab' : 'theory',
            ]);

            // Used by more than one term: a copy for each other one, which its lectures follow.
            foreach ($used as $term) {
                if ($term === $home) {
                    continue;
                }
                $copyId = (string) Str::uuid();
                DB::table('course_sections')->insert([
                    'id' => $copyId,
                    'course_id' => $section->course_id,
                    'semester_id' => $term,
                    'course_offering_id' => $offeringOf[$section->course_id.'|'.$term] ?? null,
                    'section_name' => $section->section_name,
                    'section_type' => $section->section_type,
                    'component' => $section->section_type === 'lab' ? 'lab' : 'theory',
                    'capacity' => $section->capacity,
                    'meetings_per_week' => $section->meetings_per_week,
                    'meeting_minutes' => $section->meeting_minutes,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $plans = array_keys(array_filter($planTerm, fn ($t) => $t === $term));
                foreach ($own as $assignment) {
                    if (! isset($assignmentTerms[(string) $assignment->id][$term])) {
                        continue;
                    }
                    $copyAssignment = (string) Str::uuid();
                    DB::table('course_section_instructors')->insert([
                        'id' => $copyAssignment,
                        'section_id' => $copyId,
                        'instructor_id' => $assignment->instructor_id,
                        'created_at' => $assignment->created_at,
                    ]);
                    DB::table('schedule_sessions')
                        ->where('section_instructor_id', $assignment->id)
                        ->whereIn('schedule_plan_id', $plans)
                        ->update(['section_instructor_id' => $copyAssignment]);
                }
            }
        }

        // Numbers within each term and course: 01, 02… for theory, L1, L2… for labs.
        $all = DB::table('course_sections')->orderBy('created_at')->orderBy('section_name')->orderBy('id')
            ->get(['id', 'course_id', 'semester_id', 'component']);
        $next = [];
        foreach ($all as $section) {
            $key = $section->course_id.'|'.$section->semester_id.'|'.$section->component;
            $next[$key] = ($next[$key] ?? 0) + 1;
            $number = $section->component === 'lab' ? 'L'.$next[$key] : str_pad((string) $next[$key], 2, '0', STR_PAD_LEFT);
            $phase = (string) ($terms[(string) $section->semester_id]->status ?? 'planning');
            DB::table('course_sections')->where('id', $section->id)->update([
                'section_number' => $number,
                'status' => match ($phase) {
                    'planning', 'scheduling' => 'planned',
                    'registration' => 'open',
                    default => 'closed',
                },
            ]);
        }

        // The first teacher on a section is its primary teacher, any other a co-instructor.
        foreach (DB::table('course_section_instructors')->orderBy('created_at')->orderBy('id')->get(['id', 'section_id'])->groupBy('section_id') as $rows) {
            $others = $rows->slice(1)->pluck('id')->all();
            if ($others !== []) {
                DB::table('course_section_instructors')->whereIn('id', $others)->update(['role' => 'co_instructor']);
            }
        }
    }

    /** Sections of one course sharing a name become one again, the oldest, with every teacher and lecture. */
    private function mergeByName(): void
    {
        $groups = DB::table('course_sections')->orderBy('created_at')->orderBy('id')->get(['id', 'course_id', 'section_name'])
            ->groupBy(fn ($s) => $s->course_id.'|'.$s->section_name)
            ->filter(fn ($group) => $group->count() > 1);
        foreach ($groups as $group) {
            $keep = (string) $group->first()->id;
            foreach ($group->slice(1) as $duplicate) {
                foreach (DB::table('course_section_instructors')->where('section_id', $duplicate->id)->get() as $assignment) {
                    $same = DB::table('course_section_instructors')->where('section_id', $keep)->where('instructor_id', $assignment->instructor_id)->value('id');
                    if ($same === null) {
                        DB::table('course_section_instructors')->where('id', $assignment->id)->update(['section_id' => $keep]);

                        continue;
                    }
                    DB::table('schedule_sessions')->where('section_instructor_id', $assignment->id)->update(['section_instructor_id' => $same]);
                    DB::table('course_section_instructors')->where('id', $assignment->id)->delete();
                }
                DB::table('course_sections')->where('parent_section_id', $duplicate->id)->update(['parent_section_id' => null]);
                DB::table('course_sections')->where('id', $duplicate->id)->delete();
            }
        }
    }
};
