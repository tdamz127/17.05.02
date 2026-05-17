<?php
if (!defined('ABSPATH')) exit;

class Bybit_Proxy {
    private $proxy_host;
    private $proxy_user;
    private $proxy_pass;

    public function __construct() {
        $conf = get_option(BYBIT_PROXY_OPTION, ['host'=>'','port'=>'','user'=>'','pass'=>'']);
        $this->parse_proxy($conf);
        add_action('http_api_curl', [$this, 'apply_proxy'], 10, 3);
    }

    private function parse_proxy($conf) {
        $host = $conf['host'] ?? '';
        $port = $conf['port'] ?? '';
        if ($host === '' || $port === '') return;

        // nếu host không có scheme, mặc định http
        if (stripos($host, 'http://') !== 0 && stripos($host, 'https://') !== 0) {
            $host = 'http://' . $host;
        }
        $this->proxy_host = rtrim($host, '/') . ':' . intval($port);
        $this->proxy_user = $conf['user'] ?? '';
        $this->proxy_pass = $conf['pass'] ?? '';
    }

    public function apply_proxy($handle, $r, $url) {
        if (!$this->proxy_host) return;
        curl_setopt($handle, CURLOPT_PROXY, $this->proxy_host);
        curl_setopt($handle, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
        curl_setopt($handle, CURLOPT_HTTPPROXYTUNNEL, true);
        if ($this->proxy_user || $this->proxy_pass) {
            curl_setopt($handle, CURLOPT_PROXYUSERPWD, $this->proxy_user . ':' . $this->proxy_pass);
        }
    }
}