<?php

return [
    // A request carries its token: no session is looked for first, and no cookie is given out.
    'guard' => [],
    'routes' => false,

    // How long a device may stay unused is a setting of the system (AuthServiceProvider).
    'expiration' => null,
];
