<?php

return [
    // Address for the "Report a correction" link in the footer. Leave empty to hide the link.
    'corrections_email' => env('CORRECTIONS_EMAIL'),

    // Where links:check sends its weekly list of changed nursery links. Leave
    // empty to send nothing (links:report still shows the results).
    'links_notify_email' => env('LINKS_NOTIFY_EMAIL'),

    // Where stats:report sends the weekly visit counts. Falls back to the
    // link-check address, so one setting covers both emails.
    'stats_email' => env('STATS_NOTIFY_EMAIL') ?: env('LINKS_NOTIFY_EMAIL'),
];
