<?php

/**
 * Project Name: Kios Mafaza POS
 * File Description: Main entry point / Configuration
 * 
 * Copyright (c) 2026 Garangan417. All Rights Reserved.
 * Licensed under the Non-Commercial Public License (NC-PL).
 * 
 * This software is free for educational and personal use. 
 * Commercial exploitation or redistribution without permission is strictly prohibited.
 */
// kasir/index.php

$pageTitle = 'Kasir';
require_once __DIR__ . '/../config.php';
require_once BASE_PATH . 'database/db_barang.php';
require_once BASE_PATH . 'database/query_pos.php';

// Ambil barang favorit untuk Quick Buttons
$barangFavorit = getBarangFavorit($pdoBarang);

// ============================================================
// CEK STATUS FITUR STOK (untuk tampilkan/sembunyikan badge stok)
// ============================================================
$cfgStok   = getPengaturanStok($pdoBarang);
$stokAktif = $cfgStok['fitur_stok']; // true / false

require_once BASE_PATH . 'partials/header.php';


?>



<!-- ============================================================ -->
<!-- CSS KHUSUS DROPDOWN PENCARIAN                                 -->
<!-- ============================================================ -->
<style>
/* Container utama dropdown */
.search-dropdown {
  background: #ffffff;
  border: 1px solid #e0e0e0;
  border-radius: 0.5rem;
  max-height: 420px;
  overflow-y: auto;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.18) !important;
}

/* Header dropdown (judul + tombol tutup) */
.search-dropdown .dropdown-header-custom {
  background: #f8f9fa;
  border-bottom: 1px solid #e0e0e0;
  padding: 0.6rem 1rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: #495057;
  position: sticky;
  top: 0;
  z-index: 10;
  display: flex;
  justify-content: space-between;
  align-items: center;
  border-radius: 0.5rem 0.5rem 0 0;
}

/* Setiap item dropdown */
.search-dropdown .dropdown-item-custom {
  padding: 0.75rem 1rem;
  border-bottom: 1px solid #f0f0f0;
  transition: all 0.15s ease;
  cursor: pointer;
  border-left: 3px solid transparent;
  text-decoration: none;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.75rem;
  color: inherit;
}

.search-dropdown .dropdown-item-custom:last-child {
  border-bottom: none;
}

.search-dropdown .dropdown-item-custom:hover {
  background: #0d6efd;
  border-left-color: #0a58ca;
}

.search-dropdown .dropdown-item-custom:hover .item-nama,
.search-dropdown .dropdown-item-custom:hover .item-nama .text-muted {
  color: #ffffff !important;
}

.search-dropdown .dropdown-item-custom:hover .item-subinfo {
  color: #e0e0e0 !important;
}

.search-dropdown .dropdown-item-custom:hover .item-harga {
  color: #ffeb3b !important;  /* kuning cerah */
}

.search-dropdown .dropdown-item-custom:hover .item-stok {
  background: rgba(255, 255, 255, 0.2) !important;
  color: #ffffff !important;
  border-color: #ffffff !important;
}
.search-dropdown .dropdown-item-custom:active {
  background: #dbeaff;
}

/* Nama barang */
.search-dropdown .item-nama {
  font-weight: 600;
  color: #212529;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Sub-info (kemasan • isi satuan) */
.search-dropdown .item-subinfo {
  font-size: 0.78rem;
  color: #6c757d;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Harga */
.search-dropdown .item-harga {
  font-weight: 700;
  color: #198754;
  font-family: monospace;
  font-size: 0.95rem;
  white-space: nowrap;
}

/* Badge stok */
.search-dropdown .item-stok {
  font-size: 0.7rem;
  padding: 0.15rem 0.4rem;
  font-family: monospace;
}

/* ============================================================ */
/* BARIS BARANG HARGA UNSET (Belum di-set harganya)             */
/* ============================================================ */
.search-dropdown .dropdown-item-custom.item-unset {
  background: #fff5f5;
  border-left-color: #dc3545 !important;
}
.search-dropdown .dropdown-item-custom.item-unset:hover {
  background: #dc3545;
}
.search-dropdown .dropdown-item-custom.item-unset:hover .item-nama,
.search-dropdown .dropdown-item-custom.item-unset:hover .item-subinfo,
.search-dropdown .dropdown-item-custom.item-unset:hover .item-harga {
  color: #ffffff !important;
}
.search-dropdown .dropdown-item-custom.item-unset:hover .item-harga i {
  color: #ffffff !important;
}
</style>

<div class="container-fluid my-3 px-4">
<div class="row g-3">

<!-- KOLOM KIRI: INPUT & KERANJANG -->
<div class="col-lg-7">
<div class="card border-0 shadow-sm mb-3">
<div class="card-body p-3">
<div class="d-flex justify-content-between align-items-center mb-1">

<!-- TOMBOL UNTUK MEMBUKA MODAL TRANSAKSI JASA / PPOB -->
<button type="button" class="btn btn-sm btn-outline-success fw-bold" onclick="openModalJasa()">
<i class="bi bi-plus-circle me-1"></i> Transaksi Jasa / PPOB
</button>
</div>

<!-- ============================================================ -->
<!-- WRAPPER position-relative UNTUK DROPDOWN (FIX POSISI)         -->
<!-- ============================================================ -->
<div style="position: relative;">
<div class="input-group input-group-lg mt-2">
<input type="text" id="inputScan" class="form-control font-monospace" placeholder="Scan Barcode atau ketik nama barang..." autofocus autocomplete="off">
<!-- TOMBOL KAMERA KHUSUS MOBILE / TABLET -->
<button class="btn btn-primary px-3" type="button" id="btnStartCamera" onclick="openCameraScanner()" title="Buka Kamera HP">
<i class="bi bi-camera-fill fs-5"></i>
</button>
<button class="btn btn-outline-secondary" type="button" onclick="clearScan()"><i class="bi bi-x-lg"></i></button>
</div>

<!-- ============================================================ -->
<!-- DROPDOWN HASIL PENCARIAN (UPDATED — class search-dropdown)   -->
<!-- ============================================================ -->
<div id="searchResult"
class="search-dropdown position-absolute w-100 mt-1"
style="z-index: 1050; display: none;">
</div>
</div>
<!-- ============================================================ -->
<!-- END WRAPPER                                                    -->
<!-- ============================================================ -->

</div>
</div>

<!-- TABEL KERANJANG BELANJA -->
<div class="card border-0 shadow-sm">
<div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
<h6 class="fw-bold mb-0"><i class="bi bi-cart3 text-primary me-2"></i>Keranjang Belanja</h6>
<div class="d-flex gap-2">
  
  <button type="button" class="btn btn-sm btn-outline-danger" onclick="clearCart()">
    <i class="bi bi-trash me-1"></i> Kosongkan
  </button>
</div>
</div>
<div class="table-responsive" style="min-height: 250px; max-height: 330px; overflow-y: auto;">
<table class="table table-hover align-middle mb-0" id="cartTable">
<thead class="table-light sticky-top">
<tr>
<th>Nama Barang / Layanan</th>
<th style="width: 130px;">Harga Jual</th>
<th style="width: 110px;" class="text-center">Qty</th>
<th class="text-end">Subtotal</th>
<th style="width: 50px;" class="text-center">#</th>
</tr>
</thead>
<tbody id="cartBody">
<!-- Item keranjang dimasukkan via JavaScript -->
</tbody>
</table>
</div>
</div>
</div>

<!-- KOLOM KANAN: RINGKASAN & PEMBAYARAN -->
<div class="col-lg-5 ">

<!-- BARANG FAVORIT / QUICK BUTTONS -->
<div class="card border-0 shadow-sm mb-3">
<div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
</div>

<div class="card-body p-0">
<?php if (!empty($barangFavorit)): ?>
<!-- Container Scroll Vertikal (Maksimal 200px / sesuaikan kebutuhan) -->
<div style="max-height: 200px; overflow-y: auto;">
<table class="table table-hover table-striped align-middle mb-0" style="font-size: 0.875rem;">
<tbody class="border-top-0">
<?php foreach ($barangFavorit as $fav): ?>
<tr style="cursor: pointer;" onclick='addToCart(<?= json_encode($fav); ?>)'>
<td class="ps-3 py-2">
<strong class="text-dark d-block">
<?= htmlspecialchars($fav['nama_barang']); ?>
<?php if (!empty($fav['satuan'])): ?>
<span class="text-muted fw-normal">(<?= htmlspecialchars($fav['satuan']); ?>)</span>
<?php endif; ?>
</strong>
</td>
<td class="text-end text-primary font-monospace fw-bold py-2">
Rp <?= number_format($fav['harga_jual'] ?? 0, 0, ',', '.'); ?>
</td>
<td class="text-end pe-3 py-2" style="width: 40px;">
<button type="button" class="btn btn-xs btn-primary rounded-circle p-0" style="width: 24px; height: 24px; line-height: 1;">
<i class="bi bi-plus"></i>
</button>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php else: ?>
<small class="text-muted italic d-block text-center py-2">
Belum ada barang favorit. Klik <strong>Kelola Favorit</strong> untuk menambahkan.
</small>
<?php endif; ?>
</div>
</div>

<!-- PEMBAYARAN -->
<div class="card border-0 shadow-sm">
<div class="card-body p-3">
<div class="mb-3">
<label class="form-label fw-bold small">Metode Pembayaran</label>
<select id="metodeBayar" class="form-select" onchange="toggleFormUtang()" >
<option value="TUNAI" selected>TUNAI</option>
<option value="QRIS">QRIS</option>
<option value="UTANG">UTANG / BON</option>
</select>
</div>

<!-- INPUT KHUSUS PELANGGAN (Hanya tampil jika Metode = UTANG) -->
<div class="mb-3 p-2 border border-warning rounded bg-warning-subtle" id="boxPelangganUtang" style="display: none;">
<label class="form-label fw-bold small text-dark"><i class="bi bi-person-fill me-1"></i> Pilih Pelanggan (Utang/Bon)</label>
<div class="input-group input-group-sm">

<!-- Dropdown Bootstrap custom -->
<div class="dropdown dropup flex-grow-1" id="dropdownPelangganWrapper">
<button class="btn btn-outline-secondary btn-sm w-100 text-start d-flex justify-content-between align-items-center"
type="button"
id="btnPilihPelanggan"
data-bs-toggle="dropdown"
data-bs-auto-close="outside"
aria-expanded="false"
style="background:#fff;">
<span id="labelPelangganTerpilih" class="text-truncate">-- Pilih Pelanggan --</span>
<i class="bi bi-chevron-down ms-2"></i>
</button>

<ul class="dropdown-menu dropdown-menu-end w-100 shadow"
id="dropdownPelangganMenu"
aria-labelledby="btnPilihPelanggan">

<!-- Search box - tidak ikut scroll -->
<li class="px-2 py-1 border-bottom bg-white">
<input type="text"
id="inputCariPelanggan"
class="form-control form-control-sm"
placeholder="Cari nama pelanggan..."
autocomplete="off">
</li>

<!-- List pelanggan - max 5 baris sebelum scroll -->
<div id="pelangganListContainer"
style="max-height: 260px; overflow-y: auto;">
<span class="dropdown-item-text text-muted small text-center d-block py-3">
<span class="spinner-border spinner-border-sm me-2"></span>Memuat...
</span>
</div>
</ul>
</div>

<button type="button" class="btn btn-warning fw-bold"
onclick="openModalTambahPelanggan()"
title="Tambah Pelanggan Baru">
<i class="bi bi-person-plus-fill"></i> Baru
</button>
</div>

<!-- Hidden input untuk simpan pelanggan_id yang dipilih -->
<input type="hidden" id="selectPelanggan" value="">
</div>

<div class="mb-3">
<label class="form-label fw-bold small">Uang Diterima (Rp)</label>
<input type="text" id="inputBayar" class="form-control form-control-lg font-monospace fw-bold" placeholder="0" oninput="formatInputRupiahJS(this); hitungKembalian()">
<div class="d-flex gap-2 mt-2">
<button class="btn btn-sm btn-outline-primary flex-fill" onclick="setNominalBayar('PAS')">Uang Pas</button>
<button class="btn btn-sm btn-outline-primary flex-fill" onclick="setNominalBayar(20000)">20rb</button>
<button class="btn btn-sm btn-outline-primary flex-fill" onclick="setNominalBayar(50000)">50rb</button>
<button class="btn btn-sm btn-outline-danger flex-fill" onclick="setNominalBayar(100000)">100rb</button>
</div>
</div>

<div class="d-flex gap-2 align-items-center mb-3 p-2 bg-light rounded font-monospace">
<span class="fw-bold text-dark">Kembalian:</span>
<span class="fw-bold fs-4 text-dark" id="displayKembalian">Rp 0</span>
</div>

</div>
</div>
</div>

</div>
</div>

<!-- ========================================== -->
<!-- MODAL TRANSAKSI JASA / PPOB               -->
<!-- ========================================== -->
<div class="modal fade" id="modalTransaksiJasa" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content border-0 shadow">
<div class="modal-header bg-success text-white py-2">
<h6 class="modal-title fw-bold"><i class="bi bi-wallet2 me-2"></i>Input Transaksi Jasa / PPOB</h6>
<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="resetFocusScan()"></button>
</div>
<div class="modal-body p-3">
<form id="formJasa" onsubmit="event.preventDefault(); tambahJasaKeKeranjang();">
<div class="mb-3">
<label class="form-label small fw-bold">Kategori Layanan</label>
<select id="jasaKategori" class="form-select" required>
<option value="Transfer Uang">Transfer Uang</option>
<option value="Topup E-Wallet">Topup E-Wallet</option>
<option value="Pulsa & Data">Pulsa & Data</option>
<option value="Token PLN">Token PLN</option>
<option value="Paket Parabola">Paket Parabola</option>
<option value="Lain-lain">Lain-lain</option>
</select>
</div>
<div class="mb-3">
<label class="form-label small fw-bold">Keterangan / Nama Layanan</label>
<input type="text" id="jasaKeterangan" class="form-control" placeholder="Contoh: Transfer BRI a/n Budi / Topup Dana" required>
</div>
<div class="mb-3">
<label class="form-label small fw-bold">Nominal / Total Biaya (Rp)</label>
<input type="text" id="jasaNominal" class="form-control font-monospace fw-bold" placeholder="0" oninput="formatInputRupiahJS(this)" required>
</div>
<button type="submit" class="btn btn-success w-100 fw-bold">
<i class="bi bi-cart-plus me-1"></i> Tambahkan ke Keranjang
</button>
</form>
</div>
</div>
</div>
</div>

<!-- ========================================== -->
<!-- MODAL KAMERA BARCODE SCANNER (MOBILE)      -->
<!-- ========================================== -->
<div class="modal fade" id="modalCameraScanner" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content border-0 shadow">
<div class="modal-header bg-primary text-white py-2">
<h6 class="modal-title fw-bold"><i class="bi bi-camera-fill me-2"></i>Scan Barcode Kamera HP</h6>
<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="stopCameraScanner()"></button>
</div>
<div class="modal-body p-3 text-center">
<div id="reader" style="width: 100%; min-height: 250px; background: #f8f9fa; border-radius: 8px;"></div>
<small class="text-muted d-block mt-2">Arahkan kamera ke barcode barang</small>
</div>
<div class="modal-footer py-2 bg-light">
<button type="button" class="btn btn-sm btn-secondary w-100 fw-bold" data-bs-dismiss="modal" onclick="stopCameraScanner()">Tutup Kamera</button>
</div>
</div>
</div>
</div>

<!-- ========================================== -->
<!-- MODAL PENGELOLA BARANG FAVORIT             -->
<!-- ========================================== -->
<div class="modal fade" id="modalKelolaFavorit" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
<div class="modal-dialog modal-dialog-centered modal-lg">
<div class="modal-content border-0 shadow">
<div class="modal-header bg-warning text-dark py-2">
<h6 class="modal-title fw-bold"><i class="bi bi-star-fill me-2"></i>Pengelola Barang Favorit</h6>
<button type="button" class="btn-close" data-bs-dismiss="modal" onclick="closeKelolaFavorit()"></button>
</div>
<div class="modal-body p-3">
<div class="mb-3">
<label class="form-label small fw-bold">Cari Nama Barang / Kemasan</label>
<input type="text" id="inputSearchFavorit" class="form-control" placeholder="Ketik nama barang untuk menandai/menghapus favorit..." oninput="loadFavoritList(this.value)">
</div>

<div class="table-responsive" style="max-height: 350px; overflow-y: auto;">
<table class="table table-hover align-middle mb-0">
<thead class="table-light sticky-top">
<tr>
<th>Nama Barang</th>
<th>Kemasan / Satuan</th>
<th class="text-center" style="width: 120px;">Favorit</th>
</tr>
</thead>
<tbody id="favoritListBody">
<!-- Dinamis via JS -->
</tbody>
</table>
</div>
</div>
<div class="modal-footer py-2 bg-light">
<button type="button" class="btn btn-sm btn-secondary fw-bold" data-bs-dismiss="modal" onclick="closeKelolaFavorit()">Selesai & Tutup</button>
</div>
</div>
</div>
</div>

<!-- ========================================== -->
<!-- MODAL BARCODE TIDAK DITEMUKAN             -->
<!-- ========================================== -->
<div class="modal fade" id="modalNotFound" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content border-0 shadow">
<div class="modal-header bg-warning text-dark py-2">
<h6 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i>Barcode Tidak Ditemukan</h6>
<button type="button" class="btn-close" data-bs-dismiss="modal" onclick="resetFocusScan()"></button>
</div>
<div class="modal-body text-center p-4">
<p class="mb-1">Barcode <strong id="notFoundBarcode" class="font-monospace text-danger fs-5"></strong> belum terdaftar di sistem.</p>
<p class="text-muted small">Pilih salah satu tindakan di bawah ini untuk melanjutkan:</p>

<div class="d-grid gap-2 mt-4">
<button type="button" class="btn btn-outline-primary text-start p-3" onclick="openAttachBarcodeModal()">
<div class="fw-bold"><i class="bi bi-link-45deg me-2"></i>Hubungkan ke Barang yang Sudah Ada</div>
<small class="text-muted d-block ms-4">Tambahkan barcode ini sebagai varian barcode lain untuk produk yang sudah ada.</small>
</button>

<button type="button" class="btn btn-outline-success text-start p-3" onclick="redirectToCreateBarang()">
<div class="fw-bold"><i class="bi bi-plus-circle me-2"></i>Buat Master Barang Baru</div>
<small class="text-muted d-block ms-4">Daftarkan sebagai barang baru dari awal menggunakan barcode ini.</small>
</button>
</div>
</div>
<div class="modal-footer py-2 bg-light">
<button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" onclick="resetFocusScan()">Batal</button>
</div>
</div>
</div>
</div>

<!-- ========================================== -->
<!-- MODAL HUBUNGKAN BARCODE KE BARANG EXISTING -->
<!-- ========================================== -->
<div class="modal fade" id="modalAttachBarcode" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content border-0 shadow">
<div class="modal-header bg-primary text-white py-2">
<h6 class="modal-title fw-bold"><i class="bi bi-link-45deg me-2"></i>Hubungkan Barcode ke Barang</h6>
<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="resetFocusScan()"></button>
</div>
<div class="modal-body p-3">
<form id="formAttachBarcode">
<div class="mb-3">
<label class="form-label small fw-bold">Barcode yang Discan</label>
<input type="text" id="attachBarcodeVal" class="form-control font-monospace bg-light" readonly>
</div>
<div class="mb-3">
<label class="form-label small fw-bold">Pilih Barang & Kemasan Target</label>
<input type="text" id="searchTargetBarang" class="form-control mb-2" placeholder="Cari nama barang target..." oninput="searchBarangTarget(this.value)">
<select id="selectTargetKemasan" class="form-select" size="5" required>
<!-- Dinamis via JS -->
</select>
</div>
<button type="button" class="btn btn-primary w-100 fw-bold" onclick="simpanAttachBarcode()">
<i class="bi bi-save me-1"></i> Simpan & Hubungkan Barcode
</button>
</form>
</div>
</div>
</div>
</div>

<!-- ========================================== -->
<!-- MODAL STRUK (CETAK THERMAL 58MM)           -->
<!-- ========================================== -->
<div class="modal fade" id="modalStruk" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
<div class="modal-dialog modal-dialog-centered modal-sm">
<div class="modal-content border-0 shadow">
<div class="modal-header bg-dark text-white py-2 d-print-none">
<h6 class="modal-title fw-bold"><i class="bi bi-printer me-2"></i>Struk Transaksi</h6>
<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="resetFocusScan()"></button>
</div>

<div class="modal-body p-2">
<div id="receiptArea" class="receipt-58mm">
<div class="text-center mb-2">
<h5 class="fw-bold mb-0 text-uppercase">KIOS MAFAZA</h5>
<small class="d-block text-muted">Jl. jend Sudirman</small>
<small class="d-block text-muted">Telp/WA: 0812-3456-7890</small>
<div class="border-top-dashed my-2"></div>
</div>

<div class="small mb-2">
<div><strong>No:</strong> <span id="receiptNota">TRX-000</span></div>
<div><strong>Tgl:</strong> <span id="receiptTanggal">00/00/0000 00:00</span></div>
<div><strong>Bayar:</strong> <span id="receiptMetode">TUNAI</span></div>
<div id="receiptPelangganBox" style="display:none;"><strong>Pelanggan:</strong> <span id="receiptPelanggan">-</span></div>
</div>

<div class="border-top-dashed my-2"></div>

<table class="w-100 small receipt-table">
<tbody id="receiptItems">
<!-- Item dimasukkan via JS -->
</tbody>
</table>

<div class="border-top-dashed my-2"></div>

<div class="small fw-bold">
<div class="d-flex justify-content-between">
<span>Total:</span>
<span id="receiptTotal">Rp 0</span>
</div>
<div class="d-flex justify-content-between">
<span>Bayar:</span>
<span id="receiptBayar">Rp 0</span>
</div>
<div class="d-flex justify-content-between">
<span>Kembali:</span>
<span id="receiptKembalian">Rp 0</span>
</div>
</div>

<div class="border-top-dashed my-2"></div>

<div class="text-center small mt-2">
<p class="mb-0">-- Terima Kasih --</p>
<small class="text-muted">Barang yang sudah dibeli tidak dapat ditukar/dikembalikan</small>
</div>
</div>
</div>

<div class="modal-footer py-2 bg-light d-print-none">
<button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" onclick="resetFocusScan()">Tutup</button>
<button type="button" id="btnCetakThermal" class="btn btn-sm btn-success fw-bold" onclick="cetakLangsungThermal()">
  <i class="bi bi-printer me-1"></i> Cetak Struk
</button>
</div>
</div>
</div>
</div>

<!-- ========================================== -->
<!-- MODAL TAMBAH PELANGGAN BARU (dari Kasir)   -->
<!-- ========================================== -->
<div class="modal fade" id="modalTambahPelanggan" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content border-0 shadow">
<div class="modal-header bg-warning text-dark py-2">
<h6 class="modal-title fw-bold">
<i class="bi bi-person-plus-fill me-2"></i>Tambah Pelanggan Baru
</h6>
<button type="button" class="btn-close" data-bs-dismiss="modal" onclick="resetFocusScan()"></button>
</div>

<div class="modal-body p-3">
<form id="formTambahPelangganKasir" onsubmit="event.preventDefault(); simpanPelangganBaru();">

<div class="mb-3">
<label class="form-label small fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
<input type="text" id="newPelangganNama" class="form-control"
placeholder="Contoh: Budi Santoso" required autocomplete="off">
</div>

<div class="mb-3">
<label class="form-label small fw-bold">No. HP / WhatsApp (Opsional)</label>
<input type="text" id="newPelangganHp" class="form-control font-monospace"
placeholder="0812xxxxxxx" autocomplete="off">
</div>

<div class="mb-3">
<label class="form-label small fw-bold">Alamat / Catatan (Opsional)</label>
<textarea id="newPelangganAlamat" class="form-control" rows="2"
placeholder="Catatan singkat..."></textarea>
</div>

<div id="alertTambahPelanggan"></div>

<button type="submit" id="btnSimpanPelanggan" class="btn btn-warning w-100 fw-bold">
<i class="bi bi-save me-1"></i> Simpan & Pilih Pelanggan
</button>
</form>
</div>
</div>
</div>
</div>

<!-- ============================================================ -->
<!-- PASSING VARIABEL KE JS (untuk dropdown)                       -->
<!-- ============================================================ -->
<script>
window.STOK_AKTIF = <?= $stokAktif ? 'true' : 'false'; ?>;
</script>

<!-- File JS Eksternal -->
<script src="/assets/js/html5-qrcode.min.js"></script>
<!-- ============================================================ -->

<!-- ========================================== -->
<!-- MODAL DAFTAR UTANG AKTIF                    -->
<!-- ========================================== -->
<div class="modal fade" id="modalDaftarUtang" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow">

      <div class="modal-header bg-success text-white py-2">
        <h6 class="modal-title fw-bold">
          <i class="bi bi-cash-coin me-2"></i>Daftar Pelanggan Berutang
        </h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="resetFocusScan()"></button>
      </div>

      <div class="modal-body p-3">

        <!-- Summary -->
        <div class="row g-2 mb-3">
          <div class="col-6">
            <div class="p-2 bg-light rounded border">
              <small class="text-muted d-block">Jumlah Pelanggan</small>
              <strong id="utangTotalCount" class="fs-5">0</strong>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 bg-danger-subtle rounded border">
              <small class="text-muted d-block">Total Piutang</small>
              <strong id="utangGrandTotal" class="fs-5 text-danger">Rp 0</strong>
            </div>
          </div>
        </div>

        <!-- Search -->
        <div class="mb-3">
          <input type="text"
                 id="inputSearchUtang"
                 class="form-control form-control-sm"
                 placeholder="Cari nama pelanggan / no HP..."
                 autocomplete="off"
                 oninput="debounceCariUtang(this.value)">
        </div>

        <!-- Loading -->
        <div id="utangLoading" class="text-center py-3" style="display:none;">
          <span class="spinner-border spinner-border-sm text-primary"></span>
          <small class="text-muted ms-2">Memuat...</small>
        </div>

        <!-- Tabel dengan scroll internal -->
        <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
          <table class="table table-hover table-striped align-middle mb-0">
            <thead class="table-light sticky-top">
              <tr>
                <th>Nama</th>
                <th>No. HP</th>
                <th class="text-end">Sisa Utang</th>
                <th class="text-center" style="width: 90px;">Aksi</th>
              </tr>
            </thead>
            <tbody id="utangListBody">
              <!-- Dinamis via JS (helper.js loadDaftarUtang) -->
            </tbody>
          </table>
        </div>

      </div>

      <div class="modal-footer py-2 bg-light">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" onclick="resetFocusScan()">Tutup</button>
      </div>

    </div>
  </div>
</div>


<!-- ========================================== -->
<!-- MODAL BAYAR / CICIL UTANG                   -->
<!-- ========================================== -->
<div class="modal fade" id="modalBayarUtang" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">

      <div class="modal-header bg-success text-white py-2">
        <h6 class="modal-title fw-bold">
          <i class="bi bi-cash-coin me-2"></i>Bayar / Cicil Utang
        </h6>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body p-3">

        <input type="hidden" id="bayarUtangPelangganId">

        <!-- Info Pelanggan & Sisa -->
        <div class="p-2 mb-3 bg-light rounded border">
          <strong class="d-block text-dark" id="bayarUtangNama">-</strong>
          <small class="text-muted">
            Sisa Utang: <strong id="bayarUtangSisa" class="text-danger">Rp 0</strong>
          </small>
        </div>

        <!-- Input Nominal -->
        <div class="mb-3">
          <label class="form-label small fw-bold">Nominal Bayar</label>
          <div class="input-group">
            <span class="input-group-text fw-bold">Rp</span>
            <input type="text"
                   id="bayarUtangNominal"
                   class="form-control form-control-lg text-end font-monospace fw-bold"
                   placeholder="0"
                   oninput="formatInputRupiahJS(this)"
                   autocomplete="off">
          </div>

          <!-- Tombol Cepat -->
          <div class="d-flex gap-1 mt-2 flex-wrap">
            <button type="button" class="btn btn-sm btn-success fw-bold" onclick="setBayarUtangPas()">
              <i class="bi bi-check-lg"></i> Uang Pas
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setBayarUtangNominal(10000)">10rb</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setBayarUtangNominal(20000)">20rb</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setBayarUtangNominal(50000)">50rb</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="setBayarUtangNominal(100000)">100rb</button>
          </div>
        </div>

        <!-- Keterangan -->
        <div class="mb-2">
          <label class="form-label small fw-bold">Keterangan (Opsional)</label>
          <input type="text"
                 id="bayarUtangKeterangan"
                 class="form-control form-control-sm"
                 placeholder="Catatan...">
        </div>

        <div id="alertBayarUtang"></div>

      </div>

      <div class="modal-footer py-2 bg-light">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-sm btn-success fw-bold" onclick="submitBayarUtang()">
          <i class="bi bi-check-lg me-1"></i> Bayar Sekarang
        </button>
      </div>

    </div>
  </div>
</div>


<script>
// ============================================================
// GLOBAL SCANNER DETECTOR (FIXED v2)
// Scanner HANYA masuk ke #inputScan.
// Ketikan manual di kolom lain (Uang Diterima, QTY, dll) tetap normal.
// ============================================================
(function() {
  const SCAN_SPEED_THRESHOLD = 80; // ms antar karakter scanner
  const MIN_SCAN_LENGTH = 3;       // minimal panjang barcode

  let buffer = '';
  let lastKeyTime = 0;
  let pendingReplay = []; // karakter yang mungkin manual, untuk dikembalikan
  let replayTimer = null;

  const MANUAL_INPUT_SELECTOR = 'input, textarea, select, [contenteditable="true"]';

  function resetBuffer() {
    buffer = '';
    lastKeyTime = 0;
    pendingReplay = [];
    if (replayTimer) {
      clearTimeout(replayTimer);
      replayTimer = null;
    }
  }

  function isAllowedKey(e) {
    if (e.ctrlKey || e.altKey || e.metaKey) return false;
    if (e.key.length > 1 && e.key !== 'Enter' && e.key !== 'Tab') return false;
    return true;
  }

  // Replay karakter yang tertahan ke input asal (kalau ternyata manual)
  function flushPendingToActiveInput() {
    if (pendingReplay.length === 0) return;
    const activeEl = document.activeElement;
    if (activeEl && activeEl.matches(MANUAL_INPUT_SELECTOR)) {
      for (const ch of pendingReplay) {
        // Insert karakter di posisi cursor
        if (typeof activeEl.setRangeText === 'function') {
          const start = activeEl.selectionStart ?? activeEl.value.length;
          const end = activeEl.selectionEnd ?? activeEl.value.length;
          activeEl.setRangeText(ch, start, end, 'end');
        } else {
          activeEl.value += ch;
        }
        activeEl.dispatchEvent(new Event('input', { bubbles: true }));
      }
    }
    pendingReplay = [];
  }

  document.addEventListener('keydown', function(e) {
    if (!isAllowedKey(e)) return;

    const activeEl = document.activeElement;

    // 1. Fokus sudah di #inputScan → biarkan normal
    if (activeEl && activeEl.id === 'inputScan') {
      resetBuffer();
      return;
    }

    // 2. Enter/Tab → cek apakah buffer scanner
    if (e.key === 'Enter' || e.key === 'Tab') {
      if (buffer.length >= MIN_SCAN_LENGTH) {
        // Scanner terdeteksi
        e.preventDefault();
        e.stopPropagation();

        const scannedCode = buffer;
        resetBuffer();

        const inputScan = document.getElementById('inputScan');
        if (inputScan) {
          inputScan.focus();
          inputScan.value = scannedCode;
          inputScan.dispatchEvent(new Event('input', { bubbles: true }));
          inputScan.dispatchEvent(new KeyboardEvent('keydown', {
            key: 'Enter', code: 'Enter', keyCode: 13, which: 13,
            bubbles: true, cancelable: true
          }));
        }
      } else {
        // Bukan scanner → kalau ada pendingReplay, kembalikan ke input asal
        flushPendingToActiveInput();
        resetBuffer();
      }
      return;
    }

    // 3. Karakter printable
    if (e.key.length === 1) {
      const now = Date.now();
      const delta = now - lastKeyTime;
      lastKeyTime = now;

      // Jeda lama → pasti manual → kembalikan pending, reset
      if (delta > SCAN_SPEED_THRESHOLD && buffer.length > 0) {
        flushPendingToActiveInput();
        buffer = '';
      }

      const isInManualInput = activeEl && activeEl.matches(MANUAL_INPUT_SELECTOR);

      if (isInManualInput) {
        // Tahan karakter dulu, jangan langsung masuk input.
        // Kalau dalam 80ms tidak ada karakter lanjutan → dianggap manual → replay.
        e.preventDefault();
        e.stopPropagation();
        buffer += e.key;
        pendingReplay.push(e.key);

        if (replayTimer) clearTimeout(replayTimer);
        replayTimer = setTimeout(() => {
          // Tidak ada karakter lanjutan → manual → kembalikan ke input
          flushPendingToActiveInput();
          buffer = '';
          replayTimer = null;
        }, SCAN_SPEED_THRESHOLD);
        return;
      }

      // Fokus di luar input → kumpulkan ke buffer saja
      buffer += e.key;
    }
  }, true);

  document.addEventListener('mousedown', resetBuffer, true);
})();
</script>

<!-- ============================================================ -->
<?php require_once BASE_PATH . 'partials/kasirfooter.php'; ?>
