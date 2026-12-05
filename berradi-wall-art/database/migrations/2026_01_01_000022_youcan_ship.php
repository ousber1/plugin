<?php

declare(strict_types=1);

/*
 * v2.8 YouCan Ship: parcels created through the carrier's API keep its id and last status
 * (YouCan Pay needs no table: it is a payment_methods row added by the seeder).
 */
return [
    'up' => [
        "ALTER TABLE shipments
            ADD COLUMN provider VARCHAR(40) NULL AFTER courier,
            ADD COLUMN provider_ref VARCHAR(100) NULL AFTER provider,
            ADD COLUMN provider_status VARCHAR(80) NULL AFTER provider_ref,
            ADD COLUMN provider_synced_at DATETIME NULL AFTER provider_status,
            ADD KEY idx_ship_provider (provider, status)",
    ],
    'down' => [
        "ALTER TABLE shipments DROP KEY idx_ship_provider, DROP COLUMN provider_synced_at, DROP COLUMN provider_status, DROP COLUMN provider_ref, DROP COLUMN provider",
    ],
];
