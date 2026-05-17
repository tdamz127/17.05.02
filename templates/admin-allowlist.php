<?php if (!defined('ABSPATH')) exit; ?>
<div class="wrap">
    <h1>Bybit Withdraw Allowlist</h1>
    <?php if (!empty($message)): ?>
        <div class="updated notice"><p><?php echo esc_html($message); ?></p></div>
    <?php endif; ?>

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
                    <p class="description">Nếu chưa thấy chain, hãy bấm “Tải chain” ở frontend và thử lại.</p>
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
<script>
  (function(){
    const typeSel = document.getElementById('allow_type');
    const rowChain = document.getElementById('row_chain');
    function syncChainRow(){
      rowChain.style.display = (typeSel.value === 'onchain') ? '' : 'none';
    }
    typeSel.addEventListener('change', syncChainRow);
    syncChainRow();
  })();
</script>