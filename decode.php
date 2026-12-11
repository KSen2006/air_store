<?php
$cipher_key = 'AirStore_Secret_Key_2026_Kornpol';
$stored = 'ENC:0PC8alVTuc6jp+BPTZffnDNduwJm4B074/PKL06xho8=';

$raw = base64_decode(substr($stored, 4));
$iv  = substr($raw, 0, 16);
$enc = substr($raw, 16);
$key = hash('sha256', $cipher_key, true);
$plain_password = openssl_decrypt($enc, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

echo "รหัสผ่านของคุณคือ: <b>" . htmlspecialchars($plain_password) . "</b>";
?>