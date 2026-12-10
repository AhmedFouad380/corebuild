<?php

return [
    /*
     * A material's current price older than this many days is flagged as stale and must be
     * refreshed before it is used in an estimate.
     */
    'price_stale_after_days' => (int) env('MATERIAL_PRICE_STALE_AFTER_DAYS', 30),
];
