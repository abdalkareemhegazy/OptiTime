<?php

/* Column headings and values of the export centre's files (App\Services\System\Exports\ExportManager). */
return [
    'types' => [
        'users' => 'Accounts',
        'students' => 'Students',
        'instructors' => 'Instructors',
        'courses' => 'Courses',
        'rooms' => 'Rooms',
        'audit_logs' => 'Audit trail',
    ],

    'columns' => [
        'full_name' => 'Name',
        'role' => 'Role',
        'department' => 'Department',
        'faculty' => 'Faculty',
        'specialization' => 'Specialization',
        'status' => 'Status',
        'last_login_at' => 'Last sign-in',
        'created_at' => 'Created',
        'sections_count' => 'Sections',
        'user' => 'By',
        'action' => 'Event',
        'description' => 'Description',
        'entity' => 'Record type',
        'entity_id' => 'Record',
        'ip' => 'IP address',
        'audit_logs' => [
            'created_at' => 'Time',
        ],
    ],

    'values' => [
        'shared' => 'Shared',
        'status' => [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'locked' => 'Locked',
            'suspended' => 'Suspended',
            'pending_activation' => 'Awaiting activation',
        ],
        'study_status' => [
            'regular' => 'Regular',
            'suspended' => 'Suspended',
            'graduated' => 'Graduated',
        ],
        'room_type' => [
            'class' => 'Classroom',
            'lab' => 'Lab',
            'hall' => 'Hall',
        ],
        'room_status' => [
            'available' => 'Available',
            'maintenance' => 'Under maintenance',
            'unavailable' => 'Unavailable',
        ],
    ],
];
