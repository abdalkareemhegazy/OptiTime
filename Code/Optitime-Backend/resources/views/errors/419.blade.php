@php
    $locale = request()->getPreferredLanguage(['ar', 'en']) === 'en' ? 'en' : 'ar';
@endphp
@include('errors.layout', [
    'code' => '419',
    'errorCode' => 'AUTH_TOKEN_EXPIRED',
    'toneA' => '#0e7490',
    'toneB' => '#22d3ee',
    'toneC' => '#6366f1',
    'title' => $locale === 'ar' ? 'انتهت صلاحية الصفحة' : 'This page has expired',
    'message' => $locale === 'ar'
        ? 'مضى وقت طويل على فتح هذه الصفحة. حدّثها وابدأ من جديد.'
        : 'This page was open for too long. Reload it and start again.',
])
