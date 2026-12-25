<?php

declare(strict_types=1);

use Marko\Config\Env;

/**
 * Provisional node capacity configuration for the Admission Gate (ADR 0009, DL-912).
 *
 * NOTE: ../docs/ intentionally does NOT lock numeric RAM/storage/connection allocations
 * for P, B, W, M, H, or U. These defaults are provisional and configurable per environment.
 * Formula: P + B + W + M + H <= U (fail-closed when exceeded, unknown, or paused).
 */
return [
    'default_node_id' => Env::string('CAPACITY_DEFAULT_NODE_ID', 'node-1'),
    'admission_paused' => Env::bool('CAPACITY_ADMISSION_PAUSED', false),
    'usable_ram_mb' => Env::int('CAPACITY_USABLE_RAM_MB', 8192, min: 0),
    'base_os_ram_mb' => Env::int('CAPACITY_BASE_OS_RAM_MB', 1024, min: 0),
    'worker_ram_mb' => Env::int('CAPACITY_WORKER_RAM_MB', 1024, min: 0),
    'mgmt_ram_mb' => Env::int('CAPACITY_MGMT_RAM_MB', 512, min: 0),
    'headroom_reserve_mb' => Env::int('CAPACITY_HEADROOM_RESERVE_MB', 1024, min: 0),
    'per_db_ram_mb' => Env::int('CAPACITY_PER_DB_RAM_MB', 128, min: 0),
];
