<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config.php';
require_once BASE_PATH . 'database/db.php';
require_once __DIR__ . '/auth_mini.php';

$pageTitle = 'Keuangan';

// ============================================================
// KONFIGURASI PAGINASI
// ============================================================
$limit = 30;
$isHtmx = isset($_SERVER['HTTP_HX_REQUEST']);

// ============================================================
// HANDLE HTMX GET (PAGINASI)
// ============================================================
if ($isHtmx && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $page   = max(1, intval($_GET['page'] ?? 1));
    $offset = ($page - 1) * $limit;

    $stmtCount  = $pdo->query("SELECT COUNT(*) FROM transaksi");
    $totalRows  = (int) $stmtCount->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $limit));

    if ($page > $totalPages) {
        $page   = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    $stmtTx = $pdo->prepare("
        SELECT id, tanggal, tipe, kategori, nominal, saldo_akhir, keterangan 
        FROM transaksi 
        ORDER BY tanggal DESC, id DESC 
        LIMIT ? OFFSET ?
    ");
    $stmtTx->bindValue(1, $limit, PDO::PARAM_INT);
    $stmtTx->bindValue(2, $offset, PDO::PARAM_INT);
    $stmtTx->execute();
    $transaksi = $stmtTx->fetchAll(PDO::FETCH_ASSOC);

    $stmtCurrentSaldo = $pdo->query("
        SELECT saldo_akhir FROM transaksi 
        ORDER BY tanggal DESC, id DESC LIMIT 1
    ");
    $currentSaldoRow  = $stmtCurrentSaldo->fetch(PDO::FETCH_ASSOC);
    $saldoKas         = $currentSaldoRow ? floatval($currentSaldoRow['saldo_akhir']) : 0;

    $pagination = [
        'total_items'  => $totalRows,
        'total_pages'  => $totalPages,
        'current_page' => $page,
        'per_page'     => $limit,
        'from'         => $totalRows > 0 ? $offset + 1 : 0,
        'to'           => min($offset + $limit, $totalRows),
    ];

    renderAreaKeuangan($saldoKas, $transaksi, $pagination);
    exit;
}

// ============================================================
// PROSES SIMPAN TRANSAKSI (POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipe       = ($_POST['tipe'] ?? 'masuk') === 'keluar' ? 'keluar' : 'masuk';
    $tanggal    = !empty($_POST['tanggal']) ? $_POST['tanggal'] : date('Y-m-d H:i:s');
    $kategori   = trim($_POST['kategori_layanan'] ?? '');

    $rawNominal = str_replace('.', '', $_POST['nominal'] ?? '0');
    $nominal    = floatval($rawNominal);
    $keterangan = trim($_POST['keterangan'] ?? '');

    $errorMsg   = '';
    $successMsg = '';

    if ($nominal > 0 && !empty($kategori)) {
        $stmtLast = $pdo->query("
            SELECT saldo_akhir FROM transaksi 
            ORDER BY tanggal DESC, id DESC LIMIT 1
        ");
        $lastRow  = $stmtLast->fetch(PDO::FETCH_ASSOC);
        $saldoTerakhir = $lastRow ? floatval($lastRow['saldo_akhir']) : 0;

        if ($tipe === 'masuk') {
            $saldoAkhirBaru = $saldoTerakhir + $nominal;
        } else {
            if ($nominal > $saldoTerakhir) {
                $errorMsg = "Gagal: Nominal keluar (" . formatRupiah($nominal) . ") melebihi saldo (" . formatRupiah($saldoTerakhir) . ")!";
            } else {
                $saldoAkhirBaru = $saldoTerakhir - $nominal;
            }
        }

        if (empty($errorMsg)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO transaksi (tanggal, tipe, kategori, nominal, saldo_akhir, keterangan) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$tanggal, $tipe, $kategori, $nominal, $saldoAkhirBaru, $keterangan]);
                $successMsg = "Transaksi berhasil disimpan!";
            } catch (PDOException $e) {
                $errorMsg = "Gagal menyimpan transaksi: " . $e->getMessage();
            }
        }
    } else {
        $errorMsg = "Kategori dan Nominal wajib diisi dengan benar!";
    }

    // A. HTMX POST
    if ($isHtmx) {
        $page = 1;
        $offset = 0;

        $stmtTx = $pdo->prepare("
            SELECT id, tanggal, tipe, kategori, nominal, saldo_akhir, keterangan 
            FROM transaksi 
            ORDER BY tanggal DESC, id DESC 
            LIMIT ? OFFSET ?
        ");
        $stmtTx->bindValue(1, $limit, PDO::PARAM_INT);
        $stmtTx->bindValue(2, $offset, PDO::PARAM_INT);
        $stmtTx->execute();
        $transaksi = $stmtTx->fetchAll(PDO::FETCH_ASSOC);

        $stmtCurrentSaldo = $pdo->query("
            SELECT saldo_akhir FROM transaksi 
            ORDER BY tanggal DESC, id DESC LIMIT 1
        ");
        $currentSaldoRow  = $stmtCurrentSaldo->fetch(PDO::FETCH_ASSOC);
        $saldoKas         = $currentSaldoRow ? floatval($currentSaldoRow['saldo_akhir']) : 0;

        $stmtCount  = $pdo->query("SELECT COUNT(*) FROM transaksi");
        $totalRows  = (int) $stmtCount->fetchColumn();
        $totalPages = max(1, (int) ceil($totalRows / $limit));

        $pagination = [
            'total_items'  => $totalRows,
            'total_pages'  => $totalPages,
            'current_page' => 1,
            'per_page'     => $limit,
            'from'         => $totalRows > 0 ? 1 : 0,
            'to'           => min($limit, $totalRows),
        ];

        if (!empty($errorMsg)) {
            http_response_code(422);
            header('HX-Trigger: ' . json_encode(['showToast' => ['icon' => 'error', 'title' => $errorMsg]]));
        } elseif (!empty($successMsg)) {
            header('HX-Trigger: ' . json_encode(['showToast' => ['icon' => 'success', 'title' => $successMsg]]));
        }

        renderAreaKeuangan($saldoKas, $transaksi, $pagination);
        exit;
    }

    // B. Fallback PRG
    if (!empty($successMsg)) $_SESSION['toast_success'] = $successMsg;
    if (!empty($errorMsg))   $_SESSION['toast_error']   = $errorMsg;

    header("Location: " . BASE_URL . "keuangan/");
    exit;
}

// ============================================================
// GET BIASA
// ============================================================
$page   = max(1, intval($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$stmtCount  = $pdo->query("SELECT COUNT(*) FROM transaksi");
$totalRows  = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $limit));

if ($page > $totalPages) {
    $page   = $totalPages;
    $offset = ($page - 1) * $limit;
}

$stmtTx = $pdo->prepare("
    SELECT id, tanggal, tipe, kategori, nominal, saldo_akhir, keterangan 
    FROM transaksi 
    ORDER BY tanggal DESC, id DESC 
    LIMIT ? OFFSET ?
");
$stmtTx->bindValue(1, $limit, PDO::PARAM_INT);
$stmtTx->bindValue(2, $offset, PDO::PARAM_INT);
$stmtTx->execute();
$transaksi = $stmtTx->fetchAll(PDO::FETCH_ASSOC);

$stmtCurrentSaldo = $pdo->query("
    SELECT saldo_akhir FROM transaksi 
    ORDER BY tanggal DESC, id DESC LIMIT 1
");
$currentSaldoRow  = $stmtCurrentSaldo->fetch(PDO::FETCH_ASSOC);
$saldoKas         = $currentSaldoRow ? floatval($currentSaldoRow['saldo_akhir']) : 0;

$pagination = [
    'total_items'  => $totalRows,
    'total_pages'  => $totalPages,
    'current_page' => $page,
    'per_page'     => $limit,
    'from'         => $totalRows > 0 ? $offset + 1 : 0,
    'to'           => min($offset + $limit, $totalRows),
];

require_once BASE_PATH . 'partials/header.php';
?>

<style>
.form-keuangan .form-label { font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem; }
.form-keuangan .form-control,
.form-keuangan .form-select { font-size: 0.9rem; }
.form-keuangan .btn-toggle-arah .btn { font-size: 0.85rem; padding: 0.35rem 0.75rem; }
</style>

<main class="container my-4 flex-grow-1">
  <div class="row">
    <!-- FORM INPUT -->
    <div class="col-lg-4 mb-4">
      <div class="card shadow-sm border-0 p-3">
        <h5 class="card-title mb-3 fw-bold">
          <i class="bi bi-wallet2 me-2 text-success"></i>Input Transaksi
        </h5>

        <form class="form-keuangan"
              hx-post="<?= BASE_URL; ?>keuangan/index.php"
              hx-target="#area-keuangan"
              hx-swap="outerHTML"
              hx-on::after-request="if(event.detail.successful && event.detail.xhr.status < 400) { this.reset(); setBrowserDate(); updateKategoriOptions(); }">

          <div class="mb-3">
            <label class="form-label d-block">Arah Transaksi</label>
            <div class="btn-group w-100 btn-toggle-arah" role="group">
              <input type="radio" class="btn-check" name="tipe" id="tipeMasuk" value="masuk" checked onchange="updateKategoriOptions()">
              <label class="btn btn-outline-success" for="tipeMasuk">
                <i class="bi bi-arrow-down-circle me-1"></i> Masuk
              </label>

              <input type="radio" class="btn-check" name="tipe" id="tipeKeluar" value="keluar" onchange="updateKategoriOptions()">
              <label class="btn btn-outline-danger" for="tipeKeluar">
                <i class="bi bi-arrow-up-circle me-1"></i> Keluar
              </label>
            </div>
          </div>

          <input type="hidden" id="inputTanggal" name="tanggal" value="">

          <div class="mb-3">
            <label class="form-label">Kategori Layanan</label>
            <select name="kategori_layanan" id="kategoriLayanan" class="form-select" required></select>
          </div>

          <div class="mb-3">
            <label class="form-label">Keterangan / Nama Layanan</label>
            <input type="text" id="inputKeterangan" name="keterangan" class="form-control"
                   placeholder="Contoh: Transfer BRI a/n Budi / Beli stok gula" required autocomplete="off">
          </div>

          <div class="mb-3">
            <label class="form-label">Nominal / Total Biaya (Rp)</label>
            <div class="input-group">
              <span class="input-group-text fw-bold">Rp</span>
              <input type="text" id="inputNominal" name="nominal"
                     class="form-control fw-bold text-end" placeholder="0"
                     oninput="formatInputRupiahJS(this)" required autocomplete="off">
            </div>
          </div>

          <button type="submit" class="btn btn-success w-100 fw-bold d-flex align-items-center justify-content-center gap-2">
            <i class="bi bi-save"></i>
            <span>Simpan Transaksi</span>
            <div class="spinner-border spinner-border-sm htmx-indicator" role="status">
              <span class="visually-hidden">Loading...</span>
            </div>
          </button>
        </form>
      </div>
    </div>

    <!-- AREA RIWAYAT -->
    <div class="col-lg-8">
      <?php renderAreaKeuangan($saldoKas, $transaksi, $pagination); ?>
    </div>
  </div>
</main>

<!-- MODAL PIN -->
<div class="modal fade" id="modalPinKeuangan" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-warning text-dark py-2">
        <h6 class="modal-title fw-bold"><i class="bi bi-shield-lock me-2"></i>Akses Terkunci</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-3">
        <p class="small text-muted mb-2">Masukkan PIN untuk koreksi saldo. Berlaku 15 menit.</p>
        <input type="password" id="inputPinKeuangan" class="form-control form-control-lg text-center font-monospace"
               placeholder="••••••" maxlength="20" autocomplete="off"
               onkeydown="if(event.key==='Enter') submitPinKeuangan();">
        <div id="alertPinKeuangan" class="mt-2"></div>
        <button type="button" class="btn btn-warning w-100 fw-bold mt-3" onclick="submitPinKeuangan()">
          <i class="bi bi-unlock me-1"></i> Buka Akses
        </button>
      </div>
    </div>
  </div>
</div>

<!-- MODAL KOREKSI SALDO -->
<div class="modal fade" id="modalKoreksiSaldo" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-warning text-dark py-2">
        <h6 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Koreksi Saldo Kas</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-3">
        <div class="alert alert-info py-2 small mb-3">
          <i class="bi bi-info-circle me-1"></i>
          Koreksi akan menambah baris <strong>"Koreksi Saldo"</strong> di riwayat. Riwayat lama tidak berubah.
        </div>
        <div class="mb-2">
          <label class="form-label small fw-bold">Saldo Sekarang</label>
          <input type="text" id="koreksiSaldoSekarang" class="form-control form-control-sm font-monospace bg-light" readonly>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-bold">Saldo Baru (Rp)</label>
          <div class="input-group input-group-sm">
            <span class="input-group-text">Rp</span>
            <input type="text" id="koreksiSaldoBaru" class="form-control form-control-sm text-end font-monospace fw-bold"
                   placeholder="0" oninput="formatInputRupiahJS(this)" autocomplete="off">
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-bold">Keterangan Koreksi</label>
          <input type="text" id="koreksiKeterangan" class="form-control form-control-sm"
                 placeholder="Contoh: Selisih kas, koreksi input awal" value="Koreksi saldo manual">
        </div>
        <div id="alertKoreksiSaldo"></div>
      </div>
      <div class="modal-footer py-2 bg-light">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-sm btn-warning fw-bold" onclick="submitKoreksiSaldo()">
          <i class="bi bi-save me-1"></i> Simpan Koreksi
        </button>
      </div>
    </div>
  </div>
</div>

<script>
// KATEGORI DINAMIS
const KATEGORI_MASUK = [
  'Transfer Uang', 'Topup E-Wallet', 'Pulsa & Data', 'Token PLN',
  'Paket Parabola', 'Penjualan Kasir', 'Lain-lain'
];
const KATEGORI_KELUAR = [
  'Beli Stok', 'Tarik Tunai', 'Bayar Listrik', 'Lain-lain'
];

function updateKategoriOptions() {
  const tipe = document.querySelector('input[name="tipe"]:checked')?.value || 'masuk';
  const list = tipe === 'masuk' ? KATEGORI_MASUK : KATEGORI_KELUAR;
  const sel  = document.getElementById('kategoriLayanan');
  if (!sel) return;
  sel.innerHTML = '';
  list.forEach(k => {
    const opt = document.createElement('option');
    opt.value = k;
    opt.textContent = k;
    sel.appendChild(opt);
  });
}

// TANGGAL OTOMATIS
function setBrowserDate() {
  const now  = new Date();
  const yyyy = now.getFullYear();
  const mm   = String(now.getMonth() + 1).padStart(2, '0');
  const dd   = String(now.getDate()).padStart(2, '0');
  const hh   = String(now.getHours()).padStart(2, '0');
  const ii   = String(now.getMinutes()).padStart(2, '0');
  const ss   = String(now.getSeconds()).padStart(2, '0');
  const el = document.getElementById('inputTanggal');
  if (el) el.value = `${yyyy}-${mm}-${dd} ${hh}:${ii}:${ss}`;
}

// FORMAT RIBUAN (fallback)
if (typeof formatInputRupiahJS !== 'function') {
  function formatInputRupiahJS(input) {
    let value = input.value.replace(/\D/g, '');
    if (value) input.value = parseInt(value, 10).toLocaleString('id-ID');
    else input.value = '';
  }
}

document.addEventListener('DOMContentLoaded', function () {
  setBrowserDate();
  updateKategoriOptions();
});

// TOAST
const Toast = Swal.mixin({
  toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true
});
document.body.addEventListener('showToast', function (evt) {
  Toast.fire({ icon: evt.detail.icon, title: evt.detail.title });
});

<?php if (isset($_SESSION['toast_success'])): ?>
  Toast.fire({ icon: 'success', title: '<?= htmlspecialchars($_SESSION['toast_success']); ?>' });
  <?php unset($_SESSION['toast_success']); ?>
<?php endif; ?>
<?php if (isset($_SESSION['toast_error'])): ?>
  Toast.fire({ icon: 'error', title: '<?= htmlspecialchars($_SESSION['toast_error']); ?>' });
  <?php unset($_SESSION['toast_error']); ?>
<?php endif; ?>

// KOREKSI SALDO
let _pendingKoreksiCallback = null;

function openModalKoreksiSaldo() {
  fetch('<?= BASE_URL; ?>keuangan/api_koreksi_saldo.php', {
    method: 'POST', body: new URLSearchParams({ action: 'check' })
  }).then(r => r.json()).then(res => {
    if (res.unlocked) showKoreksiModal();
    else openPinModal(() => showKoreksiModal());
  }).catch(() => openPinModal(() => showKoreksiModal()));
}

function showKoreksiModal() {
  const saldoText = document.querySelector('#area-keuangan .h2')?.innerText || 'Rp 0';
  document.getElementById('koreksiSaldoSekarang').value = saldoText;
  document.getElementById('koreksiSaldoBaru').value = '';
  document.getElementById('koreksiKeterangan').value = 'Koreksi saldo manual';
  document.getElementById('alertKoreksiSaldo').innerHTML = '';
  new bootstrap.Modal(document.getElementById('modalKoreksiSaldo')).show();
  setTimeout(() => document.getElementById('koreksiSaldoBaru').focus(), 300);
}

function openPinModal(callback) {
  _pendingKoreksiCallback = callback;
  document.getElementById('inputPinKeuangan').value = '';
  document.getElementById('alertPinKeuangan').innerHTML = '';
  new bootstrap.Modal(document.getElementById('modalPinKeuangan')).show();
  setTimeout(() => document.getElementById('inputPinKeuangan').focus(), 300);
}

function submitPinKeuangan() {
  const pin = document.getElementById('inputPinKeuangan').value.trim();
  if (!pin) return;
  fetch('<?= BASE_URL; ?>keuangan/api_koreksi_saldo.php', {
    method: 'POST', body: new URLSearchParams({ action: 'unlock', pin: pin })
  }).then(r => r.json()).then(res => {
    if (res.status) {
      bootstrap.Modal.getInstance(document.getElementById('modalPinKeuangan')).hide();
      const cb = _pendingKoreksiCallback;
      _pendingKoreksiCallback = null;
      if (typeof cb === 'function') cb();
    } else {
      document.getElementById('alertPinKeuangan').innerHTML =
        '<div class="alert alert-danger py-1 small mb-0">' + res.message + '</div>';
    }
  }).catch(() => {
    document.getElementById('alertPinKeuangan').innerHTML =
      '<div class="alert alert-danger py-1 small mb-0">Koneksi error.</div>';
  });
}

function submitKoreksiSaldo() {
  const saldoBaru = document.getElementById('koreksiSaldoBaru').value.replace(/\./g, '');
  const keterangan = document.getElementById('koreksiKeterangan').value.trim();
  if (!saldoBaru) {
    document.getElementById('alertKoreksiSaldo').innerHTML =
      '<div class="alert alert-danger py-1 small mb-0">Saldo baru wajib diisi.</div>';
    return;
  }
  fetch('<?= BASE_URL; ?>keuangan/api_koreksi_saldo.php', {
    method: 'POST',
    body: new URLSearchParams({ action: 'koreksi', saldo_baru: saldoBaru, keterangan: keterangan })
  }).then(r => r.json()).then(res => {
    if (res.status) {
      bootstrap.Modal.getInstance(document.getElementById('modalKoreksiSaldo')).hide();
      Toast.fire({ icon: 'success', title: res.message });
      setTimeout(() => location.reload(), 800);
    } else {
      document.getElementById('alertKoreksiSaldo').innerHTML =
        '<div class="alert alert-danger py-1 small mb-0">' + res.message + '</div>';
    }
  }).catch(() => {
    document.getElementById('alertKoreksiSaldo').innerHTML =
      '<div class="alert alert-danger py-1 small mb-0">Koneksi error.</div>';
  });
}
</script>

<?php require_once BASE_PATH . 'partials/footer.php'; ?>

<?php
function renderAreaKeuangan($saldoKas, $transaksi, $pagination) {
?>
  <div id="area-keuangan">
    <div class="row mb-4">
      <div class="col-12">
        <div class="card border-0 shadow-sm bg-primary text-white p-3">
          <div class="d-flex justify-content-between align-items-center">
            <div>
              <div class="small text-uppercase font-weight-bold opacity-75">Sisa Saldo Kas</div>
              <div class="h2 mb-0 fw-bold"><?= formatRupiah($saldoKas); ?></div>
            </div>
            <button type="button" class="btn btn-light btn-sm fw-bold" onclick="openModalKoreksiSaldo()">
              <i class="bi bi-pencil-square me-1"></i> Koreksi
            </button>
          </div>
        </div>
      </div>
    </div>

    <div class="card shadow-sm border-0 p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="card-title mb-0 fw-bold">Riwayat Transaksi</h5>
        <span class="badge bg-light text-dark border">
          Total: <?= number_format($pagination['total_items']); ?> Transaksi
        </span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle">
          <thead class="table-light">
            <tr>
              <th>Tanggal</th>
              <th>Kategori</th>
              <th class="text-end">Nominal</th>
              <th class="text-end">Saldo Akhir</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($transaksi)): ?>
              <tr><td colspan="4" class="text-center text-muted py-3">Belum ada transaksi tercatat.</td></tr>
            <?php else: ?>
              <?php foreach ($transaksi as $row): ?>
                <tr>
                  <td class="small">
                    <?= htmlspecialchars($row['tanggal']); ?><br>
                    <small class="text-muted"><?= htmlspecialchars($row['keterangan'] ?: '-'); ?></small>
                  </td>
                  <td>
                    <span class="badge bg-<?= $row['tipe'] === 'masuk' ? 'success' : 'danger'; ?> me-1">
                      <?= strtoupper($row['tipe']); ?>
                    </span>
                    <?= htmlspecialchars($row['kategori']); ?>
                  </td>
                  <td class="text-end fw-bold text-<?= $row['tipe'] === 'masuk' ? 'success' : 'danger'; ?>">
                    <?= $row['tipe'] === 'masuk' ? '+' : '-'; ?> <?= formatRupiah($row['nominal']); ?>
                  </td>
                  <td class="text-end fw-semibold text-dark">
                    <?= formatRupiah($row['saldo_akhir']); ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <?php if ($pagination['total_pages'] > 1): ?>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center mt-3 gap-2">
          <small class="text-muted">
            Menampilkan <strong><?= $pagination['from']; ?></strong>-<strong><?= $pagination['to']; ?></strong>
            dari <strong><?= $pagination['total_items']; ?></strong> transaksi
          </small>
          <nav>
            <ul class="pagination pagination-sm mb-0">
              <?php
              $currentPage = $pagination['current_page'];
              $totalPages  = $pagination['total_pages'];
              ?>
              <li class="page-item <?= ($currentPage <= 1) ? 'disabled' : ''; ?>">
                <a class="page-link" href="?page=<?= $currentPage - 1; ?>"
                   hx-get="?page=<?= $currentPage - 1; ?>" hx-target="#area-keuangan"
                   hx-swap="outerHTML" hx-push-url="true">Previous</a>
              </li>
              <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <?php if ($i == 1 || $i == $totalPages || abs($i - $currentPage) <= 1): ?>
                  <li class="page-item <?= ($i === $currentPage) ? 'active' : ''; ?>">
                    <a class="page-link" href="?page=<?= $i; ?>"
                       hx-get="?page=<?= $i; ?>" hx-target="#area-keuangan"
                       hx-swap="outerHTML" hx-push-url="true"><?= $i; ?></a>
                  </li>
                <?php elseif ($i == 2 || $i == $totalPages - 1): ?>
                  <li class="page-item disabled"><span class="page-link">…</span></li>
                <?php endif; ?>
              <?php endfor; ?>
              <li class="page-item <?= ($currentPage >= $totalPages) ? 'disabled' : ''; ?>">
                <a class="page-link" href="?page=<?= $currentPage + 1; ?>"
                   hx-get="?page=<?= $currentPage + 1; ?>" hx-target="#area-keuangan"
                   hx-swap="outerHTML" hx-push-url="true">Next</a>
              </li>
            </ul>
          </nav>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php
}
?>
