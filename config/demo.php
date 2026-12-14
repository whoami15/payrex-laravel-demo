<?php

declare(strict_types=1);

return [
    /*
     * When enabled, the scheduler resets and re-seeds the demo database daily.
     * Keep disabled locally and enable only on hosted public demo instances.
     */
    'auto_reset' => (bool) env('DEMO_AUTO_RESET', false),

    /*
     * Allow deleting PayRex webhook endpoints from the demo UI.
     * Set to false on shared hosted demo instances to protect the live webhook.
     */
    'allow_webhook_delete' => (bool) env('DEMO_ALLOW_WEBHOOK_DELETE', true),
];
