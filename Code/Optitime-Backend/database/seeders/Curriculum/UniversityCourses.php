<?php

namespace Database\Seeders\Curriculum;

/**
 * The university's own requirements, which every department teaches its
 * students in its own sections: Arabic and English, and four electives.
 *
 * Each entry, as in the faculties' curricula: number => [Arabic name,
 * English name, credit hours, theory hours a week, lab hours a week,
 * semester, group, Arabic description, English description, options].
 * `semester` may differ by faculty (`semesters`), and a faculty may teach a
 * course under its own name (`variants`, as Business English is for the
 * business faculty what Technical English is for the engineers).
 */
final class UniversityCourses
{
    public const COURSES = [
        91 => ['اللغة العربية', 'Arabic Language', 2, 2, 0, 1, 'university_required',
            'تطوير مهارات القراءة والكتابة والتعبير بالعربية الفصحى في السياق الأكاديمي.',
            'Reading, writing and expression in standard Arabic in academic settings.', []],
        92 => ['اللغة الإنكليزية 1', 'English Language 1', 2, 2, 0, 1, 'university_required',
            'أساسيات القواعد والمفردات ومهارات القراءة والاستماع بالإنكليزية.',
            'Foundations of English grammar, vocabulary, reading and listening.', []],
        93 => ['اللغة الإنكليزية 2', 'English Language 2', 2, 2, 0, 2, 'university_required',
            'مهارات الكتابة والمحادثة والقراءة المتقدمة بالإنكليزية.',
            'Writing, conversation and advanced reading in English.', ['pre' => [92]]],
        95 => ['اللغة الإنكليزية التقنية', 'Technical English', 2, 2, 0, 3, 'university_required',
            'قراءة النصوص الهندسية والتقنية وكتابة التقارير بالإنكليزية.',
            'Reading engineering texts and writing technical reports in English.', [
                'pre' => [93],
                'variants' => ['business' => ['اللغة الإنكليزية للأعمال', 'Business English',
                    'لغة المراسلات والتقارير والاجتماعات في بيئة الأعمال.',
                    'The English of business correspondence, reports and meetings.']],
            ]],
        94 => ['مهارات التواصل والعرض', 'Communication and Presentation Skills', 2, 2, 0, 2, 'university_elective',
            'التواصل الفعّال والعروض التقديمية والعمل ضمن فريق.',
            'Effective communication, presentations and teamwork.', []],
        96 => ['أخلاقيات المهنة والتشريعات', 'Professional Ethics and Legislation', 2, 2, 0, 4, 'university_elective',
            'القيم المهنية والمسؤولية القانونية والملكية الفكرية.',
            'Professional values, legal responsibility and intellectual property.', []],
        97 => ['ريادة الأعمال', 'Entrepreneurship', 2, 2, 0, 6, 'university_elective',
            'من الفكرة إلى المشروع: نماذج العمل والتمويل والإطلاق.',
            'From idea to venture: business models, funding and launch.', []],
        98 => ['تاريخ العلوم عند العرب', 'History of Arab Science', 2, 2, 0, 8, 'university_elective',
            'إسهامات العلماء العرب في الرياضيات والطب والفلك والهندسة.',
            'Arab scholars’ contributions to mathematics, medicine, astronomy and engineering.', [
                'semesters' => ['business' => 7],
            ]],
    ];

    /**
     * What the 2019 plans had instead of a course of the 2024 ones, number
     * => entry with `replaces`: the course it gave way to, in its group and
     * semester, and equivalent to it.
     */
    public const PREVIOUS = [
        85 => ['اللغة الإنكليزية 3', 'English Language 3', 2, 2, 0, 3, 'university_required',
            'قراءة النصوص العلمية وكتابة الفقرات والمقالات القصيرة.',
            'Reading scientific texts and writing paragraphs and short essays.', ['pre' => [93], 'replaces' => 95]],
    ];
}
