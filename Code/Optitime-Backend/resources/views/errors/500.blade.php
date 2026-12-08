@php
    $locale = request()->getPreferredLanguage(['ar', 'en']) === 'en' ? 'en' : 'ar';
@endphp
@include('errors.layout', [
    'code' => '500',
    'errorCode' => 'GEN_SERVER_ERROR',
    'toneA' => '#be123c',
    'toneB' => '#fb7185',
    'toneC' => '#f472b6',
    'title' => $locale === 'ar' ? 'حدث خطأ في الخادم' : 'Something went wrong on the server',
    'message' => $locale === 'ar'
        ? 'سُجّل الخطأ ليطّلع عليه من يشغّل النظام. حاول مرة أخرى بعد قليل.'
        : 'The error was recorded for whoever runs the system. Try again in a moment.',
])
