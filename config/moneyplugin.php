<?php

return [
    'payments' => [
        // Keep all payment creation and webhook endpoints disabled until the
        // provider verification, ledger posting, and acceptance-test gates pass.
        'enabled' => false,
    ],
];
