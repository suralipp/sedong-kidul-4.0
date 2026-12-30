    </main>
    <footer class="footer">
      <span>Sistem Pengolahan &amp; Ekspor Data Kependudukan &bull; Desa <?= h($desa['nama_desa']) ?> (<?= h($desa['id_desa']) ?>)</span>
  
    </footer>
  </div>
</div>

<!-- Modal Konfirmasi Hapus -->
<div class="modal-backdrop" id="deleteModal" hidden>
  <div class="modal-card">
    <h3>Konfirmasi Hapus Data</h3>
    <p id="deleteModalText">Apakah Anda yakin ingin menghapus data penduduk ini? Tindakan ini tidak dapat dibatalkan.</p>
    <form method="post" action="action.php" id="deleteForm">
      <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="action" value="delete_one">
      <input type="hidden" name="nik" id="delNik">
      <input type="hidden" name="rt" id="delRt">
      <input type="hidden" name="return" id="delReturn" value="data.php">
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" onclick="closeDeleteModal()">Batal</button>
        <button type="submit" class="btn btn-danger">Ya, Hapus</button>
      </div>
    </form>
  </div>
</div>

<script src="assets/js/app.js"></script>
</body>
</html>
