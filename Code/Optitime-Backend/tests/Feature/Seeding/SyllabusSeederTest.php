<?php

namespace Tests\Feature\Seeding;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseTopic;
use App\Models\Semester;
use App\Models\User;
use App\Services\Curriculum\CourseTopics;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\AcademicTermSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\RolesAndAccountsSeeder;
use Database\Seeders\SyllabusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Every course's syllabus, as `db:seed` gives it: a part for its lectures
 * and one for its lab, fifteen topics each in both languages, laid over the
 * weeks of the current term with the midterm and the last week marked.
 */
class SyllabusSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedSyllabi(?int $weeks = null): void
    {
        $this->seed(RolesAndAccountsSeeder::class);
        $this->seed(AcademicStructureSeeder::class);
        $this->seed(CurriculumSeeder::class);
        $this->seed(AcademicTermSeeder::class);
        if ($weeks !== null) {
            Semester::query()->where('is_active', true)->update(['weeks_count' => $weeks]);
        }
        $this->seed(SyllabusSeeder::class);
    }

    private function topicsOf(string $code)
    {
        return CourseTopic::query()->where('course_id', Course::query()->where('code', $code)->value('id'))
            ->orderBy('week_no')->orderBy('component')->orderBy('sort')->get();
    }

    public function test_every_course_has_a_syllabus_for_each_part_it_teaches_week_by_week(): void
    {
        $this->seedSyllabi();

        $this->assertSame(17, app(CourseTopics::class)->weeksGuide());
        $this->assertSame(9758, CourseTopic::query()->count());
        $byCourse = CourseTopic::query()->get()->groupBy('course_id');
        $courses = Course::query()->get();
        $this->assertCount(436, $courses);
        foreach ($courses as $course) {
            $topics = $byCourse[(string) $course->id] ?? collect();
            $parts = CourseTopics::partsOf($course);
            $this->assertSame($parts, array_values(array_intersect(CourseTopic::COMPONENTS, $topics->pluck('component')->unique()->all())), $course->code);
            foreach ($parts as $part) {
                $mine = $topics->where('component', $part);
                // One topic a week across the term's seventeen, in both languages.
                $this->assertCount(17, $mine, "{$course->code} {$part}");
                $this->assertSame(range(1, 17), $mine->pluck('week_no')->sort()->values()->all(), "{$course->code} {$part}");
                $this->assertFalse($mine->contains(fn ($t) => trim((string) $t->title_ar) === '' || trim((string) $t->title_en) === ''), $course->code);
                $this->assertSame(17, $mine->pluck('title_ar')->unique()->count(), "{$course->code} {$part}: no topic twice");
            }
        }

        // The midterm halfway and the last week, as each kind of part has them.
        $calculus = $this->topicsOf('SE101');
        $this->assertSame('مراجعة وامتحان منتصف الفصل', $calculus->firstWhere('week_no', 9)->title_ar);
        $this->assertSame('Course review', $calculus->firstWhere('week_no', 17)->title_en);
        $this->assertSame('الأعداد الحقيقية والمتراجحات والقيمة المطلقة', $calculus->firstWhere('week_no', 1)->title_ar);
        $programming = $this->topicsOf('SE103');
        $this->assertEqualsCanonicalizing(['theory', 'lab'], $programming->pluck('component')->unique()->values()->all());
        $this->assertSame('Midterm practical test', $programming->where('component', 'lab')->firstWhere('week_no', 9)->title_en);
        $this->assertSame('Final practical exam', $programming->where('component', 'lab')->firstWhere('week_no', 17)->title_en);
        $project = $this->topicsOf('SE557');
        $this->assertSame(['lab'], $project->pluck('component')->unique()->values()->all(), 'a graduation project has no lectures');
        $this->assertSame('Presenting and defending the project before the committee', $project->firstWhere('week_no', 17)->title_en);
        $training = $this->topicsOf('STR437');
        $this->assertSame('The mid-training report', $training->firstWhere('week_no', 9)->title_en);
    }

    public function test_a_course_shares_its_syllabus_with_its_copies_and_a_faculty_its_own_version(): void
    {
        $this->seedSyllabi();

        $titles = fn (string $code) => $this->topicsOf($code)->map(fn ($t) => $t->component.$t->week_no.$t->title_ar)->all();
        // The common years in both departments of a faculty, and the university's courses in every one.
        $this->assertSame($titles('SE212'), $titles('NCS212'));
        $this->assertSame($titles('SE191'), $titles('ACC191'));
        $this->assertSame($titles('STR101'), $titles('SE101'), 'calculus is the same across faculties, as it is equivalent');
        // Business English is the business faculty's own Technical English.
        $this->assertNotSame($titles('SE295'), $titles('ACC295'));
        $this->assertSame('لغة الأعمال: المفردات الأساسية', $this->topicsOf('ACC295')->firstWhere('week_no', 1)->title_ar);
    }

    public function test_the_syllabus_screen_reads_it_and_the_editor_takes_it_back_unchanged(): void
    {
        $this->seedSyllabi();
        Sanctum::actingAs(User::query()->where('email', 'academics@optitime.local')->sole());

        foreach (['SE103' => ['theory', 'lab'], 'SE101' => ['theory'], 'STR557' => ['lab'], 'MAR458' => ['theory']] as $code => $parts) {
            $id = Course::query()->where('code', $code)->value('id');
            $shown = $this->getJson("/api/admin/courses/{$id}/topics")->assertOk()
                ->assertJsonPath('parts', $parts)
                ->assertJsonPath('weeks', 17);
            $this->assertCount(17 * count($parts), $shown->json('topics'));

            // Saved back as the screen sends it: accepted, and nothing changes.
            $this->putJson("/api/admin/courses/{$id}/topics", ['topics' => $shown->json('topics')])->assertOk();
            $this->assertSame($shown->json('topics'), $this->getJson("/api/admin/courses/{$id}/topics")->json('topics'));
        }
        $this->assertSame(0, AuditLog::query()->where('action', 'courses.topics')->count(), 'nothing was changed');
    }

    public function test_a_shorter_term_takes_two_topics_in_some_weeks(): void
    {
        $this->seedSyllabi(14);

        $topics = $this->topicsOf('SE212')->where('component', 'theory');
        $this->assertCount(17, $topics);
        $this->assertSame(range(1, 14), $topics->pluck('week_no')->unique()->sort()->values()->all(), 'every week of the term has a topic');
        $this->assertSame('مراجعة وامتحان منتصف الفصل', $topics->firstWhere('week_no', 7)->title_ar);
        $this->assertSame('مراجعة عامة للمقرر', $topics->firstWhere('week_no', 14)->title_ar);
        $this->assertSame(3, $topics->countBy('week_no')->filter(fn ($n) => $n === 2)->count(), 'fifteen topics in twelve weeks');
    }

    public function test_a_second_run_keeps_a_syllabus_somebody_changed(): void
    {
        $this->seedSyllabi();

        $course = Course::query()->where('code', 'SE212')->sole();
        CourseTopic::query()->where('course_id', $course->id)->where('component', 'lab')->delete();
        CourseTopic::query()->where('course_id', $course->id)->where('week_no', 1)->update(['title_ar' => 'مدخل كتبه المدرس']);
        $before = CourseTopic::query()->count();

        $this->seed(SyllabusSeeder::class);

        $this->assertSame($before, CourseTopic::query()->count());
        $this->assertSame(0, CourseTopic::query()->where('course_id', $course->id)->where('component', 'lab')->count(), 'its syllabus stays as it was left');
        $this->assertSame('مدخل كتبه المدرس', CourseTopic::query()->where('course_id', $course->id)->where('week_no', 1)->value('title_ar'));
    }
}
