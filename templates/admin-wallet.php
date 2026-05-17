<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap">
    <h1>Bybit wallet</h1>
    <?php settings_errors('bybit_internal_notice'); ?>
    <?php if (!empty($message)): ?>
        <div class="updated notice"><p><?php echo esc_html($message); ?></p></div>
    <?php endif; ?>

    <h2 class="nav-tab-wrapper">
        <a href="#tab-allowlist" class="nav-tab nav-tab-active">Allowlist rút</a>
        <a href="#tab-internal" class="nav-tab">Quy tắc chuyển tiền</a>
        <a href="#tab-cache" class="nav-tab">Danh sách tài khoản (Cache)</a>
        <a href="#tab-proxy" class="nav-tab">Proxy</a>
        <a href="#tab-logs" class="nav-tab">Nhật ký chuyển tiền</a>
    </h2>

    <!-- TAB 1: ALLOWLIST -->
    <div id="tab-allowlist" class="tab-pane" style="display:block;">
        <h2>Thêm địa chỉ/UID cho phép rút</h2>
        <form method="post">
            <?php wp_nonce_field('bybit_allowlist_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th>Loại</th>
                    <td>
                        <select name="allow_type" id="allow_type">
                            <option value="onchain">On-chain / Universal (cần chain)</option>
                            <option value="uid">UID (nội bộ Bybit)</option>
                        </select>
                    </td>
                </tr>
                <tr id="row_chain">
                    <th>Chain</th>
                    <td>
                        <select name="allow_chain">
                            <option value="">-- Chọn chain (dùng bản tải chain gần nhất) --</option>
                            <?php
                              $chains = $chain_cache['chains'] ?? [];
                              foreach ($chains as $c) {
                                  $val = esc_attr($c);
                                  echo '<option value="'.$val.'">'.$val.'</option>';
                              }
                            ?>
                        </select>
                        <p class="description">Nếu chưa thấy chain, hãy bấm “Cập nhật các mạng” ở frontend và thử lại.</p>
                    </td>
                </tr>
                <tr>
                    <th>Địa chỉ / UID</th>
                    <td><input type="text" name="allow_address" class="regular-text" required></td>
                </tr>
                <tr>
                    <th>Ghi chú (note)</th>
                    <td><input type="text" name="allow_note" class="regular-text" placeholder="Ví dụ: ABC, Người nhận A, ..."></td>
                </tr>
            </table>
            <p><button class="button button-primary" type="submit" name="bybit_allow_add" value="1">Thêm</button></p>
        </form>

        <h2>Danh sách được phép</h2>
        <table class="widefat striped">
            <thead><tr><th>#</th><th>Loại</th><th>Chain</th><th>Giá trị</th><th>Note</th><th></th></tr></thead>
            <tbody>
            <?php if (empty($list)): ?>
                <tr><td colspan="6">Chưa có mục nào.</td></tr>
            <?php else: ?>
                <?php foreach ($list as $i=>$row): ?>
                    <tr>
                        <td><?php echo intval($i)+1; ?></td>
                        <td><?php echo esc_html($row['type']); ?></td>
                        <td><?php echo esc_html($row['type']==='onchain' ? ($row['chain'] ?? '') : ''); ?></td>
                        <td><?php echo esc_html($row['value'] ?? ''); ?></td>
                        <td><?php echo esc_html($row['note'] ?? ''); ?></td>
                        <td>
                            <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(add_query_arg(['page'=>'bybit-withdraw-allowlist','allow_delete'=>$i]), 'bybit_allowlist_del')); ?>">Xóa</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 2: INTERNAL RULES -->
    <div id="tab-internal" class="tab-pane" style="display:none;">
        <h2>Quy tắc chuyển tiền (Bybit A → Binance → Bybit B)</h2>
        <form method="post">
            <?php wp_nonce_field('bybit_internal_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th>Binance API Key</th>
                    <td><input type="text" name="binance_api_key" class="regular-text" value="<?php echo esc_attr($binance_key); ?>"></td>
                </tr>
                <tr>
                    <th>Binance API Secret</th>
                    <td><input type="password" name="binance_api_secret" class="regular-text" value="<?php echo esc_attr($binance_sec); ?>"></td>
                </tr>
                <tr>
                    <th>Chain (Bybit)</th>
                    <td><input type="text" name="internal_chain" class="regular-text" value="<?php echo esc_attr($rule['chain'] ?? ''); ?>" placeholder="VD: TRX, ETH, BSC..."></td>
                </tr>
                <tr>
                    <th>Binance chain (tùy chọn)</th>
                    <td><input type="text" name="internal_binance_chain" class="regular-text" value="<?php echo esc_attr($rule['binance_chain'] ?? ''); ?>" placeholder="VD: APT, TRX, ERC20..."></td>
                </tr>
                <tr>
                    <th>Địa chỉ nhận ở Binance</th>
                    <td><input type="text" name="internal_address" class="regular-text" value="<?php echo esc_attr($rule['address'] ?? ''); ?>"></td>
                </tr>
                <tr>
                    <th>Ghi chú</th>
                    <td><input type="text" name="internal_note" class="regular-text" value="<?php echo esc_attr($rule['note'] ?? ''); ?>"></td>
                </tr>
                <tr>
                    <th>Sai số nhận (USDT)</th>
                    <td><input type="number" step="0.0001" min="0" name="internal_tolerance" class="regular-text" value="<?php echo esc_attr($rule['tolerance'] ?? 0); ?>" placeholder="VD: 0.1"></td>
                </tr>
                <tr>
                    <th>Bật</th>
                    <td><label><input type="checkbox" name="internal_enabled" value="1" <?php checked(!empty($rule['enabled'])); ?>> Kích hoạt quy tắc</label></td>
                </tr>
            </table>
            <p><button class="button button-primary" type="submit" name="bybit_internal_save" value="1">Lưu quy tắc</button></p>
        </form>
    </div>

    <!-- TAB 3: CACHE (UPDATED) -->
    <div id="tab-cache" class="tab-pane" style="display:none;">
        <h2>Danh sách tài khoản (Cache)</h2>
        <div class="card" style="max-width:100%; margin-top:10px; padding:10px;">
            <p>Dữ liệu được lưu cache 24h để tăng tốc độ tải trang. Bấm "Xóa toàn bộ" để ép hệ thống tải lại dữ liệu mới nhất từ Google Sheet.</p>
            <p><em>Lưu ý: Bạn phải chọn nhóm tài khoản ở trang chủ (Frontend) thì nhóm đó mới xuất hiện trong danh sách này.</em></p>
            <a href="<?php echo wp_nonce_url(admin_url('admin-post.php?action=bybit_clear_cache&key=all'), 'bybit_clear_cache_action'); ?>" class="button button-secondary" style="color:#b32d2e; border-color:#b32d2e;" onclick="return confirm('Bạn có chắc muốn xóa hết cache không?')">🗑️ Xóa toàn bộ Cache</a>
        </div>

        <table class="widefat striped">
            <thead><tr><th>Tên Nhóm</th><th>Số lượng TK</th><th>Danh sách tài khoản</th><th>Hết hạn sau</th><th>Hành động</th></tr></thead>
            <tbody>
            <?php 
            $has_data = false;
            if (!empty($cache_data)) {
                foreach ($cache_data as $row) {
                    $key_raw = $row->name; // _transient_bybit_sheet_md5...
                    $key_clean = str_replace('_transient_', '', $key_raw);
                    
                    $value = maybe_unserialize($row->value);
                    if (is_string($value)) {
                        $json = json_decode($value, true);
                        if ($json) $value = $json;
                    }

                    $query = $value['_meta_query'] ?? ''; // VD: ?sheet=bb1
                    $groupName = '';

                    // Lấy tên nhóm từ query
                    if (preg_match('/sheet=([^&]+)/', $query, $m)) {
                        $groupName = $m[1];
                    }

                    // Lọc chỉ lấy bb*, sp1, usdt-vnd
                    if (empty($groupName) || !preg_match('/^(bb\d+|sp1|usdt-vnd)$/i', $groupName)) {
                        continue;
                    }

                    $has_data = true;
                    $accounts = $value['data'] ?? [];
                    $count = count($accounts);
                    $timeout = (int)$row->timeout;
                    $diff = $timeout - time();
                    $expires_in = ($diff > 0) ? floor($diff / 3600) . ' giờ ' . floor(($diff % 3600) / 60) . ' phút' : '<span style="color:red">Đã hết hạn</span>';
                    $delete_url = wp_nonce_url(admin_url('admin-post.php?action=bybit_clear_cache&key=' . $key_clean), 'bybit_clear_cache_action');
                    ?>
                    <tr>
                        <td><strong style="color:#0073aa; font-size:1.1em;"><?php echo esc_html($groupName); ?></strong></td>
                        <td><strong><?php echo $count; ?></strong> tài khoản</td>
                        <td>
                            <?php if ($count > 0): ?>
                                <details>
                                    <summary style="cursor:pointer; color:#0073aa; font-weight:500;">Xem danh sách chi tiết</summary>
                                    <div style="margin-top:5px; max-height:200px; overflow-y:auto; border:1px solid #ddd; background:#fff; padding:5px; border-radius:4px;">
                                        <ol style="margin:0; padding-left:25px; font-size:12px;">
                                            <?php foreach($accounts as $acc): ?>
                                                <li><?php echo esc_html($acc['name'] ?? '(Không tên)'); ?></li>
                                            <?php endforeach; ?>
                                        </ol>
                                    </div>
                                </details>
                            <?php else: ?>
                                <em>(Trống)</em>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $expires_in; ?></td>
                        <td><a href="<?php echo $delete_url; ?>" class="button button-small" style="color:#a00;">Xóa</a></td>
                    </tr>
                    <?php
                }
            }
            ?>

            <?php if (!$has_data): ?>
                <tr>
                    <td colspan="5" style="text-align:center; padding: 20px; color:#666;">
                        Chưa có dữ liệu cache cho các nhóm <strong>(bb*, sp1, usdt-vnd)</strong>.<br>
                        Vui lòng truy cập trang chủ và chọn một nhóm để hệ thống tải dữ liệu.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- TAB 4: PROXY -->
    <div id="tab-proxy" class="tab-pane" style="display:none;">
        <h2>Cấu hình Proxy</h2>
        <form method="post">
            <?php wp_nonce_field('bybit_proxy_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th>Host</th>
                    <td><input type="text" name="bybit_proxy_host" class="regular-text" value="<?php echo esc_attr($proxy_conf['host'] ?? ''); ?>" placeholder="vd: 1.2.3.4"></td>
                </tr>
                <tr>
                    <th>Port</th>
                    <td><input type="number" name="bybit_proxy_port" class="small-text" value="<?php echo esc_attr($proxy_conf['port'] ?? ''); ?>" placeholder="8080"></td>
                </tr>
                <tr>
                    <th>User</th>
                    <td><input type="text" name="bybit_proxy_user" class="regular-text" value="<?php echo esc_attr($proxy_conf['user'] ?? ''); ?>"></td>
                </tr>
                <tr>
                    <th>Password</th>
                    <td><input type="password" name="bybit_proxy_pass" class="regular-text" value="<?php echo esc_attr($proxy_conf['pass'] ?? ''); ?>"></td>
                </tr>
            </table>
            <p><button class="button button-primary" type="submit" name="bybit_proxy_save" value="1">Lưu proxy</button></p>
        </form>
    </div>

    <!-- TAB 5: LOGS -->
    <div id="tab-logs" class="tab-pane" style="display:none;">
        <h2>Nhật ký chuyển tiền</h2>
        <?php
          $perPage = 50;
          $logPage = max(1, intval($_GET['log_page'] ?? 1));
          $totalLogs = count($logs);
          $totalPages = max(1, ceil($totalLogs / $perPage));
          $totalPages = min($totalPages, 50);
          if ($logPage > $totalPages) $logPage = $totalPages;
          $offset = ($logPage - 1) * $perPage;
          $logsPaged = array_slice(array_reverse($logs), $offset, $perPage);
          $pageBaseUrl = admin_url('admin.php?page=bybit-withdraw-allowlist');
            function bybit_render_pagination($current, $total, $baseUrl) {
                if ($total <= 1) return;
                echo '<div class="tablenav"><div class="tablenav-pages">';
                echo '<span class="displaying-num">Trang '.$current.' / '.$total.'</span>';
                echo '<span class="pagination-links">';
                
                if ($current > 1) {
                    $url = esc_url(add_query_arg('log_page', 1, $baseUrl));
                    echo '<a class="first-page button" href="'.$url.'#tab-logs">&laquo;</a>';
                } else {
                    echo '<span class="first-page button disabled">&laquo;</span>';
                }
                
                if ($current > 1) {
                    $url = esc_url(add_query_arg('log_page', $current - 1, $baseUrl));
                    echo '<a class="prev-page button" href="'.$url.'#tab-logs">&lsaquo;</a>';
                } else {
                    echo '<span class="prev-page button disabled">&lsaquo;</span>';
                }
                
                echo '<span class="paging-input">';
                echo '<span class="current-page">'.$current.'</span>';
                echo ' / <span class="total-pages">'.$total.'</span>';
                echo '</span>';
                
                if ($current < $total) {
                    $url = esc_url(add_query_arg('log_page', $current + 1, $baseUrl));
                    echo '<a class="next-page button" href="'.$url.'#tab-logs">&rsaquo;</a>';
                } else {
                    echo '<span class="next-page button disabled">&rsaquo;</span>';
                }
                
                if ($current < $total) {
                    $url = esc_url(add_query_arg('log_page', $total, $baseUrl));
                    echo '<a class="last-page button" href="'.$url.'#tab-logs">&raquo;</a>';
                } else {
                    echo '<span class="last-page button disabled">&raquo;</span>';
                }
                
                echo '</span></div></div>';
            }
            ?>
        <?php bybit_render_pagination($logPage, $totalPages, $pageBaseUrl); ?>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th>Thời gian</th>
                    <th>User</th>
                    <th>Bước</th>
                    <th>Tài khoản nguồn</th>
                    <th>Tài khoản đích</th>
                    <th>Số tiền</th>
                    <th>Chi tiết</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logsPaged)): ?>
                <tr><td colspan="7">Chưa có log.</td></tr>
            <?php else: ?>
                <?php foreach ($logsPaged as $row): ?>
                    <?php
                      $srcName  = $row['src_name']  ?? ($row['src'] ?? '');
                      $srcGroup = $row['src_group'] ?? '';
                      $dstName  = $row['dst_name']  ?? ($row['dst'] ?? '');
                      $dstGroup = $row['dst_group'] ?? '';
                      $fmtLabel = function($name, $group) {
                          if ($name === '' && $group === '') return '—';
                          $label = $name !== '' ? $name : '—';
                          if ($group !== '') $label .= ' (nhóm '.$group.')';
                          return $label;
                      };
                      $srcLabel = $fmtLabel($srcName, $srcGroup);
                      $dstLabel = $fmtLabel($dstName, $dstGroup);

                      $detail = $row;
                      unset($detail['ts'], $detail['user'], $detail['step'], $detail['amount'], $detail['src_name'], $detail['src_group'], $detail['dst_name'], $detail['dst_group'], $detail['src'], $detail['dst']);

                      $tsLocal = intval($row['ts'] ?? time()) + 7 * 3600; // UTC+7
                    ?>
                    <tr>
                        <td><?php echo esc_html(date_i18n('d/m/Y H:i:s', $tsLocal)); ?></td>
                        <td>
                            <?php
                              $userField = $row['user'] ?? '';
                              $userEmail = '';
                              if (is_numeric($userField)) {
                                  $uobj = get_user_by('id', intval($userField));
                                  $userEmail = $uobj ? ($uobj->user_email ?? '') : '';
                              }
                              if ($userEmail === '') {
                                  $userEmail = is_string($userField) ? $userField : '';
                              }
                              echo esc_html($userEmail);
                            ?>
                        </td>
                        <td><?php echo esc_html($row['step'] ?? ''); ?></td>
                        <td><?php echo esc_html($srcLabel); ?></td>
                        <td><?php echo esc_html($dstLabel); ?></td>
                        <td><?php echo esc_html($row['amount'] ?? ''); ?></td>
                        <td><code><?php echo esc_html(json_encode($detail)); ?></code></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        <?php bybit_render_pagination($logPage, $totalPages, $pageBaseUrl); ?>
    </div>
</div>
<script>
(function(){
  const tabs = document.querySelectorAll('.nav-tab');
  const panes = document.querySelectorAll('.tab-pane');

  function showTab(hash) {
    if (!hash) return;
    tabs.forEach(t=>t.classList.remove('nav-tab-active'));
    panes.forEach(p=>p.style.display='none');
    const tab = Array.from(tabs).find(t => t.getAttribute('href') === hash);
    const pane = document.querySelector(hash);
    if (tab) tab.classList.add('nav-tab-active');
    if (pane) pane.style.display = 'block';
  }

  let initHash = window.location.hash || '#tab-allowlist';
  if (!document.querySelector(initHash)) initHash = '#tab-allowlist';
  showTab(initHash);

  tabs.forEach(tab => {
    tab.addEventListener('click', function(e){
      e.preventDefault();
      const target = tab.getAttribute('href');
      if (!target) return;
      history.replaceState(null, '', target);
      showTab(target);
    });
  });

  const typeSel = document.getElementById('allow_type');
  const rowChain = document.getElementById('row_chain');
  function syncChainRow(){ if (rowChain) rowChain.style.display = (typeSel && typeSel.value === 'onchain') ? '' : 'none'; }
  if (typeSel) typeSel.addEventListener('change', syncChainRow);
  syncChainRow();
})();
</script>