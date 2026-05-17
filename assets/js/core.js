(function () {
  if (! window. BYBITCFG) return;
  const $ = (id) => document.getElementById(id);
  const parseJsonSafe = (text) => { try { return { ok: true, data:  JSON.parse(text) }; } catch (e) { return { ok: false, err: text }; } };

  const tabBtns = document.querySelectorAll('.bybit-tab-btn');
  const tabPanes = document.querySelectorAll('.bybit-tab-pane');

  // Hàm chuyển tab chính
  function switchTab(targetId, updateHash = true) {
    tabBtns.forEach(b => b.classList. remove('active'));
    tabPanes. forEach(p => p.classList.remove('active'));
    
    // Tìm button tương ứng và active
    const targetBtn = Array.from(tabBtns).find(b => b.dataset.target === targetId);
    if (targetBtn) targetBtn.classList.add('active');
    
    const target = document.getElementById(targetId);
    if (target) target.classList.add('active');

    // Cập nhật URL hash
    if (updateHash && targetId) {
      history.replaceState(null, '', '#' + targetId);
    }

    // Hide credentials card when on balance-only tab
    const cred = document.getElementById('bybit_credentials_card');
    if (cred) {
      if (targetId === 'bybit-tab-balance-only') cred.style.display = 'none';
      else cred.style.display = '';
    }

    // Hide fetch button on deposit/withdraw tab
    const fetchWrap = document.getElementById('bybit_fetch_wrap');
    if (fetchWrap) {
      if (targetId === 'bybit-tab-deposit-withdraw') fetchWrap.style.display = 'none';
      else fetchWrap. style.display = '';
    }
  }

  // Xử lý click tab
  tabBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      const targetId = btn. dataset.target;
      switchTab(targetId, true);
    });
  });

  // Xử lý subtab
  const subtabBtns = document.querySelectorAll('.bybit-subtab-btn');
  const subtabPanes = document.querySelectorAll('.bybit-subtab-pane');

  function switchSubtab(targetId, updateHash = true) {
    subtabBtns.forEach(b => b. classList.remove('active'));
    subtabPanes.forEach(p => p.classList.remove('active'));
    
    const targetBtn = Array. from(subtabBtns).find(b => b.dataset.subtarget === targetId);
    if (targetBtn) targetBtn.classList.add('active');
    
    const target = document. getElementById(targetId);
    if (target) target.classList.add('active');

    // Cập nhật URL hash (giữ cả main tab và subtab)
    if (updateHash && targetId) {
      const currentHash = window.location. hash.replace('#', '');
      const mainTab = currentHash. split('/')[0] || 'bybit-tab-balance-master';
      history.replaceState(null, '', '#' + mainTab + '/' + targetId);
    }
  }

  subtabBtns. forEach(btn => {
    btn.addEventListener('click', () => {
      const targetId = btn.dataset.subtarget;
      switchSubtab(targetId, true);
    });
  });

  // Khởi tạo từ URL hash khi tải trang
  function initFromHash() {
    const hash = window.location.hash.replace('#', '');
    if (!hash) return;

    const parts = hash.split('/');
    const mainTabId = parts[0];
    const subtabId = parts[1];

    // Chuyển đến main tab
    if (mainTabId) {
      const mainTabExists = document.getElementById(mainTabId);
      if (mainTabExists) {
        switchTab(mainTabId, false);
      }
    }

    // Chuyển đến subtab (nếu có)
    if (subtabId) {
      const subtabExists = document.getElementById(subtabId);
      if (subtabExists) {
        switchSubtab(subtabId, false);
      }
    }
  }

  // Lắng nghe sự kiện thay đổi hash (khi người dùng bấm back/forward)
  window.addEventListener('hashchange', function() {
    initFromHash();
  });

  // Khởi tạo khi trang load xong
  initFromHash();

  const DOM = {
    form: $('bybit-balance-form'),
    tform: $('bybit-transfer-form'),
    dform: $('bybit-deposit-form'),
    wform: $('bybit-withdraw-form'),
    keyInput: $('bybit_api_key'),
    secInput: $('bybit_api_secret'),
    btn: $('bybit_fetch_btn'),
    out: $('bybit_results'),
    resultsMulti: $('bybit_results_multi'),
    spinner: $('bybit_loading'),

    tBtn: $('bybit_transfer_btn'),
    tSpinner: $('bybit_transfer_loading'),
    tMsg: $('bybit_transfer_msg'),
    fromSel: $('bybit_from'),
    toSel: $('bybit_to'),
    swapBtn: $('bybit_swap_btn'),
    amtInput: $('bybit_amount'),
    tStartBtn: $('bybit_transfer_start_btn'),
    tStartSpin: $('bybit_transfer_start_loading'),
    tBlock: $('bybit_transfer_block'),

    dSpinner: $('bybit_deposit_loading'),
    dMsg: $('bybit_deposit_msg'),
    chainSelect: $('bybit_deposit_chain_select'),
    fetchChainsBtn: $('bybit_fetch_chains_btn'),
    hBtn: $('bybit_deposit_history_btn'),
    hSpin: $('bybit_deposit_history_loading'),
    hMsg: $('bybit_deposit_history_msg'),

    wBtn: $('bybit_withdraw_btn'),
    wSpinner: $('bybit_withdraw_loading'),
    wMsg:  $('bybit_withdraw_msg'),
    wChainSelect: $('bybit_withdraw_chain_select'),
    wChainField: $('bybit_withdraw_chain_field'),
    wAddrSelect: $('bybit_withdraw_addr_select'),
    wAddrMode: $('bybit_withdraw_addr_mode'),
    wTagInput: $('bybit_withdraw_tag'),
    wAmtInput: $('bybit_withdraw_amount'),
    wAcctSel: $('bybit_withdraw_account'),

    depositToggle: $('bybit_deposit_toggle'),
    withdrawToggle: $('bybit_withdraw_toggle'),
    depositPanel: $('bybit_deposit_panel'),
    withdrawPanel:  $('bybit_withdraw_panel'),
    withdrawLoader: $('bybit_withdraw_loader'),
    withdrawContent: $('bybit_withdraw_content'),

    whBtn: $('bybit_withdraw_history_btn'),
    whSpin: $('bybit_withdraw_history_loading'),
    whMsg: $('bybit_withdraw_history_msg'),

    // Multi-balance tab
    sheetGroupSel: $('bybit_sheet_group'),
    sheetFetchBtn: $('bybit_sheet_fetch_btn'),
    sheetLoading: $('bybit_sheet_loading'),
  };

  const STATUS = {
    idle: 'Tra cứu & kích hoạt chuyển tiền', loading: 'Đang tải.. .',
    Tidle: 'Chuyển tiền', Tloading: 'Đang chuyển.. .',
    Didle: 'Lấy địa chỉ', Dloading: 'Đang lấy...',
    Cidle: 'Cập nhật các mạng', Cloading: 'Đang tải...',
    Sidle: 'Bắt đầu chuyển tiền', Sloading: 'Đang tải số dư...',
    Widle: 'Rút tiền', Wloading: 'Đang rút...',
    Hidle: 'Xem lịch sử nạp', Hloading: 'Đang tải.. .',
    WHidle: 'Xem lịch sử rút', WHloading: 'Đang tải...'
  };

  const setLoading = (isLoading) => { if (! DOM.spinner || ! DOM.btn) return; DOM.spinner.style.display = isLoading ?  'inline-block' : 'none'; DOM.btn.disabled = isLoading; DOM.btn.textContent = isLoading ? STATUS.loading : STATUS. idle; };
  const setTLoading = (isLoading) => { if (!DOM.tSpinner || !DOM.tBtn) return; DOM.tSpinner.style.display = isLoading ?  'inline-block' : 'none'; DOM.tBtn.disabled = isLoading; DOM.tBtn.textContent = isLoading ? STATUS. Tloading : STATUS. Tidle; };
  const setDLoading = (isLoading) => { if (DOM.dSpinner) DOM.dSpinner.style.display = isLoading ? 'inline-block' : 'none'; };
  const setCLoading = (isLoading) => { if (! DOM.fetchChainsBtn) return; DOM.fetchChainsBtn. disabled = isLoading; DOM.fetchChainsBtn.textContent = isLoading ? STATUS.Cloading : STATUS. Cidle; };
  const setStartLoading = (isLoading) => { if (!DOM.tStartSpin || !DOM.tStartBtn) return; DOM.tStartSpin.style.display = isLoading ? 'inline-block' : 'none'; DOM.tStartBtn.disabled = isLoading; DOM.tStartBtn.textContent = isLoading ?  STATUS.Sloading : STATUS. Sidle; };
  const setWLoading = (isLoading) => { if (!DOM.wSpinner || !DOM.wBtn) return; DOM.wSpinner.style.display = isLoading ?  'inline-block' : 'none'; DOM.wBtn.disabled = isLoading; DOM.wBtn.textContent = isLoading ? STATUS. Wloading : STATUS.Widle; };
  const setHLoading = (isLoading) => { if (!DOM. hSpin || !DOM. hBtn) return; DOM.hSpin.style.display = isLoading ? 'inline-block' : 'none'; DOM.hBtn. disabled = isLoading; DOM.hBtn.textContent = isLoading ? STATUS. Hloading :  STATUS.Hidle; };
  const setWHLoading = (isLoading) => { if (!DOM. whSpin || !DOM.whBtn) return; DOM.whSpin.style.display = isLoading ?  'inline-block' : 'none'; DOM.whBtn.disabled = isLoading; DOM.whBtn.textContent = isLoading ? STATUS.WHloading :  STATUS.WHidle; };

  const opposite = (val) => val === 'UNIFIED' ? 'FUND' : 'UNIFIED';

  window. BybitCore = {
    $, DOM, parseJsonSafe,
    setLoading, setTLoading, setDLoading, setCLoading, setStartLoading, setWLoading, setHLoading, setWHLoading,
    opposite,
    switchTab,
    switchSubtab
  };
})();