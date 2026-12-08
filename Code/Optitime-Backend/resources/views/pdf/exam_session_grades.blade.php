{{--
    The mark sheet for one sitting — the final output of the exams flow.

    It used to be four columns headed by a raw session id, with no student
    numbers and no sign of where a mark came from. DomPDF does not shape Arabic
    script, so this sheet is laid out in Latin text and prefers a course's
    English name; the Arabic name is used only when there is no English one.
--}}
@php
    $course = $session['course'] ?? [];
    $pick = function ($node) {
        return (string) ($node['name_en'] ?? '') !== ''
            ? (string) $node['name_en']
            : (string) ($node['name_ar'] ?? $node['name'] ?? '');
    };
    $courseName = $pick($course);
    $marked = collect($rows)->where('graded', true);
    $average = $marked->count() ? round($marked->avg('total'), 1) : null;
    $passed = $marked->where('total', '>=', 60)->count();
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Session grades</title>
    <style>
        @page { margin: 26px 30px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #14162e; }
        .head { border-bottom: 2px solid #4a32cf; padding-bottom: 9px; }
        .brand { font-size: 15px; font-weight: bold; color: #4a32cf; }
        .title { font-size: 13px; font-weight: bold; margin-top: 3px; }
        .who { color: #5b6081; margin-top: 3px; line-height: 1.5; }
        .state { display: inline-block; padding: 2px 8px; border-radius: 9px; font-size: 9px;
                 font-weight: bold; text-transform: uppercase; letter-spacing: .06em; }
        .state--closed { background: #d1fae5; color: #047857; }
        .state--open { background: #fef3c7; color: #b45309; }
        .facts { margin: 10px 0 2px; }
        .fact { display: inline-block; margin-right: 18px; }
        .fact b { font-size: 13px; }
        .fact span { color: #5b6081; font-size: 9px; text-transform: uppercase; letter-spacing: .06em; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d5d9ee; padding: 5px 6px; text-align: left; }
        th { background: #f2f4fd; font-size: 9px; text-transform: uppercase; letter-spacing: .06em; color: #5b6081; }
        td.num { text-align: right; white-space: nowrap; }
        td.total { font-weight: bold; }
        .pending { color: #b45309; font-style: italic; }
        .empty { padding: 16px; text-align: center; color: #5b6081; }
        .sign { margin-top: 26px; color: #5b6081; font-size: 10px; }
        .sign td { border: none; padding-top: 26px; }
        .foot { margin-top: 10px; font-size: 9px; color: #9298b8; }
    </style>
</head>
<body>
    <div class="head">
        <div class="brand">OptiTime</div>
        <div class="title">
            Mark sheet &middot; {{ $course['code'] ?? '' }}@if($courseName !== '') — {{ $courseName }}@endif
        </div>
        <div class="who">
            @if(! empty($session['section_name'])) Section {{ $session['section_name'] }} &middot; @endif
            {{ ucfirst((string) ($session['day'] ?? '')) }}
            {{ $session['start'] ?? '' }}–{{ $session['end'] ?? '' }}
            @if(! empty($session['room'])) &middot; {{ $pick($session['room']) }} @endif
            @if(! empty($session['instructor_name'])) <br>{{ $session['instructor_name'] }} @endif
            <br>
            <span class="state {{ ($session['is_done'] ?? false) ? 'state--closed' : 'state--open' }}">
                {{ ($session['is_done'] ?? false) ? 'Closed' : 'Open' }}
            </span>
            @if(! empty($session['closed_at'])) &middot; closed {{ \Illuminate\Support\Carbon::parse($session['closed_at'])->format('Y-m-d H:i') }} @endif
        </div>
    </div>

    <div class="facts">
        <span class="fact"><b>{{ $session['students'] ?? count($rows) }}</b> <span>Students</span></span>
        <span class="fact"><b>{{ $session['graded'] ?? $marked->count() }}</b> <span>Marked</span></span>
        <span class="fact"><b>{{ $session['remaining'] ?? 0 }}</b> <span>Remaining</span></span>
        <span class="fact"><b>{{ $average ?? '—' }}</b> <span>Average</span></span>
        <span class="fact"><b>{{ $passed }}</b> <span>Passed</span></span>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>University no.</th>
                <th>Student</th>
                <th>Oral<br><small>/{{ $max }}</small></th>
                <th>Lab<br><small>/{{ $max }}</small></th>
                <th>Midterm<br><small>/{{ $max }}</small></th>
                <th>Final<br><small>/{{ $max }}</small></th>
                <th>Total<br><small>/100</small></th>
                <th>Grade</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $index => $row)
                <tr>
                    <td class="num">{{ $index + 1 }}</td>
                    <td>{{ $row['university_number'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    @if($row['graded'])
                        <td class="num">{{ $row['oral'] }}</td>
                        <td class="num">{{ $row['lab'] }}</td>
                        <td class="num">{{ $row['midterm'] }}</td>
                        <td class="num">{{ $row['final'] }}</td>
                        <td class="num total">{{ $row['total'] }}</td>
                        <td>{{ $row['letter_grade'] }}</td>
                    @else
                        {{-- Not marked is not a nought, and the sheet must not imply it is. --}}
                        <td class="pending" colspan="6">Not marked yet</td>
                    @endif
                </tr>
            @empty
                <tr><td class="empty" colspan="9">No students sit this session.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="sign">
        <tr>
            <td>Instructor: ....................................</td>
            <td>Exams officer: ....................................</td>
            <td>Date: ....................</td>
        </tr>
    </table>

    <div class="foot">Generated {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
