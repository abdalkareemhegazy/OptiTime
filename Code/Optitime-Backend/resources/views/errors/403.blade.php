@php
    $locale = request()->getPreferredLanguage(['ar', 'en']) === 'en' ? 'en' : 'ar';
@endphp
@include('errors.layout', [
    'code' => '403',
    'errorCode' => 'GEN_FORBIDDEN',
    'toneA' => '#b45309',
    'toneB' => '#f59e0b',
    'toneC' => '#fb923c',
    'title' => $locale === 'ar' ? 'لا صلاحية لفتح هذا' : 'You cannot open this',
    'message' => $locale === 'ar'
        ? 'هذا الرابط ليس ضمن صلاحياتك، أو انتهت صلاحيته. افتح النظام وجرّب من جديد.'
        : 'This link is not yours to open, or it has expired. Open the system and try again.',
])
