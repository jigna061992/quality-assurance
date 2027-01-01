<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo mode
    |--------------------------------------------------------------------------
    |
    | Turns on "Choose Industry" and "Reset Demo", which create demo accounts and
    | delete production data. Never turn it on for a real client. It has no effect
    | when APP_ENV is production.
    |
    */

    'enabled' => (bool) env('DEMO_MODE', false) && env('APP_ENV', 'production') !== 'production',

];
