<?php
if (!defined('ABSPATH')) exit;

class Bybit_Admin {
    private $api;
    private $render;

    public function __construct(Bybit_API $api, Bybit_Render $render) {
        $this->api = $api;
        $this->render = $render;
        // Dùng priority 20 để chạy sau các menu khác, bảo đảm menu cha đã được đăng ký.
        add_action('admin_menu', [$this, 'register_menu'], 20);
        // Action xử lý xóa cache
        add_action('admin_post_bybit_clear_cache', [$this, 'handle_clear_cache']);
    }

    /**
     * Kiểm tra menu cha đã tồn tại chưa (theo slug).
     */
    private function parent_exists($slug) {
        global $menu, $admin_page_hooks;
        if (isset($admin_page_hooks[$slug])) return true;
        foreach ($menu as $m) {
            if (!empty($m[2]) && $m[2] === $slug) return true;
        }
        return false;
    }

    public function register_menu() {
        $parent_slug = 'bybit-tools';          // slug của menu cha “Tool bybit”
        $page_title  = 'Bybit wallet';
        $menu_title  = 'Bybit wallet';
        $capability  = 'manage_options';
        $menu_slug   = 'bybit-withdraw-allowlist';

        if ($this->parent_exists($parent_slug)) {
            // Nếu menu cha có sẵn, gắn làm submenu
            add_submenu_page(
                $parent_slug,
                $page_title,
                $menu_title,
                $capability,
                $menu_slug,
                [$this, 'render_page']
            );
        } else {
            // Fallback: nếu menu cha chưa tồn tại, tạo menu top-level để tránh 404
            add_menu_page(
                $page_title,
                $menu_title,
                $capability,
                $menu_slug,
                [$this, 'render_page'],
                'dashicons-shield',
                58
            );
        }
    }

    private function sanitize_bool($v) { return $v === '1' || $v === 1 || $v === true || $v === 'on'; }

    private function save_proxy() {
        if (!isset($_POST['bybit_proxy_save']) || !check_admin_referer('bybit_proxy_nonce')) return;
        $host = sanitize_text_field($_POST['bybit_proxy_host'] ?? '');
        $port = intval($_POST['bybit_proxy_port'] ?? 0);
        $user = sanitize_text_field($_POST['bybit_proxy_user'] ?? '');
        $pass = sanitize_text_field($_POST['bybit_proxy_pass'] ?? '');

        if ($host === '' || $port <= 0) {
            add_settings_error('bybit_internal_notice', 'proxy_missing', 'Vui lòng nhập Host và Port cho proxy.', 'error');
            return;
        }
        $conf = [
            'host' => $host,
            'port' => $port,
            'user' => $user,
            'pass' => $pass,
        ];
        update_option(BYBIT_PROXY_OPTION, $conf, false);
        add_settings_error('bybit_internal_notice', 'proxy_saved', 'Đã lưu proxy.', 'updated');
    }

    private function save_internal_rule() {
        if (!isset($_POST['bybit_internal_save']) || !check_admin_referer('bybit_internal_nonce')) return;
        $chain          = sanitize_text_field($_POST['internal_chain'] ?? '');
        $binance_chain  = sanitize_text_field($_POST['internal_binance_chain'] ?? '');
        $address        = sanitize_text_field($_POST['internal_address'] ?? '');
        $note           = sanitize_text_field($_POST['internal_note'] ?? '');
        $enabled        = $this->sanitize_bool($_POST['internal_enabled'] ?? '');
        $tolerance      = floatval($_POST['internal_tolerance'] ?? 0);

        $rule = [
            'chain'          => $chain,
            'binance_chain'  => $binance_chain,
            'address'        => $address,
            'note'           => $note,
            'enabled'        => $enabled,
            'tolerance'      => $tolerance,
        ];
        update_option(BYBIT_INTERNAL_RULE_OPTION, $rule, false);

        $binance_key = sanitize_text_field($_POST['binance_api_key'] ?? '');
        $binance_sec = sanitize_text_field($_POST['binance_api_secret'] ?? '');
        if ($binance_key !== '') update_option(BYBIT_BINANCE_API_KEY_OPTION, $binance_key, false);
        if ($binance_sec !== '') update_option(BYBIT_BINANCE_API_SECRET_OPTION, $binance_sec, false);

        add_settings_error('bybit_internal_notice', 'saved', 'Đã lưu quy tắc & Binance API.', 'updated');
    }

    private function handle_allowlist_actions(&$message) {
        if (isset($_POST['bybit_allow_add']) && check_admin_referer('bybit_allowlist_nonce')) {
            $type  = sanitize_text_field($_POST['allow_type'] ?? 'onchain');
            $addr  = sanitize_text_field($_POST['allow_address'] ?? '');
            $chain = sanitize_text_field($_POST['allow_chain'] ?? '');
            $note  = sanitize_text_field($_POST['allow_note'] ?? '');
            $list  = $this->api->get_allowlist();
            if ($type === 'uid') {
                if ($addr !== '') {
                    $list[] = ['type'=>'uid','value'=>$addr,'note'=>$note];
                    $this->api->save_allowlist($list);
                    $message = 'Đã thêm UID.';
                }
            } else {
                if ($addr !== '' && $chain !== '') {
                    $list[] = ['type'=>'onchain','value'=>$addr,'chain'=>$chain,'note'=>$note];
                    $this->api->save_allowlist($list);
                    $message = 'Đã thêm địa chỉ on-chain.';
                }
            }
        }
        if (isset($_GET['allow_delete']) && check_admin_referer('bybit_allowlist_del')) {
            $idx = intval($_GET['allow_delete']);
            $list = $this->api->get_allowlist();
            if (isset($list[$idx])) {
                unset($list[$idx]);
                $this->api->save_allowlist(array_values($list));
                $message = 'Đã xóa.';
            }
        }
    }

    public function handle_clear_cache() {
        if (!current_user_can('manage_options')) wp_die('Không có quyền.');
        check_admin_referer('bybit_clear_cache_action');

        global $wpdb;
        $key = isset($_GET['key']) ? sanitize_text_field($_GET['key']) : '';

        if ($key === 'all') {
            // Xóa toàn bộ cache bắt đầu bằng bybit_sheet_
            $sql = "DELETE FROM $wpdb->options WHERE option_name LIKE '_transient_bybit_sheet_%' OR option_name LIKE '_transient_timeout_bybit_sheet_%'";
            $wpdb->query($sql);
            add_settings_error('bybit_internal_notice', 'cache_cleared', 'Đã xóa toàn bộ cache. Dữ liệu sẽ được tải lại từ Google Script ở lần truy cập tới.', 'updated');
        } elseif ($key) {
            // Xóa cache cụ thể
            delete_transient($key);
            add_settings_error('bybit_internal_notice', 'cache_cleared', 'Đã xóa cache đã chọn.', 'updated');
        }

        wp_redirect(admin_url('admin.php?page=bybit-withdraw-allowlist#tab-cache'));
        exit;
    }

    public function render_page() {
        if (!current_user_can('manage_options')) return;

        $message = '';
        $this->save_proxy();
        $this->save_internal_rule();
        $this->handle_allowlist_actions($message);

        $list = $this->api->get_allowlist();
        $chain_cache = $this->api->get_chain_cache();
        $rule = get_option(BYBIT_INTERNAL_RULE_OPTION, ['chain'=>'','address'=>'','note'=>'','enabled'=>false,'binance_chain'=>'','tolerance'=>0]);
        $binance_key = get_option(BYBIT_BINANCE_API_KEY_OPTION, '');
        $binance_sec = get_option(BYBIT_BINANCE_API_SECRET_OPTION, '');
        $logs = get_option(BYBIT_INTERNAL_LOG_OPTION, []);
        $proxy_conf = get_option(BYBIT_PROXY_OPTION, ['host'=>'','port'=>'','user'=>'','pass'=>'']);

        // --- LẤY DỮ LIỆU CACHE ---
        global $wpdb;
        $sql = "
            SELECT a.option_name AS name, a.option_value AS value, b.option_value AS timeout
            FROM $wpdb->options a
            LEFT JOIN $wpdb->options b ON b.option_name = CONCAT('_transient_timeout_', SUBSTRING(a.option_name, 12))
            WHERE a.option_name LIKE '_transient_bybit_sheet_%'
        ";
        $cache_data = $wpdb->get_results($sql);
        // -------------------------

        include BYBIT_USDT_BALANCE_DIR . 'templates/admin-wallet.php';
    }
}