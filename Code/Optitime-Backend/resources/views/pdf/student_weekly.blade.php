{{--
    The student's week as a printable sheet.

    DomPDF does not shape Arabic script, so this document is laid out in Latin
    text and prefers a course's English name; the Arabic name is only used when
    a course has no English one, which is still better than printing nothing.
--}}
@php
    $items = $data['items'] ?? [];
    $semester = $data['semester'] ?? null;
    $state = $data['state'] ?? 'published';

    $dayOrder = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    $rows = collect($items)
        ->sortBy([
            fn ($row) => array_search(strtolower((string) ($row['day_of_week'] ?? '')), $dayOrder, true),
            fn ($row) => (string) ($row['start_time'] ?? ''),
        ])
        ->values();

    $minutes = $rows->sum(function ($row) {
        $start = strtotime((string) ($row['start_time'] ?? ''));
        $end = strtotime((string) ($row['end_time'] ?? ''));

        return $start && $end && $end > $start ? ($end - $start) / 60 : 0;
    });
    $hours = round($minutes / 60, 1);
    $pick = function ($node) {
        return (string) ($node['name_en'] ?? '') !== ''
            ? (string) $node['name_en']
            : (string) ($node['name_ar'] ?? $node['name'] ?? '');
    };
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Student weekly schedule</title>
    <style>
        @page { margin: 26px 30px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #14162e; }
        .head { border-bottom: 2px solid #0891b2; padding-bottom: 9px; margin-bottom: 4px; }
        .brand { font-size: 15px; font-weight: bold; color: #0e7490; }
        .title { font-size: 13px; font-weight: bold; margin-top: 3px; }
        .who { color: #5b6081; margin-top: 3px; }
        .facts { margin: 10px 0 2px; }
        .fact { display: inline-block; margin-right: 18px; }
        .fact b { font-size: 13px; }
        .fact span { color: #5b6081; font-size: 9px; text-transform: uppercase; letter-spacing: .06em; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d5d9ee; padding: 6px 7px; text-align: left; }
        th { background: #ecfeff; font-size: 9px; text-transform: uppercase; letter-spacing: .06em; color: #0e7490; }
        td.time { white-space: nowrap; font-weight: bold; }
        .code { font-weight: bold; }
        .muted { color: #5b6081; }
        .empty { padding: 16px; text-align: center; color: #5b6081; }
        .foot { margin-top: 12px; font-size: 9px; color: #9298b8; }
    </style>
</head>
<body>
    <div class="head">
        <div class="brand">OptiTime</div>
        <div class="title">Student weekly schedule</div>
        <div class="who">
            {{ $user->full_name ?? $user->name }}
            @if(! empty($user->email)) &middot; {{ $user->email }} @endif
            @if($semester)
                <br>{{ $semester['name'] ?? '' }}
                @if(! empty($semester['academic_year'])) &middot; {{ $semester['academic_year'] }} @endif
                @if(! empty($semester['start_date']) && ! empty($semester['end_date']))
                    &middot; {{ $semester['start_date'] }} → {{ $semester['end_date'] }}
                @endif
            @endif
        </div>
    </div>

    @if($state === 'no_semester')
        <p class="empty">No semester is currently active.</p>
    @elseif($state === 'not_published')
        <p class="empty">No timetable has been published for this semester yet.</p>
    @else
        <div class="facts">
            <span class="fact"><b>{{ $rows->count() }}</b> <span>Lectures</span></span>
            <span class="fact"><b>{{ $hours }}</b> <span>Hours per week</span></span>
            <span class="fact"><b>{{ $rows->pluck('course_id')->filter()->unique()->count() }}</b> <span>Courses</span></span>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Day</th>
                    <th>Time</th>
                    <th>Course</th>
                    <th>Section</th>
                    <th>Room</th>
                    <th>Instructor</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>{{ ucfirst((string) ($row['day_of_week'] ?? '')) }}</td>
                        <td class="time">{{ $row['start_time'] ?? '' }} – {{ $row['end_time'] ?? '' }}</td>
                        <td>
                            <span class="code">{{ $row['section']['course']['code'] ?? '' }}</span>
                            @php($name = $pick($row['section']['course'] ?? []))
                            @if($name !== '')<br><span class="muted">{{ $name }}</span>@endif
                        </td>
                        <td>{{ $row['section']['section_name'] ?? '' }}</td>
                        <td>{{ $pick($row['room'] ?? []) }}</td>
                        <td>{{ $row['instructor_name'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td class="empty" colspan="6">You are not enrolled on any lecture this semester.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <div class="foot">Generated {{ now()->format('Y-m-d H:i') }}</div>
</body>
</html>
