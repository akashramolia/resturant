<?php

return [
    /*
    | SMS driver for offers and feedback links. "log" writes messages to the log and sends nothing.
    | Add a driver class for the provider you sign up with (MSG91, Fast2SMS, ...) and bind it in AppServiceProvider.
    */
    'driver' => env('SMS_DRIVER', 'log'),

    // DLT details from the provider / operator portal (needed by Indian providers).
    'sender_id' => env('SMS_SENDER_ID'),
    'dlt_entity_id' => env('SMS_DLT_ENTITY_ID'),

    // Messages sent per queue run, to stay inside shared-hosting time limits.
    'batch_size' => (int) env('SMS_BATCH_SIZE', 200),
];
