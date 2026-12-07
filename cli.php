<?php

require_once __DIR__ . '/vendor/autoload.php';

use Stelin\OVOID;
use Stelin\TokenCache;
use Stelin\Exception\ApiException;
use Stelin\Exception\OvoidException;

// 1. Inisialisasi Device ID yang stabil
$deviceFile = __DIR__ . '/.ovo-device.txt';
if (file_exists($deviceFile)) {
    $deviceId = trim((string) file_get_contents($deviceFile));
} else {
    $deviceId = sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
    file_put_contents($deviceFile, $deviceId);
}

$tokenFile = __DIR__ . '/.ovo-token.json';
$pendingOtpFile = __DIR__ . '/.ovo-otp-pending.json';

// Inisialisasi instance OVOID
$ovo = new OVOID($deviceId);

// Helper function untuk input
function prompt(string $message): string {
    echo $message . ": ";
    $line = fgets(STDIN);
    return trim($line !== false ? $line : '');
}

// Helper untuk format nomor HP Indonesia (+62)
function formatPhone(string $phone): string {
    $phone = preg_replace('/[^0-9+]/', '', $phone);
    if (str_starts_with($phone, '08')) {
        return '+628' . substr($phone, 2);
    }
    if (str_starts_with($phone, '628')) {
        return '+' . $phone;
    }
    if (str_starts_with($phone, '+62')) {
        return $phone;
    }
    return $phone;
}

// Cek apakah ada token yang tersimpan & valid
function checkActiveSession(OVOID $ovo, string $tokenFile): ?array {
    $auth = TokenCache::load($tokenFile);
    if ($auth !== null && !empty($auth['access_token'])) {
        $ovo->client->setAccessToken($auth['access_token']);
        return $auth;
    }
    return null;
}

while (true) {
    $auth = checkActiveSession($ovo, $tokenFile);
    $isLoggedIn = ($auth !== null);

    echo "\n======================================================\n";
    echo "               OVO CLI CLIENT (PHP 8.5)               \n";
    echo "======================================================\n";
    echo "Device ID : {$deviceId}\n";
    if ($isLoggedIn) {
        $expires = isset($auth['expires_in']) ? date('Y-m-d H:i:s', (int) $auth['expires_in']) : 'Unknown';
        echo "Status    : \033[32mTERHUBUNG / LOGIN AKTIF\033[0m (Berlaku s/d: {$expires})\n";
    } else {
        echo "Status    : \033[33mBELUM LOGIN\033[0m\n";
    }
    echo "------------------------------------------------------\n";
    echo " [1] Request OTP (WhatsApp / SMS)\n";
    echo " [2] Validasi OTP & Login dengan PIN\n";
    echo " [3] Cek Saldo (Inquiry Balance)\n";
    echo " [4] Cek Riwayat Transaksi (History)\n";
    echo " [5] Cek Status KYC & Akun\n";
    echo " [6] Cek Daftar Bank (Master Ref Bank)\n";
    echo " [7] Transfer Sesama OVO (Cek Nama -> Konfirmasi -> Kirim)\n";
    echo " [8] Transfer Rekening Bank (Inquiry Nama -> Konfirmasi -> Kirim)\n";
    echo " [9] Cek QRIS (Scan QR -> Cek Nama Merchant)\n";
    echo " [10] Lihat Detail Token / Sesi Saat Ini\n";
    echo " [11] Logout / Hapus Sesi\n";
    echo " [0] Keluar\n";
    echo "======================================================\n";

    $pilihan = prompt("Pilih menu (0-11)");

    switch ($pilihan) {
        case '1':
            echo "\n--- 1. REQUEST OTP ---\n";
            $rawPhone = prompt("Masukkan nomor HP OVO (contoh: 08123456789)");
            if (empty($rawPhone)) {
                echo "Nomor HP tidak boleh kosong.\n";
                break;
            }
            $msisdn = formatPhone($rawPhone);
            echo "Format nomor yang dikirim: {$msisdn}\n";

            echo "\nPilih saluran pengiriman OTP:\n";
            echo " [1] WhatsApp (Rekomendasi)\n";
            echo " [2] SMS\n";
            $channelChoice = prompt("Pilihan saluran (1/2, default 1)");
            $channel = ($channelChoice === '2') ? 'SMS' : 'WhatsApp';
            echo "Saluran dipilih: {$channel}\n";

            try {
                echo "Mengirim request OTP ke server OVO via {$channel}...\n";
                $res = $ovo->auth->requestOtp($msisdn, $deviceId, $channel);
                $otpData = $res['otp'] ?? [];

                // Simpan data pending OTP agar tidak hilang
                $otpData['msisdn'] = $msisdn;
                $otpData['channel'] = $channel;
                TokenCache::savePendingOtp($pendingOtpFile, $otpData);

                echo "\033[32m[SUKSES] Request OTP terkirim via {$channel}!\033[0m\n";
                echo "- Ref ID      : " . ($otpData['otp_ref_id'] ?? '-') . "\n";
                echo "- Type        : " . ($otpData['type'] ?? '-') . "\n";
                echo "- Media       : " . ($otpData['reff_type'] ?? $channel) . "\n";
                echo "- Cooldown    : " . ($otpData['cooldown_period'] ?? 60) . " detik\n";
                echo "\nSilakan cek pesan OTP di {$channel} Anda, lalu pilih menu [2] untuk verifikasi.\n";
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] Gagal Request OTP: {$e->getMessage()}\033[0m\n";
                echo "Kode Error: " . ($e->responseCode ?? 'N/A') . " (HTTP {$e->httpStatus})\n";
                if ($e->responseCode === 'OV00618') {
                    echo "\033[33m[INFO] Nomor tidak terdaftar di WhatsApp (OV00618). Coba saluran SMS.\033[0m\n";
                } elseif ($e->responseCode === 'OV00047') {
                    echo "\033[33m[INFO] Gangguan WhatsApp OTP (OV00047: Negative Health Check). Coba saluran SMS.\033[0m\n";
                }
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '2':
            echo "\n--- 2. VALIDASI OTP & LOGIN DENGAN PIN ---\n";
            $pendingOtp = TokenCache::loadPendingOtp($pendingOtpFile, true);

            $defaultPhone = $pendingOtp['msisdn'] ?? '';
            $defaultRefId = $pendingOtp['otp_ref_id'] ?? '';
            $defaultType  = $pendingOtp['type'] ?? 'LOGIN';

            if (!empty($defaultPhone)) {
                echo "Nomor HP terdaftar OTP: \033[36m{$defaultPhone}\033[0m\n";
                $inputPhone = prompt("Tekan Enter untuk gunakan nomor di atas, atau ketik nomor lain");
                $msisdn = !empty($inputPhone) ? formatPhone($inputPhone) : $defaultPhone;
            } else {
                $inputPhone = prompt("Nomor HP (contoh: 0812...)");
                $msisdn = formatPhone($inputPhone);
            }

            if (empty($msisdn)) {
                echo "Nomor HP wajib diisi.\n";
                break;
            }

            $otpPrompt = isset($pendingOtp['length']) ? "Masukkan {$pendingOtp['length']} Digit Kode OTP" : "Masukkan Kode OTP";
            $otpCode = prompt($otpPrompt);
            if (empty($otpCode)) {
                echo "Kode OTP wajib diisi.\n";
                break;
            }

            if (!empty($defaultRefId)) {
                $otpRefId = $defaultRefId;
                echo "Menggunakan OTP Ref ID: {$otpRefId}\n";
            } else {
                $otpRefId = prompt("OTP Ref ID");
            }

            $otpType = $defaultType;

            $pin = prompt("Masukkan 6 Digit PIN OVO Anda");
            if (empty($pin)) {
                echo "PIN wajib diisi.\n";
                break;
            }

            try {
                echo "\n1. Memvalidasi kode OTP...\n";
                $validated = $ovo->auth->validateOtp($msisdn, $deviceId, $otpCode, $otpRefId, $otpType);
                $otpToken = $validated['otp']['otp_token'] ?? null;
                $validatedRefId = $validated['otp']['otp_ref_id'] ?? $otpRefId;

                if (!$otpToken) {
                    echo "\033[31m[ERROR] Gagal mendapatkan otp_token dari server.\033[0m\n";
                    break;
                }
                echo "\033[32m[✓] OTP tervalidasi.\033[0m\n";

                echo "2. Melakukan Login dengan PIN (terenkripsi RSA)...\n";
                $login = $ovo->auth->loginWithPin(
                    $msisdn,
                    $pin,
                    $deviceId,
                    $otpToken,
                    $validatedRefId
                );

                if (!empty($login['auth']['access_token'])) {
                    TokenCache::save($tokenFile, $login['auth']);
                    $ovo->client->setAccessToken($login['auth']['access_token']);

                    // Hapus pending OTP karena sudah berhasil dipakai
                    if (file_exists($pendingOtpFile)) {
                        @unlink($pendingOtpFile);
                    }

                    echo "\033[32m[SUKSES] Berhasil Login ke Akun OVO!\033[0m\n";
                    echo "Access Token berhasil disimpan di: " . basename($tokenFile) . "\n";
                } else {
                    echo "\033[31m[!] Respon server tidak menyertakan access_token.\033[0m\n";
                    print_r($login);
                }
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] Login Gagal: {$e->getMessage()}\033[0m\n";
                echo "Kode Error: " . ($e->responseCode ?? 'N/A') . " (HTTP {$e->httpStatus})\n";
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '3':
            echo "\n--- 3. CEK SALDO (INQUIRY BALANCE) ---\n";
            if (!$isLoggedIn) {
                echo "\033[33mSilakan login terlebih dahulu via menu [1] & [2].\033[0m\n";
                break;
            }

            try {
                echo "Mengambil data saldo...\n";
                $res = $ovo->balance->inquiryBalance();
                $cards = $res['data'] ?? [];

                echo "\n================ HASIL SALDO OVO ================\n";
                $ovoCash = $cards['001']['card_balance'] ?? null;
                $ovoPoints = $cards['600']['card_balance'] ?? null;

                if ($ovoCash !== null) {
                    echo "💵 OVO Cash   : Rp " . number_format((float) $ovoCash, 0, ',', '.') . "\n";
                }
                if ($ovoPoints !== null) {
                    echo "⭐ OVO Points : " . number_format((float) $ovoPoints, 0, ',', '.') . " Points\n";
                }

                if ($ovoCash === null && $ovoPoints === null) {
                    echo "Data mentah saldo:\n";
                    print_r($res);
                }
                echo "=================================================\n";
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] Gagal cek saldo: {$e->getMessage()}\033[0m\n";
                echo "Kode Error: " . ($e->responseCode ?? 'N/A') . "\n";
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '4':
            echo "\n--- 4. CEK RIWAYAT TRANSAKSI ---\n";
            if (!$isLoggedIn) {
                echo "\033[33mSilakan login terlebih dahulu.\033[0m\n";
                break;
            }

            $page = (int) (prompt("Halaman ke (default: 1)") ?: '1');
            $limit = (int) (prompt("Jumlah data (default: 5)") ?: '5');

            try {
                echo "Mengambil riwayat transaksi...\n";
                $res = $ovo->history->getTransactionHistory($page, $limit);
                $orders = $res['orders'] ?? $res['data'] ?? $res;

                echo "\n================ RIWAYAT TRANSAKSI ================\n";
                if (empty($orders)) {
                    echo "Belum ada transaksi ditemukan atau respon kosong.\n";
                } else {
                    print_r($orders);
                }
                echo "===================================================\n";
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] {$e->getMessage()}\033[0m (Kode: " . ($e->responseCode ?? 'N/A') . ")\n";
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '5':
            echo "\n--- 5. CEK STATUS KYC & AKUN ---\n";
            if (!$isLoggedIn) {
                echo "\033[33mSilakan login terlebih dahulu.\033[0m\n";
                break;
            }

            try {
                echo "1. Cek status upgrade KYC...\n";
                $upgradeStatus = $ovo->kyc->getCustomerUpgradeStatus();
                print_r($upgradeStatus);

                echo "\n2. Cek status eKYC...\n";
                $kycCheck = $ovo->kyc->getKycStatus();
                print_r($kycCheck);
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] {$e->getMessage()}\033[0m (Kode: " . ($e->responseCode ?? 'N/A') . ")\n";
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '6':
            echo "\n--- 6. CEK DAFTAR BANK TRANSFER ---\n";
            if (!$isLoggedIn) {
                echo "\033[33mSilakan login terlebih dahulu.\033[0m\n";
                break;
            }

            try {
                echo "Mengambil daftar master bank...\n";
                $bankList = $ovo->transfer->getBankList();
                $banks = $bankList['bankTypes'] ?? $bankList['bank'] ?? $bankList['data'] ?? $bankList;
                if (is_array($banks)) {
                    echo "Total bank terdaftar: " . count($banks) . "\n";
                    echo "Contoh 5 bank pertama:\n";
                    $sample = array_slice($banks, 0, 5);
                    print_r($sample);
                } else {
                    print_r($bankList);
                }
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] {$e->getMessage()}\033[0m\n";
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '7':
            echo "\n--- 7. TRANSFER SESAMA OVO (P2P) ---\n";
            if (!$isLoggedIn) {
                echo "\033[33mSilakan login terlebih dahulu.\033[0m\n";
                break;
            }

            $targetPhone = prompt("Masukkan nomor HP OVO tujuan (contoh: 0812...)");
            if (empty($targetPhone)) {
                break;
            }
            $targetPhone = formatPhone($targetPhone);

            echo "\nMemeriksa akun OVO penerima {$targetPhone}...\n";
            try {
                $verify = $ovo->transfer->verifyCustomerIsOvo($targetPhone, '10000', '');
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] Verifikasi Akun OVO Gagal: {$e->getMessage()}\033[0m (Kode: " . ($e->responseCode ?? 'N/A') . ")\n";
                break;
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
                break;
            }

            $recipientName = $verify['fullName'] ?? $verify['nickName'] ?? $verify['fullNameMasking'] ?? null;
            if (!$recipientName && isset($verify['data'])) {
                $recipientName = $verify['data']['fullName'] ?? $verify['data']['nickName'] ?? null;
            }

            echo "\n---------------- DETAIL PENERIMA OVO ----------------\n";
            echo "Nomor HP      : {$targetPhone}\n";
            echo "Nama Penerima : \033[32;1m" . ($recipientName ?: 'Ditemukan (Nama tidak dipublish)') . "\033[0m\n";
            echo "-----------------------------------------------------\n";

            $amount = prompt("Masukkan nominal transfer (min. 10000, tekan Enter untuk 10000)");
            if ($amount === '') {
                $amount = '10000';
            }
            if ((int) $amount < 10000) {
                echo "\033[31m[ERROR] Nominal minimal transfer adalah Rp 10.000.\033[0m\n";
                break;
            }

            $message = prompt("Pesan/Catatan transfer (opsional, tekan Enter untuk lewati)");

            try {
                echo "\n================ KONFIRMASI TRANSFER P2P ================\n";
                echo "Nomor HP      : {$targetPhone}\n";
                echo "Nama Penerima : \033[32;1m" . ($recipientName ?? 'Ditemukan') . "\033[0m\n";
                echo "Nominal       : Rp " . number_format((float) $amount, 0, ',', '.') . "\n";
                echo "Catatan       : " . ($message ?: '-') . "\n";
                echo "=========================================================\n";

                $confirm = prompt("Apakah Anda yakin ingin memproses transfer ini? (y/n)");
                if (strtolower($confirm) !== 'y') {
                    echo "Transfer dibatalkan.\n";
                    break;
                }

                echo "Memproses transfer P2P...\n";
                $transferResult = $ovo->transfer->transferP2p((string) $amount, $targetPhone, '', $message);
                echo "\033[32;1m[SUKSES] Transfer sesama OVO berhasil diproses!\033[0m\n";
                print_r($transferResult);
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] Transfer Gagal: {$e->getMessage()}\033[0m (Kode: " . ($e->responseCode ?? 'N/A') . ")\n";
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '8':
            echo "\n--- 8. TRANSFER REKENING BANK ---\n";
            if (!$isLoggedIn) {
                echo "\033[33mSilakan login terlebih dahulu.\033[0m\n";
                break;
            }

            echo "Mengambil daftar master bank...\n";
            try {
                $bankListRes = $ovo->transfer->getBankList();
                $bankTypes = $bankListRes['bankTypes'] ?? [];
            } catch (\Throwable $e) {
                $bankTypes = [];
            }

            echo "Bank populer:\n";
            echo " [014] BANK BCA\n";
            echo " [002] BANK BRI\n";
            echo " [008] BANK MANDIRI\n";
            echo " [009] BANK BNI\n";
            echo " [022] BANK CIMB NIAGA\n";
            echo " [013] BANK PERMATA\n";
            echo " (Ketik kode 3 digit bank lain jika ada)\n";

            $bankCode = prompt("Masukkan kode bank tujuan (contoh: 014)");
            if (empty($bankCode)) {
                break;
            }

            $bankName = '';
            foreach ($bankTypes as $bt) {
                if (($bt['value'] ?? '') === $bankCode) {
                    $bankName = $bt['name'] ?? '';
                    break;
                }
            }
            if (empty($bankName)) {
                $bankName = prompt("Nama bank tidak otomatis terdeteksi. Masukkan nama bank (contoh: BANK BCA)");
            } else {
                echo "Bank dipilih: \033[36m{$bankName}\033[0m\n";
            }

            $accountNoDest = prompt("Masukkan nomor rekening tujuan");
            if (empty($accountNoDest)) {
                break;
            }

            echo "\nMemeriksa nomor rekening ke {$bankName}...\n";
            try {
                $inquiry = $ovo->transfer->inquiryTransfer($accountNoDest, $bankCode, $bankName, '10000', '');
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] Rekening Tidak Ditemukan / Gagal: {$e->getMessage()}\033[0m (Kode: " . ($e->responseCode ?? 'N/A') . ")\n";
                break;
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
                break;
            }

            $accName = $inquiry['accountName'] ?? $inquiry['accountNameDestination'] ?? ($inquiry['data']['accountName'] ?? null);
            $adminFee = $inquiry['adminFee'] ?? ($inquiry['data']['adminFee'] ?? 2500);

            echo "\n---------------- HASIL CEK REKENING ----------------\n";
            echo "Bank Tujuan   : {$bankName} ({$bankCode})\n";
            echo "No. Rekening  : {$accountNoDest}\n";
            echo "Nama Pemilik  : \033[32;1m" . ($accName ?: 'Ditemukan (Nama Tersembunyi)') . "\033[0m\n";
            echo "Biaya Admin   : Rp " . number_format((float) $adminFee, 0, ',', '.') . "\n";
            echo "----------------------------------------------------\n";

            $amount = prompt("Masukkan nominal transfer (min. 10000, tekan Enter untuk 10000)");
            if ($amount === '') {
                $amount = '10000';
            }
            if ((int) $amount < 10000) {
                echo "\033[31m[ERROR] Nominal minimal transfer adalah Rp 10.000.\033[0m\n";
                break;
            }

            $message = prompt("Pesan/Keterangan (opsional, tekan Enter untuk lewati)");

            try {
                if ($amount !== '10000' || $message !== '') {
                    echo "Mengupdate rincian nominal transfer...\n";
                    $inquiry = $ovo->transfer->inquiryTransfer($accountNoDest, $bankCode, $bankName, (string) $amount, $message);
                    $accName = $inquiry['accountName'] ?? $inquiry['accountNameDestination'] ?? $accName;
                    $adminFee = $inquiry['adminFee'] ?? $adminFee;
                }

                $transactionId = $inquiry['transactionId'] ?? ($inquiry['data']['transactionId'] ?? '');
                $totalDebit = (float) $amount + (float) $adminFee;

                echo "\n================ KONFIRMASI TRANSFER BANK ================\n";
                echo "Bank Tujuan   : {$bankName} ({$bankCode})\n";
                echo "No. Rekening  : {$accountNoDest}\n";
                echo "Nama Pemilik  : \033[32;1m" . ($accName ?? 'Ditemukan') . "\033[0m\n";
                echo "Nominal       : Rp " . number_format((float) $amount, 0, ',', '.') . "\n";
                echo "Biaya Admin   : Rp " . number_format((float) $adminFee, 0, ',', '.') . "\n";
                echo "Total Debit   : Rp " . number_format($totalDebit, 0, ',', '.') . "\n";
                echo "Catatan       : " . ($message ?: '-') . "\n";
                echo "==========================================================\n";

                $confirm = prompt("Lanjutkan transfer uang ke pemilik rekening di atas? (y/n)");
                if (strtolower($confirm) !== 'y') {
                    echo "Transfer dibatalkan.\n";
                    break;
                }

                echo "1. Mengambil nomor kartu pengirim (OVO Cash)...\n";
                $balRes = $ovo->balance->inquiryBalance();
                $senderCardNo = $balRes['data']['001']['card_no'] ?? '';
                if (empty($senderCardNo)) {
                    $senderCardNo = prompt("Nomor kartu pengirim tidak ditemukan otomatis. Masukkan nomor kartu OVO Cash (8009...)");
                }

                echo "2. Mengeksekusi transfer bank...\n";
                $transferResult = $ovo->transfer->transferBankDirect(
                    (string) $accName,
                    (string) $senderCardNo,
                    (string) $accountNoDest,
                    (string) $amount,
                    (string) $bankCode,
                    (string) $bankName,
                    (string) $message,
                    '',
                    (string) $transactionId
                );

                echo "\033[32;1m[SUKSES] Transfer Bank Berhasil!\033[0m\n";
                print_r($transferResult);
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] Transfer Bank Gagal: {$e->getMessage()}\033[0m (Kode: " . ($e->responseCode ?? 'N/A') . ")\n";
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '9':
            echo "\n--- 9. CEK QRIS (SCAN & CEK NAMA MERCHANT) ---\n";
            if (!$isLoggedIn) {
                echo "\033[33mSilakan login terlebih dahulu.\033[0m\n";
                break;
            }

            $qrString = prompt("Masukkan string payload QRIS (teks EMVCo / URL QR)");
            if (empty($qrString)) {
                break;
            }

            try {
                echo "Memeriksa QRIS di server OVO...\n";
                $scanRes = $ovo->qris->qrScanPay($qrString);
                $details = $scanRes['details'] ?? $scanRes;
                $merchant = $details['merchant'] ?? [];
                $merchantName = $merchant['name'] ?? ($merchant['external']['name'] ?? 'Merchant Tidak Diketahui');

                echo "\n================ DETAIL QRIS MERCHANT ================\n";
                echo "Nama Merchant : \033[32;1m{$merchantName}\033[0m\n";
                echo "Scan ID       : " . ($details['scanId'] ?? '-') . "\n";
                echo "Tipe QR       : " . ($scanRes['qrType'] ?? '-') . "\n";
                echo "Nominal Tagih : Rp " . number_format((float) ($details['totalAmount'] ?? 0), 0, ',', '.') . "\n";
                echo "Biaya Fee     : Rp " . number_format((float) ($details['fee'] ?? 0), 0, ',', '.') . "\n";
                echo "======================================================\n";
            } catch (ApiException $e) {
                echo "\033[31m[ERROR] Gagal Scan QRIS: {$e->getMessage()}\033[0m (Kode: " . ($e->responseCode ?? 'N/A') . ")\n";
            } catch (\Throwable $e) {
                echo "\033[31m[ERROR] " . $e->getMessage() . "\033[0m\n";
            }
            break;

        case '10':
            echo "\n--- 10. DETAIL TOKEN & SESI ---\n";
            if ($isLoggedIn && $auth) {
                echo "Access Token  : " . substr($auth['access_token'] ?? '', 0, 30) . "... [disembunyikan]\n";
                echo "Token Type    : " . ($auth['token_type'] ?? 'Bearer') . "\n";
                echo "Expires Epoch : " . ($auth['expires_in'] ?? '-') . "\n";
                echo "Expires Waktu : " . (isset($auth['expires_in']) ? date('Y-m-d H:i:s', (int) $auth['expires_in']) : '-') . "\n";
                echo "Lokasi File   : {$tokenFile}\n";
            } else {
                echo "Belum ada token sesi yang tersimpan.\n";
            }
            break;

        case '11':
            echo "\n--- 11. LOGOUT / HAPUS SESI ---\n";
            if (file_exists($tokenFile)) {
                unlink($tokenFile);
                $ovo->client->setAccessToken(null);
                echo "\033[32m[SUKSES] File sesi token (.ovo-token.json) telah dihapus.\033[0m\n";
            } else {
                echo "Tidak ada sesi yang tersimpan.\n";
            }
            break;

        case '0':
            echo "\nKeluar dari program. Sampai jumpa!\n";
            exit(0);

        default:
            echo "Pilihan tidak valid.\n";
            break;
    }
}
