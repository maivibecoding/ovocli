<?php

require_once __DIR__ . '/vendor/autoload.php';

use Stelin\OVOID;
use Stelin\Exception\ApiException;

// Contoh penggunaan ovoid:
// Inisialisasi dengan device ID unik (string stabil per device/instalasi)
$deviceId = 'my-unique-device-id-' . substr(md5(gethostname()), 0, 16);
$ovo = new OVOID($deviceId);

echo "OVOID library initialized successfully with deviceId: {$deviceId}\n";

/*
// Alur Login:
// 1. Request OTP
// $otp = $ovo->auth->requestOtp('+62812xxxxxxx', $deviceId)['otp'];
// $otpRefId = $otp['otp_ref_id'];
// $otpType  = $otp['type'];

// 2. Validasi OTP (kode 6 digit SMS / magic link)
// $validated = $ovo->auth->validateOtp('+62812xxxxxxx', $deviceId, $code, $otpRefId, $otpType);

// 3. Login dengan PIN
// $login = $ovo->auth->loginWithPin(
//     '+62812xxxxxxx',
//     $pin,
//     $deviceId,
//     $validated['otp']['otp_token'],
//     $validated['otp']['otp_ref_id']
// );

// 4. Set Access Token & Cek Saldo
// $ovo->client->setAccessToken($login['auth']['access_token']);
// $balance = $ovo->balance->inquiryBalance();
// print_r($balance);
*/
