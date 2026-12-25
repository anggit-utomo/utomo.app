<?php

declare(strict_types=1);

use Marko\Config\Env;

/**
 * Database Studio configuration (Phase 3, ADR 0008).
 *
 * NOTE on historical policy (`../docs/`):
 * - Free tier read-replica exclusion IS locked policy (DL-381, DL-535).
 * - Founding 50 6-month free Pro / 300 sub-month cap IS locked policy (DL-527, DL-528).
 * - Exact numeric query timeout and row-limit caps below are NOT locked in `../docs/`;
 *   they are provisional configurable beta defaults.
 */
return [
    'agent' => [
        'host' => Env::string('STUDIO_AGENT_DB_HOST', '127.0.0.1'),
        'port' => Env::int('STUDIO_AGENT_DB_PORT', 5434, min: 1, max: 65535),
        'username' => Env::string('STUDIO_AGENT_DB_USER', 'utomo_studio_agent'),
        'password' => Env::string('STUDIO_AGENT_DB_PASSWORD', ''),
        'application_name' => Env::string('STUDIO_APPLICATION_NAME', 'utomo-studio'),
    ],
    'limits' => [
        'free' => [
            'statement_timeout_ms' => 5000,
            'max_rows' => 100,
            'replication_insights' => false,
        ],
        'pro' => [
            'statement_timeout_ms' => 15000,
            'max_rows' => 1000,
            'replication_insights' => true,
        ],
        'founding_50' => [
            'statement_timeout_ms' => 15000,
            'max_rows' => 1000,
            'replication_insights' => true,
        ],
    ],
];
