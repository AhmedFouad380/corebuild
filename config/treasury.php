<?php

return [
    /*
    | When false (the default), any outflow that would take a treasury below zero is refused.
    | Reversal entries follow the same rule.
    */
    'allow_negative_balance' => (bool) env('TREASURY_ALLOW_NEGATIVE_BALANCE', false),
];
