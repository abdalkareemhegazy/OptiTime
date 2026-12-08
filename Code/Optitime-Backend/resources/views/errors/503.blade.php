@php
    $locale = request()->getPreferredLanguage(['ar', 'en']) === 'en' ? 'en' : 'ar';
@endphp
@include('errors.layout', [
    'code' => '503',
    'errorCode' => 'GEN_MAINTENANCE',
    'toneA' => '#4a32cf',
    'toneB' => '#6d5efc',
    'toneC' => '#a855f7',
    'title' => $locale === 'ar' ? 'النظام في صيانة' : 'Down for maintenance',
    'message' => $locale === 'ar'
        ? 'نجري تحسينات على النظام، وسنعود قريباً.'
        : 'We are improving the system and will be back shortly.',
])
