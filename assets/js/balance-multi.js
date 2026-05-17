(function () {
  console.log('[bybit-multi] Script loaded v3.3 (Bulk curl_multi PHP optimized + Fixed Json Wrapper)');

  if (!window.BybitCore || !window.BYBITCFG) return;
  const { DOM, parseJsonSafe, setTLoading } = window.BybitCore;

  const SHEET_API = (BYBITCFG.sheet_api || '').trim();
  const ALLOWED_TABS = (BYBITCFG.allowed_tabs || []).map(t => (t || '').toString().trim().toLowerCase());
  
  const CONCURRENCY = 6; 

  window.BYBIT_CACHE_VERSION = null;

  let lastResults = [];
  let sheetListLoaded = false;
  let singleSheetLoaded = false;
  let singleCache = {}; 

  const tabMasterBtn   = document.querySelector('.bybit-tab-btn[data-target="bybit-tab-balance-master"]');
  const tabDepositBtn  = document.querySelector('.bybit-tab-btn[data-target="bybit-tab-deposit-withdraw"]');
  const tabSingleBtn   = document.querySelector('.bybit-tab-btn[data-target="bybit-tab-balance"]');
  const tabInternalBtn = document.querySelector('.bybit-tab-btn[data-target="bybit-tab-internal-transfer"]');
  const subTabBtns     = document.querySelectorAll('.bybit-subtab-btn');
  const subTabPanes    = document.querySelectorAll('.bybit-subtab-pane');

  const copyBtnStatic = document.getElementById('bybit_copy_aiacc');
  const refreshBtnStatic = document.getElementById('bybit_refresh_sheet_btn');      
  const refreshBtnViewStatic = document.getElementById('bybit_refresh_view_btn');    
  const refreshBtnDepositStatic = document.getElementById('bybit_refresh_deposit_btn'); 
  const refreshBtnCloneStatic = document.getElementById('bybit_refresh_clone_btn');  
  
  const copyNoticeStatic = document.getElementById('bybit_copy_notice');
  const progressStatic = document.getElementById('bybit_sheet_progress');

  const singleGroupSel = document.getElementById('bybit_single_group');
  const singleAccountSel = document.getElementById('bybit_single_account');
  const singleLoading = document.getElementById('bybit_loading');
  const hiddenKey = document.getElementById('bybit_api_key');
  const hiddenSec = document.getElementById('bybit_api_secret');

  const singleGroupSelClone = document.getElementById('bybit_single_group_clone');
  const singleAccountSelClone = document.getElementById('bybit_single_account_clone');
  const singleLoadingClone = document.getElementById('bybit_loading_clone');
  const hiddenKeyClone = document.getElementById('bybit_api_key_clone');
  const hiddenSecClone = document.getElementById('bybit_api_secret_clone');

  const viewGroupSel = document.getElementById('bybit_view_group');
  const viewAccountSel = document.getElementById('bybit_view_account');
  const viewLoading = document.getElementById('bybit_loading_view');
  const viewKey = document.getElementById('bybit_api_key_view');
  const viewSec = document.getElementById('bybit_api_secret_view');
  const viewBtn = document.getElementById('bybit_fetch_btn_view');
  const viewResult = document.getElementById('bybit_results_view');

  const notAllowedHtml = '<div style="color:#c0392b">Bạn không có quyền với nhóm này.</div>';

  function isTabAllowed(name) {
    if (!name) return false;
    if (!ALLOWED_TABS.length) return true;
    return ALLOWED_TABS.includes(name.toLowerCase());
  }
  
  async function callSheetProxy(queryString) {
    const fd = new FormData();
    fd.append('action', 'bybit_sheet_proxy');
    
    if (window.BYBIT_CACHE_VERSION) {
        fd.append('force_refresh', '1');
    }
    
    fd.append('query', queryString);
    if (BYBITCFG.nonce_balance) fd.append('_ajax_nonce', BYBITCFG.nonce_balance);

    const res = await fetch(BYBITCFG.ajax_url, { method: 'POST', body: fd });
    const txt = await res.text();
    try {
        return JSON.parse(txt);
    } catch (e) {
        throw new Error("Invalid JSON from proxy.");
    }
  }

  function setSheetLoading(on) {
    if (DOM.sheetLoading) DOM.sheetLoading.style.display = on ? 'inline-block' : 'none';
    if (DOM.sheetGroupSel) DOM.sheetGroupSel.disabled = on;
    if (DOM.sheetFetchBtn) DOM.sheetFetchBtn.disabled = on;
    if (copyBtnStatic) copyBtnStatic.disabled = on;
    if (refreshBtnStatic) refreshBtnStatic.disabled = on;
  }

  function setSingleLoading(on) {
    if (singleLoading) singleLoading.style.display = on ? 'inline-block' : 'none';
    if (singleGroupSel) singleGroupSel.disabled = on;
    if (singleAccountSel) singleAccountSel.disabled = on;
    
    if (singleLoadingClone) singleLoadingClone.style.display = on ? 'inline-block' : 'none';
    if (singleGroupSelClone) singleGroupSelClone.disabled = on;
    if (singleAccountSelClone) singleAccountSelClone.disabled = on;
    
    if (viewLoading) viewLoading.style.display = on ? 'inline-block' : 'none';
    if (viewGroupSel) viewGroupSel.disabled = on;
    if (viewAccountSel) viewAccountSel.disabled = on;
    
    if (DOM.btn) DOM.btn.disabled = on;
    if (viewBtn) viewBtn.disabled = on;
    
    if (refreshBtnViewStatic) refreshBtnViewStatic.disabled = on;
    if (refreshBtnCloneStatic) refreshBtnCloneStatic.disabled = on;
  }

  function setResult(html) { if (DOM.resultsMulti) DOM.resultsMulti.innerHTML = html || ''; }

  function setTransferMsg(html) {
    const el = document.getElementById('bybit_transfer_msg');
    if (!el) return;
    el.innerHTML = html || '';
    el.style.display = html ? 'block' : 'none';
  }

  function filterSheetNames(list) {
    return list.map(s => s.name || '').filter(name => {
        if (/new$/i.test(name)) return false;
        if (!/^(bb\d+|sp\d+|usdt-vnd)$/i.test(name)) return false;
        if (!isTabAllowed(name)) return false;
        return true;
      });
  }

  function guardAllowedOrNotify() {
    if (!ALLOWED_TABS.length) return true;
    return true;
  }

  function applyGroupOptionsToSelect(selectEl, html, emptyLabelWhenNoData = '(Không có nhóm được phép)') {
    if (!selectEl) return;
    const oldVal = selectEl.value;
    selectEl.innerHTML = html;
    if (!html || html.indexOf('<option value="') === -1 || html === '<option value="">(Chọn nhóm tài khoản)</option>') {
      selectEl.innerHTML = `<option value="">${emptyLabelWhenNoData}</option>`;
    } else {
        if (oldVal) selectEl.value = oldVal;
    }
  }

  async function loadSheetList() {
    if (!guardAllowedOrNotify()) return;
    if (!SHEET_API) { setResult('<div style="color:#c0392b">Chưa cấu hình SHEET_API.</div>'); return; }
    
    setSheetLoading(true);
    try {
      const data = await callSheetProxy('?action=list_sheets');
      if (data.status === 'error') {
        setResult('<div style="color:#c0392b">' + (data.message || 'Lỗi tải danh sách nhóm') + '</div>');
        return;
      }
      
      const names = filterSheetNames(data.sheets || []);
      let html = '<option value="">(Chọn nhóm tài khoản)</option>';
      names.forEach(n => { html += `<option value="${n}">${n}</option>`; });
      
      if (DOM.sheetGroupSel) {
          const old = DOM.sheetGroupSel.value;
          DOM.sheetGroupSel.innerHTML = html;
          if(old) DOM.sheetGroupSel.value = old;
      }

      if (names.length === 0) setResult('<div style="color:#c0392b">Không tìm thấy nhóm được phép.</div>');
      sheetListLoaded = true;
    } catch (e) {
      setResult('<div style="color:#c0392b">Lỗi kết nối: ' + e.message + '</div>');
    } finally {
      setSheetLoading(false);
    }
  }

  async function loadSheetListSingle() {
    if (!guardAllowedOrNotify() || !SHEET_API) return;
    setSingleLoading(true);
    try {
      const data = await callSheetProxy('?action=list_sheets');
      if (data.status === 'error') return; 
      const names = filterSheetNames(data.sheets || []);
      let html = '<option value="">(Chọn nhóm tài khoản)</option>';
      names.forEach(n => { html += `<option value="${n}">${n}</option>`; });
      applyGroupOptionsToSelect(singleGroupSel, html);       
      applyGroupOptionsToSelect(singleGroupSelClone, html);  
      applyGroupOptionsToSelect(viewGroupSel, html);         
      singleSheetLoaded = true;
    } catch (e) {} finally {
      setSingleLoading(false);
    }
  }

  function filterAccounts(rows) {
    return (rows || []).filter(r => {
      const platform = (r.platform || '').toString().trim().toLowerCase();
      return (platform === 'bybit' || platform === 'htx' || platform === 'okx' || platform === 'bingx' || platform === 'bitget' || platform === 'mexc');
    }).map(r => ({
      name: r.name || '',
      platform: (r.platform || '').toString().trim().toLowerCase(),
      api_key: r.api3 || '',
      api_secret: r.secret3 || '',
      passphrase: r.passphrase || r.passphrase3 || r.uid || '' 
    }));
  }

  async function fetchSheetData(sheet) {
    const query = `?sheet=${encodeURIComponent(sheet)}`;
    const data = await callSheetProxy(query);
    if (data.status === 'error') throw new Error(data.message || 'Lỗi tải dữ liệu sheet');
    return data.data || [];
  }

  async function populateSingleAccounts(sheet, target) {
    const { accountSel, hiddenKeyEl, hiddenSecEl, loadingEl } = target;
    if (!accountSel) return;
    
    if (!sheet || !isTabAllowed(sheet)) {
      accountSel.innerHTML = '<option value="">(Chọn nhóm hợp lệ)</option>';
      if (hiddenKeyEl) hiddenKeyEl.value = '';
      if (hiddenSecEl) hiddenSecEl.value = '';
      return;
    }
    
    if (singleCache[sheet]) {
      renderAccountOptions(singleCache[sheet], accountSel, hiddenKeyEl, hiddenSecEl);
      return;
    }
    
    accountSel.innerHTML = '<option value="">(Đang tải...)</option>';
    if (loadingEl) loadingEl.style.display = 'inline-block';
    
    try {
      const rows = await fetchSheetData(sheet);
      const accounts = filterAccounts(rows);
      singleCache[sheet] = accounts;
      renderAccountOptions(accounts, accountSel, hiddenKeyEl, hiddenSecEl);
    } catch (e) {
      accountSel.innerHTML = '<option value="">(Lỗi tải tài khoản)</option>';
    } finally {
      if (loadingEl) loadingEl.style.display = 'none';
    }
  }

  function renderAccountOptions(accounts, accountSel, hiddenKeyEl, hiddenSecEl) {
    if (!accountSel) return;
    if (!accounts || accounts.length === 0) {
      accountSel.innerHTML = '<option value="">(Không có tài khoản)</option>';
      if (hiddenKeyEl) hiddenKeyEl.value = '';
      if (hiddenSecEl) hiddenSecEl.value = '';
      return;
    }
    let html = '<option value="">(Chọn tài khoản)</option>';
    accounts.forEach((a, idx) => { html += `<option value="${idx}">${a.name || '(no name)'}</option>`; });
    accountSel.innerHTML = html;
    if (hiddenKeyEl) hiddenKeyEl.value = '';
    if (hiddenSecEl) hiddenSecEl.value = '';
  }

  function previewAccountList(accounts) {
    if (!accounts || accounts.length === 0) {
        setResult('<div style="color:#c0392b; padding:10px;">Nhóm này hiện không có tài khoản hợp lệ nào.</div>');
        return;
    }
    let html = '<div class="bybit-card gradient"><div class="bybit-title">Danh sách tài khoản trong nhóm (' + accounts.length + ')</div>';
    html += '<div style="margin-bottom:12px;font-style:italic;color:#555;font-size:13px;">Dưới đây là danh sách các tài khoản. Bấm nút <strong>"Tra cứu số dư"</strong> ở trên để lấy dữ liệu thật.</div>';
    html += '<div style="display: flex; flex-wrap: wrap; gap: 8px;">';
    accounts.forEach((acc, index) => {
        html += `<div style="background: #fff;border: 1px solid #dce4ec;border-radius: 4px;padding: 6px 10px;font-size: 13px;box-shadow: 0 1px 2px rgba(0,0,0,0.05);display: flex;align-items: center;gap: 6px;"><span style="color:#7f8c8d;font-size:11px;">#${index + 1}</span><strong>${acc.name || '(chưa có tên)'}</strong> <span style="font-size:10px;color:#95a5a6;background:#ecf0f1;padding:2px 4px;border-radius:3px;text-transform:uppercase;">${acc.platform || 'bybit'}</span></div>`;
    });
    html += '</div></div>';
    setResult(html);
  }

  function showInlineNotice(msg, isError) {
    const box = copyNoticeStatic || document.getElementById('bybit_copy_notice');
    if (!box) return;
    box.textContent = msg || '';
    box.style.color = isError ? '#c0392b' : '#1b5e20';
    box.style.display = msg ? 'inline-block' : 'none';
    if (msg) setTimeout(() => { box.style.display = 'none'; }, 1800);
  }

  function copyAIACC() {
    const lines = [];
    lastResults.forEach(r => {
      if (!r) return;
      const total = Number.isFinite(r.total) ? r.total : 0;
      if (total < 0.1) return;
      lines.push(`${r.name || ''}\t${total.toFixed(2)}\tUSDT`);
    });
    const payload = lines.join('\n').trim();
    if (! payload) { showInlineNotice('Không có dữ liệu để copy (tất cả tài khoản đều < 0.1 USDT).', true); return; }
    function fallbackCopy(text) {
      const ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.left = '-9999px';
      document.body.appendChild(ta); ta.focus(); ta.select();
      try { document.execCommand('copy'); showInlineNotice('Đã copy vào clipboard. ', false); }
      catch (e) { showInlineNotice('Copy thất bại, hãy copy thủ công.', true); }
      document.body.removeChild(ta);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(payload).then(() => {
        showInlineNotice('Đã copy vào clipboard.', false);
      }).catch(() => fallbackCopy(payload));
    } else { fallbackCopy(payload); }
  }

  // =========================================================================
  // GỌI API CHUNG QUA BULK CURL PHP CHO CẢ TRƯỜNG HỢP NHIỀU VÀ 1 TÀI KHOẢN
  // =========================================================================

  // Dùng cho Single (Chỉ đẩy array 1 phần tử lên Server)
  async function fetchBalanceForSingleAccount(acc) {
    if (!acc.api_key || !acc.api_secret) throw new Error('Thiếu API');

    const fd = new FormData();
    fd.append('action', 'bybit_bulk_usdt_balance');
    fd.append('_ajax_nonce', BYBITCFG.nonce_balance);
    fd.append('accounts', JSON.stringify([acc]));
    
    const res = await fetch(BYBITCFG.ajax_url, { method: 'POST', body: fd });
    const txt = await res.text();
    
    // [SỬA LỖI] Lấy JSON thật bên trong `.data` nếu parseJsonSafe bọc nó lại
    let serverJson;
    if (typeof parseJsonSafe === 'function') {
        const wrapper = parseJsonSafe(txt);
        if (!wrapper.ok) throw new Error('Parse error');
        serverJson = wrapper.data;
    } else {
        serverJson = JSON.parse(txt);
    }
    
    if (!serverJson.ok) throw new Error(serverJson.err || 'Lỗi server proxy');
    if (!serverJson.results || !serverJson.results[0]) throw new Error('Không có kết quả trả về');
    
    const data = serverJson.results[0];
    if (data.error) throw new Error(data.error);

    return data;
  }

  // Lấy dữ liệu cho CẢ NHÓM BẰNG 1 LẦN GỌI LÊN PHP
  async function handleFetchBalances() {
    if (!guardAllowedOrNotify()) return;
    if (!SHEET_API) { setResult('<div style="color:#c0392b">Chưa cấu hình SHEET_API.</div>'); return; }
    if (!sheetListLoaded) { await loadSheetList(); }
    
    const sheet = DOM.sheetGroupSel ? DOM.sheetGroupSel.value : '';
    if (!sheet) { setResult('<div style="color:#c0392b">Chọn nhóm tài khoản trước.</div>'); return; }
    if (!isTabAllowed(sheet)) { setResult(notAllowedHtml); return; }

    setSheetLoading(true);
    
    let originalBtnHtml = '';
    if (DOM.sheetFetchBtn) {
        originalBtnHtml = DOM.sheetFetchBtn.innerHTML;
        DOM.sheetFetchBtn.innerHTML = '⏳ Đang kết nối Server xử lý đa luồng...';
    }

    try {
      let accounts = [];
      if (singleCache[sheet]) {
        accounts = singleCache[sheet];
      } else {
        const rows = await fetchSheetData(sheet); 
        accounts = filterAccounts(rows);
        singleCache[sheet] = accounts; 
      }

      if (accounts.length === 0) { setResult('<div style="color:#c0392b">Không tìm thấy tài khoản (bybit/htx/okx/bingx/bitget/mexc) trong nhóm.</div>'); return; }

      // 1 LẦN CALL DUY NHẤT LÊN SERVER THAY VÌ LOOP JS
      const fd = new FormData();
      fd.append('action', 'bybit_bulk_usdt_balance');
      fd.append('_ajax_nonce', BYBITCFG.nonce_balance);
      fd.append('accounts', JSON.stringify(accounts));
      
      console.log(`[Bulk Fetch] Gửi ${accounts.length} tài khoản lên Server...`);
      const res = await fetch(BYBITCFG.ajax_url, { method: 'POST', body: fd });
      const txt = await res.text();
      
      // [SỬA LỖI TẠI ĐÂY] Phải bóc tách JSON chuẩn xác
      let serverJson;
      if (typeof parseJsonSafe === 'function') {
          const wrapper = parseJsonSafe(txt);
          if (!wrapper.ok) throw new Error('Parse error');
          serverJson = wrapper.data; // JSON thật nằm trong .data!
      } else {
          serverJson = JSON.parse(txt);
      }
      
      console.log('[Bulk Fetch] Kết quả từ Server:', serverJson);
      
      if (!serverJson.ok) throw new Error(serverJson.err || 'Lỗi server xử lý');
      
      const results = serverJson.results || [];
      lastResults = results;

      const totalSum = results.reduce((sum, r) => Number.isFinite(r.total) ? sum + r.total : sum, 0);
      const fmtTotal = Number.isFinite(totalSum) ? totalSum.toFixed(2) : '—';

      let html = '<div class="bybit-card gradient"><div class="bybit-title">Kết quả số dư</div>';
      html += '<table class="bybit-table"><thead><tr>'
            + '<th>Tên tài khoản</th>'
            + '<th style="text-align:right;">Funding avail</th>'
            + '<th style="text-align:right;">Funding locked</th>'
            + '<th style="text-align:right;">USD (Funding)</th>'
            + '<th style="text-align:right;">Unified avail</th>'
            + '<th style="text-align:right;">Unified locked</th>'
            + '<th style="text-align:right;">Tổng số dư</th>'
            + '</tr></thead><tbody>';
            
      html += `<tr>
        <td><strong>Tổng</strong></td>
        <td style="text-align:right;">—</td>
        <td style="text-align:right;">—</td>
        <td style="text-align:right;">—</td>
        <td style="text-align:right;">—</td>
        <td style="text-align:right;">—</td>
        <td style="text-align:right;"><strong>${fmtTotal}</strong></td>
      </tr>`;
            
      results.forEach(r => {
        const fmt = (n) => Number.isFinite(n) ? n.toFixed(2) : '—';
        let totalDisplay = fmt(r.total);

        if (r.error) {
            if (r.error === 'Thiếu API' || r.error === 'Sai passphrase' || r.error.includes('Sai IP') || r.error.includes('Sai API')) {
                 totalDisplay = `<span style="color:#e74c3c; font-size:12px; font-weight:bold;">${r.error}</span>`;
            } else if (r.error.includes('Thiếu API')) {
                 totalDisplay = `<span style="color:#e74c3c; font-size:12px; font-weight:bold;">Thiếu API</span>`;
            } else {
                 totalDisplay = `<span style="color:#e74c3c; font-size:11px;" title="${r.error.replace(/"/g, '&quot;')}">Lỗi API: ${r.error}</span>`;
            }
        }

        html += `<tr>
          <td>${r.name || ''}</td>
          <td style="text-align:right;">${fmt(r.fundAvail)}</td>
          <td style="text-align:right;">${fmt(r.fundLocked)}</td>
          <td style="text-align:right;">${fmt(r.fundUsd)}</td>
          <td style="text-align:right;">${fmt(r.unifiedAvail)}</td>
          <td style="text-align:right;">${fmt(r.unifiedLocked)}</td>
          <td style="text-align:right;">${totalDisplay}</td>
        </tr>`;
      });
      
      html += '</tbody></table></div>';
      setResult(html);
    } catch (e) {
      console.error('[Bulk Fetch] Lỗi:', e);
      setResult('<div style="color:#c0392b">' + e.message + '</div>');
    } finally {
      if (DOM.sheetFetchBtn && originalBtnHtml) {
          DOM.sheetFetchBtn.innerHTML = originalBtnHtml;
      }
      setSheetLoading(false);
    }
  }

  function renderSingleResult(container, accName, data) {
    if (!container) return;
    if (!data || data.error) {
      container.innerHTML = '<div style="color:#c0392b;">Không lấy được số dư. ' + (data && data.error ? data.error : '') + '</div>';
      container.style.display = 'block';
      return;
    }
    const fmt = (n) => Number.isFinite(n) ? n.toFixed(2) : '—';
    const html = `
      <div class="bybit-title">Số dư tài khoản ${accName || ''}</div>
      <table class="bybit-table">
        <thead><tr>
          <th>Tài khoản</th><th style="text-align:right;">Available</th><th style="text-align:right;">Locked</th><th style="text-align:right;">USD (Funding)</th><th style="text-align:right;">Tổng</th>
        </tr></thead>
        <tbody>
          <tr><td>Funding</td><td style="text-align:right;">${fmt(data.fundAvail)}</td><td style="text-align:right;">${fmt(data.fundLocked)}</td><td style="text-align:right;">${fmt(data.fundUsd)}</td><td style="text-align:right;">—</td></tr>
          <tr><td>Unified</td><td style="text-align:right;">${fmt(data.unifiedAvail)}</td><td style="text-align:right;">${fmt(data.unifiedLocked)}</td><td style="text-align:right;">—</td><td style="text-align:right;">—</td></tr>
          <tr><td><strong>Tổng cộng</strong></td><td style="text-align:right;">—</td><td style="text-align:right;">—</td><td style="text-align:right;">—</td><td style="text-align:right;"><strong>${fmt(data.total)}</strong></td></tr>
        </tbody>
      </table>`;
    container.innerHTML = html;
    container.style.display = 'block';
  }

  async function onSingleFetchClone(ev) {
    ev.preventDefault();
    if (!singleGroupSelClone || !singleAccountSelClone) return;
    const sheet = singleGroupSelClone.value;
    const idx = parseInt(singleAccountSelClone.value, 10);
    if (!sheet || Number.isNaN(idx)) { alert('Chọn nhóm và tài khoản.'); return; }
    const list = singleCache[sheet] || [];
    const acc = list[idx];
    if (!acc) { alert('Tài khoản không hợp lệ.'); return; }
    if (hiddenKeyClone) hiddenKeyClone.value = acc.api_key;
    if (hiddenSecClone) hiddenSecClone.value = acc.api_secret;
    try {
      setSingleLoading(true);
      const data = await fetchBalanceForSingleAccount(acc);
      renderSingleResult(document.getElementById('bybit_results'), acc.name, data);
      
      const card = document.getElementById('bybit_transfer_card');
      if (card) card.style.display = 'block';
      const amt = document.getElementById('bybit_amount');
      const fromSel = document.getElementById('bybit_from');
      const toSel = document.getElementById('bybit_to');
      const tBtn = document.getElementById('bybit_transfer_btn');
      if (fromSel) fromSel.disabled = false;
      if (toSel) toSel.disabled = false;
      if (amt) amt.disabled = false;
      if (tBtn) tBtn.disabled = false;
    } catch (e) {
      alert(e.message || e);
    } finally {
      setSingleLoading(false);
    }
  }

  async function onTransferSubmit(ev) {
    ev.preventDefault();
    if (!window.BybitCore || !window.BYBITCFG) return;
    const { setTLoading, parseJsonSafe } = window.BybitCore;
    const apiKey = hiddenKeyClone ? hiddenKeyClone.value.trim() : '';
    const apiSec = hiddenSecClone ? hiddenSecClone.value.trim() : '';
    const fromSel = document.getElementById('bybit_from');
    const toSel   = document.getElementById('bybit_to');
    const amtEl   = document.getElementById('bybit_amount');
    const amount  = (amtEl ? amtEl.value : '').toString().trim();
    const fromVal = fromSel ? fromSel.value : '';
    const toVal   = toSel ? toSel.value : '';
    if (!apiKey || !apiSec) { alert('Chưa chọn tài khoản hoặc thiếu API key/secret.'); return; }
    if (!amount || isNaN(parseFloat(amount)) || parseFloat(amount) <= 0) { alert('Nhập số tiền cần chuyển.'); return; }
    if (!fromVal || !toVal || fromVal === toVal) { alert('Chọn chiều chuyển hợp lệ.'); return; }

    const fd = new FormData();
    fd.append('action', 'bybit_transfer_ajax');
    fd.append('_ajax_nonce', BYBITCFG.nonce_transfer);
    fd.append('from', fromVal);
    fd.append('to', toVal);
    fd.append('amount', amount);
    fd.append('api_key', apiKey);
    fd.append('api_secret', apiSec);

    try {
      if (setTLoading) setTLoading(true);
      setTransferMsg('');
      const res = await fetch(BYBITCFG.ajax_url, { method:'POST', credentials:'same-origin', body: fd });
      const txt = await res.text();
      const parsed = parseJsonSafe ? parseJsonSafe(txt) : { ok:false, err:txt };
      if (!parsed.ok) throw new Error(parsed.err || 'Parse error');
      const data = parsed.data || {};
      if (data.error) throw new Error(data.error);

      setTransferMsg('<span style="color:#1b5e20;font-weight:700;">Chuyển thành công.</span>');
    } catch (e) {
      setTransferMsg('<span style="color:#c0392b;font-weight:700;">'+(e.message||'Chuyển thất bại')+'</span>');
      alert(e.message || e);
    } finally {
      if (setTLoading) setTLoading(false);
    }
  }

  async function onSingleFetchView(ev) {
    ev.preventDefault();
    if (!viewGroupSel || !viewAccountSel) return;
    const sheet = viewGroupSel.value;
    const idx = parseInt(viewAccountSel.value, 10);
    if (!sheet || Number.isNaN(idx)) { alert('Chọn nhóm và tài khoản.'); return; }
    const list = singleCache[sheet] || [];
    const acc = list[idx];
    if (!acc) { alert('Tài khoản không hợp lệ.'); return; }
    if (viewKey) viewKey.value = acc.api_key;
    if (viewSec) viewSec.value = acc.api_secret;
    try {
      setSingleLoading(true);
      const data = await fetchBalanceForSingleAccount(acc); 
      renderSingleResult(viewResult, acc.name, data);
    } catch (e) {
      alert(e.message || e);
    } finally {
      setSingleLoading(false);
    }
  }

  function onSwap(ev) {
    if (ev) ev.preventDefault();
    const fromSel = document.getElementById('bybit_from');
    const toSel   = document.getElementById('bybit_to');
    if (!fromSel || !toSel) return;
    const tmp = fromSel.value;
    fromSel.value = toSel.value;
    toSel.value = tmp;
  }

  function setActiveSubtab(id) {
    subTabBtns.forEach(b => b.classList.remove('active'));
    subTabPanes.forEach(p => { p.classList.remove('active'); p.style.display = 'none'; });
    const target = document.getElementById(id);
    if (target) {
      target.style.display = 'block';
      target.classList.add('active');
    }
    const btn = document.querySelector(`.bybit-subtab-btn[data-subtarget="${id}"]`);
    if (btn) btn.classList.add('active');
  }

  subTabBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      setActiveSubtab(btn.dataset.subtarget);
      if (btn.dataset.subtarget === 'bybit-subtab-group') {
        if (!sheetListLoaded) loadSheetList();
      } else if (btn.dataset.subtarget === 'bybit-subtab-single') {
        if (!singleSheetLoaded) loadSheetListSingle();
      }
    });
  });

  setActiveSubtab(document.querySelector('.bybit-subtab-btn.active')?.dataset.subtarget || 'bybit-subtab-group');

  if (DOM.sheetFetchBtn) DOM.sheetFetchBtn.addEventListener('click', function (e) { e.preventDefault(); handleFetchBalances(); });
  if (copyBtnStatic) copyBtnStatic.addEventListener('click', function (e) { e.preventDefault(); copyAIACC(); });

  // Load cache Google Sheet đa luồng vẫn giữ nguyên
  async function runConcurrent(items, limit, worker, onProgress) {
    const results = new Array(items.length);
    let idx = 0, completed = 0, total = items.length;

    async function next() {
      const cur = idx++; 
      if (cur >= total) return;
      try { results[cur] = await worker(items[cur], cur); }
      catch (e) { results[cur] = { error: e.message || String(e) }; }
      
      completed++; 
      if (typeof onProgress === 'function') {
         onProgress(completed, total);
      }
      
      await next();
    }
    const runners = [];
    for (let i = 0; i < Math.min(limit, total); i++) runners.push(next());
    await Promise.all(runners);
    return results;
  }

  if (refreshBtnStatic) {
    refreshBtnStatic.addEventListener('click', async (e) => {
        e.preventDefault();
        refreshBtnStatic.innerHTML = '⏳...';
        refreshBtnStatic.disabled = true;

        window.BYBIT_CACHE_VERSION = Date.now();
        
        try {
            setResult('<div style="color:#2980b9; padding:10px;">Đang tải danh sách nhóm mới nhất từ Google...</div>');
            singleCache = {};
            await loadSheetList(); 

            const options = Array.from(DOM.sheetGroupSel.options);
            const sheets = options.map(o => o.value).filter(v => v);

            if (sheets.length === 0) {
                setResult('<div style="color:#c0392b; padding:10px;">Không tìm thấy nhóm nào trong danh sách.</div>');
                return;
            }

            setResult(`<div style="color:#2980b9; padding:10px;">Đang xóa cache cũ và đồng bộ dữ liệu cho ${sheets.length} nhóm... (Đa luồng: ${CONCURRENCY})</div>`);

            const items = sheets.map(s => ({ name: s }));

            await runConcurrent(items, CONCURRENCY, async (item) => {
                const sheetName = item.name;
                const rows = await fetchSheetData(sheetName); 
                const accounts = filterAccounts(rows);
                singleCache[sheetName] = accounts; 
                return sheetName;
            });
            
            const currentSheet = DOM.sheetGroupSel.value;
            if(currentSheet && singleCache[currentSheet]) {
                previewAccountList(singleCache[currentSheet]);
            } else {
                setResult(`<div style="color:#1b5e20; padding:10px; font-weight:bold;">✅ Đã cập nhật xong toàn bộ dữ liệu của ${sheets.length} nhóm.</div>`);
            }

        } finally {
             window.BYBIT_CACHE_VERSION = null;
             refreshBtnStatic.innerHTML = 'Cập nhật danh sách tài khoản';
             refreshBtnStatic.disabled = false;
        }
    });
  }

  if (refreshBtnViewStatic) {
    refreshBtnViewStatic.addEventListener('click', async (e) => {
        e.preventDefault();
        refreshBtnViewStatic.innerHTML = '⏳...';
        refreshBtnViewStatic.disabled = true;

        window.BYBIT_CACHE_VERSION = Date.now();
        
        try {
            singleCache = {};
            await loadSheetListSingle(); 
            
            const currentSheet = viewGroupSel.value;
            if (currentSheet) {
                populateSingleAccounts(currentSheet, {
                    accountSel: viewAccountSel,
                    hiddenKeyEl: viewKey,
                    hiddenSecEl: viewSec,
                    loadingEl: viewLoading
                });
            }

        } finally {
             window.BYBIT_CACHE_VERSION = null;
             refreshBtnViewStatic.innerHTML = 'Cập nhật danh sách tài khoản';
             refreshBtnViewStatic.disabled = false;
        }
    });
  }

  if (refreshBtnCloneStatic) {
    refreshBtnCloneStatic.addEventListener('click', async (e) => {
        e.preventDefault();
        refreshBtnCloneStatic.innerHTML = '⏳...';
        refreshBtnCloneStatic.disabled = true;

        window.BYBIT_CACHE_VERSION = Date.now();
        
        try {
            singleCache = {};
            await loadSheetListSingle(); 
            
            const currentSheet = singleGroupSelClone.value;
            if (currentSheet) {
                populateSingleAccounts(currentSheet, {
                    accountSel: singleAccountSelClone,
                    hiddenKeyEl: hiddenKeyClone,
                    hiddenSecEl: hiddenSecClone,
                    loadingEl: singleLoadingClone
                });
            } else {
                if (singleGroupSelClone.options.length > 1) {
                    singleGroupSelClone.selectedIndex = 1; 
                    const newSheet = singleGroupSelClone.value;
                    populateSingleAccounts(newSheet, {
                        accountSel: singleAccountSelClone,
                        hiddenKeyEl: hiddenKeyClone,
                        hiddenSecEl: hiddenSecClone,
                        loadingEl: singleLoadingClone
                    });
                }
            }

        } finally {
             window.BYBIT_CACHE_VERSION = null;
             refreshBtnCloneStatic.innerHTML = 'Cập nhật danh sách tài khoản';
             refreshBtnCloneStatic.disabled = false;
        }
    });
  }
  
  if (DOM.sheetGroupSel) {
    DOM.sheetGroupSel.addEventListener('change', async function() {
        const sheet = DOM.sheetGroupSel.value;
        if (!sheet) { setResult(''); return; }
        
        setResult('<div style="color:#2980b9; padding:10px;">Đang tải danh sách tài khoản...</div>');
        let accounts = [];
        
        if (singleCache[sheet]) {
            accounts = singleCache[sheet];
        } else {
            try {
                const rows = await fetchSheetData(sheet);
                accounts = filterAccounts(rows);
                singleCache[sheet] = accounts;
            } catch (e) {
                setResult('<div style="color:#c0392b; padding:10px;">Lỗi tải danh sách tài khoản: ' + e.message + '</div>');
                return;
            }
        }
        previewAccountList(accounts);
    });
  }

  if (tabMasterBtn) {
    tabMasterBtn.addEventListener('click', function () {
      const activeSub = document.querySelector('.bybit-subtab-btn.active');
      if (!sheetListLoaded && activeSub && activeSub.dataset.subtarget === 'bybit-subtab-group') loadSheetList();
      if (!singleSheetLoaded && activeSub && activeSub.dataset.subtarget === 'bybit-subtab-single') loadSheetListSingle();
    });
  }
  if (tabDepositBtn) {
    tabDepositBtn.addEventListener('click', function () {
      if (!singleSheetLoaded) loadSheetListSingle();
    });
  }
  if (tabSingleBtn) {
    tabSingleBtn.addEventListener('click', function () {
      if (!singleSheetLoaded) loadSheetListSingle();
    });
  }
  if (tabInternalBtn) {
    tabInternalBtn.addEventListener('click', function () {
      if (!singleSheetLoaded) loadSheetListSingle();
    });
  }

  (function ensureSheetListOnInit() {
    const mainPaneActive = document.getElementById('bybit-tab-balance-master')?.classList.contains('active');
    const subActiveId = document.querySelector('.bybit-subtab-btn.active')?.dataset.subtarget || 'bybit-subtab-group';
    setActiveSubtab(subActiveId);
    const subSingleActive = subActiveId === 'bybit-subtab-single';
    if (mainPaneActive && subActiveId === 'bybit-subtab-group' && !sheetListLoaded) loadSheetList();
    if ((mainPaneActive && subSingleActive) || (tabDepositBtn && tabDepositBtn.classList.contains('active')) || (tabSingleBtn && tabSingleBtn.classList.contains('active')) || (tabInternalBtn && tabInternalBtn.classList.contains('active'))) {
      if (!singleSheetLoaded) loadSheetListSingle();
    }
  })();

  if (singleGroupSel) {
    singleGroupSel.addEventListener('change', function () {
      const sheet = singleGroupSel.value;
      populateSingleAccounts(sheet, {
        accountSel: singleAccountSel,
        hiddenKeyEl: hiddenKey,
        hiddenSecEl: hiddenSec,
        loadingEl: singleLoading
      });
    });
  }
  if (singleAccountSel) {
    singleAccountSel.addEventListener('change', function () {
      const sheet = singleGroupSel ? singleGroupSel.value : '';
      const idx = parseInt(singleAccountSel.value, 10);
      const list = singleCache[sheet] || [];
      const acc = list[idx];
      if (acc) { if (hiddenKey) hiddenKey.value = acc.api_key || ''; if (hiddenSec) hiddenSec.value = acc.api_secret || ''; }
      else { if (hiddenKey) hiddenKey.value = ''; if (hiddenSec) hiddenSec.value = ''; }
    });
  }

  if (singleGroupSelClone) {
    singleGroupSelClone.addEventListener('change', function () {
      const sheet = singleGroupSelClone.value;
      populateSingleAccounts(sheet, {
        accountSel: singleAccountSelClone,
        hiddenKeyEl: hiddenKeyClone,
        hiddenSecEl: hiddenSecClone,
        loadingEl: singleLoadingClone
      });
    });
  }
  if (singleAccountSelClone) {
    singleAccountSelClone.addEventListener('change', function () {
      const sheet = singleGroupSelClone ? singleGroupSelClone.value : '';
      const idx = parseInt(singleAccountSelClone.value, 10);
      const list = singleCache[sheet] || [];
      const acc = list[idx];
      if (acc) { if (hiddenKeyClone) hiddenKeyClone.value = acc.api_key || ''; if (hiddenSecClone) hiddenSecClone.value = acc.api_secret || ''; }
      else { if (hiddenKeyClone) hiddenKeyClone.value = ''; if (hiddenSecClone) hiddenSecClone.value = ''; }
    });
  }

  if (viewGroupSel) {
    viewGroupSel.addEventListener('change', function () {
      const sheet = viewGroupSel.value;
      populateSingleAccounts(sheet, {
        accountSel: viewAccountSel,
        hiddenKeyEl: viewKey,
        hiddenSecEl: viewSec,
        loadingEl: viewLoading
      });
    });
  }
  if (viewAccountSel) {
    viewAccountSel.addEventListener('change', function () {
      const sheet = viewGroupSel ? viewGroupSel.value : '';
      const idx = parseInt(viewAccountSel.value, 10);
      const list = singleCache[sheet] || [];
      const acc = list[idx];
      if (acc) { if (viewKey) viewKey.value = acc.api_key || ''; if (viewSec) viewSec.value = acc.api_secret || ''; }
      else { if (viewKey) viewKey.value = ''; if (viewSec) viewSec.value = ''; }
    });
  }

  const fetchBtnClone = document.getElementById('bybit_fetch_btn_clone');
  if (fetchBtnClone) fetchBtnClone.addEventListener('click', onSingleFetchClone);

  const transferForm = document.getElementById('bybit-transfer-form');
  if (transferForm) transferForm.addEventListener('submit', onTransferSubmit);

  if (viewBtn) viewBtn.addEventListener('click', onSingleFetchView);

  const swapBtn = document.getElementById('bybit_swap_btn');
  if (swapBtn) swapBtn.addEventListener('click', onSwap);

})();