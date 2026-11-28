<?php

/*
 * رسالة لكل رمز خطأ (مرجع الـ API §2 مع الرموز التي أضافها هذا التثبيت).
 * يرسل الـ API الرمز مع كل خطأ، وهذه الرسائل لمن لا يملك ترجمته الخاصة.
 */
return [
    // المصادقة
    'AUTH_UNAUTHENTICATED' => 'يرجى تسجيل الدخول للمتابعة.',
    'AUTH_INVALID_CREDENTIALS' => 'بيانات الدخول غير صحيحة.',
    'AUTH_ACCOUNT_LOCKED' => 'محاولات فاشلة كثيرة. حاول مجدداً بعد :minutes دقيقة.',
    'AUTH_ACCOUNT_INACTIVE' => 'هذا الحساب غير مفعّل.',
    'AUTH_ROLE_INACTIVE' => 'الدور الذي يستخدمه هذا الحساب معطّل.',
    'AUTH_2FA_REQUIRED' => 'مطلوب رمز التحقق الثنائي.',
    'AUTH_2FA_INVALID' => 'رمز التحقق غير صحيح.',
    'AUTH_2FA_CHALLENGE_EXPIRED' => 'انتهت مهلة هذه الخطوة. سجّل الدخول من جديد.',
    'AUTH_2FA_SETUP_REQUIRED' => 'يتطلب دورك التحقق الثنائي. فعّله للمتابعة.',
    'AUTH_2FA_ALREADY_ENABLED' => 'التحقق الثنائي مفعّل مسبقاً.',
    'AUTH_2FA_NOT_ENABLED' => 'التحقق الثنائي غير مفعّل.',
    'AUTH_2FA_NOT_STARTED' => 'ابدأ إعداد التحقق الثنائي أولاً.',
    'AUTH_2FA_REQUIRED_BY_ROLE' => 'يتطلب دورك التحقق الثنائي، فلا يمكن إيقافه.',
    'AUTH_TOKEN_EXPIRED' => 'انتهت جلستك. سجّل الدخول من جديد.',
    'AUTH_PASSWORD_CHANGE_REQUIRED' => 'يجب تغيير كلمة المرور قبل المتابعة.',
    'AUTH_PASSWORD_REUSED' => 'استُخدمت كلمة المرور هذه مؤخراً. اختر كلمة مختلفة.',
    'AUTH_CURRENT_PASSWORD_INVALID' => 'كلمة المرور الحالية غير صحيحة.',
    'AUTH_STEP_UP_REQUIRED' => 'أكّد هويتك للمتابعة.',
    'AUTH_STEP_UP_INVALID' => 'التأكيد غير صحيح.',
    'AUTH_SESSION_NOT_FOUND' => 'هذه الجلسة لم تعد موجودة.',
    'AUTH_IMPERSONATION_NOT_ALLOWED' => 'لا يمكنك الدخول باسم هذا الحساب.',
    'AUTH_NOT_IMPERSONATING' => 'أنت لست داخلاً باسم حساب آخر.',
    'AUTH_OTP_INVALID' => 'الرمز غير صحيح.',
    'AUTH_OTP_EXPIRED' => 'انتهت صلاحية الرمز. اطلب رمزاً جديداً.',
    'AUTH_OTP_ATTEMPTS_EXCEEDED' => 'رموز خاطئة كثيرة. اطلب رمزاً جديداً.',
    'AUTH_EMAIL_TAKEN' => 'هذا البريد مسجّل مسبقاً.',

    // الحسابات والأدوار
    'USR_PROTECTED_ACCOUNT' => 'لا يمكن تعطيل حساب المدير المؤسس أو حذفه أو نقله إلى دور آخر.',
    'USR_SELF_TARGET' => 'لا يمكنك تنفيذ هذا على حسابك أنت.',
    'USR_LAST_ADMIN' => 'هذا هو مدير النظام الوحيد المفعّل.',
    'USR_HAS_DEPENDENTS' => 'هذا الحساب ما زال يدرّس شعباً.',
    'USR_SCOPE_INVALID' => 'لا يمكن منح هذا الدور بهذا النطاق.',
    'USR_PRIMARY_ROLE_MISSING' => 'يجب أن يكون الدور الأساسي من بين الأدوار المسندة.',
    'USR_NOT_LOCKED' => 'هذا الحساب غير مقفل.',
    'ROL_CODE_LOCKED' => 'لا يمكن تغيير رمز دور من أدوار النظام.',
    'ROL_SCOPE_LOCKED' => 'لا يمكن تغيير نطاق دور من أدوار النظام.',
    'ROL_LOCKOUT' => 'يجب أن يبقى هذا الدور مفعّلاً ومحتفظاً بصلاحية إدارة الأدوار.',
    'ROL_SYSTEM' => 'لا يمكن حذف أدوار النظام.',
    'ROL_IN_USE' => 'انقل مستخدمي هذا الدور إلى دور آخر أولاً.',

    // عام
    'GEN_VALIDATION_FAILED' => 'بعض البيانات المدخلة غير صالحة.',
    'GEN_NOT_FOUND' => 'العنصر غير موجود.',
    'GEN_FORBIDDEN' => 'لا تملك صلاحية تنفيذ هذا.',
    'GEN_FORBIDDEN_SCOPE' => 'هذا خارج نطاق دورك.',
    'GEN_INVALID_TRANSITION' => 'هذا الانتقال في الحالة غير مسموح.',
    'GEN_STALE_VERSION' => 'عدّل مستخدم آخر هذا العنصر في الأثناء. أعد التحميل وحاول مجدداً.',
    'GEN_IDEMPOTENCY_CONFLICT' => 'أُرسل هذا الطلب سابقاً بمحتوى مختلف.',
    'GEN_WINDOW_CLOSED' => 'الفترة المخصصة لهذا مغلقة.',
    'GEN_FILE_REJECTED' => 'رُفض الملف.',
    'GEN_MAINTENANCE' => 'النظام في وضع الصيانة. حاول لاحقاً.',
    'GEN_TOO_MANY_REQUESTS' => 'طلبات كثيرة. انتظر قليلاً ثم حاول مجدداً.',
    'GEN_BAD_REQUEST' => 'الطلب غير صالح.',
    'GEN_METHOD_NOT_ALLOWED' => 'هذا الإجراء غير مدعوم هنا.',
    'GEN_CONFLICT' => 'يتعارض هذا مع الحالة الحالية.',
    'GEN_LOCKED' => 'هذا العنصر مقفل.',
    'GEN_MAIL_FAILED' => 'تعذّر إرسال البريد. تحقق من إعدادات البريد.',
    'GEN_SERVER_ERROR' => 'حدث خطأ في الخادم.',
    'GEN_HTTP_ERROR' => 'تعذّر إكمال الطلب.',

    // النظام (الإعدادات، النسخ، الاستيراد، التصدير)
    'SYS_MAINTENANCE_REQUIRED' => 'يجب تفعيل وضع الصيانة قبل الاستعادة.',
    'SYS_BACKUP_UNAVAILABLE' => 'هذه النسخة لم تعد محفوظة على الخادم.',
    'SYS_BACKUP_DAMAGED' => 'ملف النسخة تالف أو تغيّر بعد حفظه، ولا يمكن استخدامه.',
    'SYS_BACKUP_FAILED' => 'تعذّر إكمال النسخة الاحتياطية.',
    'SYS_RESTORE_FAILED' => 'لم تكتمل الاستعادة. أُخذت نسخة أمان قبل بدئها.',
    'IMP_TYPE_UNKNOWN' => 'نوع الاستيراد غير معروف.',
    'IMP_UNREADABLE' => 'تعذّرت قراءة الملف. استخدم ملف Excel ‏(xlsx) أو CSV.',
    'IMP_EMPTY' => 'الملف لا يحوي صفوفاً تحت سطر العناوين.',
    'IMP_TOO_MANY_ROWS' => 'الملف أكبر من الحد المسموح (:max_rows صف). قسّمه إلى ملفات أصغر.',
    'IMP_MAPPING_INCOMPLETE' => 'اربط كل الأعمدة المطلوبة قبل التحقق.',
    'IMP_MAPPING_DUPLICATE' => 'عمود واحد من الملف رُبط بأكثر من حقل.',
    'IMP_NOT_VALIDATED' => 'تحقّق من الملف قبل الاستيراد.',
    'IMP_NO_VALID_ROWS' => 'لا توجد صفوف صالحة للاستيراد.',
    'IMP_CLOSED' => 'هذا الاستيراد انتهى أو أُلغي.',

    'SCH_TOO_MANY_CONSTRAINTS' => 'عدد قيود الجدولة أكبر من المسموح (:max). احذف بعضها قبل الحفظ.',
    'EXP_TYPE_UNKNOWN' => 'نوع التصدير غير معروف.',
    'EXP_FAILED' => 'تعذّر إنشاء ملف التصدير.',
    'EXP_NOT_READY' => 'ملف التصدير غير جاهز بعد.',
    'EXP_EXPIRED' => 'انتهت مدة الاحتفاظ بهذا الملف. صدّره من جديد.',

    // الجدولة
    'SCH_VERSION_NOT_EDITABLE' => 'نسخة الجدول هذه ليست مسودة.',
    'SCH_HARD_CONFLICTS_REMAIN' => 'توجد تعارضات صلبة يجب حلها أولاً.',
    'SCH_ROOM_OCCUPIED' => 'القاعة مشغولة في هذا الوقت.',
    'SCH_INSTRUCTOR_BUSY' => 'المدرس مرتبط بمحاضرة في هذا الوقت.',
    'SCH_INSTRUCTOR_UNAVAILABLE' => 'هذا خارج أوقات تفرغ المدرس.',
    'SCH_ROOM_CAPACITY' => 'سعة القاعة أقل من سعة الشعبة.',
    'SCH_ROOM_TYPE_MISMATCH' => 'نوع القاعة لا يناسب هذا المكوّن.',
    'SCH_LOAD_EXCEEDED' => 'سيتجاوز المدرس عبئه الأسبوعي.',
    'SCH_ENGINE_UNAVAILABLE' => 'محرك التحسين غير متاح.',
    'SCH_INFEASIBLE' => 'لا يوجد جدول يحقق كل القيود الصلبة.',

    // التسجيل
    'ENR_WINDOW_CLOSED' => 'نافذة التسجيل مغلقة.',
    'ENR_NOT_IN_PRIORITY_GROUP' => 'لم يحن دور مجموعتك في التسجيل بعد.',
    'ENR_STUDENT_INACTIVE' => 'حالتك الدراسية لا تسمح بالتسجيل.',
    'ENR_HOLD_FINANCIAL' => 'يوجد عائق مالي يمنع التسجيل.',
    'ENR_HOLD_ACADEMIC' => 'يوجد عائق أكاديمي يمنع التسجيل.',
    'ENR_HOLD_LIBRARY' => 'يوجد عائق من المكتبة يمنع التسجيل.',
    'ENR_HOLD_DISCIPLINARY' => 'يوجد عائق تأديبي يمنع التسجيل.',
    'ENR_CLEARANCE_REQUIRED' => 'مطلوب تصريح المرشد الأكاديمي.',
    'ENR_COURSE_NOT_OFFERED' => 'المقرر غير مطروح هذا الفصل.',
    'ENR_ALREADY_ENROLLED' => 'أنت مسجّل في هذا المقرر بالفعل.',
    'ENR_ALREADY_PASSED' => 'نجحت في هذا المقرر سابقاً.',
    'ENR_PREREQUISITE_MISSING' => 'ينقصك متطلب سابق.',
    'ENR_COREQUISITE_MISSING' => 'ينقصك متطلب مصاحب.',
    'ENR_COMPONENT_MISSING' => 'ينقصك مكوّن مطلوب (نظري أو عملي).',
    'ENR_SECTION_RESTRICTED' => 'هذه الشعبة محجوزة لبرنامج أو مستوى آخر.',
    'ENR_SECTION_FULL' => 'لا توجد مقاعد متاحة في هذه الشعبة.',
    'ENR_SECTION_CLOSED' => 'هذه الشعبة مغلقة أو ملغاة.',
    'ENR_TIME_CONFLICT' => 'تتعارض هذه الشعبة مع مقرر آخر.',
    'ENR_EXAM_CONFLICT' => 'تتعارض الامتحانات النهائية لهذه المقررات.',
    'ENR_CREDIT_MAX_EXCEEDED' => 'يتجاوز هذا الحد الأعلى لساعاتك.',
    'ENR_CREDIT_MIN_NOT_MET' => 'هذا أقل من الحد الأدنى لساعاتك.',
    'ENR_WAITLIST_FULL' => 'قائمة الانتظار ممتلئة.',
    'ENR_WAITLIST_LIMIT' => 'بلغت الحد الأعلى لقوائم الانتظار.',
    'ENR_WAITLIST_OFFER_EXPIRED' => 'انتهت مهلة عرض المقعد.',
    'ENR_DROP_WINDOW_CLOSED' => 'انتهت فترة الحذف.',
    'ENR_DROP_BELOW_MIN' => 'الحذف سينزل بك تحت الحد الأدنى للساعات.',
    'ENR_CART_EXPIRED' => 'انتهت صلاحية السلة. تحقق منها مجدداً.',

    // الحضور
    'ATT_SESSION_LOCKED' => 'انتهت مهلة تعديل حضور هذه الجلسة.',
    'ATT_QR_EXPIRED' => 'انتهت صلاحية الرمز.',
    'ATT_QR_INVALID' => 'الرمز غير صالح.',
    'ATT_NOT_ENROLLED' => 'لست مسجلاً في هذه الشعبة.',

    // الكويزات
    'QUZ_NOT_OPEN' => 'هذا الكويز غير متاح الآن.',
    'QUZ_ATTEMPTS_EXHAUSTED' => 'استنفدت محاولاتك.',
    'QUZ_ATTEMPT_EXPIRED' => 'انتهى وقت المحاولة.',
    'QUZ_ALREADY_SUBMITTED' => 'سُلّمت المحاولة مسبقاً.',

    // الدرجات
    'GRD_SHEET_NOT_EDITABLE' => 'لا يمكن تعديل الكشف في مرحلته الحالية.',
    'GRD_WEIGHTS_INVALID' => 'يجب أن يساوي مجموع أوزان المكوّنات 100.',
    'GRD_MARK_OUT_OF_RANGE' => 'العلامة خارج النطاق المسموح.',
    'GRD_INCOMPLETE_MARKS' => 'توجد علامات ناقصة غير معلَّمة.',
    'GRD_MISMATCH_UNRESOLVED' => 'فروقات الإدخال المزدوج غير محلولة.',
    'GRD_ALREADY_PUBLISHED' => 'الدرجات منشورة. استخدم طلب تعديل.',
    'GRD_CHANGE_REQUIRES_DEAN' => 'يتطلب هذا التعديل موافقة العميد.',

    // الامتحانات
    'EXM_SLOT_CONFLICT' => 'يتعارض مع امتحان آخر لطلاب مشتركين.',
    'EXM_ROOM_CAPACITY' => 'سعة قاعات الامتحان غير كافية.',
    'EXM_PROCTOR_BUSY' => 'المراقب مرتبط في هذا الوقت.',
    'EXM_NOT_PUBLISHED' => 'جدول الامتحانات غير منشور.',
    'EXM_STUDENT_DEPRIVED' => 'الطالب محروم من هذا الامتحان.',

    // الطلاب
    'STD_ID_SEQUENCE_EXHAUSTED' => 'نفد تسلسل الرقم الجامعي.',
    'STD_ID_IMMUTABLE' => 'الرقم الجامعي غير قابل للتغيير.',

    // القبول
    'ADM_CYCLE_CLOSED' => 'دورة القبول مغلقة.',
    'ADM_DUPLICATE_APPLICATION' => 'لديك طلب في هذه الدورة.',
    'ADM_DOCUMENTS_MISSING' => 'توجد مستندات إلزامية ناقصة.',
    'ADM_OFFER_EXPIRED' => 'انتهت مهلة العرض.',
    'ADM_CAPACITY_REACHED' => 'اكتملت سعة البرنامج.',

    // المالية
    'FIN_INVOICE_NOT_PAYABLE' => 'الفاتورة مدفوعة أو ملغاة.',
    'FIN_AMOUNT_INVALID' => 'المبلغ غير صالح.',
    'FIN_GATEWAY_ERROR' => 'أعادت بوابة الدفع خطأً.',
    'FIN_WEBHOOK_SIGNATURE_INVALID' => 'التوقيع غير صالح.',
    'FIN_REFUND_NOT_ALLOWED' => 'الاسترداد غير مسموح لهذه الدفعة.',

    // المكتبة
    'LIB_COPY_UNAVAILABLE' => 'هذه النسخة غير متاحة.',
    'LIB_LOAN_LIMIT_REACHED' => 'بلغت الحد الأعلى للإعارة.',
    'LIB_RENEWAL_NOT_ALLOWED' => 'لا يمكن تجديد هذه الإعارة.',
    'LIB_HAS_OVERDUE' => 'لديك مواد متأخرة.',

    // الموظفون
    'HR_INSUFFICIENT_BALANCE' => 'رصيد الإجازة غير كافٍ.',
    'HR_LEAVE_OVERLAP' => 'تتداخل مع إجازة أخرى.',
    'HR_NOTICE_PERIOD' => 'أقل من مدة الإشعار المطلوبة.',

    // الطلبات
    'REQ_TYPE_INACTIVE' => 'نوع الطلب غير متاح.',
    'REQ_DUPLICATE_PENDING' => 'لديك طلب معلّق مماثل.',
    'REQ_NOT_ASSIGNED' => 'هذا الطلب غير مسند إليك.',

    // التقييم
    'EVL_ALREADY_SUBMITTED' => 'سبق أن قدّمت هذا التقييم.',
    'EVL_CLOSED' => 'الاستبانة مغلقة.',
    'EVL_INSUFFICIENT_RESPONSES' => 'الاستجابات أقل من الحد الأدنى لعرض النتائج.',
];
