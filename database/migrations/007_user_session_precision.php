<?php

declare(strict_types=1);

/**
 * Presisi mikrodetik untuk sessions_invalidated_at.
 *
 * Tanpa presisi ini, sesi yang dibuat pada detik yang sama dengan perubahan
 * password (mis. reset oleh admin) tidak terdeteksi sebagai sesi lama.
 */
return [
    'up' => [
        'ALTER TABLE users MODIFY sessions_invalidated_at DATETIME(6) NULL',
    ],
    'down' => [
        'ALTER TABLE users MODIFY sessions_invalidated_at DATETIME NULL',
    ],
];
