(function () {
  'use strict';

  const announcer = document.getElementById('live-announcer');

  function announce(message) {
    if (!announcer) return;
    announcer.textContent = '';
    requestAnimationFrame(() => {
      announcer.textContent = message;
    });
  }

  // Theme switcher with persistence and accessible state sync.
  const themeBtn = document.getElementById('themeToggleBtn');
  const rootEl = document.documentElement;

  function syncThemeButton(theme) {
    if (!themeBtn) return;
    const isDark = theme === 'dark';
    themeBtn.setAttribute('aria-pressed', String(isDark));
    themeBtn.setAttribute('aria-label', isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap');
    const label = themeBtn.querySelector('.theme-toggle-text');
    const sunIcon = themeBtn.querySelector('[data-icon="sun"]');
    const moonIcon = themeBtn.querySelector('[data-icon="moon"]');
    if (label) label.textContent = isDark ? 'Terang' : 'Gelap';
    if (sunIcon) {
      if (isDark) sunIcon.removeAttribute('hidden');
      else sunIcon.setAttribute('hidden', '');
    }
    if (moonIcon) {
      if (isDark) moonIcon.setAttribute('hidden', '');
      else moonIcon.removeAttribute('hidden');
    }
  }

  syncThemeButton(rootEl.getAttribute('data-theme') || 'light');

  if (themeBtn) {
    themeBtn.addEventListener('click', () => {
      const next = rootEl.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      rootEl.setAttribute('data-theme', next);
      try {
        localStorage.setItem('pustaka_theme', next);
      } catch (err) {
        // Ignore storage errors in restricted browsing modes.
      }
      syncThemeButton(next);
      announce(next === 'dark' ? 'Mode gelap diaktifkan.' : 'Mode terang diaktifkan.');
    });
  }

  // Track vertical scroll so the floating glass pill navbar adapts over content.
  function syncScrollState() {
    document.body.classList.toggle('is-scrolled', window.scrollY > 18);
  }
  syncScrollState();
  window.addEventListener('scroll', syncScrollState, { passive: true });

  // One-shot scroll reveal animations respecting prefers-reduced-motion.
  const revealNodes = document.querySelectorAll('.reveal');
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  if (revealNodes.length > 0) {
    if (reduceMotion || typeof IntersectionObserver === 'undefined') {
      revealNodes.forEach((node) => node.classList.add('is-visible'));
    } else {
      const observer = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) {
              entry.target.classList.add('is-visible');
              observer.unobserve(entry.target);
            }
          });
        },
        { threshold: 0.08, rootMargin: '0px 0px -24px 0px' }
      );
      revealNodes.forEach((node) => observer.observe(node));
    }
  }

  // Password visibility toggles on login and register forms.
  document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const targetId = btn.getAttribute('data-toggle-password');
      const input = targetId ? document.getElementById(targetId) : null;
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Tutup' : 'Lihat';
      btn.setAttribute('aria-pressed', String(show));
      btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
  });

  // Mobile navigation drawer with Escape handling.
  const mobileBtn = document.getElementById('mobileMenuBtn');
  const mobileDrawer = document.getElementById('mobileDrawer');

  function closeMobileDrawer() {
    if (!mobileBtn || !mobileDrawer) return;
    mobileDrawer.hidden = true;
    mobileBtn.setAttribute('aria-expanded', 'false');
  }

  if (mobileBtn && mobileDrawer) {
    mobileBtn.addEventListener('click', () => {
      const open = mobileDrawer.hidden;
      mobileDrawer.hidden = !open;
      mobileBtn.setAttribute('aria-expanded', String(open));
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && !mobileDrawer.hidden) {
        closeMobileDrawer();
        mobileBtn.focus();
      }
    });
  }

  // Dismissible flash alert.
  document.querySelectorAll('[data-dismiss-flash]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const banner = btn.closest('.flash-banner');
      if (banner) banner.remove();
    });
  });

  // Catalog Grid / List view switcher with localStorage persistence.
  const catalogGrid = document.getElementById('catalogGrid');
  const viewButtons = document.querySelectorAll('[data-catalog-view]');

  function applyCatalogView(mode) {
    if (!catalogGrid) return;
    const isList = mode === 'list';
    catalogGrid.classList.toggle('is-list-view', isList);
    viewButtons.forEach((btn) => {
      const active = btn.getAttribute('data-catalog-view') === (isList ? 'list' : 'grid');
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-pressed', String(active));
    });
  }

  if (catalogGrid && viewButtons.length > 0) {
    let savedView = 'grid';
    try {
      savedView = localStorage.getItem('pustaka_view') || 'grid';
    } catch (e) {}
    applyCatalogView(savedView);

    viewButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const mode = btn.getAttribute('data-catalog-view') === 'list' ? 'list' : 'grid';
        applyCatalogView(mode);
        try {
          localStorage.setItem('pustaka_view', mode);
        } catch (e) {}
        announce(mode === 'list' ? 'Tampilan katalog diubah ke daftar.' : 'Tampilan katalog diubah ke grid.');
      });
    });
  }

  // Live catalog search, sort, and filter on index.php.
  const catalogForm = document.getElementById('catalogFilterForm');
  const catalogState = document.getElementById('catalogState');
  const catalogCount = document.getElementById('catalogResultCount');
  const categorySelect = document.getElementById('categoryFilter');
  const shelfButtons = document.querySelectorAll('[data-shelf-category]');

  function syncShelfSelection(selectedId) {
    shelfButtons.forEach((btn) => {
      const active = Number(btn.getAttribute('data-shelf-category')) === Number(selectedId);
      btn.classList.toggle('is-selected', active);
      btn.setAttribute('aria-pressed', String(active));
    });
  }

  function escapeHtml(text) {
    return String(text == null ? '' : text)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  const catalogBooksById = new Map();

  function renderCatalogState(kind, title, desc, actionLabel, onAction) {
    if (!catalogState || !catalogGrid) return;
    catalogGrid.hidden = true;
    catalogState.hidden = false;
    catalogState.innerHTML = `
      <div class="state-box" role="${kind === 'error' ? 'alert' : 'status'}">
        <p class="state-title">${escapeHtml(title)}</p>
        <p class="state-desc">${escapeHtml(desc)}</p>
        ${actionLabel ? `<button type="button" class="btn-pro btn-pro-secondary" id="catalogStateAction">${escapeHtml(actionLabel)}</button>` : ''}
      </div>
    `;
    if (actionLabel && typeof onAction === 'function') {
      const actionBtn = document.getElementById('catalogStateAction');
      if (actionBtn) actionBtn.addEventListener('click', onAction);
    }
  }

  function renderCatalogCards(books, canBorrow, csrfToken, borrowUrl) {
    if (!catalogGrid || !catalogState) return;
    catalogState.hidden = true;
    catalogGrid.hidden = false;
    catalogBooksById.clear();

    catalogGrid.innerHTML = books.map((book) => {
      catalogBooksById.set(String(book.id), book);
      const available = Number(book.stok_tersedia) > 0;
      const statusClass = available ? 'status-ok' : 'status-danger';
      const statusText = available
        ? `Tersedia (${book.stok_tersedia}/${book.stok_total})`
        : `Habis (0/${book.stok_total})`;
      const tone = ((Number(book.category_id) - 1) % 6) + 1;

      return `
        <article class="book-card">
          <div class="book-cover-band" data-tone="${tone}">
            <div class="book-card-head">
              <span class="mono-code">${escapeHtml(book.kode_buku)}</span>
              <span class="status-tag ${statusClass}">${escapeHtml(statusText)}</span>
            </div>
            <div>
              <h3 class="book-title">${escapeHtml(book.judul)}</h3>
              <p class="book-author">${escapeHtml(book.penulis)}</p>
            </div>
          </div>
          <div class="book-card-body">
            <dl class="book-specs">
              <div><dt>Kategori</dt><dd>${escapeHtml(book.nama_kategori)}</dd></div>
              <div><dt>Lokasi Rak</dt><dd>${escapeHtml(book.lokasi_rak)}</dd></div>
              <div><dt>Penerbit</dt><dd>${escapeHtml(book.penerbit)}</dd></div>
              <div><dt>Tahun</dt><dd>${escapeHtml(book.tahun_terbit)}</dd></div>
            </dl>
            <div class="book-card-foot">
              <span class="mono-code">ISBN ${escapeHtml(book.isbn)}</span>
              <div class="d-flex gap-2">
                <button
                  type="button"
                  class="btn-pro btn-pro-secondary btn-pro-sm"
                  data-open-book-detail
                  data-book-id="${escapeHtml(book.id)}"
                >Detail</button>
                ${canBorrow && available ? `
                  <form method="post" action="${escapeHtml(borrowUrl)}" class="m-0">
                    <input type="hidden" name="csrf_token" value="${escapeHtml(csrfToken)}">
                    <input type="hidden" name="book_id" value="${escapeHtml(book.id)}">
                    <button type="submit" class="btn-pro btn-pro-primary btn-pro-sm">Pinjam</button>
                  </form>
                ` : ''}
              </div>
            </div>
          </div>
        </article>
      `;
    }).join('');

    bindBookDetailButtons();
  }

  let fetchController = null;

  async function loadCatalog() {
    if (!catalogForm || !catalogGrid) return;
    const apiUrl = catalogForm.getAttribute('data-api-url');
    if (!apiUrl) return;

    if (fetchController) fetchController.abort();
    fetchController = new AbortController();

    const params = new URLSearchParams(new FormData(catalogForm));
    syncShelfSelection(params.get('category_id') || 0);

    renderCatalogState(
      'loading',
      'Memuat katalog buku...',
      'Sedang mengambil data koleksi terbaru dari database perpustakaan.'
    );

    try {
      const response = await fetch(`${apiUrl}?${params.toString()}`, {
        signal: fetchController.signal,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }
      const payload = await response.json();
      if (!payload.ok) {
        throw new Error(payload.error || 'Respons server tidak valid.');
      }

      const books = payload.data || [];
      if (catalogCount) {
        catalogCount.textContent = `Menampilkan ${books.length} judul buku`;
      }

      if (books.length === 0) {
        renderCatalogState(
          'empty',
          'Tidak ada buku yang cocok',
          'Coba ubah kata kunci pencarian, kategori, atau filter ketersediaan stok.',
          'Reset filter',
          () => {
            catalogForm.reset();
            loadCatalog();
          }
        );
        announce('Tidak ada buku yang cocok dengan filter.');
        return;
      }

      const canBorrow = catalogGrid.getAttribute('data-can-borrow') === '1';
      const csrfToken = catalogGrid.getAttribute('data-csrf') || '';
      const borrowUrl = catalogGrid.getAttribute('data-borrow-url') || '';
      renderCatalogCards(books, canBorrow, csrfToken, borrowUrl);
      announce(`Menampilkan ${books.length} judul buku.`);
    } catch (err) {
      if (err.name === 'AbortError') return;
      renderCatalogState(
        'error',
        'Gagal memuat katalog',
        'Koneksi ke server atau database sedang terganggu. Periksa layanan MySQL lalu coba kembali.',
        'Coba lagi',
        loadCatalog
      );
      announce('Gagal memuat katalog buku.');
    }
  }

  if (catalogForm) {
    let debounceTimer = null;
    catalogForm.addEventListener('submit', (event) => {
      event.preventDefault();
      loadCatalog();
    });

    const searchInput = catalogForm.querySelector('input[name="q"]');
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(loadCatalog, 220);
      });
    }

    catalogForm.querySelectorAll('select').forEach((select) => {
      select.addEventListener('change', loadCatalog);
    });

    const resetBtn = document.getElementById('catalogResetBtn');
    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        catalogForm.reset();
        const heroInput = document.getElementById('heroQuickSearchInput');
        if (heroInput) heroInput.value = '';
        loadCatalog();
      });
    }
  }

  // Hero quick search forwards query to live catalog filter and scrolls to results.
  const heroSearchForm = document.getElementById('heroQuickSearchForm');
  const heroSearchInput = document.getElementById('heroQuickSearchInput');
  const catalogSection = document.getElementById('katalog-koleksi');

  if (heroSearchForm && heroSearchInput && catalogForm) {
    heroSearchForm.addEventListener('submit', (event) => {
      event.preventDefault();
      const targetInput = document.getElementById('searchQuery');
      if (targetInput) {
        targetInput.value = heroSearchInput.value.trim();
      }
      loadCatalog();
      if (catalogSection) {
        catalogSection.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth' });
      }
    });
  }

  // Interactive category shelf cards filter catalog and jump to results.
  shelfButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      const catId = btn.getAttribute('data-shelf-category') || '0';
      if (categorySelect) {
        const nextVal = categorySelect.value === catId ? '0' : catId;
        categorySelect.value = nextVal;
      }
      loadCatalog();
      if (catalogSection) {
        catalogSection.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth' });
      }
    });
  });

  // Book detail modal binding.
  function bindBookDetailButtons() {
    const modalEl = document.getElementById('bookDetailModal');
    if (!modalEl || typeof bootstrap === 'undefined') return;

    document.querySelectorAll('[data-open-book-detail]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const bookId = btn.getAttribute('data-book-id');
        let book = bookId ? catalogBooksById.get(bookId) : null;
        if (!book) {
          const raw = btn.getAttribute('data-book');
          if (!raw) return;
          try {
            book = JSON.parse(raw);
          } catch (e) {
            return;
          }
        }

        const setText = (id, value) => {
          const el = document.getElementById(id);
          if (el) el.textContent = value || '-';
        };

        setText('detailBookTitle', book.judul);
        setText('detailBookCode', `${book.kode_buku} / ${book.lokasi_rak}`);
        setText('detailBookAuthor', book.penulis);
        setText('detailBookPublisher', `${book.penerbit} (${book.tahun_terbit})`);
        setText('detailBookIsbn', book.isbn);
        setText('detailBookCategory', book.nama_kategori);
        setText('detailBookStock', `${book.stok_tersedia} tersedia dari ${book.stok_total} eksemplar`);
        setText('detailBookDesc', book.deskripsi || 'Belum ada ringkasan deskripsi untuk judul ini.');

        const borrowInput = document.getElementById('detailBorrowBookId');
        const borrowForm = document.getElementById('detailBorrowForm');
        if (borrowInput && borrowForm) {
          borrowInput.value = book.id;
          borrowForm.hidden = Number(book.stok_tersedia) <= 0;
        }

        bootstrap.Modal.getOrCreateInstance(modalEl).show();
      });
    });
  }

  bindBookDetailButtons();

  // Populate edit book modal from table row data.
  document.querySelectorAll('[data-edit-book]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const book = JSON.parse(btn.getAttribute('data-edit-book') || '{}');
      const map = {
        edit_book_id: book.id,
        edit_kode_buku: book.kode_buku,
        edit_isbn: book.isbn,
        edit_judul: book.judul,
        edit_penulis: book.penulis,
        edit_penerbit: book.penerbit,
        edit_tahun_terbit: book.tahun_terbit,
        edit_category_id: book.category_id,
        edit_lokasi_rak: book.lokasi_rak,
        edit_stok_total: book.stok_total,
        edit_stok_tersedia: book.stok_tersedia,
        edit_deskripsi: book.deskripsi || '',
      };
      Object.entries(map).forEach(([id, val]) => {
        const el = document.getElementById(id);
        if (el) el.value = val ?? '';
      });
    });
  });

  // Populate edit user modal from table row data.
  document.querySelectorAll('[data-edit-user]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const user = JSON.parse(btn.getAttribute('data-edit-user') || '{}');
      const map = {
        edit_user_id: user.id,
        edit_username: user.username,
        edit_nama_lengkap: user.nama_lengkap,
        edit_email: user.email,
        edit_role: user.role,
        edit_status: user.status,
        edit_telepon: user.telepon || '',
        edit_alamat: user.alamat || '',
      };
      Object.entries(map).forEach(([id, val]) => {
        const el = document.getElementById(id);
        if (el) el.value = val ?? '';
      });
    });
  });

  // Populate return-book modal and compute live late fine estimate.
  const returnDateInput = document.getElementById('return_tanggal_kembali');
  const returnDueHidden = document.getElementById('return_due_date');
  const returnFinePreview = document.getElementById('returnFinePreview');

  function updateReturnFinePreview() {
    if (!returnDateInput || !returnDueHidden || !returnFinePreview) return;
    const dueStr = returnDueHidden.value;
    const retStr = returnDateInput.value;
    if (!dueStr || !retStr) return;

    const due = new Date(`${dueStr}T00:00:00`);
    const ret = new Date(`${retStr}T00:00:00`);
    const diffDays = Math.max(0, Math.round((ret - due) / 86400000));
    const fine = diffDays * 2000;

    if (diffDays === 0) {
      returnFinePreview.textContent = 'Tepat waktu: tidak ada denda keterlambatan (Rp 0).';
    } else {
      returnFinePreview.textContent = `Terlambat ${diffDays} hari: denda otomatis Rp ${fine.toLocaleString('id-ID')} (Rp 2.000/hari).`;
    }
  }

  if (returnDateInput) {
    returnDateInput.addEventListener('change', updateReturnFinePreview);
  }

  document.querySelectorAll('[data-return-borrowing]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const row = JSON.parse(btn.getAttribute('data-return-borrowing') || '{}');
      const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.value = val ?? '';
      };
      const setText = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val ?? '-';
      };

      setVal('return_borrowing_id', row.id);
      setVal('return_due_date', row.tanggal_jatuh_tempo);
      setText('returnSummaryCode', row.kode_transaksi);
      setText('returnSummaryBook', row.judul);
      setText('returnSummaryMember', `${row.nama_lengkap} (${row.kode_anggota})`);
      setText('returnSummaryDue', row.tanggal_jatuh_tempo);
      updateReturnFinePreview();
    });
  });

  // Accessible confirmation dialog for destructive form submissions.
  const confirmModalEl = document.getElementById('confirmActionModal');
  const confirmMessageEl = document.getElementById('confirmActionMessage');
  const confirmSubmitBtn = document.getElementById('confirmActionSubmit');
  let pendingForm = null;

  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (form.dataset.confirmed === '1') return;
      event.preventDefault();
      const msg = form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';

      if (confirmModalEl && confirmMessageEl && confirmSubmitBtn && typeof bootstrap !== 'undefined') {
        pendingForm = form;
        confirmMessageEl.textContent = msg;
        bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
      } else if (window.confirm(msg)) {
        form.dataset.confirmed = '1';
        form.submit();
      }
    });
  });

  if (confirmSubmitBtn && confirmModalEl) {
    confirmSubmitBtn.addEventListener('click', () => {
      if (!pendingForm) return;
      pendingForm.dataset.confirmed = '1';
      bootstrap.Modal.getOrCreateInstance(confirmModalEl).hide();
      pendingForm.submit();
    });
  }

  // Print button binding (CSP-compliant, no inline onclick).
  document.querySelectorAll('[data-print-page]').forEach((btn) => {
    btn.addEventListener('click', () => window.print());
  });

  // Client-side form validation with accessible error summaries.
  document.querySelectorAll('form[data-validate]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      let firstInvalid = null;
      form.querySelectorAll('[required]').forEach((field) => {
        const valid = field.checkValidity();
        field.setAttribute('aria-invalid', valid ? 'false' : 'true');
        const errId = `${field.id}-client-error`;
        let errEl = document.getElementById(errId);

        if (!valid) {
          if (!firstInvalid) firstInvalid = field;
          if (!errEl && field.id) {
            errEl = document.createElement('p');
            errEl.id = errId;
            errEl.className = 'field-error';
            errEl.setAttribute('role', 'alert');
            const anchor = field.closest('.password-field') || field;
            anchor.insertAdjacentElement('afterend', errEl);
          }
          if (errEl) {
            errEl.textContent = field.validationMessage || 'Kolom ini wajib diisi dengan benar.';
          }
        } else if (errEl) {
          errEl.remove();
        }
      });

      if (firstInvalid) {
        event.preventDefault();
        firstInvalid.focus();
      }
    });
  });
})();
