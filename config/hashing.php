<?php

return [
    'driver' => 'argon2id',

    // Retain the native reader for genuinely persisted bcrypt credentials.
    'bcrypt' => [
        'rounds' => (int) env('BCRYPT_ROUNDS', 12),
        'verify' => true,
    ],

    'argon' => [
        // Bound memory per verification in the existing four-worker runtime.
        'memory' => 19456,
        'threads' => 1,
        'time' => 2,

        // PHP verifies the algorithm encoded in existing trusted hashes.
        // Laravel upgrades legacy bcrypt passwords on successful login.
        // Outstanding broker tokens and recovery hashes remain verifiable.
        'verify' => false,
    ],

    'rehash_on_login' => true,
];
