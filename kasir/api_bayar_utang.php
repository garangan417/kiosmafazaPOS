<?php
// kasir/api_bayar_utang.php
// POST: simpan pembayaran / cicilan utang
// Body (FormData): pelanggan_id, nominal, keterangan (opsional), tanggal (opsional)
// Response: { status: 'success'|'error', message }

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config.php';
require_once BASE_PATH . 'database/db.php';          // $pdo (transaksi / buku kas)
require_once BASE_PATH . 'database/db_barang.php';    // $pdoBarang (penjualan)
require_once BASE_PATH . 'database/db_pelanggan.php'; // $pdoPelanggan (utang)

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

$pelangganId = intval($_POST['pelanggan_id'] ?? 0);
$nominal     = floatval(str_replace('.', '', $_POST['nominal'] ?? '0'));
$keterangan  = trim($_POST['keterangan'] ?? '');
$tanggal     = trim($_POST['tanggal'] ?? '');

if ($pelangganId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Pelanggan tidak valid']);
    exit;
}
if ($nominal <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Nominal harus lebih dari 0']);
    exit;
}

/**
 * Ambil saldo_akhir terakhir dari transaksi (sinkron dengan keuangan/index.php)
 */
function getSaldoTerakhirKasir(PDO $pdo): float {
    $stmt = $pdo->query("
        SELECT saldo_akhir
        FROM transaksi
        ORDER BY tanggal DESC, id DESC
        LIMIT 1
    ");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? floatval($row['saldo_akhir']) : 0.0;
}

try {
    // === 1. Ambil nama pelanggan ===
    $stmtNama = $pdoPelanggan->prepare("SELECT nama FROM pelanggan WHERE id = ?");
    $stmtNama->execute([$pelangganId]);
    $rowNama = $stmtNama->fetch(PDO::FETCH_ASSOC);
    if (!$rowNama) {
        echo json_encode(['status' => 'error', 'message' => 'Pelanggan tidak ditemukan']);
        exit;
    }
    $namaPelanggan = $rowNama['nama'];

    // === 2. Hitung sisa utang saat ini ===
    $stmt = $pdoPelanggan->prepare("
        SELECT tipe, nominal FROM utang
        WHERE pelanggan_id = ?
        ORDER BY created_at ASC, id ASC
    ");
    $stmt->execute([$pelangganId]);
    $riwayat = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalUtangSesi = 0;
    $totalBayarSesi = 0;
    foreach ($riwayat as $r) {
        $n = floatval($r['nominal']);
        if ($r['tipe'] === 'utang') $totalUtangSesi += $n;
        else $totalBayarSesi += $n;
        if ($totalUtangSesi > 0 && $totalBayarSesi >= $totalUtangSesi) {
            $totalUtangSesi = 0;
            $totalBayarSesi = 0;
        }
    }
    $sisaUtang = max(0, $totalUtangSesi - $totalBayarSesi);

    if ($sisaUtang <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Pelanggan ini tidak punya utang aktif']);
        exit;
    }
    if ($nominal > $sisaUtang) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Nominal melebihi sisa utang (Rp ' . number_format($sisaUtang, 0, ',', '.') . ')'
        ]);
        exit;
    }

    // === 3. Insert pembayaran ke tabel utang ===
    $createdAt = $tanggal !== '' ? $tanggal : date('Y-m-d H:i:s');

    if ($tanggal !== '') {
        $sql = "INSERT INTO utang (pelanggan_id, tipe, nominal, keterangan, created_at)
                VALUES (?, 'bayar', ?, ?, ?)";
        $stmtIns = $pdoPelanggan->prepare($sql);
        $stmtIns->execute([$pelangganId, $nominal, $keterangan, $tanggal]);
    } else {
        $sql = "INSERT INTO utang (pelanggan_id, tipe, nominal, keterangan)
                VALUES (?, 'bayar', ?, ?)";
        $stmtIns = $pdoPelanggan->prepare($sql);
        $stmtIns->execute([$pelangganId, $nominal, $keterangan]);
    }

    $sisaBaru = $sisaUtang - $nominal;
    $tglKas   = date('Y-m-d', strtotime($createdAt));

    // === 4. Catat uang masuk ke buku kas (transaksi) ===
    // Setiap pembayaran (cicilan maupun lunas) masuk ke kas kategori Pelunasan Utang
    $saldoTerakhir  = getSaldoTerakhirKasir($pdo);
    $saldoAkhirBaru = $saldoTerakhir + $nominal;

    $ketKas = "Pelunasan Utang a.n {$namaPelanggan}";
    if (!empty($keterangan)) {
        $ketKas .= " | Ket: {$keterangan}";
    }

    $stmtKas = $pdo->prepare("
        INSERT INTO transaksi (tanggal, tipe, kategori, nominal, saldo_akhir, keterangan)
        VALUES (?, 'masuk', 'Pelunasan Utang', ?, ?, ?)
    ");
    $stmtKas->execute([$tglKas, $nominal, $saldoAkhirBaru, $ketKas]);

    // === 5. Jika LUNAS: pindahkan item utang ke penjualan + detail ===
    if ($sisaBaru <= 0) {
        // Cari range id sesi utang terakhir (sama dengan logika utang/index.php)
        $stmtAll = $pdoPelanggan->prepare("
            SELECT id, tipe, nominal
            FROM utang
            WHERE pelanggan_id = ?
            ORDER BY id ASC
        ");
        $stmtAll->execute([$pelangganId]);
        $allUtang = $stmtAll->fetchAll(PDO::FETCH_ASSOC);

        $resetIds = [0];
        $tempUtang = 0;
        $tempBayar = 0;

        foreach ($allUtang as $rowU) {
            if ($rowU['tipe'] === 'utang') {
                $tempUtang += floatval($rowU['nominal']);
            } else {
                $tempBayar += floatval($rowU['nominal']);
            }
            if ($tempUtang > 0 && $tempBayar >= $tempUtang) {
                $resetIds[] = $rowU['id'];
                $tempUtang = 0;
                $tempBayar = 0;
            }
        }

        $lastResetId = end($resetIds);
        $prevResetId = count($resetIds) >= 2 ? $resetIds[count($resetIds) - 2] : 0;

        $stmtItems = $pdoPelanggan->prepare("
            SELECT id, nominal, keterangan, items_json, created_at
            FROM utang
            WHERE pelanggan_id = ?
              AND tipe = 'utang'
              AND id > ? AND id <= ?
            ORDER BY id ASC
        ");
        $stmtItems->execute([$pelangganId, $prevResetId, $lastResetId]);
        $rowsUtang = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($rowsUtang)) {
            $pdoBarang->beginTransaction();
            try {
                foreach ($rowsUtang as $row) {
                    $itemsList = !empty($row['items_json'])
                        ? json_decode($row['items_json'], true)
                        : [];

                    $noFakturLunas = 'PAY-' . date('Ymd-His') . '-' . rand(100, 999);
                    $tanggalTrx    = $createdAt;

                    if (!empty($itemsList) && is_array($itemsList)) {
                        $itemsBarangFisik = [];
                        $subtotalFisik    = 0;
                        $subtotalPpob     = 0;
                        $rincianPpobText  = [];

                        foreach ($itemsList as $it) {
                            $isJasa = !empty($it['is_jasa']) && (
                                $it['is_jasa'] === true ||
                                $it['is_jasa'] == 1 ||
                                $it['is_jasa'] === 'true'
                            );

                            $subtotal = floatval($it['subtotal'] ?? ($it['harga_jual'] * $it['qty']));
                            $namaBarang = $it['nama_barang'] ?? 'Item Utang';
                            $qty = floatval($it['qty'] ?? 1);
                            $satuan = $it['satuan'] ?? 'PCS';

                            if ($isJasa) {
                                $subtotalPpob += $subtotal;
                                $rincianPpobText[] = "{$namaBarang} ({$qty} {$satuan})";
                            } else {
                                $subtotalFisik += $subtotal;
                                $itemsBarangFisik[] = $it;
                            }
                        }

                        // 5a. Barang fisik -> penjualan + detail
                        if (!empty($itemsBarangFisik)) {
                            $stmtPenjualan = $pdoBarang->prepare("
                                INSERT INTO penjualan (no_faktur, pelanggan_id, total_kotor, diskon, total_bersih, bayar, kembalian, metode_bayar, catatan, tanggal)
                                VALUES (?, ?, ?, 0, ?, ?, 0, 'TUNAI', ?, ?)
                            ");
                            $stmtPenjualan->execute([
                                $noFakturLunas,
                                $pelangganId,
                                $subtotalFisik,
                                $subtotalFisik,
                                $subtotalFisik,
                                "Pelunasan Utang: {$namaPelanggan}",
                                $tanggalTrx
                            ]);
                            $penjualanId = $pdoBarang->lastInsertId();

                            $stmtDetail = $pdoBarang->prepare("
                                INSERT INTO penjualan_detail (penjualan_id, barang_kemasan_id, nama_barang, nama_kemasan, qty, satuan, harga_beli, harga_jual, jenis_harga, subtotal)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");

                            foreach ($itemsBarangFisik as $it) {
                                $stmtDetail->execute([
                                    $penjualanId,
                                    intval($it['kemasan_id'] ?? 0) > 0 ? intval($it['kemasan_id']) : NULL,
                                    $it['nama_barang'] ?? 'Item Utang',
                                    $it['nama_kemasan'] ?? '',
                                    floatval($it['qty'] ?? 1),
                                    $it['satuan'] ?? 'PCS',
                                    floatval($it['harga_beli'] ?? 0),
                                    floatval($it['harga_jual'] ?? 0),
                                    $it['jenis_harga'] ?? 'ECER',
                                    floatval($it['subtotal'] ?? ($it['harga_jual'] * $it['qty']))
                                ]);
                            }
                        }

                        // 5b. PPOB / Jasa -> tambahan transaksi kategori PPOB & Jasa
                        if ($subtotalPpob > 0) {
                            $saldoNow  = getSaldoTerakhirKasir($pdo);
                            $saldoNew  = $saldoNow + $subtotalPpob;
                            $ketPpob   = !empty($rincianPpobText) ? " (" . implode(', ', $rincianPpobText) . ")" : "";
                            $ketKasPpob = "Pelunasan Utang PPOB/Jasa a.n {$namaPelanggan}" . $ketPpob;

                            $stmtKasPpob = $pdo->prepare("
                                INSERT INTO transaksi (tanggal, tipe, kategori, nominal, saldo_akhir, keterangan)
                                VALUES (?, 'masuk', 'PPOB & Jasa', ?, ?, ?)
                            ");
                            $stmtKasPpob->execute([$tglKas, $subtotalPpob, $saldoNew, $ketKasPpob]);
                        }
                    } else {
                        // Utang manual tanpa JSON
                        $nominalUtang = floatval($row['nominal']);
                        if ($nominalUtang > 0) {
                            $stmtPenjualan = $pdoBarang->prepare("
                                INSERT INTO penjualan (no_faktur, pelanggan_id, total_kotor, diskon, total_bersih, bayar, kembalian, metode_bayar, catatan, tanggal)
                                VALUES (?, ?, ?, 0, ?, ?, 0, 'TUNAI', ?, ?)
                            ");
                            $stmtPenjualan->execute([
                                $noFakturLunas,
                                $pelangganId,
                                $nominalUtang,
                                $nominalUtang,
                                $nominalUtang,
                                "Pelunasan Utang: {$namaPelanggan}",
                                $tanggalTrx
                            ]);
                            $penjualanId = $pdoBarang->lastInsertId();

                            $stmtDetail = $pdoBarang->prepare("
                                INSERT INTO penjualan_detail (penjualan_id, barang_kemasan_id, nama_barang, nama_kemasan, qty, satuan, harga_beli, harga_jual, jenis_harga, subtotal)
                                VALUES (?, NULL, ?, 'NON_STOK', 1, 'TRANSAKSI', 0, ?, 'ECER', ?)
                            ");
                            $stmtDetail->execute([
                                $penjualanId,
                                "Pelunasan Utang - {$row['keterangan']}",
                                $nominalUtang,
                                $nominalUtang
                            ]);
                        }
                    }
                }
                $pdoBarang->commit();
            } catch (Exception $e) {
                if ($pdoBarang->inTransaction()) $pdoBarang->rollBack();
                throw $e;
            }
        }
    }

    echo json_encode([
        'status'    => 'success',
        'message'   => ($sisaBaru <= 0
                        ? 'Pembayaran berhasil! Utang LUNAS.'
                        : 'Pembayaran berhasil disimpan! Sisa utang: Rp ' . number_format($sisaBaru, 0, ',', '.'))
                        . ' Kas sudah tercatat.',
        'sisa_baru' => $sisaBaru
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Gagal menyimpan pembayaran: ' . $e->getMessage()
    ]);
}
