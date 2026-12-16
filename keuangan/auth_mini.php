<?php
if (session_status() === PHP_SESSION_NONE) session_start();

function isKeuanganUnlocked(): bool {
    return !empty($_SESSION['keuangan_unlocked_until']) && time() < $_SESSION['keuangan_unlocked_until'];
}
function unlockKeuangan(): void { $_SESSION['keuangan_unlocked_until'] = time() + 900; }
function lockKeuangan(): void { unset($_SESSION['keuangan_unlocked_until']); }
function verifyKeuanganPin(string $pin): bool {
    if (!defined('KEUANGAN_PIN')) return false;
    if (KEUANGAN_PIN === '') return false;
    return hash_equals(KEUANGAN_PIN, $pin);
}
function sisaWaktuUnlock(): int {
    if (!isKeuanganUnlocked()) return 0;
    return max(0, $_SESSION['keuangan_unlocked_until'] - time());
}
