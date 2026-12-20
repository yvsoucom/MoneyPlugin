<?php

return [
    'runtime' => [
        // Fail closed in Core; only a verified isolated runtime may override this.
        'isolated' => false,
    ],
    'payments' => [
        // Keep all payment creation and webhook endpoints disabled until the
        // provider verification, ledger posting, and acceptance-test gates pass.
        'enabled' => false,
    ],
];
