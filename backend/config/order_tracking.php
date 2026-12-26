<?php

return [

    // Printed on a purchase order when Purchasing does not enter an address.
    'default_ship_to' => env('ORDER_TRACKING_DEFAULT_SHIP_TO', 'iFixz Makati Office'),

    // Stage dashboard targets (dashboards.md, Open Item 89). A deal that waits
    // longer than these is marked late on the workspace Overview.
    'dashboard' => [
        'target_days' => (int) env('ORDER_TRACKING_TARGET_DAYS', 2),
        'sign_off_days' => (int) env('ORDER_TRACKING_SIGN_OFF_DAYS', 1),
    ],

];
