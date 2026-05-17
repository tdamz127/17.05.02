<?php if (! defined('ABSPATH')) exit; ?>
<div class="bybit-tabs">
    <button class="bybit-tab-btn active" data-target="bybit-tab-balance-master">Tra số dư tài khoản</button>
    <button class="bybit-tab-btn" data-target="bybit-tab-deposit-withdraw">Nạp &amp; Rút bên ngoài</button>
    <button class="bybit-tab-btn" data-target="bybit-tab-balance">Chuyển tiền Funding &lt;=&gt; Unified</button>
    <button class="bybit-tab-btn" data-target="bybit-tab-internal-transfer">Chuyển tiền nội bộ</button>
</div>

<!-- Tab 1: Tra số dư tài khoản (gồm 2 tab phụ) -->
<div id="bybit-tab-balance-master" class="bybit-tab-pane active">
    <div class="bybit-subtab-container">
        <button class="bybit-subtab-btn active" data-subtarget="bybit-subtab-group">Nhóm tài khoản</button>
        <button class="bybit-subtab-btn" data-subtarget="bybit-subtab-single">1 tài khoản</button>
    </div>

    <!-- Subtab:  Nhóm tài khoản -->
    <div id="bybit-subtab-group" class="bybit-subtab-pane active">
        <div class="bybit-card gradient">
            <div class="bybit-title">Tra cứu số dư (đa tài khoản từ spreadsheet)</div>
            
            <!-- ROW 1 -->
            <div style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-bottom: 15px;">
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    <label for="bybit_sheet_group" style="font-weight: 700; font-size: 15px; color: #2c3e50; white-space: nowrap; line-height: 1;">Nhóm tài khoản</label>
                    <select id="bybit_sheet_group" style="height: 38px; line-height: 1.2; padding: 0 10px; border: 1px solid #dce4ec; border-radius: 4px; background-color: #fff; min-width: 220px; font-size: 14px;">
                        <option value="">(Đang tải danh sách nhóm... )</option>
                    </select>
                </div>
                <div style="display: flex; align-items: center; height: 38px;">
                    <button id="bybit_refresh_sheet_btn" type="button" class="bybit-btn" style="height: 38px; margin: 0; padding: 0 15px; background: #e3f2fd; border: 1px solid #90caf9; color: #1565c0; font-weight: 600; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center; white-space: nowrap;">
                        Cập nhật danh sách tài khoản
                    </button>
                    <span class="bybit-cache-note" style="margin-left: 10px; font-size: 13px; color: #7f8c8d; font-style: italic; line-height: 1.3;">
                        (Bấm nút "Cập nhật danh sách tài khoản" nếu danh sách chưa chính xác.)
                    </span>
                </div>
            </div>

            <!-- ROW 2 -->
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 12px;">
                <button id="bybit_sheet_fetch_btn" class="bybit-btn secondary" style="height: 38px; min-width: 140px; margin: 0; padding: 0 20px; border: none; box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center;">
                    Tra cứu số dư
                </button>
                <button id="bybit_copy_aiacc" class="bybit-btn secondary" style="height: 38px; min-width: 140px; margin: 0; padding: 0 20px; border: none; box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center;">
                    Copy to AIACC
                </button>
                <div style="display: flex; align-items: center; height: 38px;">
                    <span id="bybit_sheet_loading" class="bybit-loading" style="display:none; margin: 0 5px;">⏳</span>
                    <span id="bybit_sheet_progress" class="bybit-inline-progress" style="display:none; margin-left: 5px; font-size: 13px; color: #2980b9;"></span>
                    <span id="bybit_copy_notice" class="bybit-inline-notice" style="display:none; margin-left: 5px; font-size: 13px;"></span>
                </div>
            </div>
            <div id="bybit_results_multi" style="margin-top:8px;"></div>
        </div>
    </div>

    <!-- Subtab: 1 tài khoản -->
    <div id="bybit-subtab-single" class="bybit-subtab-pane">
        <div class="bybit-card gradient">
            <form>
                <!-- ROW 1 -->
                <div style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-bottom: 15px;">
                    <div style="display: flex; flex-direction: column; gap: 5px;">
                        <label for="bybit_view_group" style="font-weight: 700; font-size: 15px; color: #2c3e50; white-space: nowrap; line-height: 1;">Nhóm tài khoản</label>
                        <select id="bybit_view_group" style="height: 38px; line-height: 1.2; padding: 0 10px; border: 1px solid #dce4ec; border-radius: 4px; background-color: #fff; min-width: 220px; font-size: 14px;">
                            <option value="">(Đang tải danh sách nhóm... )</option>
                        </select>
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 5px;">
                        <label for="bybit_view_account" style="font-weight: 700; font-size: 15px; color: #2c3e50; white-space: nowrap; line-height: 1;">Tài khoản</label>
                        <select id="bybit_view_account" style="height: 38px; line-height: 1.2; padding: 0 10px; border: 1px solid #dce4ec; border-radius: 4px; background-color: #fff; min-width: 220px; font-size: 14px;">
                            <option value="">(Chọn nhóm trước)</option>
                        </select>
                    </div>
                    <div style="display: flex; align-items: center; height: 38px;">
                        <button id="bybit_refresh_view_btn" type="button" class="bybit-btn" style="height: 38px; margin: 0; padding: 0 15px; background: #e3f2fd; border: 1px solid #90caf9; color: #1565c0; font-weight: 600; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center; white-space: nowrap;">
                            Cập nhật danh sách tài khoản
                        </button>
                        <span class="bybit-cache-note" style="margin-left: 10px; font-size: 13px; color: #7f8c8d; font-style: italic; line-height: 1.3;">
                            (Bấm nút "Cập nhật danh sách tài khoản" nếu danh sách chưa chính xác.)
                        </span>
                    </div>
                </div>

                <!-- ROW 2 -->
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 12px;">
                    <button type="button" id="bybit_fetch_btn_view" class="bybit-btn secondary" style="height: 38px; min-width: 140px; margin: 0; padding: 0 20px; border: none; box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center;">
                        Tra số dư
                    </button>
                    <span id="bybit_loading_view" class="bybit-loading" style="display:none; margin: 0 5px;">⏳</span>
                </div>
                
                <input type="hidden" id="bybit_api_key_view">
                <input type="hidden" id="bybit_api_secret_view">
            </form>
        </div>
        <div id="bybit_results_view" class="bybit-card gradient" style="margin-top:10px; display:none;"></div>
    </div>
</div>

<!-- Tab 2: Nạp & Rút bên ngoài (ĐÃ CHUYỂN NÚT NẠP/RÚT VÀO TRONG) -->
<div id="bybit-tab-deposit-withdraw" class="bybit-tab-pane">
    <div id="bybit_credentials_card" class="bybit-card blue">
        <form id="bybit-balance-form">
            <!-- ROW 1: Nhóm + Tài khoản + Nút Cập nhật + Note + Loader -->
            <div style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-bottom: 15px;">
                
                <!-- Nhóm tài khoản -->
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    <label for="bybit_single_group" style="font-weight: 700; font-size: 15px; color: #2c3e50; white-space: nowrap; line-height: 1;">Nhóm tài khoản</label>
                    <select id="bybit_single_group" style="height: 38px; line-height: 1.2; padding: 0 10px; border: 1px solid #dce4ec; border-radius: 4px; background-color: #fff; min-width: 220px; font-size: 14px;">
                        <option value="">(Đang tải danh sách nhóm... )</option>
                    </select>
                </div>

                <!-- Tài khoản -->
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    <label for="bybit_single_account" style="font-weight: 700; font-size: 15px; color: #2c3e50; white-space: nowrap; line-height: 1;">Tài khoản</label>
                    <select id="bybit_single_account" style="height: 38px; line-height: 1.2; padding: 0 10px; border: 1px solid #dce4ec; border-radius: 4px; background-color: #fff; min-width: 220px; font-size: 14px;">
                        <option value="">(Chọn nhóm trước)</option>
                    </select>
                </div>

                <!-- Nút Cập nhật -->
                <div style="display: flex; align-items: center; height: 38px;">
                    <button id="bybit_refresh_deposit_btn" type="button" class="bybit-btn" style="height: 38px; margin: 0; padding: 0 15px; background: #e3f2fd; border: 1px solid #90caf9; color: #1565c0; font-weight: 600; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center; white-space: nowrap;">
                        Cập nhật danh sách tài khoản
                    </button>
                    
                    <span class="bybit-cache-note" style="margin-left: 10px; font-size: 13px; color: #7f8c8d; font-style: italic; line-height: 1.3;">
                        (Bấm nút "Cập nhật danh sách tài khoản" nếu danh sách chưa chính xác.)
                    </span>
                    
                    <span id="bybit_loading" class="bybit-loading" style="display: none; margin-left: 8px;">⏳</span>
                </div>
            </div>

            <input type="hidden" id="bybit_api_key">
            <input type="hidden" id="bybit_api_secret">
        </form>

        <!-- ROW 2: Nút Nạp/Rút (Đã chuyển vào trong) -->
        <div class="bybit-toggle-row" style="margin-top: 15px; display: flex; gap: 10px;">
            <button id="bybit_deposit_toggle" class="bybit-btn secondary" style="height: 38px; min-width: 100px;">Nạp</button>
            <button id="bybit_withdraw_toggle" class="bybit-btn secondary" style="height: 38px; min-width: 100px;">Rút</button>
        </div>
    </div>

    <!-- Panel Nạp -->
    <div id="bybit_deposit_panel" class="bybit-card purple" style="display:none;">
        <div class="bybit-title">Lấy địa chỉ nạp USDT (Master)</div>
        <form id="bybit-deposit-form">
            <div class="bybit-row" style="align-items:flex-end;">
                <div class="field">
                    <label>Coin</label>
                    <input type="text" value="USDT" disabled>
                </div>
                <div class="field">
                    <label>Chain</label>
                    <select id="bybit_deposit_chain_select">
                        <option value="">(Bấm "Cập nhật các mạng")</option>
                    </select>
                </div>
                <div class="field" style="flex:0 0 170px; white-space:nowrap;">
                    <button id="bybit_fetch_chains_btn" class="bybit-btn secondary">Cập nhật các mạng</button>
                </div>
                <div class="field" style="flex: 0 0 150px;">
                    <span id="bybit_deposit_loading" class="bybit-loading" style="display:none;">⏳ Đang tải địa chỉ...  </span>
                </div>
            </div>
        </form>
        <div id="bybit_deposit_msg" style="margin-top:8px;"></div>

        <div class="history-box">
            <button id="bybit_deposit_history_btn" class="bybit-btn secondary">Xem lịch sử nạp</button>
            <span id="bybit_deposit_history_loading" class="bybit-loading" style="display:  none;">⏳</span>
            <div id="bybit_deposit_history_msg" style="margin-top:8px;"></div>
        </div>
    </div>

    <!-- Panel Rút -->
    <div id="bybit_withdraw_panel" class="bybit-card teal" style="display:none;">
        <div id="bybit_withdraw_loader" style="display:none; color:#555; padding:6px 0;">Đang kiểm tra tài khoản...   ⏳</div>
        <div id="bybit_withdraw_content" style="display:none;">
            <div class="bybit-title">Rút USDT (Address Book đã allowlist)</div>
            
            <!-- Nút kiểm tra số dư -->
            <div class="bybit-row" style="margin-bottom:12px;">
                <div class="field" style="flex:0 0 280px;">
                    <div style="display:flex;align-items: center;gap:8px;">
                        <button type="button" id="bybit_withdraw_check_balance_btn" class="bybit-btn secondary bybit-btn-fixed">Cập nhật lại số dư</button>
                        <span id="bybit_withdraw_check_loading" class="bybit-loading" style="display:none;">⏳</span>
                    </div>
                </div>
            </div>
            
            <!-- Vùng hiển thị số dư -->
            <div id="bybit_withdraw_balance_display" class="bybit-card gradient" style="display:none; margin-bottom:12px;"></div>
            
            <form id="bybit-withdraw-form">
                <div class="bybit-row" style="align-items:flex-end;">
                    <div class="field">
                        <label>Địa chỉ rút</label>
                        <select id="bybit_withdraw_addr_select">
                            <option value="">(Chọn địa chỉ rút từ Address Book)</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Loại địa chỉ</label>
                        <select id="bybit_withdraw_addr_mode" disabled>
                            <option value=""></option>
                            <option value="uid">UID</option>
                            <option value="onchain">On-chain</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Tag (tự điền nếu có)</label>
                        <input type="text" id="bybit_withdraw_tag" placeholder="Tag/Memo" readonly>
                    </div>
                </div>
                <div class="bybit-row" style="align-items:flex-end; margin-top:6px;">
                    <div class="field">
                        <label>Amount (USDT)</label>
                        <div style="display:  flex; gap: 8px; align-items:center;">
                            <input type="number" id="bybit_withdraw_amount" step="0.0001" min="0" disabled style="flex:  1;">
                            <button type="button" id="bybit_withdraw_max_btn" class="bybit-btn secondary" style="padding:10px 12px; font-size:13px; white-space:nowrap;" disabled>Rút tối đa</button>
                        </div>
                    </div>
                    <div class="field">
                        <label>Loại tài khoản để rút</label>
                        <select id="bybit_withdraw_account" disabled>
                            <option value="FUND">Funding</option>
                            <option value="UTA">Unified</option>
                            <option value="FUND,UTA">Dùng kết hợp Funding &amp; Unified</option>
                        </select>
                    </div>
                    <div class="field" style="flex:0 0 150px;">
                        <button type="submit" id="bybit_withdraw_btn" class="bybit-btn secondary" disabled>Rút tiền</button>
                        <span id="bybit_withdraw_loading" class="bybit-loading" style="display:none;">⏳</span>
                    </div>
                </div>
                <div class="help-note" style="margin-top:8px; padding:8px; background:#fff3cd; border:1px solid #ffc107; border-radius:6px;">
                    <strong style="color:#856404;">⚠️ Lưu ý:</strong> Bấm "<strong>Cập nhật lại số dư</strong>" nếu cần làm mới số dư.
                </div>
            </form>
            <div id="bybit_withdraw_msg" style="margin-top:  8px;"></div>

            <div class="history-box">
                <button id="bybit_withdraw_history_btn" class="bybit-btn secondary">Xem lịch sử rút</button>
                <span id="bybit_withdraw_history_loading" class="bybit-loading" style="display: none;">⏳</span>
                <div id="bybit_withdraw_history_msg" style="margin-top:8px;"></div>
            </div>
        </div>
    </div>
</div>

<!-- Tab 3:  Chuyển tiền Funding <=> Unified -->
<div id="bybit-tab-balance" class="bybit-tab-pane">
    <div class="bybit-card gradient">
        <form>
            <!-- ROW 1: Nhóm + Tài khoản + Nút Cập nhật + Note -->
            <div style="display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-bottom: 15px;">
                
                <!-- Nhóm tài khoản -->
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    <label for="bybit_single_group_clone" style="font-weight: 700; font-size: 15px; color: #2c3e50; white-space: nowrap; line-height: 1;">Nhóm tài khoản</label>
                    <select id="bybit_single_group_clone" style="height: 38px; line-height: 1.2; padding: 0 10px; border: 1px solid #dce4ec; border-radius: 4px; background-color: #fff; min-width: 220px; font-size: 14px;">
                        <option value="">(Đang tải danh sách nhóm...)</option>
                    </select>
                </div>

                <!-- Tài khoản -->
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    <label for="bybit_single_account_clone" style="font-weight: 700; font-size: 15px; color: #2c3e50; white-space: nowrap; line-height: 1;">Tài khoản</label>
                    <select id="bybit_single_account_clone" style="height: 38px; line-height: 1.2; padding: 0 10px; border: 1px solid #dce4ec; border-radius: 4px; background-color: #fff; min-width: 220px; font-size: 14px;">
                        <option value="">(Chọn nhóm trước)</option>
                    </select>
                </div>

                <!-- Nút Cập nhật -->
                <div style="display: flex; align-items: center; height: 38px;">
                    <button type="button" id="bybit_refresh_clone_btn" class="bybit-btn" style="height: 38px; margin: 0; padding: 0 15px; background: #e3f2fd; border: 1px solid #90caf9; color: #1565c0; font-weight: 600; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center; white-space: nowrap;">
                        Cập nhật danh sách tài khoản
                    </button>
                    <span class="bybit-cache-note" style="margin-left: 10px; font-size: 13px; color: #7f8c8d; font-style: italic; line-height: 1.3;">
                        (Bấm nút "Cập nhật danh sách tài khoản" nếu danh sách chưa chính xác.)
                    </span>
                </div>
            </div>

            <!-- ROW 2: Nút Tra cứu + Loading -->
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 12px;">
                <button type="button" id="bybit_fetch_btn_clone" class="bybit-btn secondary" style="height: 38px; min-width: 140px; margin: 0; padding: 0 20px; border: none; box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center;">
                    Tra cứu &amp; kích hoạt chuyển tiền
                </button>
                <span id="bybit_loading_clone" class="bybit-loading" style="display: none; margin: 0 5px;">���</span>
            </div>

            <input type="hidden" id="bybit_api_key_clone">
            <input type="hidden" id="bybit_api_secret_clone">
        </form>
    </div>

    <div id="bybit_results" class="bybit-card gradient" style="margin-top:10px; display:none;"></div>
    <div id="bybit_transfer_card" class="bybit-card orange" style="display: none;">
        <div class="bybit-title">Chuyển tiền nội bộ Funding ↔ Unified</div>
        <div id="bybit_transfer_block">
            <form id="bybit-transfer-form">
                <div class="bybit-row" style="align-items:flex-end;">
                    <div class="field">
                        <label>From</label>
                        <select id="bybit_from" disabled>
                            <option value="UNIFIED">UNIFIED</option>
                            <option value="FUND">FUND</option>
                        </select>
                    </div>
                    <div class="field" style="flex:0 0 70px;">
                        <button id="bybit_swap_btn" class="bybit-btn swap" title="Đảo chiều">⇄</button>
                    </div>
                    <div class="field">
                        <label>To</label>
                        <select id="bybit_to" disabled>
                            <option value="FUND">FUND</option>
                            <option value="UNIFIED">UNIFIED</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Amount (USDT)</label>
                        <input type="number" id="bybit_amount" step="0.0001" min="0" disabled>
                    </div>
                    <div class="field" style="flex:0 0 150px;">
                        <button type="submit" id="bybit_transfer_btn" class="bybit-btn bybit-btn-fixed" disabled>Chuyển tiền</button>
                        <span id="bybit_transfer_loading" class="bybit-loading" style="display:none;">⏳</span>
                    </div>
                </div>
            </form>
            <div id="bybit_transfer_msg" style="margin-top:8px;"></div>
        </div>
    </div>
</div>

<!-- Tab 4: Chuyển tiền nội bộ (Bybit A → Binance → Bybit B) -->
<div id="bybit-tab-internal-transfer" class="bybit-tab-pane">
    <div class="bybit-card teal" style="margin-top:0;">

        <div class="bybit-row" style="align-items:flex-start; margin-bottom:10px;">
            <div class="bybit-subpanel">
                <div class="bybit-subtitle">Tài khoản nguồn</div>
                <div class="field">
                    <label>Nhóm tài khoản</label>
                    <select id="bybit_xt_src_group"><option value="">(Đang tải...  )</option></select>
                </div>
                <div class="field">
                    <label>Tài khoản</label>
                    <select id="bybit_xt_src_account"><option value="">(Chọn nhóm)</option></select>
                </div>
            </div>
            <div class="bybit-subpanel">
                <div class="bybit-subtitle">Tài khoản đích</div>
                <div class="field">
                    <label>Nhóm tài khoản</label>
                    <select id="bybit_xt_dst_group"><option value="">(Đang tải... )</option></select>
                </div>
                <div class="field">
                    <label>Tài khoản</label>
                    <select id="bybit_xt_dst_account"><option value="">(Chọn nhóm)</option></select>
                </div>
            </div>
        </div>

        <!-- THÊM NÚT CẬP NHẬT Ở ĐÂY CHUNG CHO CẢ 2 BẢNG -->
        <div style="display: flex; align-items: center; margin-bottom: 15px; height: 38px;">
            <button type="button" id="bybit_xt_refresh_btn" class="bybit-btn" style="height: 38px; margin: 0; padding: 0 15px; background: #e3f2fd; border: 1px solid #90caf9; color: #1565c0; font-weight: 600; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center; white-space: nowrap;">
                Cập nhật danh sách tài khoản
            </button>
            <span class="bybit-cache-note" style="margin-left: 10px; font-size: 13px; color: #7f8c8d; font-style: italic; line-height: 1.3;">
                (Bấm nút "Cập nhật danh sách tài khoản" nếu danh sách chưa chính xác.)
            </span>
        </div>
        
        <div class="bybit-row" style="margin-bottom:10px;">
            <div class="field" style="flex:0 0 260px;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <button id="bybit_xt_check_btn" class="bybit-btn secondary bybit-btn-fixed">Kiểm tra số dư 2 tài khoản</button>
                    <span id="bybit_xt_check_loading" class="bybit-loading" style="display: none;">⏳</span>
                </div>
            </div>
        </div>

        <!-- Trạng thái hiển thị trên hai bảng số dư -->
        <div class="bybit-row" style="margin:  14px 0 22px 0;">
            <div id="bybit_xt_status" class="help-note" style="margin:  0; width: 100%; font-size:14.5px;"></div>
        </div>

        <div class="bybit-row" style="align-items:flex-end; margin-top:0;">
            <div class="field">
                <label style="display:flex; align-items:center; gap:10px;">
                    Số tiền USDT cần chuyển (tối thiểu 12 USDT)
                    <button type="button" id="bybit_xt_max_btn" class="bybit-btn secondary" style="padding:5px 12px; font-size:12px; white-space:nowrap;" disabled>Tối đa</button>
                </label>
                <input type="number" id="bybit_xt_amount" min="12" step="0.01">
            </div>
            <div class="field" style="flex:0 0 170px;">
                <div style="display:flex;align-items:center;gap:6px;">
                    <button id="bybit_xt_btn" class="bybit-btn secondary bybit-btn-fixed" style="min-width:120px;">Chuyển tiền</button>
                    <span id="bybit_xt_loading" class="bybit-loading" style="display:none; line-height:1;">⏳</span>
                </div>
            </div>
        </div>

        <div class="bybit-row" style="margin-top:  10px;">
            <div class="field" style="flex:1 1 340px;">
                <div id="bybit_xt_balance_src" class="addr-box" style="min-height:90px;"></div>
            </div>
            <div class="field" style="flex: 1 1 340px;">
                <div id="bybit_xt_balance_dst" class="addr-box" style="min-height: 90px;"></div>
            </div>
        </div>

        <input type="hidden" id="bybit_xt_api_key_src">
        <input type="hidden" id="bybit_xt_api_secret_src">
        <input type="hidden" id="bybit_xt_api_key_dst">
        <input type="hidden" id="bybit_xt_api_secret_dst">
    </div>
</div>