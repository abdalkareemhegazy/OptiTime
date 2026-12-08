@php
    $locale = request()->getPreferredLanguage(['ar', 'en']) === 'en' ? 'en' : 'ar';
@endphp
@include('errors.layout', [
    'code' => '429',
    'errorCode' => 'GEN_TOO_MANY_REQUESTS',
    'toneA' => '#b45309',
    'toneB' => '#f59e0b',
    'toneC' => '#fb923c',
    'title' => $locale === 'ar' ? 'محاولات كثيرة' : 'Too many attempts',
    'message' => $locale === 'ar'
        ? 'وصلت طلبات كثيرة من هذا الجهاز في وقت قصير. انتظر قليلاً ثم حاول مرة أخرى.'
        : 'Too many requests came from this device in a short time. Wait a moment, then try again.',
])
