<?php
// ฟังก์ชันคำนวณ Checksum CRC16 (CCITT-FALSE) ตามมาตรฐาน EMVCo PromptPay
function crc16_promptpay($data) {
    $crc = 0xFFFF;
    for ($i = 0; $i < strlen($data); $i++) {
        $x = (($crc >> 8) ^ ord($data[$i])) & 0xFF;
        $x ^= $x >> 4;
        $crc = (($crc << 8) ^ ($x << 12) ^ ($x << 5) ^ $x) & 0xFFFF;
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

// ฟังก์ชันสร้าง Payload สำหรับ PromptPay (รองรับทั้งเบอร์มือถือ 10 หลัก และเลขบัตรประชาชน/นิติบุคคล 13 หลัก)
function generatePromptPayPayload($target, $amount = 0) {
    // ลบขีดและช่องว่างออกให้เหลือแต่ตัวเลข
    $target = preg_replace('/[^0-9]/', '', $target);

    if (strlen($target) == 10) {
        // กรณีเบอร์มือถือ (แปลง 08x-xxx-xxxx เป็น 00668xxxxxxxx)
        $target_formatted = '0066' . substr($target, 1);
        $sub_tag = '01';
    } elseif (strlen($target) == 13) {
        // กรณีเลขบัตรประชาชน / เลขผู้เสียภาษี 13 หลัก
        $target_formatted = $target;
        $sub_tag = '02';
    } else {
        return '';
    }

    // Tag 29: Merchant Account Information (PromptPay)
    $aid = '0016A000000677010111';
    $acc = $sub_tag . str_pad(strlen($target_formatted), 2, '0', STR_PAD_LEFT) . $target_formatted;
    $merchant_info = $aid . $acc;
    $tag29 = '29' . str_pad(strlen($merchant_info), 2, '0', STR_PAD_LEFT) . $merchant_info;

    // ประกอบโครงสร้างหลัก EMVCo
    // 010212 = Dynamic QR (ล็อกยอดเงินโอนครั้งเดียว), 010211 = Static QR
    $poi_method = ($amount > 0) ? '010212' : '010211';

    $payload = '000201' . $poi_method . $tag29 . '5303764' . '5802TH';

    // Tag 54: ระบุจำนวนเงิน (ทศนิยม 2 ตำแหน่ง)
    if ($amount > 0) {
        $amount_str = number_format((float)$amount, 2, '.', '');
        $payload .= '54' . str_pad(strlen($amount_str), 2, '0', STR_PAD_LEFT) . $amount_str;
    }

    // ปิดท้ายด้วย Tag 63 (CRC16 Checksum)
    $payload .= '6304';
    $payload .= crc16_promptpay($payload);

    return $payload;
}

// ฟังก์ชันคืนค่า URL รูปภาพ QR Code พร้อมใช้งานทันที
function getPromptPayQrImageUrl($target, $amount = 0, $size = 250) {
    $payload = generatePromptPayPayload($target, $amount);
    if (empty($payload)) {
        return 'images/qrcode.jpg'; // รูปสำรองกรณีเบอร์โทรไม่ถูกต้อง
    }
    return "https://api.qrserver.com/v1/create-qr-code/?size={$size}x{$size}&data=" . urlencode($payload);
}
?>