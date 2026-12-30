// Mobile sidebar toggle
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('sidebarOverlay');

if (menuToggle && sidebar && overlay) {
  const closeMenu = () => {
    sidebar.classList.remove('open');
    overlay.classList.remove('open');
  };
  menuToggle.addEventListener('click', () => {
    sidebar.classList.toggle('open');
    overlay.classList.toggle('open');
  });
  overlay.addEventListener('click', closeMenu);
}

// Delete modal helpers
function confirmDelete(nik, rt, nama, returnUrl) {
  const modal = document.getElementById('deleteModal');
  if (!modal) return;
  document.getElementById('delNik').value = nik;
  document.getElementById('delRt').value = rt;
  document.getElementById('delReturn').value = returnUrl || 'data.php';
  const displayName = nama ? nama : '(Tanpa Nama)';
  const displayNik = nik ? nik : '(NIK Kosong)';
  document.getElementById('deleteModalText').textContent =
    `Hapus data penduduk "${displayName}" (NIK: ${displayNik}, RT ID: ${rt})? Tindakan ini akan menghapus data dari database sedongkidul.`;
  modal.hidden = false;
}

function closeDeleteModal() {
  const modal = document.getElementById('deleteModal');
  if (modal) modal.hidden = true;
}

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') closeDeleteModal();
});

// Age preset buttons
document.querySelectorAll('[data-age-min]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const minEl = document.querySelector('[name="umur_min"]');
    const maxEl = document.querySelector('[name="umur_max"]');
    if (minEl) minEl.value = btn.getAttribute('data-age-min') || '';
    if (maxEl) maxEl.value = btn.getAttribute('data-age-max') || '';
  });
});

// Cascading Dusun -> RW -> RT dropdowns
function initWilayahCascade(data) {
  const dusunSel = document.getElementById('selectDusun');
  const rwSel = document.getElementById('selectRw');
  const rtSel = document.getElementById('selectRt');
  if (!dusunSel || !rwSel || !rtSel || !data) return;

  const populateRw = (selectedRw) => {
    const dusunId = dusunSel.value;
    const isFilter = rwSel.dataset.allowEmpty === '1';
    rwSel.innerHTML = '';
    if (isFilter) {
      rwSel.append(new Option('Semua RW', ''));
    } else {
      rwSel.append(new Option('-- Pilih RW --', ''));
    }
    data.rw
      .filter((r) => !dusunId || String(r.id_dusun) === String(dusunId))
      .forEach((r) => {
        const opt = new Option(`RW ${r.nama}`, r.id);
        if (String(r.id) === String(selectedRw)) opt.selected = true;
        rwSel.append(opt);
      });
  };

  const populateRt = (selectedRt) => {
    const rwId = rwSel.value;
    const dusunId = dusunSel.value;
    const isFilter = rtSel.dataset.allowEmpty === '1';
    rtSel.innerHTML = '';
    if (isFilter) {
      rtSel.append(new Option('Semua RT', ''));
    } else {
      rtSel.append(new Option('-- Pilih RT --', ''));
    }
    const allowedRwIds = new Set(
      data.rw
        .filter((r) => !dusunId || String(r.id_dusun) === String(dusunId))
        .map((r) => String(r.id))
    );
    data.rt
      .filter((t) => {
        if (rwId) return String(t.id_rw) === String(rwId);
        if (dusunId) return allowedRwIds.has(String(t.id_rw));
        return true;
      })
      .forEach((t) => {
        const opt = new Option(`RT ${t.nama}`, t.id);
        if (String(t.id) === String(selectedRt)) opt.selected = true;
        rtSel.append(opt);
      });
  };

  const initRw = rwSel.dataset.selected || '';
  const initRt = rtSel.dataset.selected || '';
  populateRw(initRw);
  populateRt(initRt);

  dusunSel.addEventListener('change', () => {
    populateRw('');
    populateRt('');
  });
  rwSel.addEventListener('change', () => {
    populateRt('');
  });
}

// Dynamic custom age bracket rows (rekap.php)
function addBracketRow(containerId) {
  const wrap = document.getElementById(containerId);
  if (!wrap) return;
  const row = document.createElement('div');
  row.className = 'bracket-row';
  row.innerHTML = `
    <input type="text" name="b_label[]" class="form-control" placeholder="Label, mis. Produktif">
    <input type="number" name="b_min[]" class="form-control" min="0" max="150" placeholder="Min">
    <input type="number" name="b_max[]" class="form-control" min="0" max="150" placeholder="Max">
    <button type="button" class="btn btn-danger-outline btn-sm" onclick="this.parentElement.remove()">&times;</button>
  `;
  wrap.appendChild(row);
}

// Auto-fill Kepala Keluarga NIK on input form
const hubunganSel = document.getElementById('inputHubungan');
const nikInput = document.getElementById('inputNik');
const kkNikInput = document.getElementById('inputIdKk');
if (hubunganSel && nikInput && kkNikInput) {
  const syncKk = () => {
    if (hubunganSel.value === '1' && !kkNikInput.dataset.manual) {
      kkNikInput.value = nikInput.value;
    }
  };
  hubunganSel.addEventListener('change', syncKk);
  nikInput.addEventListener('input', syncKk);
  kkNikInput.addEventListener('input', () => {
    kkNikInput.dataset.manual = kkNikInput.value ? '1' : '';
  });
}

// Select all checkboxes (duplikat.php)
const selectAllDup = document.getElementById('selectAllDup');
if (selectAllDup) {
  selectAllDup.addEventListener('change', () => {
    document.querySelectorAll('.dup-check').forEach((cb) => {
      cb.checked = selectAllDup.checked;
    });
  });
}
