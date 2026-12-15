    </div>
  </main>

  <footer class="site-footer">
    <div class="footer-inner">
      <div>
        <strong style="color: var(--text-primary);">Pustaka</strong>
        <span class="ms-2">Sistem Informasi Perpustakaan Berbasis Web (Tarif denda keterlambatan: <?= e(format_rupiah(FINE_RATE_PER_DAY)) ?>/hari)</span>
      </div>
      <div class="footer-links">
        <a href="<?= e(base_url('index.php')) ?>">Katalog Publik</a>
        <?php if (is_logged_in()): ?>
          <a href="<?= e(is_admin() ? base_url('admin/index.php') : base_url('member/index.php')) ?>">
            <?= is_admin() ? 'Panel Admin' : 'Peminjaman Saya' ?>
          </a>
          <form method="post" action="<?= e(base_url('logout.php')) ?>" class="m-0 d-inline-flex">
            <?= csrf_field() ?>
            <button type="submit" class="footer-link-btn">Keluar</button>
          </form>
        <?php else: ?>
          <a href="<?= e(base_url('login.php')) ?>">Masuk</a>
          <a href="<?= e(base_url('register.php')) ?>">Daftar Anggota</a>
        <?php endif; ?>
      </div>
    </div>
  </footer>

  <div class="modal fade" id="confirmActionModal" tabindex="-1" aria-labelledby="confirmActionTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title fs-5" id="confirmActionTitle">Konfirmasi Tindakan</h2>
          <button type="button" class="btn-close-pro" data-bs-dismiss="modal" aria-label="Tutup dialog">×</button>
        </div>
        <div class="modal-body">
          <p id="confirmActionMessage" class="mb-0"></p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-pro btn-pro-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn-pro btn-pro-danger" id="confirmActionSubmit">Ya, Lanjutkan</button>
        </div>
      </div>
    </div>
  </div>

  <div id="live-announcer" class="sr-only" aria-live="polite" aria-atomic="true"></div>

  <script src="<?= e(asset_url('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>" defer></script>
  <script src="<?= e(asset_url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
