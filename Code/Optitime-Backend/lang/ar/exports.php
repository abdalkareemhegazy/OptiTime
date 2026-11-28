<?php

/* عناوين أعمدة ملفات مركز التصدير وقيمها (App\Services\System\Exports\ExportManager). */
return [
    'types' => [
        'users' => 'الحسابات',
        'students' => 'الطلاب',
        'instructors' => 'المدرسون',
        'courses' => 'المقررات',
        'rooms' => 'القاعات',
        'audit_logs' => 'سجل التدقيق',
    ],

    'columns' => [
        'full_name' => 'الاسم',
        'role' => 'الدور',
        'department' => 'القسم',
        'faculty' => 'الكلية',
        'specialization' => 'التخصص',
        'status' => 'الحالة',
        'last_login_at' => 'آخر دخول',
        'created_at' => 'تاريخ الإنشاء',
        'sections_count' => 'الشعب',
        'user' => 'بواسطة',
        'action' => 'الحدث',
        'description' => 'الوصف',
        'entity' => 'نوع السجل',
        'entity_id' => 'السجل',
        'ip' => 'عنوان IP',
        'audit_logs' => [
            'created_at' => 'الوقت',
        ],
    ],

    'values' => [
        'shared' => 'مشتركة',
        'status' => [
            'active' => 'نشط',
            'inactive' => 'غير نشط',
            'locked' => 'مقفل',
            'suspended' => 'موقوف',
            'pending_activation' => 'بانتظار التفعيل',
        ],
        'study_status' => [
            'regular' => 'منتظم',
            'suspended' => 'موقوف',
            'graduated' => 'متخرج',
        ],
        'room_type' => [
            'class' => 'قاعة دراسية',
            'lab' => 'مختبر',
            'hall' => 'مدرج',
        ],
        'room_status' => [
            'available' => 'متاحة',
            'maintenance' => 'قيد الصيانة',
            'unavailable' => 'غير متاحة',
        ],
    ],
];
