<?php
if (!defined('ABSPATH')) exit;

define('BYBIT_USDT_BALANCE_VERSION', '1.9.0');
define('BYBIT_ENDPOINT', 'https://api.bybit.com');

// Proxy: không có mặc định, phải nhập ở WP-Admin (tab Proxy)
define('BYBIT_PROXY', ''); // để trống mặc định
define('BYBIT_PROXY_OPTION', 'bybit_proxy_conf'); // option lưu mảng host/port/user/pass

define('BYBIT_RECV_WINDOW_BALANCE', '20000');
define('BYBIT_RECV_WINDOW_TRANSFER', '50000');
define('BYBIT_RECV_WINDOW_DEPOSIT', '20000');
define('BYBIT_RECV_WINDOW_COININFO', '20000');
define('BYBIT_RECV_WINDOW_WITHDRAW', '20000');
define('BYBIT_RECV_WINDOW_WADDR', '20000');
define('BYBIT_RECV_WINDOW_DEPHIST', '60000');
define('BYBIT_RECV_WINDOW_WDHIST', '60000');

define('BYBIT_ALLOWLIST_OPTION', 'bybit_withdraw_allowlist');
define('BYBIT_CHAIN_CACHE_OPTION', 'bybit_last_usdt_chains');
define('BYBIT_CHAIN_CACHE_TTL', 86400); // 24h cache TTL cho danh sách chain

// URL WebApp Google Apps Script để đọc spreadsheet checkerlist
define('BYBIT_SHEET_API_URL', 'https://script.google.com/macros/s/AKfycbxEGL7rgE4cN0KWaUoCmY9lqN13Iy_Bh1ScWqv9BjnFwayp8FJkl3kJqnNAX4LWY7WYSA/exec');

// Internal transfer (Bybit A -> Binance -> Bybit B)
define('BYBIT_INTERNAL_RULE_OPTION', 'bybit_internal_rule'); // array: ['chain'=>'', 'address'=>'', 'note'=>'', 'enabled'=>bool]
define('BYBIT_BINANCE_API_KEY_OPTION', 'bybit_binance_api_key');
define('BYBIT_BINANCE_API_SECRET_OPTION', 'bybit_binance_api_secret');
define('BYBIT_INTERNAL_LOG_OPTION', 'bybit_internal_transfer_logs'); // array of recent logs
define('BYBIT_INTERNAL_LOG_MAX', 1000);
define('BYBIT_BINANCE_BASE', 'https://api.binance.com');

// Poll settings
define('BYBIT_INTERNAL_POLL_SECONDS', 10);
define('BYBIT_INTERNAL_POLL_LIMIT', 30); // 10s * 30 = 300s (5 phút)
define('BYBIT_INTERNAL_MIN_WITHDRAW', 12); // Min nhập từ Bybit A
define('BYBIT_INTERNAL_MIN_BINANCE_WITHDRAW', 10); // Min rút từ Binance