<?php
if (!defined('ABSPATH')) exit;

class Bybit_Ajax {
    private $api;
    private $render;

    public function __construct(Bybit_API $api, Bybit_Render $render) {
        $this->api = $api;
        $this->render = $render;

        // --- Proxy Cache cho Google Sheet (Danh sách nhóm/tài khoản) ---
        add_action('wp_ajax_bybit_sheet_proxy', [$this, 'sheet_proxy']);
        add_action('wp_ajax_nopriv_bybit_sheet_proxy', [$this, 'sheet_proxy']);
        // --------------------------------------------------------------------

        add_action('wp_ajax_nopriv_bybit_usdt_balance', [$this, 'balance']);
        add_action('wp_ajax_bybit_usdt_balance', [$this, 'balance']);

        // --- HÀM MỚI: BULK CHECK SỐ DƯ ĐA LUỒNG ---
        add_action('wp_ajax_nopriv_bybit_bulk_usdt_balance', [$this, 'bulk_balance']);
        add_action('wp_ajax_bybit_bulk_usdt_balance', [$this, 'bulk_balance']);
        // --------------------------------------------------------------------

        // --- THÊM KHAI BÁO CHO HTX, OKX, BINGX, BITGET & MEXC ---
        add_action('wp_ajax_nopriv_htx_usdt_balance', [$this, 'htx_balance']);
        add_action('wp_ajax_htx_usdt_balance', [$this, 'htx_balance']);

        add_action('wp_ajax_nopriv_okx_usdt_balance', [$this, 'okx_balance']);
        add_action('wp_ajax_okx_usdt_balance', [$this, 'okx_balance']);

        add_action('wp_ajax_nopriv_bingx_usdt_balance', [$this, 'bingx_balance']);
        add_action('wp_ajax_bingx_usdt_balance', [$this, 'bingx_balance']);

        add_action('wp_ajax_nopriv_bitget_usdt_balance', [$this, 'bitget_balance']);
        add_action('wp_ajax_bitget_usdt_balance', [$this, 'bitget_balance']);

        add_action('wp_ajax_nopriv_mexc_usdt_balance', [$this, 'mexc_balance']);
        add_action('wp_ajax_mexc_usdt_balance', [$this, 'mexc_balance']);
        // ------------------------------------

        // Thêm action transfer khớp nonce bybit_transfer_ajax (có cả nopriv)
        add_action('wp_ajax_bybit_transfer_ajax', [$this, 'transfer']);
        add_action('wp_ajax_nopriv_bybit_transfer_ajax', [$this, 'transfer']);

        // (giữ lại các hook cũ nếu cần tương thích)
        add_action('wp_ajax_nopriv_bybit_usdt_transfer', [$this, 'transfer']);
        add_action('wp_ajax_bybit_usdt_transfer', [$this, 'transfer']);

        add_action('wp_ajax_nopriv_bybit_coin_info', [$this, 'coin_info']);
        add_action('wp_ajax_bybit_coin_info', [$this, 'coin_info']);
        add_action('wp_ajax_nopriv_bybit_deposit_addr', [$this, 'deposit_addr']);
        add_action('wp_ajax_bybit_deposit_addr', [$this, 'deposit_addr']);
        add_action('wp_ajax_nopriv_bybit_withdraw', [$this, 'withdraw']);
        add_action('wp_ajax_bybit_withdraw', [$this, 'withdraw']);
        add_action('wp_ajax_nopriv_bybit_withdraw_addrlist', [$this, 'withdraw_addrlist']);
        add_action('wp_ajax_bybit_withdraw_addrlist', [$this, 'withdraw_addrlist']);
        add_action('wp_ajax_nopriv_bybit_deposit_history', [$this, 'deposit_history']);
        add_action('wp_ajax_bybit_deposit_history', [$this, 'deposit_history']);
        add_action('wp_ajax_nopriv_bybit_withdraw_history', [$this, 'withdraw_history']);
        add_action('wp_ajax_bybit_withdraw_history', [$this, 'withdraw_history']);

        // Internal transfer A->B via Binance
        add_action('wp_ajax_bybit_internal_start', [$this, 'internal_start']);
        add_action('wp_ajax_bybit_internal_check_binance', [$this, 'internal_check_binance']);
        add_action('wp_ajax_bybit_internal_withdraw_binance', [$this, 'internal_withdraw_binance']);
        add_action('wp_ajax_bybit_internal_check_bybit_deposit', [$this, 'internal_check_bybit_deposit']); // poll nạp Bybit B
    }

    /* ---------- Helpers ---------- */
    private function get_internal_rule_or_error() {
        $rule = get_option(BYBIT_INTERNAL_RULE_OPTION, []);
        if (empty($rule['enabled'])) return ['error' => 'Quy tắc chuyển tiền đang tắt.'];
        if (empty($rule['chain']) || empty($rule['address'])) return ['error' => 'Quy tắc thiếu chain hoặc địa chỉ Binance.'];
        $key = get_option(BYBIT_BINANCE_API_KEY_OPTION, '');
        $sec = get_option(BYBIT_BINANCE_API_SECRET_OPTION, '');
        if (!$key || !$sec) return ['error' => 'Chưa cấu hình Binance API key/secret.'];
        return ['rule' => $rule, 'key' => $key, 'sec' => $sec];
    }

    private function append_internal_log($entry) {
        $logs = get_option(BYBIT_INTERNAL_LOG_OPTION, []);
        $logs[] = $entry;
        if (count($logs) > BYBIT_INTERNAL_LOG_MAX) {
            $logs = array_slice($logs, -BYBIT_INTERNAL_LOG_MAX);
        }
        update_option(BYBIT_INTERNAL_LOG_OPTION, $logs, false);
    }

    private function get_ctx_meta() {
        return [
            'src_name'  => sanitize_text_field($_POST['src_name']  ?? ''),
            'src_group' => sanitize_text_field($_POST['src_group'] ?? ''),
            'dst_name'  => sanitize_text_field($_POST['dst_name']  ?? ''),
            'dst_group' => sanitize_text_field($_POST['dst_group'] ?? ''),
        ];
    }

    /* ---------- Proxy Cache ---------- */
    public function sheet_proxy() {
        if (session_id()) {
            session_write_close();
        }

        $rawQuery = sanitize_text_field($_POST['query'] ?? '');
        $parseString = ltrim($rawQuery, '?');
        parse_str($parseString, $queryParams);

        $cache_key = '';
        $cleanQueryForMeta = ''; 

        if (isset($queryParams['sheet']) && !empty($queryParams['sheet'])) {
            $sheetName = preg_replace('/[^a-zA-Z0-9_-]/', '', $queryParams['sheet']); 
            $cache_key = 'bybit_sheet_' . $sheetName; 
            $cleanQueryForMeta = '?sheet=' . $sheetName; 
        } 
        elseif (isset($queryParams['action']) && $queryParams['action'] === 'list_sheets') {
            $cache_key = 'bybit_sheet_list_all';
            $cleanQueryForMeta = '?action=list_sheets';
        } 
        else {
            $cache_key = 'bybit_sheet_' . md5($rawQuery);
            $cleanQueryForMeta = $rawQuery;
        }

        $check_only = isset($_POST['check_cache_exists']) && $_POST['check_cache_exists'] == '1';
        $isForceRefresh = (isset($_POST['force_refresh']) && $_POST['force_refresh'] == '1');
        
        if (isset($queryParams['v'])) {
            $isForceRefresh = true;
        }

        if ($isForceRefresh) {
            delete_transient($cache_key);
        }

        if (!$isForceRefresh) {
            $cached = get_transient($cache_key);
            if ($check_only) {
                wp_send_json(['exists' => ($cached !== false)]);
                return;
            }
            if ($cached !== false) {
                if (is_array($cached)) {
                    $cached['source'] = 'WORDPRESS_CACHE';
                } elseif (is_object($cached)) {
                    $cached->source = 'WORDPRESS_CACHE';
                }
                wp_send_json($cached); 
            }
        }

        if (!defined('BYBIT_SHEET_API_URL')) {
            wp_send_json(['status' => 'error', 'message' => 'Chưa cấu hình BYBIT_SHEET_API_URL']);
        }
        
        $url = BYBIT_SHEET_API_URL . $rawQuery; 
        $resp = wp_remote_get($url, ['timeout' => 25]);

        if (is_wp_error($resp)) {
            wp_send_json(['status' => 'error', 'message' => $resp->get_error_message()]);
        }

        $body = wp_remote_retrieve_body($resp);
        $json = json_decode($body, true);

        $should_cache = false;
        if ($json) {
            if (isset($json['status']) && $json['status'] === 'error') {
                $should_cache = false;
            } elseif (isset($json['data']) || isset($json['sheets']) || (isset($json['status']) && $json['status'] === 'success')) {
                $should_cache = true;
            }
        }

        if ($should_cache) {
            $json['_meta_query'] = $cleanQueryForMeta; 
            $json['_meta_key'] = $cache_key; 
            $json['_meta_saved_at'] = time();

            set_transient($cache_key, $json, 86400); // 24h
            
            $json['source'] = 'GOOGLE_APPS_SCRIPT';
            wp_send_json($json);
        } else {
            wp_send_json($json ?: ['status' => 'error', 'message' => 'Dữ liệu Sheet không hợp lệ']);
        }
    }

    /* ---------- Balances ---------- */
    public function balance() {
        check_ajax_referer('bybit_balance_ajax');

        if (session_id()) {
            session_write_close();
        }

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        if (!$api_key || !$api_secret) wp_send_json(['error' => 'Thiếu API Key hoặc Secret']);
        $server_time = $this->api->fetch_server_time();
        $balances = $this->api->fetch_all_balances($api_key, $api_secret, $server_time);
        $html = $this->render->render_balances($balances);
        wp_send_json(['html' => $html, 'balances' => $balances]);
    }

    /* ---------- HTX Balance Proxy ---------- */
    public function htx_balance() {
        check_ajax_referer('bybit_balance_ajax');
        if (session_id()) session_write_close();

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');

        if (!$api_key || !$api_secret) {
            wp_send_json(['ok' => false, 'err' => 'Thiếu API Key/Secret HTX']);
        }

        $timestamp = gmdate('Y-m-d\TH:i:s');
        $params = [
            'AccessKeyId' => $api_key,
            'SignatureMethod' => 'HmacSHA256',
            'SignatureVersion' => '2',
            'Timestamp' => $timestamp,
            'accountType' => 'spot',
            'valuationCurrency' => 'USD'
        ];
        ksort($params);
        $qs = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $payload = "GET\napi.huobi.pro\n/v2/account/asset-valuation\n" . $qs;
        $sign = base64_encode(hash_hmac('sha256', $payload, $api_secret, true));

        $url = "https://api.huobi.pro/v2/account/asset-valuation?" . $qs . "&Signature=" . urlencode($sign);

        $resp = wp_remote_get($url, ['timeout' => 15]);

        if (is_wp_error($resp)) {
            wp_send_json(['ok' => false, 'err' => $resp->get_error_message()]);
        }

        $body = wp_remote_retrieve_body($resp);
        $json = json_decode($body, true);

        if (!is_array($json)) {
            wp_send_json(['ok' => false, 'err' => 'Dữ liệu trả về từ HTX không hợp lệ']);
        }

        // Cập nhật check lỗi HTX cho chuẩn V1/V2
        if (isset($json['status']) && $json['status'] === 'error') {
            wp_send_json(['ok' => false, 'err' => $json['err-msg'] ?? $json['err_msg'] ?? 'Lỗi HTX API', 'raw_data' => $json]);
        }
        if (isset($json['code']) && $json['code'] != 200) {
            wp_send_json(['ok' => false, 'err' => $json['message'] ?? 'Lỗi HTX API', 'raw_data' => $json]);
        }

        $spot = 0;
        if (isset($json['data']) && isset($json['data']['balance'])) {
            $spot = (float)$json['data']['balance'];
        }

        wp_send_json([
            'ok' => true, 
            'data' => ['spot' => $spot],
            'raw_data' => $json 
        ]);
    }

    /* ---------- OKX Balance Proxy ---------- */
    public function okx_balance() {
        check_ajax_referer('bybit_balance_ajax');
        if (session_id()) session_write_close();

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        $passphrase = sanitize_text_field($_POST['passphrase'] ?? '');

        if (!$api_key || !$api_secret) {
            wp_send_json(['ok' => false, 'err' => 'Thiếu API Key/Secret OKX']);
        }

        $mt = microtime(true);
        $msec = sprintf('%03d', ($mt - floor($mt)) * 1000);
        $ts = gmdate('Y-m-d\TH:i:s', (int)$mt) . '.' . $msec . 'Z';

        $pathF = '/api/v5/asset/balances?ccy=USDT';
        $signF = base64_encode(hash_hmac('sha256', $ts . 'GET' . $pathF, $api_secret, true));

        $resF = wp_remote_get("https://www.okx.com" . $pathF, [
            'headers' => [
                'OK-ACCESS-KEY' => $api_key,
                'OK-ACCESS-SIGN' => $signF,
                'OK-ACCESS-TIMESTAMP' => $ts,
                'OK-ACCESS-PASSPHRASE' => $passphrase,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 15
        ]);

        $pathT = '/api/v5/account/balance?ccy=USDT';
        $signT = base64_encode(hash_hmac('sha256', $ts . 'GET' . $pathT, $api_secret, true));

        $resT = wp_remote_get("https://www.okx.com" . $pathT, [
            'headers' => [
                'OK-ACCESS-KEY' => $api_key,
                'OK-ACCESS-SIGN' => $signT,
                'OK-ACCESS-TIMESTAMP' => $ts,
                'OK-ACCESS-PASSPHRASE' => $passphrase,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 15
        ]);

        if (is_wp_error($resF)) wp_send_json(['ok' => false, 'err' => $resF->get_error_message()]);
        if (is_wp_error($resT)) wp_send_json(['ok' => false, 'err' => $resT->get_error_message()]);

        $jsonF = json_decode(wp_remote_retrieve_body($resF), true);
        $jsonT = json_decode(wp_remote_retrieve_body($resT), true);

        $codeF = (string)($jsonF['code'] ?? '1');
        if ($codeF !== '0') {
            wp_send_json(['ok' => false, 'err' => $jsonF['msg'] ?? 'Lỗi Funding OKX', 'raw_funding' => $jsonF]);
        }

        $codeT = (string)($jsonT['code'] ?? '1');
        if ($codeT !== '0') {
            wp_send_json(['ok' => false, 'err' => $jsonT['msg'] ?? 'Lỗi Trading OKX', 'raw_trading' => $jsonT]);
        }

        $fund = 0.0;
        if (!empty($jsonF['data'])) {
            foreach ($jsonF['data'] as $it) {
                if (strtoupper($it['ccy'] ?? '') === 'USDT') {
                    $fund += (float)$it['bal'];
                }
            }
        }

        $trade = 0.0;
        if (!empty($jsonT['data'][0]['details'])) {
            foreach ($jsonT['data'][0]['details'] as $it) {
                if (strtoupper($it['ccy'] ?? '') === 'USDT') {
                    $trade += (float)$it['eq']; 
                }
            }
        }

        wp_send_json([
            'ok' => true,
            'data' => [
                'funding_usdt' => $fund,
                'trading_usdt' => $trade
            ],
            'raw_funding' => $jsonF,
            'raw_trading' => $jsonT
        ]);
    }

    /* ---------- BINGX Balance Proxy ---------- */
    public function bingx_balance() {
        check_ajax_referer('bybit_balance_ajax');
        if (session_id()) session_write_close();

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');

        if (!$api_key || !$api_secret) {
            wp_send_json(['ok' => false, 'err' => 'Thiếu API Key/Secret BingX']);
        }

        $timestamp = (string) round(microtime(true) * 1000);
        $params = [
            'recvWindow' => '60000',
            'timestamp'  => $timestamp
        ];
        ksort($params);
        $qs = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $sign = hash_hmac('sha256', $qs, $api_secret);

        $headers = [
            'X-BX-APIKEY' => $api_key,
        ];

        // 1. API Lấy số dư ví Spot
        $url_spot = "https://open-api.bingx.com/openApi/spot/v1/account/balance?" . $qs . "&signature=" . $sign;
        $res_spot = wp_remote_get($url_spot, ['headers' => $headers, 'timeout' => 15]);

        // 2. API Lấy tổng số dư Overview
        $url_ov = "https://open-api.bingx.com/openApi/account/v1/allAccountBalance?" . $qs . "&signature=" . $sign;
        $res_ov = wp_remote_get($url_ov, ['headers' => $headers, 'timeout' => 15]);

        if (is_wp_error($res_spot)) wp_send_json(['ok' => false, 'err' => 'Lỗi kết nối Spot: ' . $res_spot->get_error_message()]);
        if (is_wp_error($res_ov)) wp_send_json(['ok' => false, 'err' => 'Lỗi kết nối Overview: ' . $res_ov->get_error_message()]);

        $json_spot = json_decode(wp_remote_retrieve_body($res_spot), true);
        $json_ov = json_decode(wp_remote_retrieve_body($res_ov), true);

        // BingX trả về code = 0 là thành công
        if ((string)($json_spot['code'] ?? '0') !== '0') {
            wp_send_json(['ok' => false, 'err' => $json_spot['msg'] ?? 'Lỗi Spot BingX', 'raw_spot' => $json_spot]);
        }
        if ((string)($json_ov['code'] ?? '0') !== '0') {
            wp_send_json(['ok' => false, 'err' => $json_ov['msg'] ?? 'Lỗi Overview BingX', 'raw_overview' => $json_ov]);
        }

        $spot_balance = 0.0;
        $balances = $json_spot['data']['balances'] ?? [];
        foreach ($balances as $it) {
            if (strtoupper($it['asset'] ?? '') === 'USDT') {
                $spot_balance = (float)($it['free'] ?? 0) + (float)($it['locked'] ?? 0);
                break;
            }
        }

        $overview_balance = 0.0;
        $accounts = $json_ov['data'] ?? [];
        foreach ($accounts as $it) {
            $overview_balance += (float)($it['usdtBalance'] ?? 0);
        }

        $total = $spot_balance + $overview_balance;

        wp_send_json([
            'ok' => true,
            'data' => [
                'spot' => $spot_balance,
                'overview' => $overview_balance,
                'total' => $total
            ],
            'raw_spot' => $json_spot,
            'raw_overview' => $json_ov
        ]);
    }

    /* ---------- BITGET Balance Proxy ---------- */
    public function bitget_balance() {
        check_ajax_referer('bybit_balance_ajax');
        if (session_id()) session_write_close();

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        $passphrase = sanitize_text_field($_POST['passphrase'] ?? '');

        if (!$api_key || !$api_secret || !$passphrase) {
            wp_send_json(['ok' => false, 'err' => 'Thiếu API Key/Secret/Passphrase Bitget']);
        }

        $timestamp = (string) round(microtime(true) * 1000);

        // 1. Spot API (Giữ lại để phòng ngừa lỗi, nhưng data chủ yếu lấy từ Overview)
        $path_spot = '/api/v2/spot/account/assets';
        $qs_spot = 'coin=USDT';
        $payload_spot = $timestamp . 'GET' . $path_spot . '?' . $qs_spot;
        $sign_spot = base64_encode(hash_hmac('sha256', $payload_spot, $api_secret, true));

        $headers_spot = [
            'ACCESS-KEY' => $api_key,
            'ACCESS-SIGN' => $sign_spot,
            'ACCESS-TIMESTAMP' => $timestamp,
            'ACCESS-PASSPHRASE' => $passphrase,
            'Content-Type' => 'application/json',
            'locale' => 'en-US'
        ];

        // 2. Overview API (all-account-balance)
        $timestamp_ov = (string) round(microtime(true) * 1000);
        $path_ov = '/api/v2/account/all-account-balance';
        $payload_ov = $timestamp_ov . 'GET' . $path_ov;
        $sign_ov = base64_encode(hash_hmac('sha256', $payload_ov, $api_secret, true));

        $headers_ov = [
            'ACCESS-KEY' => $api_key,
            'ACCESS-SIGN' => $sign_ov,
            'ACCESS-TIMESTAMP' => $timestamp_ov,
            'ACCESS-PASSPHRASE' => $passphrase,
            'Content-Type' => 'application/json',
            'locale' => 'en-US'
        ];

        $res_spot = wp_remote_get("https://api.bitget.com{$path_spot}?{$qs_spot}", ['headers' => $headers_spot, 'timeout' => 15]);
        $res_ov = wp_remote_get("https://api.bitget.com{$path_ov}", ['headers' => $headers_ov, 'timeout' => 15]);

        if (is_wp_error($res_spot)) wp_send_json(['ok' => false, 'err' => 'Lỗi kết nối Spot Bitget: ' . $res_spot->get_error_message()]);
        if (is_wp_error($res_ov)) wp_send_json(['ok' => false, 'err' => 'Lỗi kết nối Overview Bitget: ' . $res_ov->get_error_message()]);

        $json_spot = json_decode(wp_remote_retrieve_body($res_spot), true);
        $json_ov = json_decode(wp_remote_retrieve_body($res_ov), true);

        // Bitget thành công có code = "00000"
        if ((string)($json_spot['code'] ?? '') !== '00000') {
            wp_send_json(['ok' => false, 'err' => $json_spot['msg'] ?? 'Lỗi Spot Bitget', 'raw_spot' => $json_spot]);
        }
        if ((string)($json_ov['code'] ?? '') !== '00000') {
            wp_send_json(['ok' => false, 'err' => $json_ov['msg'] ?? 'Lỗi Overview Bitget', 'raw_overview' => $json_ov]);
        }

        // TÍNH TOÁN DỰA TRÊN OVERVIEW (Yêu cầu mới)
        // - "funding" -> Funding Avail
        // - Các tài khoản khác (spot, futures, bots, earn...) -> Unified Avail
        $funding_usdt = 0.0;
        $unified_usdt = 0.0;

        if (!empty($json_ov['data']) && is_array($json_ov['data'])) {
            foreach ($json_ov['data'] as $it) {
                $type = strtolower($it['accountType'] ?? '');
                $bal = (float)($it['usdtBalance'] ?? 0);
                
                if ($type === 'funding') {
                    $funding_usdt += $bal;
                } else {
                    // Cộng dồn spot, futures, earn, margin...
                    $unified_usdt += $bal;
                }
            }
        }

        $total_usdt = $funding_usdt + $unified_usdt;

        wp_send_json([
            'ok' => true,
            'data' => [
                'funding' => $funding_usdt,
                'unified' => $unified_usdt,
                'total' => $total_usdt
            ],
            'raw_spot' => $json_spot,
            'raw_overview' => $json_ov
        ]);
    }

    /* ---------- MEXC Balance Proxy ---------- */
    public function mexc_balance() {
        check_ajax_referer('bybit_balance_ajax');
        if (session_id()) session_write_close();

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');

        if (!$api_key || !$api_secret) {
            wp_send_json(['ok' => false, 'err' => 'Thiếu API Key/Secret MEXC']);
        }

        $timestamp = (string) round(microtime(true) * 1000);
        $recvWindow = '5000';
        
        $qs = "recvWindow={$recvWindow}&timestamp={$timestamp}";
        $sign = hash_hmac('sha256', $qs, $api_secret);

        $url = "https://api.mexc.com/api/v3/account?{$qs}&signature={$sign}";

        $res = wp_remote_get($url, [
            'headers' => [
                'X-MEXC-APIKEY' => $api_key,
                'Content-Type'  => 'application/json',
            ],
            'timeout' => 15
        ]);

        if (is_wp_error($res)) {
            wp_send_json(['ok' => false, 'err' => 'Lỗi kết nối MEXC: ' . $res->get_error_message()]);
        }

        $body = wp_remote_retrieve_body($res);
        $json = json_decode($body, true);

        // MEXC error handling
        if (isset($json['code']) && !in_array((string)$json['code'], ['0', '200'])) {
            wp_send_json(['ok' => false, 'err' => $json['msg'] ?? 'Lỗi API MEXC', 'raw' => $json]);
        }

        $spot_balance = 0.0;
        if (!empty($json['balances']) && is_array($json['balances'])) {
            foreach ($json['balances'] as $asset) {
                if (strtoupper($asset['asset'] ?? '') === 'USDT') {
                    $free = (float)($asset['free'] ?? 0);
                    $locked = (float)($asset['locked'] ?? 0);
                    $spot_balance = $free + $locked;
                    break;
                }
            }
        }

        wp_send_json([
            'ok' => true,
            'data' => [
                'spot' => $spot_balance,
                'total' => $spot_balance
            ],
            'raw' => $json
        ]);
    }

    /* ---------- Transfer ---------- */
    public function transfer() {
        check_ajax_referer('bybit_transfer_ajax');
        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        $amount     = sanitize_text_field($_POST['amount'] ?? '');
        $from       = sanitize_text_field($_POST['from'] ?? '');
        $to         = sanitize_text_field($_POST['to'] ?? '');

        if (!$api_key || !$api_secret) wp_send_json(['error' => 'Thiếu API Key hoặc Secret']);
        if (!$amount || floatval($amount) <= 0) wp_send_json(['error' => 'Số tiền phải > 0']);
        if ($from === $to) wp_send_json(['error' => 'Tài khoản nguồn và đích phi khác nhau']);

        $server_time = $this->api->fetch_server_time();
        $resp = $this->api->create_transfer($api_key, $api_secret, $from, $to, $amount, $server_time);

        if (!empty($resp['error'])) wp_send_json(['error' => $resp['error']]);
        wp_send_json(['transferId' => $resp['transferId'] ?? '', 'status' => $resp['status'] ?? 'STATUS_UNKNOWN']);
    }

    /* ---------- Coin info (chains) with cache ---------- */
    public function coin_info() {
        check_ajax_referer('bybit_coininfo_ajax');

        if (session_id()) {
            session_write_close();
        }

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        if (!$api_key || !$api_secret) wp_send_json(['error' => 'Thiếu API Key hoặc Secret']);

        $cache = $this->api->get_chain_cache();
        if ($this->api->is_chain_cache_fresh($cache)) {
            $opts = $this->api->options_from_chain_list($cache['chains']);
            wp_send_json(['options' => $opts]);
        }

        $server_time = $this->api->fetch_server_time();
        $resp = $this->api->fetch_coin_info($api_key, $api_secret, 'USDT', $server_time);

        if (empty($resp['error']) && isset($resp['chains'])) {
            $this->api->save_chain_cache($resp['chains']);
        }

        if (!empty($resp['error'])) wp_send_json(['error' => $resp['error']]);
        wp_send_json(['options' => $resp['options']]);
    }

    /* ---------- Deposit address ---------- */
    public function deposit_addr() {
        check_ajax_referer('bybit_deposit_ajax');

        if (session_id()) {
            session_write_close();
        }

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        $coin       = 'USDT';
        $chain      = sanitize_text_field($_POST['chain'] ?? '');
        if (!$api_key || !$api_secret) wp_send_json(['error' => 'Thiếu API Key hoặc Secret']);
        if (!$chain) wp_send_json(['error' => 'Hãy chọn chain trước.']);

        $server_time = $this->api->fetch_server_time();
        $resp = $this->api->fetch_deposit_address($api_key, $api_secret, $coin, $chain, $server_time);
        
        if (!empty($resp['error'])) wp_send_json(['error' => $resp['error']]);

        $chains = $resp['result']['chains'] ?? [];

        $items = '';
        foreach ($chains as $c) {
            $addr = esc_html($c['addressDeposit'] ?? '');
            $tag  = esc_html($c['tagDeposit'] ?? '');
            $ctype= esc_html($c['chainType'] ?? '');
            $chainName = esc_html($c['chain'] ?? '');
            $items .= '<div class="addr-item">'
                    . '<strong>' . $ctype . ' (' . $chainName . ')</strong>'
                    . '<div>Địa chỉ: ' . $addr . '</div>'
                    . '<div>Tag: ' . ($tag === '' ? '—' : $tag) . '</div>'
                    . '</div>';
        }

        $coinResp = $resp['result']['coin'] ?? $coin;
        $html = '<div class="addr-box">'
              . '<div style="font-weight:700;color:#2c3e50;margin-bottom:6px;">Coin: ' . esc_html($coinResp) . '</div>'
              . $items
              . '</div>';

        wp_send_json([
            'html'   => $html,
            'result' => $resp['result'] ?? []
        ]);
    }

    /* ---------- Withdraw addresses ---------- */
    public function withdraw_addrlist() {
        check_ajax_referer('bybit_waddrlist_ajax');

        if (session_id()) {
            session_write_close();
        }

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        $coin       = 'USDT';
        $chain      = sanitize_text_field($_POST['chain'] ?? '');
        $mode       = sanitize_text_field($_POST['mode'] ?? 'onchain');
        if (!$api_key || !$api_secret) wp_send_json(['error' => 'Thiếu API Key hoặc Secret']);

        $allow = $this->api->get_allowlist();
        $server_time = $this->api->fetch_server_time();

        if ($mode === 'uid') $chain = '';

        if ($mode === 'onchain' && $chain === '') {
            $chains = [];
            foreach ($allow as $row) {
                if (($row['type'] ?? '') === 'onchain' && !empty($row['chain'])) {
                    $chains[] = $row['chain'];
                }
            }
            $chains = array_values(array_unique($chains));

            $options_accum = '';
            foreach ($chains as $ch) {
                error_log('[bybit] withdraw_addrlist request mode=onchain chain=' . $ch . ' (auto from allowlist)');
                $resp = $this->api->fetch_withdraw_addresses($api_key, $api_secret, $coin, $ch, $mode, $allow, $server_time);
                if (empty($resp['error']) && !empty($resp['options'])) {
                    $options_accum = $resp['options'];
                    break;
                }
                if (!empty($resp['error'])) {
                    error_log('[bybit] withdraw_addrlist error chain=' . $ch . ' msg=' . $resp['error']);
                }
            }

            if ($options_accum === '') {
                wp_send_json(['error' => 'Không tìm thấy địa chỉ on-chain khớp allowlist (cần kiểm tra Address Book hoặc chain trong WP-Admin).']);
            }
            wp_send_json(['options' => $options_accum]);
        }

        error_log('[bybit] withdraw_addrlist request mode=' . $mode . ' chain=' . $chain);
        $resp = $this->api->fetch_withdraw_addresses($api_key, $api_secret, $coin, $chain, $mode, $allow, $server_time);

        if (!empty($resp['error'])) {
            error_log('[bybit] withdraw_addrlist error=' . $resp['error']);
            wp_send_json(['error' => $resp['error']]);
        }
        $optLen = strlen($resp['options'] ?? '');
        error_log('[bybit] withdraw_addrlist success options_len=' . $optLen);
        wp_send_json(['options' => $resp['options']]);
    }

    /* ---------- Withdraw create ---------- */
    public function withdraw() {
        check_ajax_referer('bybit_withdraw_ajax');
        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        $coin       = 'USDT';
        $chain      = sanitize_text_field($_POST['chain'] ?? '');
        $address    = sanitize_text_field($_POST['address'] ?? '');
        $tag        = sanitize_text_field($_POST['tag'] ?? '');
        $amount     = sanitize_text_field($_POST['amount'] ?? '');
        $forceChain = isset($_POST['forceChain']) ? (int)$_POST['forceChain'] : 0;
        $accountType= sanitize_text_field($_POST['accountType'] ?? '');
        $addr_note  = sanitize_text_field($_POST['addr_note'] ?? '');
        $ctx        = $this->get_ctx_meta(); 

        if (!$api_key || !$api_secret) wp_send_json(['error' => 'Thiếu API Key hoặc Secret']);
        if ($forceChain !== 2 && !$chain) wp_send_json(['error' => 'Thiếu chain cho on-chain/intra auto']);
        if (!$address) wp_send_json(['error' => 'Thiếu địa chỉ (chọn từ Address Book).']);
        if (!$amount || floatval($amount) <= 0) wp_send_json(['error' => 'Số tiền phải > 0']);
        if (!in_array($accountType, ['FUND','UTA','FUND,UTA'], true)) wp_send_json(['error' => 'accountType không hợp lệ']);
        if (!in_array($forceChain, [0,1,2], true)) wp_send_json(['error' => 'forceChain phải là 0,1,2']);

        $src_name  = $ctx['src_name'] ?? '';
        $src_group = $ctx['src_group'] ?? '';
        $dst_name  = $ctx['dst_name'] ?? '';
        $dst_group = $ctx['dst_group'] ?? '';

        $ext_src = trim($src_name . ($src_group ? " (nhóm $src_group)" : ''));
        if ($ext_src === '') $ext_src = $src_group ?: '(không rõ nguồn)';
        $ext_dst = trim(($dst_name ?: $address) . ($dst_group ? " (nhóm $dst_group)" : ''));

        $mode = ($forceChain === 2) ? 'uid' : 'onchain';
        $server_time = $this->api->fetch_server_time();
        $resp = $this->api->create_withdraw($api_key, $api_secret, [
            'coin' => $coin,
            'chain' => $chain,
            'address' => $address,
            'tag' => $tag,
            'amount' => $amount,
            'forceChain' => $forceChain,
            'accountType' => $accountType,
        ], $server_time);

        if (!empty($resp['error'])) {
            $this->append_internal_log(array_merge(
                $ctx,
                [
                    'ts'          => time(),
                    'user'        => get_current_user_id(),
                    'step'        => 'withdraw_external_error',
                    'amount'      => $amount . ' ' . $coin,
                    'address'     => $address,
                    'chain'       => $chain,
                    'tag'         => $tag,
                    'mode'        => $mode,
                    'accountType' => $accountType,
                    'dst_note'    => $addr_note,
                    'error'       => $resp['error'],
                    'src_name'    => $src_name,
                    'src_group'   => $src_group,
                    'dst_name'    => $dst_name,
                    'dst_group'   => $dst_group,
                    'src'         => $src_name,
                    'dst'         => $dst_name,
                    'ext_src'     => $ext_src,
                    'ext_dst'     => $ext_dst,
                ]
            ));
            wp_send_json(['error' => $resp['error']]);
        }

        $this->append_internal_log(array_merge(
            $ctx,
            [
                'ts'          => time(),
                'user'        => get_current_user_id(),
                'step'        => 'withdraw_external',
                'amount'      => $amount . ' ' . $coin,
                'address'     => $address,
                'chain'       => $chain,
                'tag'         => $tag,
                'mode'        => $mode,
                'accountType' => $accountType,
                'dst_note'    => $addr_note,
                'withdraw_id' => $resp['id'] ?? '',
                'src_name'    => $src_name,
                'src_group'   => $src_group,
                'dst_name'    => $dst_name,
                'dst_group'   => $dst_group,
                'src'         => $src_name,  
                'dst'         => $dst_name,
                'ext_src'     => $ext_src,
                'ext_dst'     => $ext_dst,
            ]
        ));

        wp_send_json(['id' => $resp['id'] ?? '']);
    }

    /* ---------- Deposit history ---------- */
    public function deposit_history() {
        check_ajax_referer('bybit_deposit_history_ajax');

        if (session_id()) {
            session_write_close();
        }

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        if (!$api_key || !$api_secret) wp_send_json(['error' => 'Thiếu API Key hoặc Secret']);

        $server_time = $this->api->fetch_server_time();
        $ts = $server_time ?: (int) round(microtime(true) * 1000);
        $end   = $ts;
        $start = $end - 30 * 24 * 3600 * 1000;

        $on = $this->api->fetch_deposit_history_onchain($api_key, $api_secret, 'USDT', $start, $end, 20, '', $ts);
        if (!empty($on['error'])) wp_send_json(['error' => 'On-chain: '.$on['error']]);
        $off = $this->api->fetch_deposit_history_internal($api_key, $api_secret, 'USDT', $start, $end, 20, '', $ts);
        if (!empty($off['error'])) wp_send_json(['error' => 'Internal: '.$off['error']]);

        $html = $this->render->render_deposit_history($on['rows'] ?? [], $off['rows'] ?? []);
        wp_send_json(['html' => $html]);
    }

    /* ---------- Withdraw history ---------- */
    public function withdraw_history() {
        check_ajax_referer('bybit_withdraw_history_ajax');

        if (session_id()) {
            session_write_close();
        }

        $api_key    = sanitize_text_field($_POST['api_key'] ?? '');
        $api_secret = sanitize_text_field($_POST['api_secret'] ?? '');
        if (!$api_key || !$api_secret) wp_send_json(['error' => 'Thiếu API Key hoặc Secret']);

        $server_time = $this->api->fetch_server_time();
        $ts = $server_time ?: (int) round(microtime(true) * 1000);
        $end   = $ts;
        $start = $end - 30 * 24 * 3600 * 1000;

        $wd = $this->api->fetch_withdraw_history($api_key, $api_secret, 'USDT', 2, $start, $end, 20, '', $ts);
        if (!empty($wd['error'])) wp_send_json(['error' => 'Withdraw: '.$wd['error']]);

        $html = $this->render->render_withdraw_history($wd['rows'] ?? []);
        wp_send_json(['html' => $html]);
    }

    /* ---------- Internal transfer A->B via Binance ---------- */
    public function internal_start() {
        check_ajax_referer('bybit_internal_ajax');
        $api_key_src    = sanitize_text_field($_POST['api_key_src'] ?? '');
        $api_secret_src = sanitize_text_field($_POST['api_secret_src'] ?? '');
        $api_key_dst    = sanitize_text_field($_POST['api_key_dst'] ?? '');
        $api_secret_dst = sanitize_text_field($_POST['api_secret_dst'] ?? '');
        $amount         = floatval($_POST['amount'] ?? 0);
        $ctx            = $this->get_ctx_meta();

        if ($amount < BYBIT_INTERNAL_MIN_WITHDRAW) wp_send_json(['error' => 'Số tiền tối thiểu là ' . BYBIT_INTERNAL_MIN_WITHDRAW . ' USDT']);

        $cfg = $this->get_internal_rule_or_error();
        if (!empty($cfg['error'])) wp_send_json(['error' => $cfg['error']]);

        if (!$api_key_src || !$api_secret_src || !$api_key_dst || !$api_secret_dst) {
            wp_send_json(['error' => 'Thiếu API key/secret nguồn hoặc đích']);
        }

        $rule = $cfg['rule'];
        $server_time = $this->api->fetch_server_time();

        $bybitChain   = $rule['chain'] ?? '';

        $withdrawResp = $this->api->create_withdraw($api_key_src, $api_secret_src, [
            'coin' => 'USDT',
            'chain' => $bybitChain,
            'address' => $rule['address'] ?? '',
            'tag' => '',
            'amount' => (string)$amount,
            'forceChain' => 0,
            'accountType' => 'FUND,UTA',
        ], $server_time);

        if (!empty($withdrawResp['error'])) {
            $msg = $withdrawResp['error'];
            $friendly = $msg;
            if (stripos($msg, 'withdraw address chain or destination tag are not equal') !== false) {
                $friendly = 'Địa chỉ rút trung gian chưa được cài đặt trong address book, vui lòng báo admin.';
            }
            $this->append_internal_log(array_merge([
                'ts' => time(),
                'user' => get_current_user_id(),
                'amount' => $amount,
                'step' => 'bybit_withdraw_error',
                'chain' => $bybitChain,
                'address' => $rule['address'] ?? '',
                'error' => $msg,
            ], $ctx));
            wp_send_json(['error' => 'Bybit rút lỗi: ' . $friendly]);
        }

        $log = array_merge([
            'ts' => time(),
            'user' => get_current_user_id(),
            'src' => 'bybitA',
            'dst' => 'bybitB',
            'amount' => $amount,
            'step' => 'start',
            'withdraw_id' => $withdrawResp['id'] ?? '',
            'status' => 'bybit_withdraw_submitted',
            'chain_used' => $bybitChain,
        ], $ctx);
        $this->append_internal_log($log);

        wp_send_json([
            'ok' => true,
            'withdraw_id' => $withdrawResp['id'] ?? '',
            'rule_chain' => $bybitChain,
            'binance_addr' => $rule['address'],
            'started_at' => (int) round(microtime(true) * 1000),
            'amount' => $amount,
        ]);
    }

    public function internal_check_binance() {
        check_ajax_referer('bybit_internal_ajax');
        $started_ms = intval($_POST['started_at'] ?? 0); 
        $rule_chain = sanitize_text_field($_POST['rule_chain'] ?? '');
        $amount = floatval($_POST['amount'] ?? 0);
        $ctx    = $this->get_ctx_meta();

        $cfg = $this->get_internal_rule_or_error();
        if (!empty($cfg['error'])) wp_send_json(['error' => $cfg['error']]);
        $rule = $cfg['rule'];
        $key = $cfg['key']; $sec = $cfg['sec'];

        $binanceChain = !empty($rule['binance_chain']) ? $rule['binance_chain'] : $rule_chain;
        $tolerance = isset($rule['tolerance']) ? floatval($rule['tolerance']) : 0.0;

        $binance = new Bybit_Binance($key, $sec);

        $end = (int) round(microtime(true) * 1000);
        $start = $started_ms > 0 ? max(0, $started_ms - 60000) : ($end - 3600 * 1000); 
        $resp = $binance->get_deposit_history('USDT', $binanceChain, $start, $end, 50);
        if (!empty($resp['error'])) {
            $bodyInfo = '';
            if (!empty($resp['body'])) {
                $bodyInfo = ' | body: ' . (is_string($resp['body']) ? $resp['body'] : json_encode($resp['body']));
            }
            wp_send_json(['error' => 'Binance deposit check lỗi: '.$resp['error'].$bodyInfo]);
        }

        $rows = $resp['data'] ?? [];
        $latest = null;
        $rows_count = is_array($rows) ? count($rows) : 0;
        $sample = null;
        if (is_array($rows) && $rows_count > 0) {
            usort($rows, function($a,$b){ return ($a['insertTime'] ?? 0) <=> ($b['insertTime'] ?? 0); });
            $rows = array_reverse($rows);
            $sample = $rows[0];
            foreach ($rows as $row) {
                $net = $row['network'] ?? '';
                if ($binanceChain && strcasecmp($net, $binanceChain) !== 0) continue;
                $amt = floatval($row['amount'] ?? 0);
                if ($amt > 0) { $latest = $row; break; }
            }
        }

        if (!$latest) {
            $this->append_internal_log(array_merge([
                'ts' => time(),
                'user' => get_current_user_id(),
                'amount' => $amount,
                'step' => 'binance_pending',
                'rows_count' => $rows_count,
                'sample' => $sample,
                'binance_chain' => $binanceChain,
                'tolerance' => $tolerance,
            ], $ctx));
            wp_send_json([
                'ok' => false,
                'pending' => true,
                'rows_count' => $rows_count,
                'sample' => $sample,
                'binance_chain' => $binanceChain,
            ]);
        }

        $received = floatval($latest['amount'] ?? 0);
        $txId = $latest['txId'] ?? '';
        $status = intval($latest['status'] ?? 0);

        $minAccept = max(0, $amount - $tolerance);
        if ($received < $minAccept || $received > $amount) {
            $this->append_internal_log(array_merge([
                'ts' => time(),
                'user' => get_current_user_id(),
                'amount' => $amount,
                'step' => 'binance_pending_tolerance',
                'received' => $received,
                'min_accept' => $minAccept,
                'txId' => $txId,
                'status' => $status,
                'binance_chain' => $binanceChain,
                'tolerance' => $tolerance,
            ], $ctx));
            wp_send_json([
                'ok' => false,
                'pending' => true,
                'rows_count' => $rows_count,
                'sample' => $sample,
                'binance_chain' => $binanceChain,
                'reason' => 'outside_tolerance',
                'received' => $received,
                'min_accept' => $minAccept,
                'max_accept' => $amount,
            ]);
        }

        $this->append_internal_log(array_merge([
            'ts' => time(),
            'user' => get_current_user_id(),
            'amount' => $amount,
            'step' => 'binance_received',
            'received' => $received,
            'txId' => $txId,
            'status' => $status,
            'binance_chain' => $binanceChain,
            'tolerance' => $tolerance,
        ], $ctx));

        wp_send_json([
            'ok' => true,
            'received' => $received,
            'txId' => $txId,
            'status' => $status,
            'binance_chain' => $binanceChain,
        ]);
    }
    
    public function internal_withdraw_binance() {
        check_ajax_referer('bybit_internal_ajax');
        $api_key_dst    = sanitize_text_field($_POST['api_key_dst'] ?? '');
        $api_secret_dst = sanitize_text_field($_POST['api_secret_dst'] ?? '');
        $amount         = floatval($_POST['amount'] ?? 0);
        $ctx            = $this->get_ctx_meta();

        if ($amount < BYBIT_INTERNAL_MIN_BINANCE_WITHDRAW) {
            wp_send_json(['error' => 'Số tiền nhận được < '.BYBIT_INTERNAL_MIN_BINANCE_WITHDRAW.' USDT (Binance tối thiểu).']);
        }

        $cfg = $this->get_internal_rule_or_error();
        if (!empty($cfg['error'])) wp_send_json(['error' => $cfg['error']]);
        $rule = $cfg['rule'];
        $key = $cfg['key']; $sec = $cfg['sec'];

        $bybitChain   = $rule['chain'] ?? '';
        $binanceChain = !empty($rule['binance_chain']) ? $rule['binance_chain'] : $bybitChain;
        $tolerance    = isset($rule['tolerance']) ? floatval($rule['tolerance']) : 0.0;

        $server_time = $this->api->fetch_server_time();
        $dep = $this->api->fetch_deposit_address($api_key_dst, $api_secret_dst, 'USDT', $bybitChain, $server_time);
        if (!empty($dep['error'])) wp_send_json(['error' => 'Lấy địa chỉ Bybit B lỗi: '.$dep['error']]);
        $chains = $dep['result']['chains'] ?? [];
        if (empty($chains)) wp_send_json(['error' => 'Không tìm thấy địa chỉ nạp cho chain '.$bybitChain]);
        $addr = $chains[0]['addressDeposit'] ?? '';
        $tag  = $chains[0]['tagDeposit'] ?? '';

        $binance = new Bybit_Binance($key, $sec);
        $wresp = $binance->withdraw('USDT', $binanceChain, $addr, (string)$amount, $tag);
        if (!empty($wresp['error'])) {
            $bodyInfo = '';
            if (!empty($wresp['body'])) {
                $bodyInfo = ' | body: ' . (is_string($wresp['body']) ? $wresp['body'] : json_encode($wresp['body']));
            }
            $this->append_internal_log(array_merge([
                'ts' => time(),
                'user' => get_current_user_id(),
                'amount' => $amount,
                'step' => 'binance_withdraw_error',
                'error' => $wresp['error'],
                'body' => $wresp['body'] ?? null,
                'binance_chain' => $binanceChain,
            ], $ctx));
            wp_send_json(['error' => 'Binance rút lỗi: '.$wresp['error'].$bodyInfo]);
        }

        $id = $wresp['data']['id'] ?? '';
        $this->append_internal_log(array_merge([
            'ts' => time(),
            'user' => get_current_user_id(),
            'amount' => $amount,
            'step' => 'binance_withdraw_submitted',
            'id' => $id,
            'binance_chain' => $binanceChain,
        ], $ctx));

        wp_send_json([
            'ok' => true,
            'status' => 'binance_withdraw_submitted',
            'withdraw_id' => $id,
            'address' => $addr,
            'tag' => $tag,
            'bybit_chain' => $bybit_chain,
            'binance_chain' => $binanceChain,
            'tolerance' => $tolerance,
            'poll_started_at' => (int) round(microtime(true) * 1000),
        ]);
    }

    public function internal_check_bybit_deposit() {
        check_ajax_referer('bybit_internal_ajax');
        $api_key_dst    = sanitize_text_field($_POST['api_key_dst'] ?? '');
        $api_secret_dst = sanitize_text_field($_POST['api_secret_dst'] ?? '');
        $amount         = floatval($_POST['amount'] ?? 0);
        $bybit_chain    = sanitize_text_field($_POST['bybit_chain'] ?? '');
        $tolerance      = floatval($_POST['tolerance'] ?? 0);
        $started_ms     = intval($_POST['started_at'] ?? 0);
        $ctx            = $this->get_ctx_meta();

        if (!$api_key_dst || !$api_secret_dst) wp_send_json(['error' => 'Thiếu API key/secret Bybit B']);
        if ($amount <= 0) wp_send_json(['error' => 'Thiếu số tiền cần kiểm tra']);

        $endMs = (int) round(microtime(true) * 1000);
        $startMs = $started_ms > 0 ? max(0, $started_ms - 3600 * 1000) : ($endMs - 2 * 3600 * 1000);

        $check = $this->api->find_deposit_match_onchain($api_key_dst, $api_secret_dst, 'USDT', $bybit_chain, $startMs, $endMs, $amount, $tolerance);
        if (!empty($check['error'])) {
            $this->append_internal_log(array_merge([
                'ts' => time(),
                'user' => get_current_user_id(),
                'amount' => $amount,
                'step' => 'bybit_deposit_check_error',
                'error' => $check['error'],
                'bybit_chain' => $bybit_chain,
            ], $ctx));
            wp_send_json(['error' => 'Bybit kiểm tra nạp lỗi: '.$check['error']]);
        }
        if (empty($check['found'])) {
            wp_send_json(['ok' => false, 'pending' => true]);
        }

        $row = $check['row'];
        $this->append_internal_log(array_merge([
            'ts' => time(),
            'user' => get_current_user_id(),
            'amount' => $amount,
            'step' => 'bybit_deposit_received',
            'bybit_chain' => $bybit_chain,
            'deposit_row' => $row,
        ], $ctx));

        wp_send_json([
            'ok' => true,
            'deposit' => $row,
        ]);
    }

    // =====================================================================================
    // HÀM MỚI: XỬ LÝ CURL_MULTI ĐA LUỒNG ĐỒNG LOẠT DÙNG ENDPOINT MỚI QUERY-ACCOUNT-COINS-BALANCE
    // =====================================================================================
    public function bulk_balance() {
        check_ajax_referer('bybit_balance_ajax');
        if (session_id()) session_write_close(); // Tránh lock session

        try {
            if (!function_exists('curl_multi_init')) {
                throw new Exception('Server/Hosting của bạn đã vô hiệu hóa hàm curl_multi_init. Vui lòng liên hệ nhà cung cấp hosting để bật lại.');
            }

            $raw_post = isset($_POST['accounts']) ? wp_unslash($_POST['accounts']) : '[]';
            $accounts = json_decode($raw_post, true);

            if (!is_array($accounts) || empty($accounts)) {
                wp_send_json(['ok' => false, 'err' => 'Danh sách tài khoản rỗng hoặc parse JSON thất bại.']);
            }

            $mh = curl_multi_init();
            if (!$mh) {
                throw new Exception('Không thể khởi tạo curl_multi_init() trên server.');
            }

            // ĐỌC CẤU HÌNH PROXY THỦ CÔNG ĐỂ GẮN VÀO CURL NATIVE
            $proxy_conf = get_option(BYBIT_PROXY_OPTION, ['host'=>'','port'=>'','user'=>'','pass'=>'']);
            $proxy_host = trim($proxy_conf['host'] ?? '');
            $proxy_port = trim((string)($proxy_conf['port'] ?? ''));
            $proxy_user = trim($proxy_conf['user'] ?? '');
            $proxy_pass = trim($proxy_conf['pass'] ?? '');

            $proxy_str = '';
            $proxy_auth = '';
            if ($proxy_host !== '' && $proxy_port !== '') {
                if (stripos($proxy_host, 'http://') !== 0 && stripos($proxy_host, 'https://') !== 0) {
                    $proxy_host = 'http://' . $proxy_host;
                }
                $proxy_str = rtrim($proxy_host, '/') . ':' . intval($proxy_port);
                if ($proxy_user || $proxy_pass) {
                    $proxy_auth = $proxy_user . ':' . $proxy_pass;
                }
            }

            $curl_handles = [];
            $results = [];

            $timestamp = (string) round(microtime(true) * 1000);
            
            try {
                $server_time = $this->api->fetch_server_time() ?: $timestamp; 
            } catch (\Throwable $t) {
                $server_time = $timestamp;
            }

            // Hàm helper để gắn Proxy vào từng cURL handle
            $apply_proxy_opts = function(&$opts) use ($proxy_str, $proxy_auth) {
                if ($proxy_str !== '') {
                    $opts[CURLOPT_PROXY] = $proxy_str;
                    $opts[CURLOPT_PROXYTYPE] = CURLPROXY_HTTP;
                    $opts[CURLOPT_HTTPPROXYTUNNEL] = true;
                    if ($proxy_auth !== '') {
                        $opts[CURLOPT_PROXYUSERPWD] = $proxy_auth;
                    }
                }
            };

            foreach ($accounts as $idx => $acc) {
                $platform = strtolower($acc['platform'] ?? 'bybit');
                $api_key = $acc['api_key'] ?? '';
                $api_secret = $acc['api_secret'] ?? '';
                $passphrase = $acc['passphrase'] ?? '';
                
                $results[$idx] = [
                    'name' => $acc['name'] ?? '',
                    'platform' => $platform,
                    'fundAvail' => 0, 'fundLocked' => 0, 'unifiedAvail' => 0, 'unifiedLocked' => 0, 'fundUsd' => 0, 'total' => 0,
                    'error' => ''
                ];

                if (!$api_key || !$api_secret) {
                    $results[$idx]['error'] = 'Thiếu API';
                    continue;
                }

                if ($platform === 'htx') {
                    $ts_htx = gmdate('Y-m-d\TH:i:s');
                    $params = ['AccessKeyId' => $api_key, 'SignatureMethod' => 'HmacSHA256', 'SignatureVersion' => '2', 'Timestamp' => $ts_htx, 'accountType' => 'spot', 'valuationCurrency' => 'USD'];
                    ksort($params);
                    $qs = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
                    $payload = "GET\napi.huobi.pro\n/v2/account/asset-valuation\n" . $qs;
                    $sign = base64_encode(hash_hmac('sha256', $payload, $api_secret, true));
                    
                    $ch = curl_init("https://api.huobi.pro/v2/account/asset-valuation?" . $qs . "&Signature=" . urlencode($sign));
                    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15];
                    $apply_proxy_opts($opts);
                    curl_setopt_array($ch, $opts);
                    curl_multi_add_handle($mh, $ch);
                    $curl_handles[$idx]['htx'] = $ch;
                } 
                elseif ($platform === 'okx') {
                    $mt = microtime(true);
                    $msec = sprintf('%03d', ($mt - floor($mt)) * 1000);
                    $ts_okx = gmdate('Y-m-d\TH:i:s', (int)$mt) . '.' . $msec . 'Z';
                    
                    $pathF = '/api/v5/asset/balances?ccy=USDT';
                    $signF = base64_encode(hash_hmac('sha256', $ts_okx . 'GET' . $pathF, $api_secret, true));
                    $chF = curl_init("https://www.okx.com" . $pathF);
                    $optsF = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['OK-ACCESS-KEY: ' . $api_key, 'OK-ACCESS-SIGN: ' . $signF, 'OK-ACCESS-TIMESTAMP: ' . $ts_okx, 'OK-ACCESS-PASSPHRASE: ' . $passphrase]];
                    $apply_proxy_opts($optsF);
                    curl_setopt_array($chF, $optsF);
                    curl_multi_add_handle($mh, $chF);
                    
                    $pathT = '/api/v5/account/balance?ccy=USDT';
                    $signT = base64_encode(hash_hmac('sha256', $ts_okx . 'GET' . $pathT, $api_secret, true));
                    $chT = curl_init("https://www.okx.com" . $pathT);
                    $optsT = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['OK-ACCESS-KEY: ' . $api_key, 'OK-ACCESS-SIGN: ' . $signT, 'OK-ACCESS-TIMESTAMP: ' . $ts_okx, 'OK-ACCESS-PASSPHRASE: ' . $passphrase]];
                    $apply_proxy_opts($optsT);
                    curl_setopt_array($chT, $optsT);
                    curl_multi_add_handle($mh, $chT);
                    
                    $curl_handles[$idx]['okx'] = ['F' => $chF, 'T' => $chT];
                } 
                elseif ($platform === 'bingx') {
                    $params = ['recvWindow' => '60000', 'timestamp' => $timestamp];
                    ksort($params);
                    $qs = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
                    $sign = hash_hmac('sha256', $qs, $api_secret);
                    
                    $chS = curl_init("https://open-api.bingx.com/openApi/spot/v1/account/balance?" . $qs . "&signature=" . $sign);
                    $optsS = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['X-BX-APIKEY: ' . $api_key]];
                    $apply_proxy_opts($optsS);
                    curl_setopt_array($chS, $optsS);
                    curl_multi_add_handle($mh, $chS);
                    
                    $chO = curl_init("https://open-api.bingx.com/openApi/account/v1/allAccountBalance?" . $qs . "&signature=" . $sign);
                    $optsO = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['X-BX-APIKEY: ' . $api_key]];
                    $apply_proxy_opts($optsO);
                    curl_setopt_array($chO, $optsO);
                    curl_multi_add_handle($mh, $chO);
                    
                    $curl_handles[$idx]['bingx'] = ['S' => $chS, 'O' => $chO];
                } 
                elseif ($platform === 'bitget') {
                    $path_ov = '/api/v2/account/all-account-balance';
                    $payload_ov = $timestamp . 'GET' . $path_ov;
                    $sign_ov = base64_encode(hash_hmac('sha256', $payload_ov, $api_secret, true));
                    
                    $chO = curl_init("https://api.bitget.com" . $path_ov);
                    $optsO = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['ACCESS-KEY: ' . $api_key, 'ACCESS-SIGN: ' . $sign_ov, 'ACCESS-TIMESTAMP: ' . $timestamp, 'ACCESS-PASSPHRASE: ' . $passphrase, 'Content-Type: application/json', 'locale: en-US']];
                    $apply_proxy_opts($optsO);
                    curl_setopt_array($chO, $optsO);
                    curl_multi_add_handle($mh, $chO);
                    $curl_handles[$idx]['bitget'] = $chO;
                } 
                elseif ($platform === 'mexc') {
                    $qs = "recvWindow=5000&timestamp={$timestamp}";
                    $sign = hash_hmac('sha256', $qs, $api_secret);
                    
                    $ch = curl_init("https://api.mexc.com/api/v3/account?{$qs}&signature={$sign}");
                    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['X-MEXC-APIKEY: ' . $api_key]];
                    $apply_proxy_opts($opts);
                    curl_setopt_array($ch, $opts);
                    curl_multi_add_handle($mh, $ch);
                    $curl_handles[$idx]['mexc'] = $ch;
                } 
                else {
                    // ============================================
                    // BYBIT - SỬ DỤNG ENDPOINT MỚI QUERY-ACCOUNT-COINS-BALANCE
                    // THÊM THAM SỐ COIN=USDT,USD ĐỂ QUÉT LUÔN FIAT USD TRONG CÙNG 1 REQUEST
                    // ============================================
                    $recv = 5000;

                    // 1. Bybit UNIFIED (UNIFIED chỉ dùng USDT)
                    $qsU = http_build_query(['accountType' => 'UNIFIED', 'coin' => 'USDT']);
                    $signU = hash_hmac('sha256', $server_time . $api_key . $recv . $qsU, $api_secret);
                    $chU = curl_init("https://api.bybit.com/v5/asset/transfer/query-account-coins-balance?{$qsU}");
                    $optsU = [
                        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, 
                        CURLOPT_HTTPHEADER => ["X-BAPI-API-KEY: {$api_key}", "X-BAPI-SIGN: {$signU}", "X-BAPI-TIMESTAMP: {$server_time}", "X-BAPI-RECV-WINDOW: {$recv}", "Content-Type: application/json"]
                    ];
                    $apply_proxy_opts($optsU);
                    curl_setopt_array($chU, $optsU);
                    curl_multi_add_handle($mh, $chU);

                    // 2. Bybit FUND (Quét cả USDT và USD)
                    $qsF = http_build_query(['accountType' => 'FUND', 'coin' => 'USDT,USD']);
                    $signF = hash_hmac('sha256', $server_time . $api_key . $recv . $qsF, $api_secret);
                    $chF = curl_init("https://api.bybit.com/v5/asset/transfer/query-account-coins-balance?{$qsF}");
                    $optsF = [
                        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, 
                        CURLOPT_HTTPHEADER => ["X-BAPI-API-KEY: {$api_key}", "X-BAPI-SIGN: {$signF}", "X-BAPI-TIMESTAMP: {$server_time}", "X-BAPI-RECV-WINDOW: {$recv}", "Content-Type: application/json"]
                    ];
                    $apply_proxy_opts($optsF);
                    curl_setopt_array($chF, $optsF);
                    curl_multi_add_handle($mh, $chF);

                    $curl_handles[$idx]['bybit'] = ['U' => $chU, 'F' => $chF];
                }
            }

            // 2. Chạy curl_multi
            $active = null;
            do {
                $status = curl_multi_exec($mh, $active);
                if ($active) {
                    curl_multi_select($mh, 0.5); // timeout 0.5s tránh bị loop vô tận
                }
            } while ($active && $status == CURLM_OK);

            // 3. Phân tích kết quả trả về
            foreach ($curl_handles as $idx => $handles) {
                $platform = $results[$idx]['platform'];
                
                try {
                    if ($platform === 'htx') {
                        $content = curl_multi_getcontent($handles['htx']);
                        $resp = json_decode($content, true);
                        
                        if (!is_array($resp)) {
                            throw new Exception('Lỗi kết nối HTX API (Không có dữ liệu)');
                        }
                        
                        // FIX LỖI HTX: Kiểm tra chuẩn cho cả API v1 (status = error) và v2 (code != 200)
                        if (isset($resp['status']) && $resp['status'] === 'error') {
                            throw new Exception($resp['err-msg'] ?? $resp['err_msg'] ?? 'Lỗi HTX API');
                        }
                        if (isset($resp['code']) && $resp['code'] != 200) {
                            throw new Exception($resp['message'] ?? 'Lỗi HTX API');
                        }

                        $spot = (float)($resp['data']['balance'] ?? 0);
                        $results[$idx]['fundAvail'] = $spot;
                        $results[$idx]['total'] = $spot;
                    } 
                    elseif ($platform === 'okx') {
                        $resF = json_decode(curl_multi_getcontent($handles['okx']['F']), true);
                        $resT = json_decode(curl_multi_getcontent($handles['okx']['T']), true);
                        if (($resF['code'] ?? '1') !== '0') throw new Exception($resF['msg'] ?? 'Lỗi Funding OKX');
                        if (($resT['code'] ?? '1') !== '0') throw new Exception($resT['msg'] ?? 'Lỗi Trading OKX');
                        
                        $fund = 0; $trade = 0;
                        if (!empty($resF['data'])) foreach ($resF['data'] as $it) { if (strtoupper($it['ccy'] ?? '') === 'USDT') $fund += (float)$it['bal']; }
                        if (!empty($resT['data'][0]['details'])) foreach ($resT['data'][0]['details'] as $it) { if (strtoupper($it['ccy'] ?? '') === 'USDT') $trade += (float)$it['eq']; }
                        $results[$idx]['fundAvail'] = $fund;
                        $results[$idx]['unifiedAvail'] = $trade;
                        $results[$idx]['total'] = $fund + $trade;
                    } 
                    elseif ($platform === 'bingx') {
                        $resS = json_decode(curl_multi_getcontent($handles['bingx']['S']), true);
                        $resO = json_decode(curl_multi_getcontent($handles['bingx']['O']), true);
                        if ((string)($resS['code'] ?? '0') !== '0') throw new Exception($resS['msg'] ?? 'Lỗi Spot BingX');
                        if ((string)($resO['code'] ?? '0') !== '0') throw new Exception($resO['msg'] ?? 'Lỗi Overview BingX');
                        
                        $spot = 0; $overview = 0;
                        foreach (($resS['data']['balances'] ?? []) as $it) { if (strtoupper($it['asset'] ?? '') === 'USDT') { $spot = (float)($it['free'] ?? 0) + (float)($it['locked'] ?? 0); break; } }
                        foreach (($resO['data'] ?? []) as $it) { $overview += (float)($it['usdtBalance'] ?? 0); }
                        $results[$idx]['fundAvail'] = $overview;
                        $results[$idx]['unifiedAvail'] = $spot;
                        $results[$idx]['total'] = $spot + $overview;
                    } 
                    elseif ($platform === 'bitget') {
                        $resO = json_decode(curl_multi_getcontent($handles['bitget']), true);
                        if ((string)($resO['code'] ?? '') !== '00000') throw new Exception($resO['msg'] ?? 'Lỗi Bitget');
                        $fund = 0; $unified = 0;
                        foreach (($resO['data'] ?? []) as $it) {
                            $bal = (float)($it['usdtBalance'] ?? 0);
                            if (strtolower($it['accountType'] ?? '') === 'funding') $fund += $bal; else $unified += $bal;
                        }
                        $results[$idx]['fundAvail'] = $fund;
                        $results[$idx]['unifiedAvail'] = $unified;
                        $results[$idx]['total'] = $fund + $unified;
                    } 
                    elseif ($platform === 'mexc') {
                        $res = json_decode(curl_multi_getcontent($handles['mexc']), true);
                        if (isset($res['code']) && !in_array((string)$res['code'], ['0', '200'])) throw new Exception($res['msg'] ?? 'Lỗi API MEXC');
                        $spot = 0;
                        foreach (($res['balances'] ?? []) as $it) { if (strtoupper($it['asset'] ?? '') === 'USDT') { $spot = (float)($it['free'] ?? 0) + (float)($it['locked'] ?? 0); break; } }
                        $results[$idx]['unifiedAvail'] = $spot;
                        $results[$idx]['total'] = $spot;
                    } 
                    else {
                        // Bybit parse
                        $resU = json_decode(curl_multi_getcontent($handles['bybit']['U']), true);
                        $resF = json_decode(curl_multi_getcontent($handles['bybit']['F']), true);

                        $fundA = 0; $fundL = 0; $uniA = 0; $uniL = 0; $fundU = 0;
                        $errs = [];
                        $success_count = 0;

                        $parseBybitWallet = function($res, $expectedType) use (&$fundA, &$fundL, &$uniA, &$uniL, &$fundU, &$errs, &$success_count) {
                            if (!is_array($res) || ($res['retCode'] ?? -1) !== 0) {
                                $msg = $res['retMsg'] ?? 'Lỗi kết nối';
                                
                                // Bỏ qua lỗi sàn nếu "Không hỗ trợ loại ví này"
                                if (stripos($msg, 'only support') === false && stripos($msg, 'not support') === false) {
                                    if (!in_array($msg, $errs)) {
                                        $errs[] = $expectedType . ': ' . $msg;
                                    }
                                }
                                return;
                            }

                            // Đánh dấu nếu lấy data thành công
                            $success_count++;

                            $accountType = strtoupper($res['result']['accountType'] ?? $expectedType);
                            
                            foreach (($res['result']['balance'] ?? []) as $c) {
                                $coinName = strtoupper($c['coin'] ?? '');
                                
                                if ($coinName === 'USDT') {
                                    $wBal = (float)($c['walletBalance'] ?? 0); // Ví tổng cộng
                                    $tBal = (float)($c['transferBalance'] ?? 0); // Tiền khả dụng
                                    $lBal = max(0, $wBal - $tBal); // Tiền đang khoá
                                    
                                    if ($accountType === 'FUND') { 
                                        $fundA += $tBal; 
                                        $fundL += $lBal; 
                                    }
                                    if ($accountType === 'UNIFIED') { 
                                        $uniA += $tBal; 
                                        $uniL += $lBal; 
                                    }
                                } 
                                elseif ($coinName === 'USD') {
                                    // Bybit trả fiat USD chủ yếu ở ví FUND
                                    if ($accountType === 'FUND') {
                                        $fundU += (float)($c['walletBalance'] ?? 0);
                                    }
                                }
                            }
                        };

                        $parseBybitWallet($resU, 'UNIFIED');
                        $parseBybitWallet($resF, 'FUND');

                        if ($success_count === 0 && !empty($errs)) {
                            throw new Exception(implode(' | ', $errs));
                        }

                        $results[$idx]['fundAvail'] = $fundA;
                        $results[$idx]['fundLocked'] = $fundL;
                        $results[$idx]['fundUsd'] = $fundU; // Đã quét được Fiat USD từ query
                        $results[$idx]['unifiedAvail'] = $uniA;
                        $results[$idx]['unifiedLocked'] = $uniL;
                        $results[$idx]['total'] = $fundA + $fundL + $uniA + $uniL + $fundU;
                    }
                } catch (\Throwable $e) {
                    $results[$idx]['error'] = $e->getMessage();
                }

                // Dọn dẹp an toàn tránh lỗi Fatal TypeError
                try {
                    foreach ($handles as $key => $val) {
                        if (is_array($val)) {
                            foreach ($val as $h) { curl_multi_remove_handle($mh, $h); curl_close($h); }
                        } else {
                            curl_multi_remove_handle($mh, $val); curl_close($val);
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[Bybit Bulk] Cleanup Error: ' . $e->getMessage());
                }
            }

            curl_multi_close($mh);
            wp_send_json(['ok' => true, 'results' => array_values($results)]);

        } catch (\Throwable $th) {
            $err_msg = 'Lỗi Server (PHP Fatal Error): ' . $th->getMessage() . ' (tại dòng ' . $th->getLine() . ')';
            error_log('[Bybit Bulk FATAL] ' . $err_msg . "\n" . $th->getTraceAsString());
            
            wp_send_json([
                'ok' => false,
                'err' => $err_msg
            ]);
        }
    }
}