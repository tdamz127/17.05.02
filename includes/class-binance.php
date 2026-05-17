<?php
if (!defined('ABSPATH')) exit;

class Bybit_Binance {
    private $api_key;
    private $api_secret;
    private $base;
    private $time_offset = 0;      // ms (dùng khi không sync được)
    private $last_server_time = 0; // ms
    private $last_sync_local = 0;  // ms

    public function __construct($api_key, $api_secret, $base = BYBIT_BINANCE_BASE) {
        $this->api_key = trim($api_key);
        $this->api_secret = trim($api_secret);
        $this->base = rtrim($base, '/');
    }

    private function sign($query) {
        return hash_hmac('sha256', $query, $this->api_secret);
    }

    private function parse_proxy() {
        $conf = get_option(BYBIT_PROXY_OPTION, ['host'=>'','port'=>'','user'=>'','pass'=>'']);
        $host = trim($conf['host'] ?? '');
        $port = trim((string)($conf['port'] ?? ''));
        if ($host === '' || $port === '') return null;

        if (stripos($host, 'http://') !== 0 && stripos($host, 'https://') !== 0) {
            $host = 'http://' . $host;
        }
        $full = rtrim($host, '/') . ':' . intval($port);
        $user = trim($conf['user'] ?? '');
        $pass = trim($conf['pass'] ?? '');
        return [
            'host' => $full,
            'auth' => ($user || $pass) ? ($user . ':' . $pass) : '',
        ];
    }

    private function request_curl($method, $url, $headers, $body) {
        $ch = curl_init();
        $proxy = $this->parse_proxy();

        $opts = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 30,
        ];
        if (!empty($headers)) $opts[CURLOPT_HTTPHEADER] = $headers;
        if ($method !== 'GET' && $body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
        if ($proxy) {
            $opts[CURLOPT_PROXY] = $proxy['host'];
            $opts[CURLOPT_PROXYTYPE] = CURLPROXY_HTTP;
            $opts[CURLOPT_HTTPPROXYTUNNEL] = true;
            if ($proxy['auth'] !== '') $opts[CURLOPT_PROXYUSERPWD] = $proxy['auth'];
        }

        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        if ($resp === false) {
            $err = curl_error($ch);
            curl_close($ch);
            return ['curl_error' => $err];
        }
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $raw_header = substr($resp, 0, $header_size);
        $raw_body = substr($resp, $header_size);
        curl_close($ch);

        return [
            'status' => $status,
            'body' => $raw_body,
            'header' => $raw_header,
        ];
    }

    private function request_wp($method, $url, $headers, $body) {
        $proxy = $this->parse_proxy();
        $args = [
            'method'  => $method,
            'timeout' => 30,
            'headers' => $headers,
        ];
        if ($method !== 'GET' && $body !== null) $args['body'] = $body;
        if ($proxy) {
            $args['proxy'] = $proxy['host'];
            if ($proxy['auth'] !== '') {
                $args['headers']['Proxy-Authorization'] = 'Basic ' . base64_encode($proxy['auth']);
            }
        }
        $resp = wp_remote_request($url, $args);
        if (is_wp_error($resp)) return ['wp_error' => $resp->get_error_message()];
        return [
            'status' => wp_remote_retrieve_response_code($resp),
            'body'   => wp_remote_retrieve_body($resp),
            'header' => wp_remote_retrieve_headers($resp),
        ];
    }

    private function do_request($method, $url, $headers, $body) {
        $resp = $this->request_curl($method, $url, $headers, $body);
        if (isset($resp['curl_error'])) {
            $resp = $this->request_wp($method, $url, $headers, $body);
            if (isset($resp['wp_error'])) return ['error' => $resp['wp_error']];
        }

        $code = $resp['status'] ?? 0;
        $rawBody = $resp['body'] ?? '';
        $json = json_decode($rawBody, true);

        if ($code >= 400 || $code === 0) {
            return [
                'error' => 'HTTP '.$code,
                'body'  => $json ?: $rawBody
            ];
        }
        return ['data' => $json];
    }

    private function get_server_time_direct() {
        $url = $this->base . '/api/v3/time';
        $resp = $this->do_request('GET', $url, [], null);
        if (!empty($resp['error'])) return null;
        $data = $resp['data'] ?? [];
        return isset($data['serverTime']) ? (int)$data['serverTime'] : null;
    }

    private function sync_time($force = false) {
        $now = (int) round(microtime(true) * 1000);
        if (!$force && ($now - $this->last_sync_local) < 30000 && $this->last_server_time > 0) {
            return $this->last_server_time;
        }
        $srv = $this->get_server_time_direct();
        if ($srv !== null) {
            $this->last_server_time = $srv;
            $this->last_sync_local = $now;
            $this->time_offset = $srv - $now;
            return $srv;
        }
        return null;
    }

    private function request($method, $path, $params = [], $security = 'SIGNED', $retry_on_time = true) {
        $url = $this->base . $path;
        $headers = [];
        $method = strtoupper($method);

        // luôn sync trước khi ký nếu là SIGNED
        if ($security === 'SIGNED') {
            $this->sync_time(true);
        }
        $nowMs = (int) round(microtime(true) * 1000) + (int)$this->time_offset;
        $ts_from_srv = $this->last_server_time > 0 ? ($this->last_server_time - 1000) : null;
        $ts = $ts_from_srv !== null ? max(0, $ts_from_srv) : max(0, $nowMs - 5000);

        $params['timestamp'] = isset($params['timestamp']) ? $params['timestamp'] : $ts;
        if (!isset($params['recvWindow'])) $params['recvWindow'] = 60000;

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        if ($security === 'SIGNED') {
            $sig = $this->sign($query);
            $query .= '&signature=' . $sig;
            $headers[] = 'X-MBX-APIKEY: ' . $this->api_key;
        } elseif ($security === 'APIKEY') {
            $headers[] = 'X-MBX-APIKEY: ' . $this->api_key;
        }

        $body = null;
        if ($method === 'GET') {
            if ($query) $url .= '?' . $query;
        } else {
            $body = $query;
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        $resp = $this->do_request($method, $url, $headers, $body);

        // Handle -1021 (timestamp) by forcing sync and retry once
        if (!empty($resp['error']) && $retry_on_time) {
            $bodyData = $resp['body'] ?? null;
            $msg = is_array($bodyData) ? ($bodyData['msg'] ?? '') : '';
            $codeNum = is_array($bodyData) ? ($bodyData['code'] ?? 0) : 0;
            if ($codeNum === -1021 || stripos($msg, 'Timestamp') !== false) {
                $this->sync_time(true);
                return $this->request($method, $path, $params, $security, false);
            }
        }

        return $resp;
    }

    // GET /sapi/v1/capital/deposit/hisrec
    public function get_deposit_history($coin, $network, $startTimeMs, $endTimeMs, $limit = 20) {
        $params = [
            'coin'      => $coin,
            'startTime' => $startTimeMs,
            'endTime'   => $endTimeMs,
            'limit'     => $limit,
        ];
        if (!empty($network)) $params['network'] = $network;

        $first = $this->request('GET', '/sapi/v1/capital/deposit/hisrec', $params, 'SIGNED');
        if (empty($first['error'])) return $first;

        $paramsNoNet = $params;
        unset($paramsNoNet['network']);
        $second = $this->request('GET', '/sapi/v1/capital/deposit/hisrec', $paramsNoNet, 'SIGNED', false);

        if (!empty($second['error'])) {
            return [
                'error' => $first['error'] ?? $second['error'],
                'body'  => $first['body'] ?? ($second['body'] ?? null),
            ];
        }
        return $second;
    }

    // POST /sapi/v1/capital/withdraw/apply
    public function withdraw($coin, $network, $address, $amount, $addressTag = '') {
        $params = [
            'coin'    => $coin,
            'network' => $network,
            'address' => $address,
            'amount'  => $amount,
        ];
        if ($addressTag !== '') $params['addressTag'] = $addressTag;
        return $this->request('POST', '/sapi/v1/capital/withdraw/apply', $params, 'SIGNED');
    }
}