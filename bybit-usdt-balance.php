<?php
/**
 * Plugin Name: Bybit wallet
 * Description: Hai tab: (1) Số dư & Chuyển nội bộ, (2) Nạp & Rút. Trang WP-Admin “Bybit wallet” có allowlist rút, quy tắc chuyển tiền Bybit A→B qua Binance.
 * Version: 1.9.0
 * Author: Nexcom
 */

if (!defined('ABSPATH')) exit;

define('BYBIT_USDT_BALANCE_FILE', __FILE__);
define('BYBIT_USDT_BALANCE_DIR', plugin_dir_path(__FILE__));
define('BYBIT_USDT_BALANCE_URL', plugin_dir_url(__FILE__));

require_once BYBIT_USDT_BALANCE_DIR . 'includes/constants.php';
require_once BYBIT_USDT_BALANCE_DIR . 'includes/class-proxy.php';
require_once BYBIT_USDT_BALANCE_DIR . 'includes/class-api.php';
require_once BYBIT_USDT_BALANCE_DIR . 'includes/class-render.php';
require_once BYBIT_USDT_BALANCE_DIR . 'includes/class-binance.php';
require_once BYBIT_USDT_BALANCE_DIR . 'includes/class-ajax.php';
require_once BYBIT_USDT_BALANCE_DIR . 'includes/class-admin.php';

class Bybit_USDT_Balance_Bootstrap {
    private $api;
    private $render;
    private $ajax;
    private $admin;
    private $proxy;

    public function __construct() {
        $this->proxy  = new Bybit_Proxy();
        $this->api    = new Bybit_API();
        $this->render = new Bybit_Render();
        $this->ajax   = new Bybit_Ajax($this->api, $this->render);
        $this->admin  = new Bybit_Admin($this->api, $this->render);

        add_shortcode('bybit_usdt_balance', [$this, 'render_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Lấy danh sách tab (nhóm tài khoản) mà user hiện tại được cấp phép.
     * Dựa trên plugin “Quản lý tích hợp” thông qua hook tab_acl_user_data.
     */
    private function get_allowed_tabs_for_user($user_id = null) {
        $user_id = $user_id !== null ? $user_id : get_current_user_id();
        $allowed = [];

        // Nếu plugin kia không được kích hoạt, trả về mảng rỗng để không cấp quyền.
        if (!function_exists('apply_filters')) return $allowed;

        $data = apply_filters('tab_acl_user_data', null, $user_id);
        if (!is_array($data)) return $allowed;

        $status    = $data['status'] ?? '';
        $tab_roles = $data['tab_roles'] ?? [];

        // Chỉ cho phép khi không bị lock và có vai trò trên tab
        if ($status !== 'locked' && is_array($tab_roles)) {
            foreach ($tab_roles as $tab => $role) {
                if (!empty($role)) {
                    $allowed[] = $tab;
                }
            }
        }
        // Đảm bảo duy nhất, không phân biệt hoa thường
        $allowed = array_values(array_unique($allowed));
        return $allowed;
    }

    public function enqueue_assets() {
        wp_enqueue_style('bybit-usdt-balance-frontend', BYBIT_USDT_BALANCE_URL . 'assets/css/frontend.css', [], BYBIT_USDT_BALANCE_VERSION);

        $allowlist = $this->api->get_allowlist();
        $allowed_onchain = [];
        foreach ($allowlist as $row) {
            if (!empty($row['type']) && $row['type'] === 'onchain' && !empty($row['chain'])) {
                $allowed_onchain[] = strtoupper($row['chain']);
            }
        }
        $allowed_onchain = array_values(array_unique($allowed_onchain));

        // Lấy các tab mà user hiện tại được cấp quyền
        $allowed_tabs = $this->get_allowed_tabs_for_user();

        // Bảo vệ kiểu số để tránh lỗi toán học
        $poll_limit   = defined('BYBIT_INTERNAL_POLL_LIMIT') ? (int) BYBIT_INTERNAL_POLL_LIMIT : 30;
        $poll_seconds = defined('BYBIT_INTERNAL_POLL_SECONDS') ? (int) BYBIT_INTERNAL_POLL_SECONDS : 10;

        $localized = [
            'ajax_url'          => admin_url('admin-ajax.php'),
            'nonce_balance'     => wp_create_nonce('bybit_balance_ajax'),
            'nonce_transfer'    => wp_create_nonce('bybit_transfer_ajax'),
            'nonce_deposit'     => wp_create_nonce('bybit_deposit_ajax'),
            'nonce_coininfo'    => wp_create_nonce('bybit_coininfo_ajax'),
            'nonce_withdraw'    => wp_create_nonce('bybit_withdraw_ajax'),
            'nonce_waddrlist'   => wp_create_nonce('bybit_waddrlist_ajax'),
            'nonce_dephistory'  => wp_create_nonce('bybit_deposit_history_ajax'),
            'nonce_wdhistory'   => wp_create_nonce('bybit_withdraw_history_ajax'),
            'nonce_internal'    => wp_create_nonce('bybit_internal_ajax'),
            'allowed_onchain'   => $allowed_onchain,
            'sheet_api'         => BYBIT_SHEET_API_URL,
            'allowed_tabs'      => $allowed_tabs, // phân quyền theo tab (nhóm tài khoản)
            'internal_poll_limit'   => $poll_limit,
            'internal_poll_seconds' => $poll_seconds,
        ];

        wp_enqueue_script(
            'bybit-usdt-core',
            BYBIT_USDT_BALANCE_URL . 'assets/js/core.js',
            [],
            BYBIT_USDT_BALANCE_VERSION,
            true
        );
        wp_enqueue_script(
            'bybit-usdt-balance-transfer',
            BYBIT_USDT_BALANCE_URL . 'assets/js/balance-transfer.js',
            ['bybit-usdt-core'],
            BYBIT_USDT_BALANCE_VERSION,
            true
        );
        wp_enqueue_script(
            'bybit-usdt-deposit-withdraw',
            BYBIT_USDT_BALANCE_URL . 'assets/js/deposit-withdraw.js',
            ['bybit-usdt-core', 'bybit-usdt-balance-transfer'],
            BYBIT_USDT_BALANCE_VERSION,
            true
        );
        wp_enqueue_script(
            'bybit-usdt-balance-multi',
            BYBIT_USDT_BALANCE_URL . 'assets/js/balance-multi.js',
            ['bybit-usdt-core'],
            BYBIT_USDT_BALANCE_VERSION,
            true
        );
        // ĐÃ GỠ: bybit-usdt-internal-transfer để tránh gắn handler 2 lần.
        // wp_enqueue_script(
        //     'bybit-usdt-internal-transfer',
        //     BYBIT_USDT_BALANCE_URL . 'assets/js/internal-transfer.js',
        //     ['bybit-usdt-core'],
        //     BYBIT_USDT_BALANCE_VERSION,
        //     true
        // );

        wp_localize_script('bybit-usdt-core', 'BYBITCFG', $localized);
    }

    public function render_shortcode() {
        ob_start();
        include BYBIT_USDT_BALANCE_DIR . 'templates/shortcode-frontend.php';
        return ob_get_clean();
    }
}

new Bybit_USDT_Balance_Bootstrap();