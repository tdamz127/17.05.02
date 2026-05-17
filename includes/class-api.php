<?php
if (!defined('ABSPATH')) exit;

class Bybit_API {
    private $endpoint;
    private $account_types = ['UNIFIED','FUND'];
    private $account_types_withdraw = ['FUND','UTA','FUND,UTA'];

    public function __construct() {
        $this->endpoint = BYBIT_ENDPOINT;
    }

    private function get_proxy_url() {
        $conf = get_option(BYBIT_PROXY_OPTION, ['host'=>'','port'=>'','user'=>'','pass'=>'']);
        $host = trim($conf['host'] ?? '');
        $port = trim((string)($conf['port'] ?? ''));
        if ($host === '' || $port === '') return '';
        $user = trim($conf['user'] ?? '');
        $pass = trim($conf['pass'] ?? '');
        if (stripos($host, 'http://') !== 0 && stripos($host, 'https://') !== 0) {
            $host = 'http://' . $host;
        }
        $base = rtrim($host, '/') . ':' . intval($port);
        if ($user !== '' || $pass !== '') {
            // dạng http://user:pass@host:port
            $parts = parse_url($base);
            $scheme = $parts['scheme'] ?? 'http';
            $hp = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
            $auth = rawurlencode($user) . ':' . rawurlencode($pass) . '@';
            return $scheme . '://' . $auth . $hp;
        }
        return $base;
    }

    /* ---------- HTTP helpers ---------- */
    private function http_get($url, $headers = [], $timeout = 20) {
        $args = [
            'headers' => $headers,
            'timeout' => $timeout,
            'proxy'   => $this->get_proxy_url(),
        ];
        return wp_remote_get($url, $args);
    }

    private function http_post($url, $headers = [], $body = '', $timeout = 30) {
        $args = [
            'headers' => $headers,
            'timeout' => $timeout,
            'proxy'   => $this->get_proxy_url(),
            'body'    => $body,
        ];
        return wp_remote_post($url, $args);
    }

    /* ---------- Helpers ---------- */
    public function fetch_server_time() {
        $url = $this->endpoint . '/v5/market/time';
        $resp = $this->http_get($url, [], 10);
        if (is_wp_error($resp)) return null;
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        return ($code === 200 && isset($json['time'])) ? (int)$json['time'] : null;
    }

    public function options_from_chain_list($chains) {
        $opts = '';
        foreach ($chains as $c) {
            $val = esc_attr($c);
            $label = esc_html($c);
            $opts .= '<option value="'.$val.'">'.$label.'</option>';
        }
        return $opts;
    }

    public function get_allowlist() {
        $list = get_option(BYBIT_ALLOWLIST_OPTION, []);
        return is_array($list) ? $list : [];
    }

    public function save_allowlist($list) {
        update_option(BYBIT_ALLOWLIST_OPTION, $list, false);
    }

    public function get_chain_cache() {
        $cache = get_option(BYBIT_CHAIN_CACHE_OPTION, ['chains'=>[], 'updated_at'=>0]);
        return is_array($cache) ? $cache : ['chains'=>[], 'updated_at'=>0];
    }

    public function save_chain_cache($chains) {
        if (!is_array($chains) || empty($chains)) return;
        update_option(BYBIT_CHAIN_CACHE_OPTION, ['chains'=>$chains,'updated_at'=>time()], false);
    }

    public function is_chain_cache_fresh($cache) {
        $updated = $cache['updated_at'] ?? 0;
        if (empty($cache['chains'])) return false;
        return (time() - $updated) < BYBIT_CHAIN_CACHE_TTL;
    }

    /* ---------- Funding USD helper ---------- */
    private function fetch_funding_usd_balance($api_key, $api_secret, $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $params = ['accountType' => 'FUND'];
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_BALANCE . $query;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/transfer/query-account-coins-balance?' . $query;
        $resp = $this->http_get($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_BALANCE,
        ], 20);
        if (is_wp_error($resp)) return 0.0;
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json) || ($json['retCode'] ?? 1) !== 0) return 0.0;
        $balance = $json['result']['balance'] ?? [];
        foreach ($balance as $row) {
            if (strtoupper($row['coin'] ?? '') === 'USD') {
                return (float)($row['walletBalance'] ?? 0);
            }
        }
        return 0.0;
    }

    /* ---------- Balances ---------- */
    public function fetch_balance($api_key, $api_secret, $account_type, $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $params = ['accountType' => $account_type, 'coin' => 'USDT', 'withBonus' => 0];
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_BALANCE . $query;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/transfer/query-account-coin-balance?' . $query;
        $resp = $this->http_get($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_BALANCE,
        ]);
        if (is_wp_error($resp)) return ['accountType'=>$account_type,'walletBalance'=>'','available'=>'','locked'=>'','usdBalance'=>'','retMsg'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['accountType'=>$account_type,'walletBalance'=>'','available'=>'','locked'=>'','usdBalance'=>'','retMsg'=>'HTTP '.$code];
        $retMsg = $json['retMsg'] ?? '';
        $balObj = $json['result']['balance'] ?? [];
        $wallet = isset($balObj['walletBalance']) ? (float)$balObj['walletBalance'] : 0.0;
        $avail  = isset($balObj['transferBalance']) ? (float)$balObj['transferBalance'] : 0.0;
        $locked = max($wallet - $avail, 0);
        $usdBalance = '';
        if ($account_type === 'FUND') {
            $usd = $this->fetch_funding_usd_balance($api_key, $api_secret, $server_time);
            $usdBalance = (string)$usd;
        }
        return [
            'accountType'   => $account_type,
            'walletBalance' => (string)$wallet,
            'available'     => (string)$avail,
            'locked'        => (string)$locked,
            'usdBalance'    => $usdBalance,
            'retMsg'        => $retMsg,
        ];
    }

    public function fetch_all_balances($api_key, $api_secret, $server_time = null) {
        $out = [];
        foreach ($this->account_types as $t) {
            $out[] = $this->fetch_balance($api_key, $api_secret, $t, $server_time);
        }
        return $out;
    }

    /* ---------- Transfer ---------- */
    public function create_transfer($api_key, $api_secret, $from, $to, $amount, $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $body = [
            'transferId'     => wp_generate_uuid4(),
            'coin'           => 'USDT',
            'amount'         => (string)$amount,
            'fromAccountType'=> $from,
            'toAccountType'  => $to,
        ];
        $body_json = wp_json_encode($body, JSON_UNESCAPED_SLASHES);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_TRANSFER . $body_json;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/transfer/inter-transfer';
        $resp = $this->http_post($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_TRANSFER,
            'Content-Type' => 'application/json',
        ], $body_json, 30);
        if (is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['error'=>'HTTP '.$code];
        if (($json['retCode'] ?? 1) !== 0) return ['error'=>$json['retMsg'] ?? 'Transfer failed'];
        return [
            'transferId' => $json['result']['transferId'] ?? '',
            'status'     => $json['result']['status'] ?? 'STATUS_UNKNOWN',
        ];
    }

    /* ---------- Coin info (chains) ---------- */
    public function fetch_coin_info($api_key, $api_secret, $coin, $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $params = ['coin' => $coin];
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_COININFO . $query;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/coin/query-info?' . $query;
        $resp = $this->http_get($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_COININFO,
        ]);
        if (is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['error'=>'HTTP '.$code];
        if (($json['retCode'] ?? 1) !== 0) return ['error'=>$json['retMsg'] ?? 'Query failed'];

        $rows = $json['result']['rows'] ?? [];
        $chains = [];
        foreach ($rows as $row) {
            if (strtoupper($row['coin'] ?? '') !== strtoupper($coin)) continue;
            foreach (($row['chains'] ?? []) as $c) {
                if (($c['chainDeposit'] ?? '0') == 1) {
                    $chains[] = $c['chain'] ?? ($c['chainType'] ?? '');
                }
            }
        }
        if (empty($chains)) return ['error'=>'Không có chain khả dụng cho nạp.'];

        $opts = $this->options_from_chain_list($chains);
        return ['options' => $opts, 'chains' => $chains];
    }

    /* ---------- Deposit address ---------- */
    public function fetch_deposit_address($api_key, $api_secret, $coin, $chain, $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $params = ['coin' => $coin, 'chainType' => $chain];
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_DEPOSIT . $query;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/deposit/query-address?' . $query;
        $resp = $this->http_get($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_DEPOSIT,
        ]);
        if (is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['error'=>'HTTP '.$code];
        if (($json['retCode'] ?? 1) !== 0) return ['error'=>$json['retMsg'] ?? 'Query failed'];
        return ['result' => $json['result']];
    }

    /* ---------- Withdraw addresses ---------- */
    public function fetch_withdraw_addresses($api_key, $api_secret, $coin, $chain, $mode, $allowlist, $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $addressType = ($mode === 'uid') ? 2 : 0;
        $params = ['addressType' => $addressType, 'limit' => 50];
        if ($mode === 'onchain') { $params['coin'] = $coin; $params['chain'] = $chain; }
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_WADDR . $query;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/withdraw/query-address?' . $query;
        $resp = $this->http_get($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_WADDR,
        ]);
        if (is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['error'=>'HTTP '.$code];
        if (($json['retCode'] ?? 1) !== 0) return ['error'=>$json['retMsg'] ?? 'Query failed'];

        $rows = $json['result']['rows'] ?? [];
        error_log('[bybit] withdraw_addr raw rows='.count($rows).' mode='.$mode.' chain='.$chain.' allow='.json_encode($allowlist));

        if (empty($rows)) return ['error'=>'Address Book trống.'];

        $opts = '';
        $kept = 0;
        foreach ($rows as $row) {
            if (($row['status'] ?? 0) != 0) continue;
            $addr = $row['address'] ?? '';
            $tag  = $row['tag'] ?? '';
            $rowChain = strtoupper($row['chain'] ?? '');
            $isAllowed = false;
            $noteText = '';
            foreach ($allowlist as $a) {
                $atype = $a['type'] ?? '';
                $anote = $a['note'] ?? '';
                if ($atype === 'uid' && $mode === 'uid') {
                    if (strcasecmp($a['value'] ?? '', $addr) === 0) { $isAllowed = true; $noteText = $anote; break; }
                }
                if ($atype === 'onchain' && $mode === 'onchain') {
                    if (strcasecmp($a['value'] ?? '', $addr) === 0 && strcasecmp($a['chain'] ?? '', $rowChain) === 0) {
                        $isAllowed = true; $noteText = $anote; break;
                    }
                }
            }
            if (!$isAllowed) continue;
            $kept++;

            $baseLabel = $addr;
            $prefix = ($mode === 'uid') ? 'UID ' : ($rowChain ? $rowChain.' ' : '');
            $label = $prefix . $baseLabel;
            if ($tag !== '') $label .= ' (tag: '.$tag.')';
            if (trim(($row['remark'] ?? '')) !== '') $label .= ' ['.esc_html(trim($row['remark'])).']';
            if ($noteText !== '') $label = $noteText.' '.$label;

            $noteAttr = $noteText !== '' ? ' data-note="'.esc_attr($noteText).'"' : '';
            $opts .= '<option value="'.esc_attr($addr).'" data-tag="'.esc_attr($tag).'" data-chain="'.$rowChain.'"'.$noteAttr.'>'.esc_html($label).'</option>';
        }

        error_log('[bybit] withdraw_addr kept='.$kept.' mode='.$mode.' chain='.$chain);

        if ($opts === '') return ['error'=>'Không có địa chỉ hợp lệ (không trùng allowlist).'];
        return ['options'=>$opts];
    }

    /* ---------- Withdraw create ---------- */
    public function create_withdraw($api_key, $api_secret, $payload, $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $body = [
            'coin'        => $payload['coin'],
            'chain'       => $payload['chain'],
            'address'     => $payload['address'],
            'tag'         => $payload['tag'],
            'amount'      => (string)$payload['amount'],
            'timestamp'   => (int)$timestamp,
            'forceChain'  => (int)$payload['forceChain'],
            'accountType' => $payload['accountType'],
            'feeType'     => 0,
            'requestId'   => wp_generate_uuid4(),
        ];
        $body_json = wp_json_encode($body, JSON_UNESCAPED_SLASHES);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_WITHDRAW . $body_json;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/withdraw/create';
        $resp = $this->http_post($url, [
            'X-BAPI-API-KEY'     => $api_key,
            'X-BAPI-SIGN'        => $sign,
            'X-BAPI-TIMESTAMP'   => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_WITHDRAW,
            'Content-Type'       => 'application/json',
        ], $body_json, 30);
        if (is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['error'=>'HTTP '.$code];
        if (($json['retCode'] ?? 1) !== 0) return ['error'=>$json['retMsg'] ?? 'Withdraw failed'];
        return ['id' => $json['result']['id'] ?? ''];
    }

    /* ---------- Histories ---------- */
    public function fetch_deposit_history_onchain($api_key, $api_secret, $coin, $start, $end, $limit = 20, $cursor = '', $server_time = null) {
        // Dùng server time mới nhất để tránh lệch so với server (lỗi recv_window)
        $srv = $this->fetch_server_time();
        $timestamp = ($srv !== null) ? (string)$srv : (string)round(microtime(true) * 1000);

        $params = [
            'coin' => $coin,
            'startTime' => (int)$start,
            'endTime' => (int)$end,
            'limit' => (int)$limit,
        ];
        if ($cursor !== '') $params['cursor'] = $cursor;
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_DEPHIST . $query;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/deposit/query-record?' . $query;
        $resp = $this->http_get($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_DEPHIST,
        ]);
        if (is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['error'=>'HTTP '.$code];
        if (($json['retCode'] ?? 1) !== 0) return ['error'=>$json['retMsg'] ?? 'Query failed'];
        return ['rows' => $json['result']['rows'] ?? [], 'cursor' => $json['result']['nextPageCursor'] ?? ''];
    }

    public function fetch_deposit_history_internal($api_key, $api_secret, $coin, $start, $end, $limit = 20, $cursor = '', $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $params = [
            'coin' => $coin,
            'startTime' => (int)$start,
            'endTime' => (int)$end,
            'limit' => (int)$limit,
        ];
        if ($cursor !== '') $params['cursor'] = $cursor;
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_DEPHIST . $query;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/deposit/query-internal-record?' . $query;
        $resp = $this->http_get($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_DEPHIST,
        ]);
        if (is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['error'=>'HTTP '.$code];
        if (($json['retCode'] ?? 1) !== 0) return ['error'=>$json['retMsg'] ?? 'Query failed'];
        return ['rows' => $json['result']['rows'] ?? [], 'cursor' => $json['result']['nextPageCursor'] ?? ''];
    }

    public function fetch_withdraw_history($api_key, $api_secret, $coin, $withdrawType, $start, $end, $limit = 20, $cursor = '', $server_time = null) {
        $timestamp = $server_time ? (string)$server_time : (string)round(microtime(true) * 1000);
        $params = [
            'coin' => $coin,
            'withdrawType' => (int)$withdrawType,
            'startTime' => (int)$start,
            'endTime' => (int)$end,
            'limit' => (int)$limit,
        ];
        if ($cursor !== '') $params['cursor'] = $cursor;
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $to_sign = $timestamp . $api_key . BYBIT_RECV_WINDOW_WDHIST . $query;
        $sign = hash_hmac('sha256', $to_sign, $api_secret);
        $url = $this->endpoint . '/v5/asset/withdraw/query-record?' . $query;
        $resp = $this->http_get($url, [
            'X-BAPI-API-KEY' => $api_key,
            'X-BAPI-SIGN' => $sign,
            'X-BAPI-TIMESTAMP' => $timestamp,
            'X-BAPI-RECV-WINDOW' => BYBIT_RECV_WINDOW_WDHIST,
        ]);
        if (is_wp_error($resp)) return ['error'=>$resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $json = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code !== 200 || !is_array($json)) return ['error'=>'HTTP '.$code];
        if (($json['retCode'] ?? 1) !== 0) return ['error'=>$json['retMsg'] ?? 'Query failed'];
        return ['rows' => $json['result']['rows'] ?? [], 'cursor' => $json['result']['nextPageCursor'] ?? ''];
    }

    /* ---------- Deposit poll helper (Bybit B) ---------- */
    public function find_deposit_match_onchain($api_key, $api_secret, $coin, $chain, $start, $end, $expected_amount, $tolerance) {
        // Luôn dùng server time mới nhất để ký (tránh lệch timestamp)
        $resp = $this->fetch_deposit_history_onchain($api_key, $api_secret, $coin, $start, $end, 50, '', null);
        if (!empty($resp['error'])) return ['error' => $resp['error']];
        $rows = $resp['rows'] ?? [];
        $chainUpper = strtoupper($chain);
        $minAccept = max(0, $expected_amount - $tolerance);
        $maxAccept = $expected_amount + $tolerance;

        $best = null;
        foreach ($rows as $r) {
            $status = (int)($r['status'] ?? -1);
            if ($status !== 3) continue; // only success
            $c = strtoupper($r['chain'] ?? '');
            if ($chainUpper && $c !== $chainUpper) continue;
            $amt = (float)($r['amount'] ?? 0);
            if ($amt < $minAccept || $amt > $maxAccept) continue;
            $ts = isset($r['successAt']) ? (int)$r['successAt'] : 0;
            if ($best === null || $ts > (int)($best['successAt'] ?? 0)) {
                $best = $r;
            }
        }
        if ($best === null) return ['found' => false];
        return ['found' => true, 'row' => $best];
    }
}