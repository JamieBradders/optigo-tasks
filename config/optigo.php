<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Open Registration
    |--------------------------------------------------------------------------
    |
    | Optigo is invite-only: anyone may register while the install has no
    | users, so the first person can create their account. After that, new
    | accounts come only from accepting an Invitation. Set this to true to
    | let anyone who can reach the app register.
    |
    */

    'open_registration' => (bool) env('OPTIGO_OPEN_REGISTRATION', false),

];
