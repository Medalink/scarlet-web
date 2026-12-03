<?php

return [

    // A bucket on a public page is shown only when at least this many characters contributed
    // to it: 5 on a public deploy, 1 in development.
    'min_characters' => (int) env('SCARLET_MIN_CHARACTERS', 1),

    'continuity_seconds' => 300,

    'farming_cache_seconds' => (int) env('SCARLET_FARMING_CACHE_SECONDS', 600),
    'farming_build_seconds' => (int) env('SCARLET_FARMING_BUILD_SECONDS', 45),

    'crafting_cache_seconds' => (int) env('SCARLET_CRAFTING_CACHE_SECONDS', 600),

    'addon_counts_pages' => (bool) env('ADDON_COUNTS_PAGES', true),

    'admins' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('SCARLET_ADMINS', ''))))),

    'api_calls_days' => 30,

    // A third sign-in button for local development. It exists only in the `local` environment, whatever this says.
    'dev_login' => (bool) env('SCARLET_DEV_LOGIN', false),

    // The scarlet-part binary the queue job runs to decode an uploaded part (built from part/).
    'part_bin' => env('SCARLET_PART_BIN') ?: base_path('part/target/release/scarlet-part'),

    // Where unpacked request bodies and decoder input live while one request or job runs.
    'work_dir' => env('SCARLET_WORK_DIR') ?: sys_get_temp_dir(),

    // The limits of docs/DESIGN.md "Upload protocol" and "Security".
    'upload' => [
        'max_body_bytes' => 4 << 20,
        'max_inflated_bytes' => 64 << 20,
        'max_parts_per_request' => 20_000,
        'max_bytes_per_install_per_day' => 2 << 30,
        'part_row_charge' => 8192,
        'max_characters_per_install' => 50,
        'clock_window_seconds' => 300,
        'max_manifest_bytes' => 32 << 20,
        'max_manifest_parts' => 200_000,
        'max_wanted_ids' => (int) env('SCARLET_MAX_WANTED_IDS', 50_000),
        'link_code_minutes' => 10,
    ],

    // Laravel rate limiter budgets: `registration` per IP, `upload` per install and per IP.
    'rate' => [
        'account' => ['per_minute' => (int) env('SCARLET_RATE_ACCOUNT_PER_MINUTE', 60)],
        'registration' => ['per_ip' => (int) env('SCARLET_RATE_REGISTRATION_PER_IP', 5), 'seconds' => 3600],
        'upload' => [
            'per_install' => (int) env('SCARLET_RATE_UPLOAD_PER_INSTALL', 240),
            'per_ip' => (int) env('SCARLET_RATE_UPLOAD_PER_IP', 600),
            'seconds' => 60,
        ],
        'public' => [
            'token' => (int) env('SCARLET_RATE_PUBLIC_TOKEN', 600),
        ],
    ],

    'page' => [
        'per_address' => (int) env('SCARLET_RATE_PAGE_PER_ADDRESS', 240),
        'seconds' => 60,
        'statement_seconds' => 10,
    ],

    // The newest desktop app build, read from the GitHub releases of Medalink/scarlet-app (App\Actions\Release\ShowAppDownload).
    // An answer is reused for `fresh_seconds`; after a failed read GitHub is not asked again for `retry_seconds`.
    'app_download' => [
        'fresh_seconds' => 600,
        'retry_seconds' => 60,
        'timeout_seconds' => 3,
        'job_timeout' => 30,
        'job_tries' => 1,
        'job_memory_mb' => 128,
    ],

    // Queue names and the bounded limits of the jobs (App\Contracts\BoundedJob).
    'queues' => [
        'ingest' => 'ingest',
        'backfill' => 'backfill',
        'rollups' => 'rollups',
        'battlenet' => 'battlenet',
        'battlenet_bulk' => 'battlenet-bulk',
        'battlenet_auctions' => 'battlenet-auctions',
        'default' => 'default',
        'discord' => 'default',
    ],
    'ingest' => [
        'timeout' => 240,
        'tries' => 3,
        'memory_mb' => 768,
        'insert_rows' => 4000,
        'sweep_after_seconds' => 300,
        'sweep_give_up_hours' => 72,
        'sweep_limit' => 500,
        'max_parts_per_session' => 64,
        'max_session_bytes' => 128 << 20,
        'max_session_lines' => 4_000_000,
        'max_dictionary_rows' => 100_000,
        'name_votes_per_install_day' => 20_000,
        'shared_votes_per_install_day' => 50_000,
        'sweep_max_failures' => 3,
        /** The upload transport window (2000-01-01 to one year ahead) keeps one clock-skewed session from blocking the rest; ingest flags sessions outside the plausible window (2019-08-25 to one day ahead of decode time). */
        'session_min' => 946_684_800,
        'session_future' => 31_536_000,
        'plausible_session_min' => 1_566_691_200,
        'plausible_session_future' => 86_400,
    ],
    'rulesets' => [
        'realm_quorum' => (int) env('SCARLET_REALM_QUORUM', 2),
    ],
    'battlenet' => [
        'api_url' => env('SCARLET_BATTLENET_API_URL', 'https://{region}.api.blizzard.com'),
        'oauth_url' => env('SCARLET_BATTLENET_OAUTH_URL', 'https://oauth.battle.net/token'),
        'render_origin' => env('SCARLET_BATTLENET_RENDER_ORIGIN', 'https://render.worldofwarcraft.com'),
        'region' => env('SCARLET_BATTLENET_REGION', env('BATTLENET_REGION', 'us')),
        'locale' => 'en_US',
        'user_agent' => 'scarletweb.io game data (https://scarletweb.io)',
        'timeout' => 20,
        'requests_per_second' => 10,
        'pace_wait_seconds' => 10,
        'token_margin_seconds' => 300,
        'auth_pause_seconds' => 600,
        'default_retry_after' => 60,
        'enqueue_limit' => 3000,
        'guild_enqueue_limit' => 500,
        'requests_per_hour_budget' => 21_600,
        'requests_per_hour_ceiling' => 32_400,
        'bring_forward_chunk' => 5000,
        'fallback_days' => 30,
        'settle_minutes' => 60,
        'uploader_debounce_hours' => 6,
        'logged_debounce_hours' => 24,
        'weekly_section_days' => 7,
        'guild_uploader_days' => 1,
        'guild_idle_days' => 7,
        'missing_days' => 1,
        'missing_weekly_days' => 7,
        'missing_weekly_after' => 7,
        'missing_delete_after' => 15,
        'refused_hours' => 24,
        'retry_minutes' => 60,
        'min_level' => 10,
        'subject_stale_days' => 60,
        'job_timeout' => 150,
        'job_tries' => 2,
        'job_memory_mb' => 128,
        'render_max_bytes' => 4 * 1024 * 1024,
        'render_grace_days' => 7,
        'item_icon_limit' => 30,
        'item_icon_retry_days' => 7,
        'fresh_hours' => 3,
        'stale_hours' => 6,
        'warm_window' => 8,
        'warm_days' => 7,
        'stream_timeout' => 120,
        'auction_max_bytes' => 96 << 20,
        'auction_job_timeout' => 300,
        'auction_cell_seconds' => 240,
        'auction_settle_timeout' => 180,
        'auction_map_timeout' => 900,
        'auction_job_tries' => 2,
        'auction_job_memory_mb' => 512,
        'auction_match_hours' => 48,
        'auction_retry_hours' => 24,
        'auction_tolerance' => 0.1,
        'auction_min_share' => 0.6,
        'auction_margin' => 0.2,
        'auction_min_items' => 50,
        'auction_max_siblings' => 3,
    ],
    'ahledger' => [
        'base_url' => env('SCARLET_AHLEDGER_URL', 'https://api.ahledger.com'),
        'regions' => array_values(array_filter(explode(',', (string) env('SCARLET_AHLEDGER_REGIONS', 'us')))),
        'user_agent' => 'scarletweb.io price import (https://scarletweb.io)',
        'timeout' => 30,
        'pause_ms' => 1000,
    ],
    'edge' => [
        'page_seconds' => 60,
    ],
    'history_page' => (int) env('SCARLET_HISTORY_PAGE', 50),
    'storage' => [
        'chunk_dense' => env('SCARLET_CHUNK_DENSE', '1 day'),
        'chunk_sparse' => env('SCARLET_CHUNK_SPARSE', '7 days'),
        'compress_after' => env('SCARLET_COMPRESS_AFTER', '7 days'),
        'prices_compress_after' => env('SCARLET_PRICES_COMPRESS_AFTER', '45 days'),
        'segmentby' => env('SCARLET_COMPRESS_SEGMENTBY', 'character_id'),
        'orderby' => env('SCARLET_COMPRESS_ORDERBY', 'session_start, at'),
        'refresh_start_offset' => env('SCARLET_REFRESH_START_OFFSET', '3 days'),
        'refresh_slice_days' => (int) env('SCARLET_REFRESH_SLICE_DAYS', 7),
        'retention' => env('SCARLET_STORAGE_RETENTION'),
    ],
    'rollups' => [
        'timeout' => 900,
        'tries' => 6,
        'memory_mb' => 256,
        /** How long one run of the job refreshes slices before the next run takes the rest, inside the timeout. */
        'job_seconds' => 600,
        /** The widest span of pending days one refresh takes on top of its own window. */
        'pending_span_days' => 90,
        /** Failed jobs after which a refresh stops putting a pending range back; it returns when its data changes. */
        'pending_attempts' => 2,
        // How long a refresh waits so the ingests of one upload share it.
        'debounce_seconds' => 5,
        'read_fresh_seconds' => 60,
        'read_stale_seconds' => 300,
    ],
    'sales' => [
        'timeout' => 270,
        'tries' => 3,
        'memory_mb' => 768,
        'sessions_per_read' => 8,
        'insert_rows' => 1000,
        'backfill_limit' => 50,
        'scan_limit' => 500,
    ],
    'feats' => [
        'timeout' => 120,
        'tries' => 2,
        'memory_mb' => 256,
        'holders_seconds' => 900,
        'event_days' => 90,
    ],
    'standings' => [
        'timeout' => 120,
        'tries' => 2,
        'memory_mb' => 256,
    ],
    'farming' => [
        'timeout' => 120,
        'tries' => 1,
        'memory_mb' => 512,
    ],
    'discord' => [
        'timeout' => 30,
        'tries' => 100,
        'retry_hours' => 6,
        'memory_mb' => 128,
        'max_age_hours' => 72,
        'user_agent' => 'scarletweb.io milestones (https://scarletweb.io)',
        'request_seconds' => 5,
        'connect_seconds' => 3,
        'retry_after_cap_seconds' => 600,
        'test_throttle_seconds' => 10,
        'local_origin' => env('SCARLET_DISCORD_LOCAL_ORIGIN'),
    ],

    'seed' => [
        'characters_per_class' => (int) env('SCARLET_SEED_PER_CLASS', 22),
    ],

];
