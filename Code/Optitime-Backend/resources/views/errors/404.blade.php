@php
    $locale = request()->getPreferredLanguage(['ar', 'en']) === 'en' ? 'en' : 'ar';
@endphp
@include('errors.layout', [
    'code' => '404',
    'errorCode' => 'GEN_NOT_FOUND',
    'title' => $locale === 'ar' ? 'لم نجد هذا العنوان' : 'We could not find this address',
    'message' => $locale === 'ar'
        ? 'قد يكون العنوان مكتوباً خطأ، أو أن ما تبحث عنه لم يعد موجوداً.'
        : 'The address may be mistyped, or what you are looking for is no longer there.',
])
