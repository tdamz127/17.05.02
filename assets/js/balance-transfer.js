(function(){
  if (window.__BYBIT_INTERNAL_TRANSFER_BOUND) return;
  window.__BYBIT_INTERNAL_TRANSFER_BOUND = true;

  if (! window. BybitCore || !window. BYBITCFG) return;
  const { parseJsonSafe } = window. BybitCore;
  
  const SHEET_API    = (BYBITCFG.sheet_api || '').trim();
  const ALLOWED_TABS = (BYBITCFG.allowed_tabs || []).map(t => (t||'').toLowerCase());
  const POLL_LIMIT   = parseInt(BYBITCFG.internal_poll_limit || 30, 10);
  const POLL_SECONDS = parseInt(BYBITCFG. internal_poll_seconds || 10, 10);
  const RETRY_WAIT_MS = 15000;
  const RETRY_MAX = 3;
  
  // VERSION RIÊNG CHO TAB NÀY
  let CACHE_VERSION = Date.now();

  const els = {
    srcGroup:        document.getElementById('bybit_xt_src_group'),
    srcAcc:        document.getElementById('bybit_xt_src_account'),
    dstGroup:      document.getElementById('bybit_xt_dst_group'),
    dstAcc:        document.getElementById('bybit_xt_dst_account'),
    amount:        document.getElementById('bybit_xt_amount'),
    maxBtn:        document.getElementById('bybit_xt_max_btn'),
    btn:           document.getElementById('bybit_xt_btn'),
    loading:       document.getElementById('bybit_xt_loading'),
    status:        document.getElementById('bybit_xt_status'),
    keySrc:        document. getElementById('bybit_xt_api_key_src'),
    secSrc:        document.getElementById('bybit_xt_api_secret_src'),
    keyDst:        document.getElementById('bybit_xt_api_key_dst'),
    secDst:        document.getElementById('bybit_xt_api_secret_dst'),
    checkBtn:      document. getElementById('bybit_xt_check_btn'),
    checkLoading:  document. getElementById('bybit_xt_check_loading'),
    balSrc:        document. getElementById('bybit_xt_balance_src'),
    balDst:        document.getElementById('bybit_xt_balance_dst'),
    refreshBtn:    document.getElementById('bybit_xt_refresh_btn'),
  };

  let cacheSheets = {};
  let readySrc = false, readyDst = false;
  let srcName = '', dstName = '';
  let transferring = false;
  let srcTotalAvailable = 0;
  let amountError = false;

  function sleep(ms){ return new Promise(res => setTimeout(res, ms)); }

  function guardAllowed(name){
    if (!name) return false;
    if (! ALLOWED_TABS.length) return true;
    return ALLOWED_TABS.includes((name||'').toLowerCase());
  }

  // --- HELPER PROXY (CÓ VERSION) ---
  async function callSheetProxy(queryString) {
    const fd = new FormData();
    fd.append('action', 'bybit_sheet_proxy');
    
    let finalQuery = queryString;
    const sep = finalQuery.includes('?') ? '&' : '?';
    finalQuery += `${sep}v=${CACHE_VERSION}`;
    
    fd.append('query', finalQuery);

    if (BYBITCFG.nonce_balance) fd.append('_ajax_nonce', BYBITCFG.nonce_balance);

    const res = await fetch(BYBITCFG.ajax_url, { 
        method: 'POST', 
        body: fd 
    });
    const txt = await res.text();
    try {
        return JSON.parse(txt);
    } catch (e) {
        throw new Error("Invalid JSON from proxy: " + txt);
    }
  }

  function updateTransferBtn() {
    if (!els.btn) return;
    els.btn.disabled = !(readySrc && readyDst) || transferring || amountError;
    if (els.amount) els.amount.disabled = !(readySrc && readyDst) || transferring;
    
    if (els. maxBtn) {
      const shouldEnable = readySrc && readyDst && !transferring && srcTotalAvailable >= 12;
      els.maxBtn. disabled = !shouldEnable;
    }
  }

  function validateAmount() {
    if (! els.amount) return;
    
    const amount = parseFloat(els.amount.value || '0') || 0;
    const warningEl = document.getElementById('bybit_xt_amount_warning');
    
    amountError = false;
    els.amount.style.borderColor = '';
    els.amount.style. backgroundColor = '';
    if (warningEl) warningEl.style.display = 'none';
    
    if (! readySrc || amount === 0) {
      updateTransferBtn();
      return;
    }
    
    if (amount < 12) {
      amountError = true;
      els.amount.style. borderColor = '#e74c3c';
      els.amount.style.backgroundColor = '#fff5f5';
      if (warningEl) {
        warningEl.textContent = 'Số tiền phải ≥ 12 USDT';
        warningEl.style.display = 'block';
      }
      updateTransferBtn();
      return;
    }
    
    if (amount > srcTotalAvailable) {
      amountError = true;
      els.amount. style.borderColor = '#e74c3c';
      els.amount.style. backgroundColor = '#fff5f5';
      if (warningEl) {
        warningEl.textContent = `Số tiền vượt quá số dư khả dụng của tài khoản nguồn (${srcTotalAvailable. toFixed(2)} USDT)`;
        warningEl.style.display = 'block';
      }
      updateTransferBtn();
      return;
    }
    
    updateTransferBtn();
  }

  function ensureWarningElement() {
    if (document.getElementById('bybit_xt_amount_warning')) return;
    
    if (els.amount && els.amount.parentElement) {
      const wrapper = els.amount. parentElement;
      if (wrapper) {
        const warning = document.createElement('div');
        warning.id = 'bybit_xt_amount_warning';
        warning.style.cssText = 'color:#e74c3c;font-size: 13px;font-weight:600;margin-top:6px;display:none;';
        wrapper.appendChild(warning);
      }
    }
  }

  function handleMaxClick() {
    if (! els.amount || srcTotalAvailable < 12) return;
    
    const maxAmount = Math.floor(srcTotalAvailable * 100) / 100;
    els.amount.value = maxAmount.toFixed(2);
    
    validateAmount();
  }

  function normalizeMsg(msg) {
    if (! msg) return '';
    return msg.toString().replace(/Binance/gi, 'Trung gian');
  }

  function setStatus(msg, isErr, isSuccess) {
    if (! els.status) return;
    const m = normalizeMsg(msg);
    const styleMap = {
      error: 'background:#ffebee;border: 1px solid #ef9a9a;color:#c62828;padding:8px 10px;border-radius:6px;font-weight:600;',
      ok:     'background:#e8f5e9;border:1px solid #a5d6a7;color:#1b5e20;padding:8px 10px;border-radius:6px;font-weight:600;',
      info:  'background:#e3f2fd;border:1px solid #90caf9;color:#0d47a1;padding:8px 10px;border-radius:6px;font-weight:600;'
    };
    const mode = isErr ? 'error' : (isSuccess ? 'ok' : 'info');
    els.status.style.cssText = styleMap[mode];
    els.status.textContent = m;
    els.status.style. display = m ?  'block' :  'none';
  }

  function setLoading(on){
    if (els.loading) els.loading.style. display = on ? 'inline-block' : 'none';
    if (els.btn) els.btn.disabled = on || !(readySrc && readyDst) || transferring || amountError;
    if (els.amount) els.amount.disabled = on || !(readySrc && readyDst) || transferring;
    if (els.maxBtn) {
      const shouldEnable = ! on && readySrc && readyDst && ! transferring && srcTotalAvailable >= 12;
      els.maxBtn.disabled = ! shouldEnable;
    }
  }

  function setCheckLoading(on){
    if (els. checkLoading) els.checkLoading. style.display = on ? 'inline-block' : 'none';
    if (els.checkBtn) els.checkBtn.disabled = on;
    if (els.btn) els.btn.disabled = on ?  true : !(readySrc && readyDst) || transferring || amountError;
    if (els.amount) els.amount.disabled = on ? true : !(readySrc && readyDst) || transferring;
    if (els.maxBtn) {
      const shouldEnable = !on && readySrc && readyDst && !transferring && srcTotalAvailable >= 12;
      els.maxBtn.disabled = ! shouldEnable;
    }
  }

  function cleanupBalanceArea(targetEl) {
    if (! targetEl) return;
    const parent = targetEl.parentElement;
    if (! parent) return;
    parent.childNodes.forEach(node => {
      if (node === targetEl) return;
      if (node.nodeType === 3) {
        if (node.textContent.trim() === '' || node.textContent. trim() === '—' || node.textContent.trim().startsWith('Số dư tài khoản')) {
          node.parentNode.removeChild(node);
        }
        return;
      }
      if (node.nodeType === 1) {
        const t = (node.innerText || '').trim();
        if (t === '—' || t === 'Số dư tài khoản A' || t === 'Số dư tài khoản B') {
          node.remove();
        }
      }
    });
  }

  function showBalanceLoading(targetEl, label) {
    if (!targetEl) return;
    cleanupBalanceArea(targetEl);
    targetEl.innerHTML = `
      <div class="bybit-title">${label || 'Số dư tài khoản'}</div>
      <div class="bybit-loading" style="display: inline-block;">⏳ Đang cập nhật số dư...</div>
    `;
  }

  function renderBalanceBox(targetEl, balances, label, isSrc = false) {
    if (!targetEl) return;
    cleanupBalanceArea(targetEl);
    if (! Array.isArray(balances) || balances.length === 0) {
      targetEl. innerHTML = `
        <div class="bybit-title">${label || 'Số dư tài khoản'}</div>
        <div style="color:#c0392b;">Không lấy được số dư. </div>`;
      return;
    }
    
    let fundAvail=0, fundLocked=0, fundUsd=0, unAvail=0, unLocked=0;
    balances.forEach(b => {
      const t = (b.accountType||'').toUpperCase();
      const avail = parseFloat(b.available||'0')||0;
      const locked = parseFloat(b.locked||'0')||0;
      const usd = parseFloat(b.usdBalance||'0')||0;
      if (t==='FUND'){ fundAvail=avail; fundLocked=locked; fundUsd=usd; }
      if (t==='UNIFIED'){ unAvail=avail; unLocked=locked; }
    });
    
    const totalFund = fundAvail + fundLocked + fundUsd;
    const totalUnified = unAvail + unLocked;
    const totalAll = totalFund + totalUnified;
    const totalAvailable = fundAvail + unAvail;
    
    if (isSrc) {
      srcTotalAvailable = totalAvailable;
      if (els.amount) {
        els.amount.max = totalAvailable. toFixed(2);
      }
    }
    
    const fmt = n => Number. isFinite(n) ? n.toFixed(2) : '—';
    
    const greenStyle = 'color:#27ae60;font-weight:700;';
    
    const html = `
      <div class="bybit-title">${label || 'Số dư tài khoản'}</div>
      <table class="bybit-table">
        <thead>
          <tr>
            <th>Tài khoản</th>
            <th style="text-align:right;${greenStyle}">Available</th>
            <th style="text-align:right;">Locked</th>
            <th style="text-align: right;">USD (Funding)</th>
            <th style="text-align:right;">Tổng</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td>Funding</td>
            <td style="text-align:right;${greenStyle}">${fmt(fundAvail)}</td>
            <td style="text-align: right;">${fmt(fundLocked)}</td>
            <td style="text-align: right;">${fmt(fundUsd)}</td>
            <td style="text-align:right;">${fmt(totalFund)}</td>
          </tr>
          <tr>
            <td>Unified</td>
            <td style="text-align:right;${greenStyle}">${fmt(unAvail)}</td>
            <td style="text-align: right;">${fmt(unLocked)}</td>
            <td style="text-align:right;">—</td>
            <td style="text-align:right;">${fmt(totalUnified)}</td>
          </tr>
          <tr>
            <td><strong>Tổng cộng</strong></td>
            <td style="text-align:right;${greenStyle}"><strong style="${greenStyle}">${fmt(totalAvailable)}</strong></td>
            <td style="text-align:right;">—</td>
            <td style="text-align:right;">—</td>
            <td style="text-align:right;"><strong>${fmt(totalAll)}</strong></td>
          </tr>
        </tbody>
      </table>`;
    
    targetEl.innerHTML = html;
  }

  function labelAccount(name, group, fallback) {
    const g = group ?  ` (nhóm ${group})` : '';
    const n = name || fallback || 'Tài khoản';
    return `${n}${g}`;
  }

  function getMeta() {
    const srcGroup = els.srcGroup ?  (els.srcGroup. value || '') : '';
    const dstGroup = els. dstGroup ? (els.dstGroup.value || '') : '';
    return {
      src_name: srcName,
      src_group: srcGroup,
      dst_name: dstName,
      dst_group: dstGroup,
    };
  }

  function isNonRetryableBalanceError(errMsg) {
    const m = (errMsg || '').toString().toLowerCase();
    if (m.includes('withdrawal amount is greater than your available balance')) return true;
    if (m.includes('account available balance insufficient')) return true;
    return false;
  }

  function isRetryableError(errMsg) {
    return ! isNonRetryableBalanceError(errMsg);
  }

  async function ajaxRetry(action, data, attempts = RETRY_MAX) {
    let lastErr;
    for (let i = 1; i <= attempts; i++) {
      try {
        const form = new FormData();
        form.append('action', action);
        form.append('_ajax_nonce', BYBITCFG.nonce_internal);
        Object.keys(data||{}).forEach(k => form.append(k, data[k]));
        const res = await fetch(BYBITCFG.ajax_url, { method:'POST', credentials:'same-origin', body:  form });
        const txt = await res.text();
        const parsed = parseJsonSafe(txt);
        if (! parsed.ok) throw new Error(parsed. err || 'Parse error');
        const json = parsed.data;
        if (json.error) throw new Error(json.error);
        return json;
      } catch (err) {
        lastErr = err;
        const msg = err && err.message ? err.message : String(err);
        const retryable = isRetryableError(msg);
        const canRetry = retryable && i < attempts;
        if (canRetry) {
          setStatus(`Lỗi, hệ thống sẽ tự động thử lại sau 15 giây (lần ${i}/${attempts}). Đừng đóng trang...  (${msg})`, true);
          await sleep(RETRY_WAIT_MS);
          continue;
        }
        throw err;
      }
    }
    throw lastErr || new Error('Unknown error');
  }

  async function fetchBalance(apiKey, apiSecret) {
    const form = new FormData();
    form.append('action', 'bybit_usdt_balance');
    form.append('_ajax_nonce', BYBITCFG.nonce_balance);
    form.append('api_key', apiKey);
    form.append('api_secret', apiSecret);
    const res = await fetch(BYBITCFG.ajax_url, { method:'POST', credentials:'same-origin', body: form });
    const txt = await res.text();
    const parsed = parseJsonSafe(txt);
    if (!parsed.ok) throw new Error(parsed.err || 'Parse error');
    if (parsed.data. error) throw new Error(parsed.data. error);
    return parsed.data.balances || [];
  }

  async function refreshBothBalances() {
    const ks = (els.keySrc. value||'').trim(), ss = (els.secSrc.value||'').trim();
    const kd = (els. keyDst.value||'').trim(), sd = (els. secDst.value||'').trim();
    const srcGroup = els.srcGroup ?  (els.srcGroup.value || '') : '';
    const dstGroup = els. dstGroup ? (els.dstGroup.value || '') : '';
    const srcLabel = labelAccount(srcName, srcGroup, 'Tài khoản nguồn');
    const dstLabel = labelAccount(dstName, dstGroup, 'Tài khoản đích');

    if (! ks || !ss || !kd || ! sd) return;
    const [balA, balB] = await Promise.all([fetchBalance(ks, ss), fetchBalance(kd, sd)]);
    renderBalanceBox(els.balSrc, balA, srcLabel, true);
    renderBalanceBox(els. balDst, balB, dstLabel, false);
    validateAmount();
  }

  async function checkBalances() {
    try {
      setCheckLoading(true);
      setStatus('Đang kiểm tra số dư 2 tài khoản... ', false);
      readySrc = readyDst = false;
      srcTotalAvailable = 0;
      amountError = false;
      updateTransferBtn();

      const ks = (els. keySrc.value||'').trim(), ss = (els. secSrc.value||'').trim();
      const kd = (els.keyDst.value||'').trim(), sd = (els.secDst.value||'').trim();
      if (!ks || ! ss || !kd || !sd) throw new Error('Vui lòng chọn 2 tài khoản.');

      const srcGroup = els.srcGroup ? (els. srcGroup.value || '') : '';
      const dstGroup = els.dstGroup ? (els. dstGroup.value || '') : '';
      const srcLabel = labelAccount(srcName, srcGroup, 'Tài khoản nguồn');
      const dstLabel = labelAccount(dstName, dstGroup, 'Tài khoản đích');

      const [balA, balB] = await Promise.all([fetchBalance(ks, ss), fetchBalance(kd, sd)]);
      renderBalanceBox(els.balSrc, balA, srcLabel, true);
      renderBalanceBox(els.balDst, balB, dstLabel, false);
      readySrc = true; 
      readyDst = true;
      
      validateAmount();
      updateTransferBtn();
      
      setStatus('Đã kiểm tra số dư.  Có thể chuyển. ', false, true);
    } catch (e) {
      console.error(e);
      if (els.balSrc) els.balSrc.innerHTML = '';
      if (els.balDst) els.balDst.innerHTML = '';
      readySrc = readyDst = false;
      srcTotalAvailable = 0;
      updateTransferBtn();
      setStatus(e.message || e, true);
    } finally {
      setCheckLoading(false);
    }
  }

  async function withdrawWithRetry(amount, dstLabel) {
    return await ajaxRetry('bybit_internal_withdraw_binance', {
      api_key_dst: els.keyDst.value,
      api_secret_dst: els. secDst.value,
      amount,
      ... getMeta(),
    });
  }

  async function pollBinanceAndWithdraw() {
    const srcGroup = els.srcGroup ? (els.srcGroup.value || '') : '';
    const dstGroup = els.dstGroup ?  (els.dstGroup.value || '') : '';
    const srcLabel = labelAccount(srcName, srcGroup, 'Tài khoản nguồn');
    const dstLabel = labelAccount(dstName, dstGroup, 'Tài khoản đích');

    const startRes = await ajaxRetry('bybit_internal_start', {
      api_key_src: els.keySrc. value,
      api_secret_src:  els.secSrc.value,
      api_key_dst:  els.keyDst.value,
      api_secret_dst: els.secDst.value,
      amount: parseFloat(els.amount.value || '0'),
      ...getMeta(),
    });
    setStatus(`Đã gửi lệnh rút ${srcLabel} → Trung gian.  Đang chờ Trung gian nhận...`, false);

    const dep = await (async function pollBinance(started_at, rule_chain, amt) {
      for (let i=0; i<POLL_LIMIT; i++){
        setStatus(`Đã chuyển tiền từ Bybit tới Trung Gian.  Đang chờ Trung gian xác nhận...  (${i+1}/${POLL_LIMIT})`, false);
        const res = await ajaxRetry('bybit_internal_check_binance', {
          started_at,
          rule_chain,
          amount: amt,
          ...getMeta(),
        });
        if (res.ok && ! res.pending) return res;
        await sleep((POLL_SECONDS||10)*1000);
      }
      throw new Error('Quá thời gian chờ Trung gian nhận tiền.');
    })(startRes.started_at, startRes.rule_chain, startRes.amount);

    const received = parseFloat(dep.received || '0');
    if (received < 10) throw new Error('Trung gian nhận < 10 USDT (không đủ min rút).');

    const wres = await withdrawWithRetry(received, dstLabel);
    setStatus(`Đã chuyển tiền thành công tới ${dstLabel}, bạn có thể đóng trang.  Hệ thống đang chờ Bybit xác nhận để cập nhật số dư 2 tài khoản. `, false);

    const bybitChain = wres.bybit_chain || startRes.rule_chain;
    const tolerance  = wres.tolerance || 0;
    const pollStart  = wres. poll_started_at || startRes. started_at;

    const depBybit = await (async function pollBybitDeposit() {
      for (let i=0; i<POLL_LIMIT; i++){
        setStatus(`Đã chuyển tiền thành công tới ${dstLabel}, bạn có thể đóng trang. Hệ thống đang chờ Bybit xác nhận để cập nhật số dư 2 tài khoản...  (${i+1}/${POLL_LIMIT})`, false);
        const res = await ajaxRetry('bybit_internal_check_bybit_deposit', {
          api_key_dst: els.keyDst.value,
          api_secret_dst: els.secDst.value,
          amount: received,
          bybit_chain: bybitChain,
          tolerance:  tolerance,
          started_at: pollStart,
          ...getMeta(),
        });
        if (res.ok && res.deposit) return res. deposit;
        await sleep((POLL_SECONDS||10)*1000);
      }
      throw new Error(`Đã rút Trung gian nhưng chưa thấy ${dstLabel} nhận trong thời gian chờ.  Vui lòng kiểm tra lại sau. `);
    })();

    return { received, dep, depBybit };
  }

  async function handleTransfer() {
    if (transferring) return;
    
    validateAmount();
    if (amountError) {
      setStatus('Vui lòng kiểm tra lại số tiền cần chuyển. ', true);
      return;
    }
    
    transferring = true;
    updateTransferBtn();
    try {
      if (!(readySrc && readyDst)) throw new Error('Hãy kiểm tra số dư A/B trước khi chuyển.');
      setLoading(true);
      setStatus('Đang thực hiện... ', false);
      const amount = parseFloat(els.amount.value || '0');
      if (! amount || amount < 12) { throw new Error('Số tiền phải ≥ 12 USDT'); }
      if (amount > srcTotalAvailable) { throw new Error(`Số tiền vượt quá số dư khả dụng (${srcTotalAvailable.toFixed(2)} USDT)`); }
      if (! els.keySrc.value || !els.secSrc.value || !els.keyDst.value || ! els.secDst.value) {
        throw new Error('Chọn đầy đủ tài khoản nguồn và đích.');
      }

      const result = await pollBinanceAndWithdraw();
      const received = result.received;

      setStatus('Bybit đã xác nhận thành công. Đang cập nhật số dư 2 tài khoản...', false);
      showBalanceLoading(els.balSrc, '');
      showBalanceLoading(els. balDst, '');
      await sleep(2000);
      await refreshBothBalances();

      const srcGroup = els.srcGroup ? (els.srcGroup.value || '') : '';
      const dstGroup = els.dstGroup ?  (els.dstGroup.value || '') : '';
      const srcLabel = `${labelAccount(srcName, srcGroup, 'Tài khoản A')}`;
      const dstLabel = `${labelAccount(dstName, dstGroup, 'Tài khoản B')}`;
      setStatus(`Chuyển tiền hoàn tất ${received} USDT từ ${srcLabel} sang ${dstLabel}`, false, true);
    } catch (e) {
      console.error(e);
      setStatus(e.message || e, true);
    } finally {
      setLoading(false);
      transferring = false;
      updateTransferBtn();
    }
  }

  function resetReady() {
    readySrc = readyDst = false;
    srcTotalAvailable = 0;
    amountError = false;
    if (els.btn) els.btn.disabled = true;
    if (els.amount) {
      els.amount.disabled = true;
      els.amount.value = ''; // Xóa nội dung ô nhập số tiền
      els.amount.style.borderColor = '';
      els.amount.style.backgroundColor = '';
      els.amount.removeAttribute('max');
    }
    if (els. maxBtn) els.maxBtn.disabled = true;
    if (els.balSrc) els.balSrc.innerHTML = '';
    if (els.balDst) els.balDst.innerHTML = '';
    const warningEl = document.getElementById('bybit_xt_amount_warning');
    if (warningEl) warningEl.style.display = 'none';
    setStatus('Hãy kiểm tra số dư 2 tài khoản để bắt đầu. ', false);
  }

  async function loadAccounts(sheet) {
    if (!sheet || ! SHEET_API) return [];
    
    // Check Cache Client
    if (cacheSheets[sheet]) return cacheSheets[sheet];

    const start = performance.now();
    try {
        const query = `?sheet=${encodeURIComponent(sheet)}`;
        const parsed = await callSheetProxy(query);
        
        const end = performance.now();
        const duration = ((end - start) / 1000).toFixed(3);
        const source = parsed.source || 'UNKNOWN';

        if (parsed.status === 'error') {
             console.error('loadAccounts error from proxy', parsed);
             return [];
        }

        const rows = (parsed.data || []);
        
        console.log(`%c[Transfer Tab] Tải nhóm ${sheet} | Ver: ${CACHE_VERSION} | Nguồn: ${source} | Time: ${duration}s`, "color: green; font-weight: bold;");

        const accounts = (rows || []).filter(r => (r.platform||'').toString().trim().toLowerCase()==='bybit' && r.api3 && r.secret3)
          .map(r => ({ name: r.name||'', api_key: r.api3, api_secret: r. secret3 }));
        
        cacheSheets[sheet] = accounts;
        return accounts;

    } catch (e) {
        console.error('loadAccounts proxy error', e);
        return [];
    }
  }

  function fillSelect(sel, opts, placeholder) {
    if (!sel) return;
    const oldVal = sel.value;
    let html = `<option value="">${placeholder}</option>`;
    opts.forEach(o => { html += `<option value="${o}">${o}</option>`; });
    sel.innerHTML = html;
    if(oldVal && opts.includes(oldVal)) sel.value = oldVal;
  }

  function fillAccounts(sel, list) {
    if (!sel) return;
    
    if (!list || list.length === 0) {
      sel.innerHTML = '<option value="">(Không có tài khoản)</option>';
      return;
    }

    let html = '<option value="">(Chọn tài khoản)</option>';
    list.forEach((a,i) => { html += `<option value="${i}">${a.name||'(no name)'}</option>`; });
    sel.innerHTML = html;
  }

  async function fetchSheets() {
    if (!SHEET_API) return [];
    
    const start = performance.now();
    try {
        const parsed = await callSheetProxy('?action=list_sheets');
        
        const end = performance.now();
        const duration = ((end - start) / 1000).toFixed(3);
        const source = parsed.source || 'UNKNOWN';

        if (parsed.status === 'error') {
            console.error('fetchSheets proxy error', parsed);
            return [];
        }

        const sheets = (parsed.sheets) || [];
        
        console.log(`%c[Transfer Tab] Tải list sheets | Ver: ${CACHE_VERSION} | Nguồn: ${source} | Time: ${duration}s`, "color: blue; font-weight: bold;");

        // ĐÃ CHỈNH SỬA REGEX TẠI ĐÂY ĐỂ HIỂN THỊ CẢ NHÓM SP + số VÀ USDT-VND
        return sheets.map(s => s.name||'').filter(n => /^(bb\d+|sp\d+|usdt-vnd)$/i.test(n)).filter(guardAllowed);
    } catch(e) {
        console.error('fetchSheets exception', e);
        return [];
    }
  }

  async function onGroupChange(selGroup, selAcc, keyEl, secEl, isSrc) {
    const sheet = selGroup.value;
    if (selAcc) selAcc.innerHTML = '<option value="">(Đang tải...)</option>';
    try {
      const accs = await loadAccounts(sheet);
      fillAccounts(selAcc, accs);
    } catch (err) {
      console.error('loadAccounts error', err);
      if (selAcc) selAcc.innerHTML = '<option value="">(Lỗi tải tài khoản)</option>';
    }
    if (keyEl) keyEl.value = '';
    if (secEl) secEl.value = '';
    if (isSrc) srcName = ''; else dstName = '';
    resetReady();
    updateTransferBtn();
  }

  // SỰ KIỆN CHO NÚT LÀM MỚI CHUNG
  if (els.refreshBtn) {
    els.refreshBtn.addEventListener('click', async function(e) {
      e.preventDefault();
      const btn = els.refreshBtn;
      const originalText = btn.innerHTML;
      btn.innerHTML = '⏳ Đang tải...';
      btn.disabled = true;
      
      CACHE_VERSION = Date.now();
      cacheSheets = {};

      try {
        const sheets = await fetchSheets();
        fillSelect(els.srcGroup, sheets, '(Chọn nhóm nguồn)');
        fillSelect(els.dstGroup, sheets, '(Chọn nhóm đích)');
        
        // Load lại group nếu trước đó đang chọn Group
        const srcSheet = els.srcGroup.value;
        if (srcSheet) {
          if (els.srcAcc) els.srcAcc.innerHTML = '<option value="">(Đang tải...)</option>';
          try {
            const accs = await loadAccounts(srcSheet); 
            fillAccounts(els.srcAcc, accs);
          } catch(e) {
            if (els.srcAcc) els.srcAcc.innerHTML = '<option value="">(Lỗi tải)</option>';
          }
        } else {
          if (els.srcAcc) fillAccounts(els.srcAcc, []);
        }

        const dstSheet = els.dstGroup.value;
        if (dstSheet) {
          if (els.dstAcc) els.dstAcc.innerHTML = '<option value="">(Đang tải...)</option>';
          try {
            const accs = await loadAccounts(dstSheet);
            fillAccounts(els.dstAcc, accs);
          } catch(e) {
            if (els.dstAcc) els.dstAcc.innerHTML = '<option value="">(Lỗi tải)</option>';
          }
        } else {
          if (els.dstAcc) fillAccounts(els.dstAcc, []);
        }
      } catch (err) {
        console.error(err);
      } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
        resetReady();
        updateTransferBtn();
      }
    });
  }

  function onAccChange(selGroup, selAcc, keyEl, secEl, isSrc) {
    const sheet = selGroup.value;
    const list = cacheSheets[sheet] || [];
    const idx = parseInt(selAcc. value, 10);
    const acc = list[idx];
    if (acc) {
      if (keyEl) keyEl.value = acc.api_key;
      if (secEl) secEl.value = acc.api_secret;
      if (isSrc) srcName = acc.name || ''; else dstName = acc.name || '';
    } else {
      if (isSrc) srcName = ''; else dstName = '';
    }
    resetReady();
    updateTransferBtn();
  }

  if (els.srcGroup) els.srcGroup.addEventListener('change', () => onGroupChange(els.srcGroup, els.srcAcc, els.keySrc, els.secSrc, true));
  if (els.dstGroup) els.dstGroup.addEventListener('change', () => onGroupChange(els.dstGroup, els.dstAcc, els.keyDst, els.secDst, false));

  if (els.srcAcc) els.srcAcc.addEventListener('change', () => onAccChange(els.srcGroup, els.srcAcc, els.keySrc, els.secSrc, true));
  if (els. dstAcc) els.dstAcc.addEventListener('change', () => onAccChange(els. dstGroup, els. dstAcc, els.keyDst, els.secDst, false));

  if (els.amount) {
    els.amount.addEventListener('input', validateAmount);
    els.amount.addEventListener('change', validateAmount);
    els.amount.addEventListener('blur', validateAmount);
  }

  if (els.maxBtn) {
    els.maxBtn.addEventListener('click', function(e) {
      e.preventDefault();
      handleMaxClick();
    });
  }

  if (els.checkBtn) els.checkBtn.addEventListener('click', function(e){
    e.preventDefault();
    checkBalances();
  });

  if (els.btn) els.btn.addEventListener('click', function(e){
    e.preventDefault();
    handleTransfer();
  });

  (async function init(){
    ensureWarningElement();
    
    const sheets = await fetchSheets();
    if (! sheets || sheets.length === 0) {
      if (els.srcGroup) els.srcGroup.innerHTML = '<option value="">(Không tải được danh sách)</option>';
      if (els.dstGroup) els.dstGroup.innerHTML = '<option value="">(Không tải được danh sách)</option>';
    } else {
      fillSelect(els.srcGroup, sheets, '(Chọn nhóm nguồn)');
      fillSelect(els.dstGroup, sheets, '(Chọn nhóm đích)');
    }
    resetReady();
    updateTransferBtn();
  })();
})();