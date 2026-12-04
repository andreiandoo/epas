<?php

return [
    /*
    | How long an order (and its seats / stock) stays reserved once the customer is sent to the
    | payment processor. A confirmation that arrives after the order expired is refunded
    | automatically, so this must cover practically every real payment. Measured on AmBilet
    | (90 days to 2026-12-03): 99.9% within 50 minutes, 4 of 12,296 after 120 minutes.
    */
    'payment_window_minutes' => (int) env('PAYMENT_WINDOW_MINUTES', 120),

    /*
    | Return fee and cultural card surcharge at checkout: 'log' charges what the page sent and
    | logs any difference from the server's own figure; 'enforce' charges the server's figure.
    */
    'server_fees' => env('CHECKOUT_SERVER_FEES', 'log'),

    /*
    | Seats another visitor holds in their cart (map hold, no order yet) at checkout: 'log' lets
    | the order through and logs it, 'enforce' refuses it. Seats on someone else's pending order
    | are always refused.
    */
    'seat_owner_check' => env('CHECKOUT_SEAT_OWNER', 'log'),
];
