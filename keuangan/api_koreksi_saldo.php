<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config.php';
require_once BASE_PATH . 'database/db.php';
require_once __DIR__ . '/auth_mini.php';
header('Content-Type: application/json');

$action = $_POST['action'] ?? '';
try {
    if ($action === 'check') { echo json_encode(['unlocked'=>isKeuanganUnlocked(),'sisa_detik'=>sisaWaktuUnlock()]); exit; }
    if ($action === 'unlock') {
        $pin = $_POST['pin'] ?? '';
        if (verifyKeuanganPin($pin)) { unlockKeuangan(); echo json_encode(['status'=>true,'message'=>'Akses dibuka 15 menit.']); }
        else { echo json_encode(['status'=>false,'message'=>'PIN salah.']); }
        exit;
    }
    if ($action === 'lock') { lockKeuangan(); echo json_encode(['status'=>true,'message'=>'Akses dikunci.']); exit; }
    if ($action === 'koreksi') {
        if (!isKeuanganUnlocked()) { echo json_encode(['status'=>false,'message'=>'Akses terkunci.']); exit; }
        $saldoBaru = floatval(str_replace('.','',$_POST['saldo_baru'] ?? '0'));
        $keterangan = trim($_POST['keterangan'] ?? 'Koreksi saldo manual') ?: 'Koreksi saldo manual';
        if ($saldoBaru < 0) throw new Exception('Saldo tidak boleh negatif.');
        $stmtLast = $pdo->query("SELECT saldo_akhir FROM transaksi ORDER BY tanggal DESC, id DESC LIMIT 1");
        $lastRow = $stmtLast->fetch(PDO::FETCH_ASSOC);
        $saldoTerakhir = $lastRow ? floatval($lastRow['saldo_akhir']) : 0;
        $selisih = $saldoBaru - $saldoTerakhir;
        if (abs($selisih) < 0.01) throw new Exception('Saldo baru sama dengan saldo sekarang.');
        $tipe = $selisih > 0 ? 'masuk' : 'keluar';
        $nom = abs($selisih);
        $tgl = date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("INSERT INTO transaksi (tanggal,tipe,kategori,nominal,saldo_akhir,keterangan) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$tgl,$tipe,'Koreksi Saldo',$nom,$saldoBaru,$keterangan]);
        $pdo->commit();
        echo json_encode(['status'=>true,'message'=>'Saldo dikoreksi: '.formatRupiah($saldoTerakhir).' → '.formatRupiah($saldoBaru)]);
        exit;
    }
    throw new Exception('Action tidak dikenal.');
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status'=>false,'message'=>$e->getMessage()]);
}
