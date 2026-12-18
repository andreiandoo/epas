<?php

return [
    /*
    | How long an order (and its seats / stock) stays reserved once the customer is sent to the
    | payment processor. A confirmation that arrives after the order expired is refunded
    | automatically. Measured on AmBilet (30 days to 2026-12-18, 5,114 Netopia payments): p99 21 min,
    | 17 after 30 minutes, 1 after 120. 120 minutes kept abandoned checkouts holding stock for 2 hours,
    | so 30: about 17 late payments a month get refunded instead.
    */
    'payment_window_minutes' => (int) env('PAYMENT_WINDOW_MINUTES', 30),

    /*
    | Once Netopia reports the money authorised (paid / paid_pending / confirmed_pending), the order
    | stays reserved this long waiting for the 'confirmed' notice (fraud review can take hours).
    */
    'authorized_hold_minutes' => (int) env('PAYMENT_AUTHORIZED_HOLD_MINUTES', 1440),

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
