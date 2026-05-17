<?php
if (!defined('ABSPATH')) exit;

class Bybit_Render {

    public function __construct() {
        // Đăng ký shortcode nếu cần
        // add_shortcode('bybit_wallet', [$this, 'render_main_page']);
        
        // Thêm script auto-cache vào footer (chạy ngầm)
        // Priority 99 để đảm bảo script này chạy sau cùng
        add_action('wp_footer', [$this, 'print_auto_cache_script'], 99);
    }

    /* 
     * In đoạn JS tự động tải dữ liệu các nhóm (Auto-Cache) vào Footer.
     * CÔNG NGHỆ: MULTI-THREADING (6 LUỒNG)
     */
    public function print_auto_cache_script() {
        if (is_admin()) return;
        
        $ajax_url = admin_url('admin-ajax.php');
        ?>
        <script>
        (function($){
            $(window).on('load', function(){
                var ajaxUrl = '<?php echo $ajax_url; ?>';
                if (typeof bybit_ajax !== 'undefined' && bybit_ajax.ajax_url) {
                    ajaxUrl = bybit_ajax.ajax_url;
                }

                // Cấu hình số luồng chạy song song
                var MAX_THREADS = 6; 
                var taskQueue = [];   // Hàng đợi chứa tên các nhóm cần tải
                var activeThreads = 0;
                
                // --- BIẾN ĐO THỜI GIAN ---
                var startTime = 0;
                var totalTasks = 0;
                var completedTasks = 0;

                // Hàm của 1 Luồng (Worker)
                function runWorker(threadId) {
                    // Nếu hết việc thì nghỉ
                    if (taskQueue.length === 0) {
                        return;
                    }

                    // Lấy 1 nhóm ra khỏi hàng đợi
                    var groupName = taskQueue.shift();
                    
                    console.log('[Thread-' + threadId + '] Bắt đầu kiểm tra: ' + groupName);

                    // Bước 1: Check cache exists (Request nhẹ)
                    $.post(ajaxUrl, {
                        action: 'bybit_sheet_proxy',
                        query: '?sheet=' + groupName,
                        check_cache_exists: 1 
                    }).done(function(resp) {
                        if (resp && resp.exists) {
                            console.log('[Thread-' + threadId + '] Cache OK: ' + groupName + ' (Bỏ qua)');
                            checkFinish(); // Xong 1 task
                            // Xong việc này, làm việc tiếp theo ngay
                            runWorker(threadId);
                        } else {
                            console.log('[Thread-' + threadId + '] Cache MISS: ' + groupName + ' -> Đang tải về...');
                            
                            // Bước 2: Tải dữ liệu thật (Request nặng)
                            $.post(ajaxUrl, {
                                action: 'bybit_sheet_proxy',
                                query: '?sheet=' + groupName
                            }).done(function() {
                                console.log('[Thread-' + threadId + '] Download Xong: ' + groupName);
                            }).always(function() {
                                checkFinish(); // Xong 1 task
                                // Dù thành công hay thất bại cũng làm việc tiếp theo
                                runWorker(threadId);
                            });
                        }
                    }).fail(function() {
                        // Lỗi kết nối thì bỏ qua, làm cái khác
                        console.log('[Thread-' + threadId + '] Lỗi kết nối check: ' + groupName);
                        checkFinish(); // Xong 1 task (dù lỗi)
                        runWorker(threadId);
                    });
                }
                
                function checkFinish() {
                    completedTasks++;
                    if (completedTasks >= totalTasks) {
                        var endTime = performance.now();
                        var duration = ((endTime - startTime) / 1000).toFixed(3);
                        console.log('%c[Bybit Auto] HOÀN TẤT TOÀN BỘ. Tổng thời gian: ' + duration + 's', 'color: green; font-weight: bold; font-size: 14px;');
                    }
                }

                // KHỞI ĐỘNG: Lấy danh sách Sheet
                console.log('[Bybit Auto] Đang lấy danh sách Sheets...');
                $.post(ajaxUrl, {
                    action: 'bybit_sheet_proxy',
                    query: '?action=list_sheets'
                }, function(response) {
                    var sheets = [];
                    if (response && response.sheets) sheets = response.sheets;
                    else if (Array.isArray(response)) sheets = response;

                    if (sheets.length > 0) {
                        // 1. Lọc và đẩy vào hàng đợi
                        $.each(sheets, function(i, item) {
                            var sheetName = (typeof item === 'object') ? item.name : item;
                            
                            // Chỉ lấy các nhóm bb*, sp1, usdt-vnd
                            if (sheetName && /^(bb\d+|sp1|usdt-vnd)$/i.test(sheetName)) {
                                taskQueue.push(sheetName);
                            }
                        });
                        
                        totalTasks = taskQueue.length;
                        startTime = performance.now(); // Bắt đầu bấm giờ

                        console.log('[Bybit Auto] Tìm thấy ' + totalTasks + ' nhóm cần xử lý. Khởi chạy ' + MAX_THREADS + ' luồng...');

                        // 2. Kích hoạt các luồng
                        // Nếu số lượng task ít hơn số luồng thì chỉ chạy số task thôi
                        var threadsToStart = Math.min(MAX_THREADS, taskQueue.length);
                        
                        for (var i = 1; i <= threadsToStart; i++) {
                            runWorker(i);
                        }

                    } else {
                        console.log('[Bybit Auto] Không tìm thấy Sheet nào.');
                    }
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    public function render_balances($balances) {
        if (empty($balances)) return '<p>Chưa có dữ liệu số dư.</p>';
        
        $html = '<table class="wp-list-table widefat fixed striped" style="margin-top:10px;">';
        $html .= '<thead><tr><th>Tài khoản</th><th>Tổng (Total)</th><th>Khả dụng (Free)</th><th>Đóng băng (Used)</th></tr></thead>';
        $html .= '<tbody>';
        
        foreach ($balances as $accName => $coins) {
            $usdt = $coins['USDT'] ?? ['free'=>0, 'used'=>0, 'total'=>0];
            $free = floatval($usdt['free']);
            $used = floatval($usdt['used']);
            $total = floatval($usdt['total']);
            
            if ($total == 0 && $free == 0 && $used == 0) continue;

            $html .= '<tr>';
            $html .= '<td><strong>' . esc_html($accName) . '</strong></td>';
            $html .= '<td>' . number_format($total, 2) . '</td>';
            $html .= '<td style="color:green">' . number_format($free, 2) . '</td>';
            $html .= '<td style="color:red">' . number_format($used, 2) . '</td>';
            $html .= '</tr>';
        }
        
        $html .= '</tbody></table>';
        return $html;
    }

    public function render_deposit_history($onchain, $internal) {
        $html = '<h3>On-chain (Gần nhất)</h3>';
        if (empty($onchain)) {
            $html .= '<p>Không có lịch sử nạp on-chain.</p>';
        } else {
            $html .= '<table class="widefat striped"><thead><tr><th>Time</th><th>Amount</th><th>Status</th><th>Address/TX</th></tr></thead><tbody>';
            foreach ($onchain as $row) {
                $time = date('d/m H:i', intval($row['time'])/1000);
                $status = $row['status'];
                $color = ($status==3||$status==1)?'green':'orange';
                $html .= "<tr>
                    <td>{$time}</td>
                    <td><strong>{$row['amount']}</strong></td>
                    <td><span style='color:$color'>{$status}</span></td>
                    <td style='font-size:11px'>{$row['toAddress']}<br>{$row['txId']}</td>
                </tr>";
            }
            $html .= '</tbody></table>';
        }

        $html .= '<h3 style="margin-top:20px;">Nội bộ (Gần nhất)</h3>';
        if (empty($internal)) {
            $html .= '<p>Không có lịch sử nạp nội bộ.</p>';
        } else {
            $html .= '<table class="widefat striped"><thead><tr><th>Time</th><th>Amount</th><th>Status</th><th>TX ID</th></tr></thead><tbody>';
            foreach ($internal as $row) {
                $time = date('d/m H:i', intval($row['createdTime'])/1000);
                $status = $row['status'];
                $color = ($status=='Success')?'green':'orange';
                $html .= "<tr>
                    <td>{$time}</td>
                    <td><strong>{$row['amount']}</strong></td>
                    <td><span style='color:$color'>{$status}</span></td>
                    <td style='font-size:11px'>{$row['txId']}</td>
                </tr>";
            }
            $html .= '</tbody></table>';
        }
        return $html;
    }

    public function render_withdraw_history($rows) {
        if (empty($rows)) return '<p>Không có lịch sử rút.</p>';
        $html = '<table class="widefat striped"><thead><tr><th>Time</th><th>Coin</th><th>Amount</th><th>Status</th><th>Address</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $time = date('d/m H:i', intval($row['createTime'])/1000);
            $status = $row['status'];
            $color = ($status=='Success')?'green':(($status=='Fail')?'red':'orange');
            $html .= "<tr>
                <td>{$time}</td>
                <td>{$row['coin']}</td>
                <td><strong>{$row['amount']}</strong></td>
                <td><span style='color:$color'>{$status}</span></td>
                <td style='font-size:11px'>{$row['toAddress']}</td>
            </tr>";
        }
        $html .= '</tbody></table>';
        return $html;
    }
}