(function(){
  console.log('[bybit-dw] Script loaded v3.0 (Proxy + Cache Integration)');
  
  if (! window.BybitCore || !window.BYBITCFG) return;
  const { $, DOM, parseJsonSafe, setLoading, setDLoading, setCLoading, setWLoading, setHLoading, setWHLoading, opposite } = window.BybitCore;

  console.log('[bybit-dw] DOM object:', DOM);

  // SHEET_API không còn dùng trực tiếp ở JS nữa vì đã qua Proxy PHP, 
  // nhưng vẫn giữ biến config để check nếu cần.
  const ALLOWED_TABS = (BYBITCFG.allowed_tabs || []).map(function(t) { return (t||'').toLowerCase(); });
  const ALLOWED_ONCHAIN = (BYBITCFG.allowed_onchain || []).map(function(c) { return c.toUpperCase(); });

  // --- LOCAL CACHE ---
  var cacheSheets = {}; 
  var refreshBtn = document.getElementById('bybit_refresh_deposit_btn');

  // --- HELPER: PROXY CALLER (Thay thế fetch trực tiếp Google Script) ---
  async function callSheetProxy(queryString, forceRefresh) {
    console.log(`[bybit-dw] Calling Proxy: ${queryString} | ForceRefresh: ${forceRefresh}`);
    const fd = new FormData();
    fd.append('action', 'bybit_sheet_proxy');
    if (forceRefresh) {
        fd.append('force_refresh', '1');
    }
    fd.append('query', queryString);
    if (BYBITCFG.nonce_balance) fd.append('_ajax_nonce', BYBITCFG.nonce_balance);

    try {
        const res = await fetch(BYBITCFG.ajax_url, { method: 'POST', body: fd });
        const txt = await res.text();
        const json = parseJsonSafe(txt);
        
        if (!json.ok) throw new Error(json.err || 'Lỗi parse JSON từ Proxy');
        // Proxy PHP trả về structure: { status: 'success', data: [...], source: '...' }
        // Lưu ý: Nếu action=list_sheets, data trả về nằm trong json.data.sheets
        return json.data; 
    } catch (e) {
        console.error('[bybit-dw] Proxy error:', e);
        throw e;
    }
  }

  // --- UI HELPERS ---
  var hideEl = function(el) { if (el) el.style.display = 'none'; };
  var showEl = function(el, display) { if (el) el.style.display = display || 'block'; };

  var withdrawBalanceChecked = false;
  var cachedFundingAvail = 0;
  var cachedUnifiedAvail = 0;

  var wCheckBalanceBtn = $('bybit_withdraw_check_balance_btn');
  var wCheckLoading = $('bybit_withdraw_check_loading');
  var wBalanceDisplay = $('bybit_withdraw_balance_display');

  console.log('[bybit-dw] Withdraw check elements:', {
    wCheckBalanceBtn: wCheckBalanceBtn,
    wCheckLoading: wCheckLoading,
    wBalanceDisplay: wBalanceDisplay
  });

  // --- UI SWITCHING HELPERS ---
  function hidePanels() { 
      hideEl(DOM.depositPanel); 
      hideEl(DOM.withdrawPanel); 
  }

  function resetWithdrawBalanceState() {
    console.log('[bybit-dw] resetWithdrawBalanceState called');
    withdrawBalanceChecked = false;
    cachedFundingAvail = 0;
    cachedUnifiedAvail = 0;
    if (wBalanceDisplay) {
      wBalanceDisplay.style.display = 'none';
      wBalanceDisplay.innerHTML = '';
    }
    updateWithdrawButtonState();
  }

  function resetDepositWithdrawUI() {
    console.log('[bybit-dw] resetDepositWithdrawUI called');
    hidePanels();
    if (DOM.dMsg) DOM.dMsg.innerHTML = '';
    if (DOM.wMsg) DOM.wMsg.innerHTML = '';
    if (DOM.hMsg) DOM.hMsg.innerHTML = '';
    if (DOM.whMsg) DOM.whMsg.innerHTML = '';
    if (DOM.chainSelect) DOM.chainSelect.innerHTML = '<option value="">(Bấm "Cập nhật các mạng")</option>';
    if (DOM.wAddrSelect) DOM.wAddrSelect.innerHTML = '<option value="">(Chọn địa chỉ rút từ Address Book)</option>';
    if (DOM.wAddrMode) { DOM.wAddrMode.value = ''; DOM.wAddrMode.disabled = true; }
    if (DOM.wTagInput) { DOM.wTagInput.value = ''; DOM.wTagInput.readOnly = true; }
    if (DOM.wAmtInput) { DOM.wAmtInput.value = ''; DOM.wAmtInput.disabled = true; }
    if (DOM.wAcctSel) DOM.wAcctSel.disabled = true;
    if (DOM.wBtn) DOM.wBtn.disabled = true;
    var maxBtn = document.getElementById('bybit_withdraw_max_btn');
    if (maxBtn) maxBtn.disabled = true;
    resetWithdrawBalanceState();
  }

  // --- DATA HELPERS ---

  function getSourceMeta() {
    var groupEl = $('bybit_single_group');
    var accEl = $('bybit_single_account');
    return {
      src_group: groupEl ?  (groupEl.value || '') : '',
      src_name: accEl ? (accEl.options[accEl.selectedIndex] ?  accEl.options[accEl.selectedIndex].text : '') : ''
    };
  }

  function getMaxAmountForSelectedAccount() {
    if (!DOM.wAcctSel) return 0;
    var acctType = DOM.wAcctSel.value;
    var result = 0;
    if (acctType === 'FUND') {
      result = cachedFundingAvail;
    } else if (acctType === 'UTA') {
      result = cachedUnifiedAvail;
    } else if (acctType === 'FUND,UTA') {
      result = cachedFundingAvail + cachedUnifiedAvail;
    }
    console.log('[bybit-dw] getMaxAmountForSelectedAccount - acctType:', acctType, ', result:', result);
    return result;
  }

  // --- BUTTON STATE UPDATES ---

  function updateDepositWithdrawToggleButtons() {
    var hasCredentials = DOM.keyInput && DOM.keyInput.value && DOM.secInput && DOM.secInput.value;
    // console.log('[bybit-dw] updateDepositWithdrawToggleButtons - hasCredentials:', !!hasCredentials);
    
    if (DOM.depositToggle) {
        DOM.depositToggle.disabled = false; 
        DOM.depositToggle.style.opacity = hasCredentials ? '1' : '0.7';
        DOM.depositToggle.style.cursor = 'pointer';
    }
    
    if (DOM.withdrawToggle) {
        DOM.withdrawToggle.disabled = false;
        DOM.withdrawToggle.style.opacity = hasCredentials ? '1' : '0.7';
        DOM.withdrawToggle.style.cursor = 'pointer';
    }
  }

  function updateWithdrawSubmitButton() {
    // console.log('[bybit-dw] === updateWithdrawSubmitButton START ===');
    if (!DOM.wBtn) return;
    
    if (!withdrawBalanceChecked) {
      DOM.wBtn.disabled = true;
      DOM.wBtn.style.opacity = '0.5';
      DOM.wBtn.style.cursor = 'not-allowed';
      return;
    }
    
    var amount = 0;
    if (DOM.wAmtInput) {
      var rawValue = DOM.wAmtInput.value;
      if (rawValue !== '' && rawValue !== null && rawValue !== undefined) {
        amount = parseFloat(rawValue);
        if (isNaN(amount)) amount = 0;
      }
    }
    
    var maxAmount = getMaxAmountForSelectedAccount();
    
    var hasAddress = false;
    if (DOM.wAddrSelect) {
      var addrValue = DOM.wAddrSelect.value;
      hasAddress = (addrValue !== '' && addrValue !== null && addrValue !== undefined);
    }
    
    var amountValid = (amount > 0) && (amount <= maxAmount);
    var isValid = amountValid && hasAddress;
    
    if (isValid) {
      DOM.wBtn.disabled = false;
      DOM.wBtn.style.opacity = '1';
      DOM.wBtn.style.cursor = 'pointer';
    } else {
      DOM.wBtn.disabled = true;
      DOM.wBtn.style.opacity = '0.5';
      DOM.wBtn.style.cursor = 'not-allowed';
    }
    // console.log('[bybit-dw] === updateWithdrawSubmitButton END ===');
  }

  function updateWithdrawButtonState() {
    // console.log('[bybit-dw] updateWithdrawButtonState called, checked:', withdrawBalanceChecked);
    var withdrawContent = document.getElementById('bybit_withdraw_content');
    var helpNote = null;
    if (withdrawContent) {
      var helpNotes = withdrawContent.getElementsByClassName('help-note');
      if (helpNotes && helpNotes.length > 0) helpNote = helpNotes[0];
    }
    var maxBtn = document.getElementById('bybit_withdraw_max_btn');
    
    if (withdrawBalanceChecked) {
      if (DOM.wAmtInput) DOM.wAmtInput.disabled = false;
      if (DOM.wAcctSel) DOM.wAcctSel.disabled = false;
      if (maxBtn) maxBtn.disabled = false;
      if (helpNote) helpNote.style.display = 'none';
      updateMaxAttributeOnInput();
      updateWithdrawSubmitButton();
    } else {
      if (DOM.wBtn) DOM.wBtn.disabled = true;
      if (DOM.wAmtInput) DOM.wAmtInput.disabled = true;
      if (DOM.wAcctSel) DOM.wAcctSel.disabled = true;
      if (maxBtn) maxBtn.disabled = true;
      if (helpNote) helpNote.style.display = 'block';
    }
  }

  // --- SHEET & REFRESH LOGIC (UPDATED WITH PROXY) ---

  // Xử lý nút Cập nhật (Refresh)
  if (refreshBtn) {
      refreshBtn.addEventListener('click', async function(e) {
          e.preventDefault();
          console.log('[bybit-dw] Refresh button clicked');
          
          refreshBtn.innerHTML = '⏳ Đang tải...';
          refreshBtn.disabled = true;

          try {
              // 1. Xóa cache local
              cacheSheets = {};
              console.log('[bybit-dw] Local cache cleared');

              // 2. Gọi API Proxy với force_refresh=1
              const data = await callSheetProxy('?action=list_sheets', true);
              
              if (data.status === 'error') throw new Error(data.message);

              // 3. Render lại dropdown nhóm
              var sheets = (data.sheets || []).map(function(s) { return s.name || ''; });
              var filtered = filterSheetNames(sheets);
              var groupSel = $('bybit_single_group');
              
              var html = '<option value="">Hãy chọn nhóm tài khoản</option>';
              filtered.forEach(function(n) { html += '<option value="' + n + '">' + n + '</option>'; });
              applyGroupOptionsToSelect(groupSel, html);

              // 4. Reset UI
              resetDepositWithdrawUI();
              
              // 5. Tự động chọn nhóm đầu tiên nếu có (UX convenience)
              if (filtered.length > 0) {
                  groupSel.value = filtered[0];
                  onGroupChange(); // Trigger tải acc của nhóm đầu
              }
              
              alert('Cập nhật danh sách thành công!');

          } catch (err) {
              console.error(err);
              alert('Lỗi cập nhật: ' + (err.message || err));
          } finally {
              refreshBtn.innerHTML = 'Cập nhật danh sách tài khoản';
              refreshBtn.disabled = false;
          }
      });
  }

  function isTabAllowed(name) {
    if (!name) return false;
    if (!ALLOWED_TABS.length) return true;
    return ALLOWED_TABS.indexOf((name || '').toLowerCase()) !== -1;
  }

  function filterSheetNames(list) {
    return list.filter(function(n) { return /^bb\d+$/i.test(n); }).filter(isTabAllowed);
  }

  function applyGroupOptionsToSelect(selectEl, html, emptyLabelWhenNoData) {
    if (!selectEl) return;
    emptyLabelWhenNoData = emptyLabelWhenNoData || '(Không có nhóm được phép)';
    if (!html || html.trim() === '') {
      selectEl.innerHTML = '<option value="">' + emptyLabelWhenNoData + '</option>';
    } else {
      selectEl.innerHTML = html;
    }
  }

  // Thay fetch trực tiếp bằng callSheetProxy
  function loadSheetListSingle() {
    var groupSel = $('bybit_single_group');
    if (!groupSel) return Promise.resolve();
    
    // Gọi Proxy không force refresh (dùng cache nếu có)
    return callSheetProxy('?action=list_sheets', false)
      .then(function(data) {
        if (data.status === 'error') throw new Error(data.message);
        
        var sheets = (data.sheets || []).map(function(s) { return s.name || ''; });
        var filtered = filterSheetNames(sheets);
        var html = '<option value="">Hãy chọn nhóm tài khoản</option>';
        filtered.forEach(function(n) { html += '<option value="' + n + '">' + n + '</option>'; });
        applyGroupOptionsToSelect(groupSel, html);
      })
      .catch(function(e) {
        console.error('loadSheetListSingle error', e);
        groupSel.innerHTML = '<option value="">(Không tải được danh sách)</option>';
      });
  }

  // Thay fetch trực tiếp bằng callSheetProxy
  function loadAccountsForSheet(sheet) {
    if (!sheet) return Promise.resolve([]);
    
    // Check local JS cache trước
    if (cacheSheets[sheet]) {
        console.log('[bybit-dw] Hit local cache for sheet:', sheet);
        return Promise.resolve(cacheSheets[sheet]);
    }
    
    // Gọi Proxy lấy data sheet
    return callSheetProxy('?sheet=' + encodeURIComponent(sheet), false)
      .then(function(data) {
        if (data.status === 'error') throw new Error(data.message);

        var rows = data.data || [];
        var accounts = rows.filter(function(r) {
          return (r.platform || '').toString().trim().toLowerCase() === 'bybit' && r.api3 && r.secret3;
        }).map(function(r) {
          return { name: r.name || '', api_key: r.api3, api_secret: r.secret3 };
        });
        
        // Lưu vào local cache
        cacheSheets[sheet] = accounts;
        return accounts;
      })
      .catch(function(e) { 
          console.error('[bybit-dw] loadAccountsForSheet error:', e);
          return []; 
      });
  }

  function fillAccountSelect(sel, list) {
    if (!sel) return;
    var html = '<option value="">Hãy chọn tài khoản</option>';
    list.forEach(function(a, i) { html += '<option value="' + i + '">' + (a.name || '(no name)') + '</option>'; });
    sel.innerHTML = html;
  }

  function onGroupChange() {
    var groupSel = $('bybit_single_group');
    var accSel = $('bybit_single_account');
    var keyEl = $('bybit_api_key');
    var secEl = $('bybit_api_secret');
    if (!groupSel || !accSel) return;
    
    var sheet = groupSel.value;
    accSel.innerHTML = '<option value="">(Đang tải...)</option>';
    
    if (keyEl) keyEl.value = '';
    if (secEl) secEl.value = '';
    
    resetDepositWithdrawUI();
    updateDepositWithdrawToggleButtons();
    
    if (!sheet) {
      accSel.innerHTML = '<option value="">(Chọn nhóm trước)</option>';
      return;
    }
    
    loadAccountsForSheet(sheet).then(function(list) {
      fillAccountSelect(accSel, list);
    }).catch(function(e) {
      console.error('onGroupChange error', e);
      accSel.innerHTML = '<option value="">(Không tải được)</option>';
    });
  }

  function onAccountChange() {
    var groupSel = $('bybit_single_group');
    var accSel = $('bybit_single_account');
    var keyEl = $('bybit_api_key');
    var secEl = $('bybit_api_secret');
    if (!groupSel || !accSel) return;
    
    var sheet = groupSel.value;
    var list = cacheSheets[sheet] || [];
    var idx = parseInt(accSel.value, 10);
    var acc = list[idx];
    
    if (acc) {
      if (keyEl) keyEl.value = acc.api_key;
      if (secEl) secEl.value = acc.api_secret;
    } else {
      if (keyEl) keyEl.value = '';
      if (secEl) secEl.value = '';
    }
    
    resetDepositWithdrawUI();
    updateDepositWithdrawToggleButtons();
  }

  var groupSel = $('bybit_single_group');
  var accSel = $('bybit_single_account');
  if (groupSel) groupSel.addEventListener('change', onGroupChange);
  if (accSel) accSel.addEventListener('change', onAccountChange);

  // --- DEPOSIT & WITHDRAW LOGIC (UNCHANGED FUNCTIONALITY) ---

  function prependEmptyOption(selectEl, label) {
    if (!selectEl) return;
    var first = selectEl.querySelector('option');
    if (first && first.value === '') {
      first.textContent = label;
    } else {
      var opt = document.createElement('option');
      opt.value = '';
      opt.textContent = label;
      selectEl.insertBefore(opt, selectEl.firstChild);
      selectEl.selectedIndex = 0;
    }
  }

  function pickFirstChainForWithdraw() {
    if (!DOM.wChainSelect) return;
    var opts = DOM.wChainSelect.querySelectorAll('option');
    for (var i = 0; i < opts.length; i++) {
      if (opts[i].value) {
        DOM.wChainSelect.value = opts[i].value;
        return;
      }
    }
  }

  function fetchChains(target) {
    var key = (DOM.keyInput && DOM.keyInput.value) || '';
    var sec = (DOM.secInput && DOM.secInput.value) || '';
    if (!key || !sec) {
        console.warn('[bybit-dw] Missing API Key/Secret for fetchChains');
        return Promise.resolve();
    }
    
    setCLoading(true);
    var form = new FormData();
    form.append('action', 'bybit_coin_info');
    form.append('_ajax_nonce', BYBITCFG.nonce_coininfo);
    form.append('api_key', key);
    form.append('api_secret', sec);
    form.append('coin', 'USDT');
    
    return fetch(BYBITCFG.ajax_url, { method: 'POST', credentials: 'same-origin', body: form })
      .then(function(r) { return r.text(); })
      .then(function(txt) {
        var parsed = parseJsonSafe(txt);
        if (!parsed.ok) throw new Error(parsed.err || 'Parse error');
        if (parsed.data.error) throw new Error(parsed.data.error);
        
        var opts = parsed.data.options || '';
        
        if (target === 'deposit' && DOM.chainSelect) {
          DOM.chainSelect.innerHTML = opts;
          prependEmptyOption(DOM.chainSelect, '(Chọn mạng)');
        }
        if (target === 'withdraw' && DOM.wChainSelect) {
          DOM.wChainSelect.innerHTML = opts;
          prependEmptyOption(DOM.wChainSelect, '(Chọn mạng)');
          pickFirstChainForWithdraw();
        }
      })
      .catch(function(e) { console.error(e); })
      .finally(function() { setCLoading(false); });
  }

  function autoFetchDepositAddress() {
    if (!DOM.chainSelect || !DOM.chainSelect.value) return;
    var key = (DOM.keyInput && DOM.keyInput.value) || '';
    var sec = (DOM.secInput && DOM.secInput.value) || '';
    var chain = DOM.chainSelect.value;
    
    if (!key || !sec) return;
    
    setDLoading(true);
    console.log('[bybit-dw] Fetching Deposit Address for chain:', chain);
    
    var form = new FormData();
    form.append('action', 'bybit_deposit_addr');
    form.append('_ajax_nonce', BYBITCFG.nonce_deposit);
    form.append('api_key', key);
    form.append('api_secret', sec);
    form.append('coin', 'USDT');
    form.append('chain', chain);
    
    fetch(BYBITCFG.ajax_url, { method:  'POST', credentials: 'same-origin', body: form })
      .then(function(r) { return r.text(); })
      .then(function(txt) {
        var parsed = parseJsonSafe(txt);
        
        if (!parsed.ok) throw new Error(parsed.err || 'Parse error');
        if (parsed.data.error) throw new Error(parsed.data.error);
        
        var res = parsed.data.result || {};
        var chains = res.chains || [];
        var html = '';
        
        if (chains.length === 0 && res.addressDeposit) {
          html = '<div class="addr-box"><strong>' + (res.coin || 'USDT') + '</strong><div class="addr-item">Địa chỉ: <span style="font-weight:bold; font-family:monospace;">' + res.addressDeposit + '</span></div></div>';
        } 
        else if (chains.length > 0) {
          chains.forEach(function(c) {
            html += '<div class="addr-box"><strong>' + (c.coin || 'USDT') + ' (' + (c.chain || c.chainType || '') + ')</strong>';
            html += '<div class="addr-item">Địa chỉ: <span style="font-weight:bold; font-family:monospace;">' + (c.addressDeposit || '(không có)') + '</span></div>';
            if (c.tagDeposit) html += '<div class="addr-item" style="color:#e67e22;">Tag/Memo: <strong>' + c.tagDeposit + '</strong></div>';
            html += '</div>';
          });
        }
        
        if (DOM.dMsg) {
            if (html) {
                DOM.dMsg.innerHTML = html;
            } else {
                var debugInfo = JSON.stringify(res, null, 2);
                DOM.dMsg.innerHTML = '<div style="color:#c0392b; background:#fff0f0; padding:10px; border:1px solid #ffcdd2; border-radius:4px;">' +
                    '<strong>Không tìm thấy địa chỉ nạp.</strong><br>' +
                    '<ul style="margin:5px 0 5px 20px; font-size:13px; color:#555;">' +
                        '<li>Có thể bạn chưa bao giờ nạp coin này qua mạng <b>' + chain + '</b>?</li>' +
                        '<li>Hãy thử vào app/web Bybit, bấm Deposit để tạo địa chỉ lần đầu.</li>' +
                    '</ul>' +
                '</div>';
            }
        }
      })
      .catch(function(e) { 
          if (DOM.dMsg) DOM.dMsg.innerHTML = '<div style="color:#c0392b;">Lỗi: ' + (e.message || e) + '</div>'; 
      })
      .finally(function() { setDLoading(false); });
  }

  if (DOM.chainSelect) DOM.chainSelect.addEventListener('change', autoFetchDepositAddress);
  if (DOM.fetchChainsBtn) DOM.fetchChainsBtn.addEventListener('click', function(e) { e.preventDefault(); fetchChains('deposit'); });

  function fetchDepositHistory() {
    var key = (DOM.keyInput && DOM.keyInput.value) || '';
    var sec = (DOM.secInput && DOM.secInput.value) || '';
    if (!key || !sec) return;
    setHLoading(true);
    var form = new FormData();
    form.append('action', 'bybit_deposit_history');
    form.append('_ajax_nonce', BYBITCFG.nonce_dephistory);
    form.append('api_key', key);
    form.append('api_secret', sec);
    form.append('coin', 'USDT');
    fetch(BYBITCFG.ajax_url, { method:  'POST', credentials: 'same-origin', body: form })
      .then(function(r) { return r.text(); })
      .then(function(txt) {
        var parsed = parseJsonSafe(txt);
        if (!parsed.ok) throw new Error(parsed.err || 'Parse error');
        if (parsed.data.error) throw new Error(parsed.data.error);
        if (DOM.hMsg) DOM.hMsg.innerHTML = parsed.data.html || '<div>Không có lịch sử. </div>';
      })
      .catch(function(e) { if (DOM.hMsg) DOM.hMsg.innerHTML = '<div style="color:#c0392b;">' + (e.message || e) + '</div>'; })
      .finally(function() { setHLoading(false); });
  }

  if (DOM.hBtn) DOM.hBtn.addEventListener('click', function(e) { e.preventDefault(); fetchDepositHistory(); });

  // --- WITHDRAW ADDRESS LOGIC ---

  function normalizeOptions(optionsHtml, prefix, chainVal) {
    if (!optionsHtml) return '';
    var tmp = document.createElement('select');
    tmp.innerHTML = optionsHtml;
    var out = '';
    tmp.querySelectorAll('option').forEach(function(opt) {
      var val = opt.value;
      var chain = (opt.dataset.chain || '').toUpperCase();
      var tag = opt.dataset.tag || '';
      var note = opt.dataset.note || '';
      var label = opt.textContent || '';
      if (prefix && label.indexOf(prefix) !== 0) label = prefix + ' ' + label;
      var noteAttr = note ? ' data-note="' + note + '"' : '';
      out += '<option value="' + val + '" data-tag="' + tag + '" data-chain="' + chain + '"' + noteAttr + '>' + label + '</option>';
    });
    return out;
  }

  function fetchAddrSingle(mode, chain) {
    var key = (DOM.keyInput && DOM.keyInput.value) || '';
    var sec = (DOM.secInput && DOM.secInput.value) || '';
    if (!key || !sec) return Promise.resolve('');
    
    var form = new FormData();
    form.append('action', 'bybit_withdraw_addrlist');
    form.append('_ajax_nonce', BYBITCFG.nonce_waddrlist);
    form.append('api_key', key);
    form.append('api_secret', sec);
    form.append('coin', 'USDT');
    form.append('chain', chain);
    form.append('mode', mode);
    
    return fetch(BYBITCFG.ajax_url, { method:  'POST', credentials: 'same-origin', body: form })
      .then(function(r) { return r.text(); })
      .then(function(txt) {
        var parsed = parseJsonSafe(txt);
        if (!parsed.ok) return '';
        if (parsed.data.error) return '';
        return parsed.data.options || '';
      })
      .catch(function() { return ''; });
  }

  function fetchAddrCombined(auto) {
    // console.log('[bybit-dw] fetchAddrCombined called, auto:', auto);
    if (!DOM.wAddrSelect) return Promise.resolve();
    if (!auto) {
      DOM.wAddrSelect.innerHTML = '<option value="">(Đang tải Address Book... )</option>';
    }
    var optsAll = '';
    return fetchAddrSingle('uid', '').then(function(uidOpts) {
      optsAll += normalizeOptions(uidOpts, '[UID]', '');
      var chainPromises = ALLOWED_ONCHAIN.map(function(chain) {
        return fetchAddrSingle('onchain', chain).then(function(onOpts) {
          return normalizeOptions(onOpts, '[' + chain + ']', chain);
        });
      });
      return Promise.all(chainPromises);
    }).then(function(chainResults) {
      chainResults.forEach(function(r) { optsAll += r; });
      if (optsAll === '') {
        DOM.wAddrSelect.innerHTML = '<option value="">(Không có địa chỉ hợp lệ)</option>';
      } else {
        DOM.wAddrSelect.innerHTML = '<option value="">(Chọn địa chỉ rút từ Address Book)</option>' + optsAll;
      }
    });
  }

  // --- WITHDRAW BALANCE & EXECUTION ---

  function updateWithdrawAccountOptions(balances) {
    if (!DOM.wAcctSel) return;
    var fundAvail = 0, unAvail = 0;
    (balances || []).forEach(function(b) {
      var t = (b.accountType || '').toUpperCase();
      var avail = parseFloat(b.available || '0') || 0;
      if (t === 'FUND') fundAvail = avail;
      if (t === 'UNIFIED') unAvail = avail;
    });
    
    cachedFundingAvail = fundAvail;
    cachedUnifiedAvail = unAvail;
    
    // console.log('[bybit-dw] Cached balances - Funding:', cachedFundingAvail, ', Unified:', cachedUnifiedAvail);
    
    var fmt = function(n) { return n.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 4 }); };
    var totalAvail = fundAvail + unAvail;
    
    DOM.wAcctSel.innerHTML = '<option value="FUND">Funding (' + fmt(fundAvail) + ' USDT)</option>' +
      '<option value="UTA">Unified (' + fmt(unAvail) + ' USDT)</option>' +
      '<option value="FUND,UTA">Kết hợp Funding &amp; Unified (' + fmt(totalAvail) + ' USDT)</option>';
  }

  function attachMaxBtnEvent() {
    var maxBtn = document.getElementById('bybit_withdraw_max_btn');
    if (!maxBtn) return;
    
    if (withdrawBalanceChecked) {
      maxBtn.disabled = false;
    }
    
    if (!maxBtn._bindedClick) {
      maxBtn._bindedClick = true;
      maxBtn.onclick = function(e) {
        e.preventDefault();
        // console.log('[bybit-dw] === MAX BUTTON CLICKED ===');
        if (!withdrawBalanceChecked) return;
        
        var maxAmount = getMaxAmountForSelectedAccount();
        var maxValue = Math.floor(maxAmount * 10000) / 10000;
        
        if (DOM.wAmtInput) {
          DOM.wAmtInput.value = maxValue;
          hideAmountWarning();
          updateWithdrawSubmitButton();
        }
      };
    }
  }

  function showAmountWarning(msg) {
    if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;font-weight:600;">' + msg + '</div>';
  }

  function hideAmountWarning() {
    if (DOM.wMsg) DOM.wMsg.innerHTML = '';
  }

  function updateMaxAttributeOnInput() {
    if (!DOM.wAmtInput || !withdrawBalanceChecked) return;
    var maxAmount = getMaxAmountForSelectedAccount();
    var maxValue = Math.floor(maxAmount * 10000) / 10000;
    DOM.wAmtInput.setAttribute('max', maxValue);
  }

  function handleAmountInputChange(eventType) {
    // console.log('[bybit-dw] === handleAmountInputChange ===', eventType);
    
    if (!withdrawBalanceChecked || !DOM.wAmtInput) return;
    
    var maxAmount = getMaxAmountForSelectedAccount();
    var rawValue = DOM.wAmtInput.value;
    var numValue = parseFloat(rawValue);
    
    if (rawValue === '' || rawValue === null) {
      hideAmountWarning();
      updateWithdrawSubmitButton();
      return;
    }
    
    if (isNaN(numValue) || numValue < 0) {
      showAmountWarning('Vui lòng nhập số tiền hợp lệ');
      updateWithdrawSubmitButton();
      return;
    }
    
    if (numValue > maxAmount && maxAmount > 0) {
      showAmountWarning('Số tiền vượt quá số dư khả dụng (tối đa: ' + maxAmount.toFixed(4) + ' USDT)');
    } else {
      hideAmountWarning();
    }
    
    updateWithdrawSubmitButton();
  }

  function renderWithdrawBalanceTable(balances) {
    var balanceDisplay = $('bybit_withdraw_balance_display');
    if (!balanceDisplay) return;
    
    if (!Array.isArray(balances) || balances.length === 0) {
      balanceDisplay.innerHTML = '<div style="color:#c0392b;">Không lấy được số dư. </div>';
      balanceDisplay.style.display = 'block';
      return;
    }

    var fundAvail = 0, fundLocked = 0, fundUsd = 0, unAvail = 0, unLocked = 0;
    balances.forEach(function(b) {
      var t = (b.accountType || '').toUpperCase();
      var avail = parseFloat(b.available || '0') || 0;
      var locked = parseFloat(b.locked || '0') || 0;
      var usd = parseFloat(b.usdBalance || '0') || 0;
      if (t === 'FUND') { fundAvail = avail; fundLocked = locked; fundUsd = usd; }
      if (t === 'UNIFIED') { unAvail = avail; unLocked = locked; }
    });
    var totalFund = fundAvail + fundLocked + fundUsd;
    var totalUnified = unAvail + unLocked;
    var totalAll = totalFund + totalUnified;
    var totalAvail = fundAvail + unAvail;
    var fmt = function(n) { return Number.isFinite(n) ? n.toFixed(2) : '—'; };

    var greenBold = 'text-align: right;color:#16a085 !important;font-weight:700 !important;';
    var greenBoldTotal = 'text-align:right;color:#27ae60 !important;font-weight: 700 !important;';

    var html = '<div class="bybit-title">Số dư tài khoản</div>';
    html += '<table class="bybit-table">';
    html += '<thead><tr><th>Tài khoản</th><th style="text-align: right;">Available</th><th style="text-align: right;">Locked</th><th style="text-align:right;">USD (Funding)</th><th style="text-align: right;">Tổng</th></tr></thead>';
    html += '<tbody>';
    html += '<tr><td>Funding</td><td style="' + greenBold + '">' + fmt(fundAvail) + '</td><td style="text-align:right;">' + fmt(fundLocked) + '</td><td style="text-align:right;">' + fmt(fundUsd) + '</td><td style="text-align: right;">' + fmt(totalFund) + '</td></tr>';
    html += '<tr><td>Unified</td><td style="' + greenBold + '">' + fmt(unAvail) + '</td><td style="text-align:right;">' + fmt(unLocked) + '</td><td style="text-align: right;">—</td><td style="text-align:right;">' + fmt(totalUnified) + '</td></tr>';
    html += '<tr><td><strong>Tổng cộng</strong></td><td style="' + greenBoldTotal + '">' + fmt(totalAvail) + '</td><td style="text-align:right;">—</td><td style="text-align:right;">—</td><td style="text-align:right;"><strong>' + fmt(totalAll) + '</strong></td></tr>';
    html += '</tbody></table>';

    balanceDisplay.innerHTML = html;
    balanceDisplay.style.display = 'block';
  }

  function setWithdrawCheckLoading(on) {
    var checkBtn = $('bybit_withdraw_check_balance_btn');
    var checkLoading = $('bybit_withdraw_check_loading');
    if (checkLoading) checkLoading.style.display = on ? 'inline-block' : 'none';
    if (checkBtn) checkBtn.disabled = on;
  }

  function checkWithdrawBalance() {
    var key = (DOM.keyInput && DOM.keyInput.value) || '';
    var sec = (DOM.secInput && DOM.secInput.value) || '';
    
    if (!key || !sec) {
      if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">Vui lòng chọn tài khoản trưc.</div>';
      return Promise.resolve(false);
    }

    setWithdrawCheckLoading(true);
    withdrawBalanceChecked = false;
    updateWithdrawButtonState();

    var form = new FormData();
    form.append('action', 'bybit_usdt_balance');
    form.append('_ajax_nonce', BYBITCFG.nonce_balance);
    form.append('api_key', key);
    form.append('api_secret', sec);

    return fetch(BYBITCFG.ajax_url, { method: 'POST', credentials: 'same-origin', body: form })
      .then(function(res) { return res.text(); })
      .then(function(txt) {
        var parsed = parseJsonSafe(txt);
        if (!parsed.ok) throw new Error(parsed.err || 'Parse error');
        if (parsed.data.error) throw new Error(parsed.data.error);

        var balances = parsed.data.balances || [];
        renderWithdrawBalanceTable(balances);
        updateWithdrawAccountOptions(balances);
        
        withdrawBalanceChecked = true;
        return true;
      })
      .catch(function(e) {
        console.error('[bybit-dw] checkWithdrawBalance error:', e);
        if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">' + (e.message || e) + '</div>';
        withdrawBalanceChecked = false;
        updateWithdrawButtonState();
        return false;
      })
      .finally(function() {
        setWithdrawCheckLoading(false);
      });
  }

  // --- EVENT LISTENERS ---

  if (wCheckBalanceBtn) {
    wCheckBalanceBtn.addEventListener('click', function(e) {
      e.preventDefault();
      checkWithdrawBalance().then(function() {
        updateWithdrawButtonState();
        attachMaxBtnEvent();
      });
    });
  }

  if (DOM.wAddrSelect) {
    DOM.wAddrSelect.addEventListener('change', function() {
      var opt = this.options[this.selectedIndex];
      if (!opt || !opt.value) {
        if (DOM.wAddrMode) { DOM.wAddrMode.value = ''; DOM.wAddrMode.disabled = true; }
        if (DOM.wTagInput) { DOM.wTagInput.value = ''; DOM.wTagInput.readOnly = true; }
        updateWithdrawSubmitButton();
        return;
      }
      var chain = (opt.dataset.chain || '').toUpperCase();
      var tag = opt.dataset.tag || '';
      var isUID = chain === '' || opt.textContent.indexOf('[UID]') !== -1;
      if (DOM.wAddrMode) { DOM.wAddrMode.value = isUID ? 'uid' : 'onchain'; DOM.wAddrMode.disabled = true; }
      if (DOM.wTagInput) { DOM.wTagInput.value = tag; DOM.wTagInput.readOnly = true; }
      updateWithdrawSubmitButton();
    });
  }

  if (DOM.wAmtInput) {
    DOM.wAmtInput.oninput = function() { handleAmountInputChange('oninput'); };
    DOM.wAmtInput.onchange = function() { handleAmountInputChange('onchange'); };
    DOM.wAmtInput.onblur = function() { handleAmountInputChange('onblur'); };
    DOM.wAmtInput.onkeyup = function() { handleAmountInputChange('onkeyup'); };
    DOM.wAmtInput.onpaste = function() { setTimeout(function() { handleAmountInputChange('onpaste'); }, 50); };
  }

  if (DOM.wAcctSel) {
    DOM.wAcctSel.addEventListener('change', function() {
      updateMaxAttributeOnInput();
      hideAmountWarning();
      if (DOM.wAmtInput && withdrawBalanceChecked && DOM.wAmtInput.value !== '') {
        handleAmountInputChange('acctChange');
      }
      updateWithdrawSubmitButton();
    });
  }

  if (DOM.wform) {
    DOM.wform.onsubmit = function(e) {
      e.preventDefault();
      
      if (!withdrawBalanceChecked) {
        if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">Vui lòng kiểm tra số dư trước khi rút.</div>';
        return false;
      }
      
      var key = (DOM.keyInput && DOM.keyInput.value) || '';
      var sec = (DOM.secInput && DOM.secInput.value) || '';
      if (!key || !sec) return false;
      
      var addr = DOM.wAddrSelect ? DOM.wAddrSelect.value : '';
      if (!addr) { 
        if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">Chọn địa chỉ rút. </div>'; 
        return false; 
      }
      
      var amount = DOM.wAmtInput ? parseFloat(DOM.wAmtInput.value) : 0;
      if (!amount || amount <= 0) { 
        if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">Nhập số tiền hợp lệ.</div>'; 
        return false; 
      }

      var maxAmount = getMaxAmountForSelectedAccount();
      if (amount > maxAmount) {
        if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">Số tiền vượt quá số dư khả dụng (tối đa: ' + maxAmount.toFixed(4) + ' USDT).</div>';
        return false;
      }

      var opt = DOM.wAddrSelect.options[DOM.wAddrSelect.selectedIndex];
      var chain = (opt.dataset.chain || '').toUpperCase();
      var tag = DOM.wTagInput ? DOM.wTagInput.value : '';
      var mode = DOM.wAddrMode ? DOM.wAddrMode.value : '';
      var acct = DOM.wAcctSel ? DOM.wAcctSel.value : 'FUND';

      setWLoading(true);
      
      var form = new FormData();
      form.append('action', 'bybit_withdraw');
      form.append('_ajax_nonce', BYBITCFG.nonce_withdraw);
      form.append('api_key', key);
      form.append('api_secret', sec);
      form.append('coin', 'USDT');
      form.append('chain', chain);
      form.append('address', addr);
      form.append('tag', tag);
      form.append('amount', amount);
      form.append('mode', mode);
      form.append('accountType', acct);
      var meta = getSourceMeta();
      form.append('src_group', meta.src_group);
      form.append('src_name', meta.src_name);

      fetch(BYBITCFG.ajax_url, { method: 'POST', credentials: 'same-origin', body: form })
        .then(function(r) { return r.text(); })
        .then(function(txt) {
          var parsed = parseJsonSafe(txt);
          if (!parsed.ok) throw new Error(parsed.err || 'Parse error');
          if (parsed.data.error) throw new Error(parsed.data.error);
          
          if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#27ae60;">Rút thành công! ID: ' + (parsed.data.id || '(không có)') + '</div>';
          if (DOM.wAmtInput) DOM.wAmtInput.value = '';
          
          checkWithdrawBalance().then(function() {
            updateWithdrawButtonState();
            attachMaxBtnEvent();
          });
        })
        .catch(function(e) { 
          if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">' + (e.message || e) + '</div>'; 
        })
        .finally(function() { setWLoading(false); });
      
      return false;
    };
  }

  function fetchWithdrawHistory() {
    var key = (DOM.keyInput && DOM.keyInput.value) || '';
    var sec = (DOM.secInput && DOM.secInput.value) || '';
    if (!key || !sec) return;
    setWHLoading(true);
    var form = new FormData();
    form.append('action', 'bybit_withdraw_history');
    form.append('_ajax_nonce', BYBITCFG.nonce_wdhistory);
    form.append('api_key', key);
    form.append('api_secret', sec);
    form.append('coin', 'USDT');
    fetch(BYBITCFG.ajax_url, { method: 'POST', credentials: 'same-origin', body: form })
      .then(function(r) { return r.text(); })
      .then(function(txt) {
        var parsed = parseJsonSafe(txt);
        if (!parsed.ok) throw new Error(parsed.err || 'Parse error');
        if (parsed.data.error) throw new Error(parsed.data.error);
        if (DOM.whMsg) DOM.whMsg.innerHTML = parsed.data.html || '<div>Không có lịch sử.</div>';
      })
      .catch(function(e) { if (DOM.whMsg) DOM.whMsg.innerHTML = '<div style="color:#c0392b;">' + (e.message || e) + '</div>'; })
      .finally(function() { setWHLoading(false); });
  }

  if (DOM.whBtn) DOM.whBtn.addEventListener('click', function(e) { e.preventDefault(); fetchWithdrawHistory(); });

  // --- PANEL SWITCHING ---

  function showDepositPanel() {
    hidePanels();
    showEl(DOM.depositPanel);
    fetchChains('deposit');
  }

  function showWithdrawPanel() {
    console.log('[bybit-dw] showWithdrawPanel called');
    hidePanels();
    
    var key = (DOM.keyInput && DOM.keyInput.value) || '';
    var sec = (DOM.secInput && DOM.secInput.value) || '';
    
    showEl(DOM.withdrawPanel);
    
    if (!key || !sec) {
      hideEl(DOM.withdrawLoader);
      showEl(DOM.withdrawContent);
      if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">Vui lòng chọn tài khoản trước.</div>';
      return;
    }
    
    console.log('[bybit-dw] Opening withdraw panel with auto balance check');
    
    showEl(DOM.withdrawLoader, 'block');
    hideEl(DOM.withdrawContent);
    resetWithdrawBalanceState();
    
    Promise.all([
      fetchAddrCombined(true).catch(function(e) { console.error(e); }),
      checkWithdrawBalance().catch(function(e) { return false; })
    ]).then(function(results) {
      hideEl(DOM.withdrawLoader);
      showEl(DOM.withdrawContent);
      attachMaxBtnEvent();
      updateWithdrawButtonState();
    }).catch(function(e) {
      hideEl(DOM.withdrawLoader);
      showEl(DOM.withdrawContent);
      if (DOM.wMsg) DOM.wMsg.innerHTML = '<div style="color:#c0392b;">Lỗi: ' + (e.message || e) + '</div>';
    });
  }

  if (DOM.depositToggle) DOM.depositToggle.addEventListener('click', function(e) { e.preventDefault(); showDepositPanel(); });
  if (DOM.withdrawToggle) DOM.withdrawToggle.addEventListener('click', function(e) { e.preventDefault(); showWithdrawPanel(); });

  // INITIALIZATION
  console.log('[bybit-dw] Initializing withdraw button state');
  loadSheetListSingle();
  updateWithdrawButtonState();
  updateDepositWithdrawToggleButtons();
  
  console.log('[bybit-dw] Script initialization complete');
})();