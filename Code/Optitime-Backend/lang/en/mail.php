<?php

return [
    'otp' => [
        'body' => "Your OptiTime code is: :code\nIt expires in :minutes minutes. If you did not ask for it, ignore this message.",
        'subject' => [
            'register' => 'OptiTime — confirm your e-mail',
            'forgot_password' => 'OptiTime — reset your password',
        ],
    ],
];
