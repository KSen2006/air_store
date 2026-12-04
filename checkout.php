<?php
session_start();
include 'includes/db.php';

// ==================== ฟังก์ชันสร้าง QR Code PromptPay ล็อกยอดเงินอัตโนมัติ ====================
function crc16_promptpay($data) {
    $crc = 0xFFFF;
    for ($i = 0; $i < strlen($data); $i++) {
        $x = (($crc >> 8) ^ ord($data[$i])) & 0xFF;
        $x ^= $x >> 4;
        $crc = (($crc << 8) ^ ($x << 12) ^ ($x << 5) ^ $x) & 0xFFFF;
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

function generatePromptPayPayload($target, $amount = 0) {
    $target = preg_replace('/[^0-9]/', '', $target);

    if (strlen($target) == 10) {
        $target_formatted = '0066' . substr($target, 1);
        $sub_tag = '01';
    } elseif (strlen($target) == 13) {
        $target_formatted = $target;
        $sub_tag = '02';
    } else {
        return '';
    }

    $aid = '0016A000000677010111';
    $acc = $sub_tag . str_pad(strlen($target_formatted), 2, '0', STR_PAD_LEFT) . $target_formatted;
    $merchant_info = $aid . $acc;
    $tag29 = '29' . str_pad(strlen($merchant_info), 2, '0', STR_PAD_LEFT) . $merchant_info;

    $poi_method = ($amount > 0) ? '010212' : '010211';
    $payload = '000201' . $poi_method . $tag29 . '5303764' . '5802TH';

    if ($amount > 0) {
        $amount_str = number_format((float)$amount, 2, '.', '');
        $payload .= '54' . str_pad(strlen($amount_str), 2, '0', STR_PAD_LEFT) . $amount_str;
    }

    $payload .= '6304';
    $payload .= crc16_promptpay($payload);

    return $payload;
}

function getPromptPayQrImageUrl($target, $amount = 0, $size = 240) {
    $payload = generatePromptPayPayload($target, $amount);
    if (empty($payload)) {
        return 'images/qrcode.jpg';
    }
    return "https://api.qrserver.com/v1/create-qr-code/?size={$size}x{$size}&data=" . urlencode($payload);
}

// 1. ตรวจสอบสิทธิ์ผู้ใช้งาน
if (!isset($_SESSION['user_id']) || !is_numeric($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];

// ตรวจสอบว่าผู้ใช้มีตัวตนจริงในระบบ
$user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
$user_check->bind_param("i", $user_id);
$user_check->execute();
$user_result = $user_check->get_result();
if ($user_result->num_rows === 0) {
    header("Location: error.php?code=404&title=ไม่พบผู้ใช้&message=บัญชีผู้ใช้ของคุณไม่มีอยู่ในระบบ");
    exit();
}
$user_check->close();

// 2. ตรวจสอบตะกร้าสินค้า
if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    header("Location: error.php?code=400&title=ตะกร้าว่างเปล่า&message=กรุณาเพิ่มสินค้าในตะกร้าก่อนทำรายการสั่งซื้อ");
    exit();
}

// 3. เริ่มต้น Database Transaction เพื่อความปลอดภัยของข้อมูล
$conn->begin_transaction();

try {
    $total = 0;
    $cart_items_data = [];

    // ตรวจสอบสต็อกและคำนวณราคาจริงจากฐานข้อมูลก่อนทำการสั่งซื้อ
    foreach ($_SESSION['cart'] as $product_id => $item) {
        $product_id = (int) $product_id;
        $qty = (int) $item['quantity'];

        $stmt = $conn->prepare("SELECT price, stock, name FROM products WHERE id = ? FOR UPDATE");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $product = $res->fetch_assoc();
        $stmt->close();

        if (!$product) {
            throw new Exception("ไม่พบสินค้าบางรายการในระบบ");
        }

        if ($product['stock'] < $qty) {
            throw new Exception("สินค้า \"" . $product['name'] . "\" มีจำนวนคงเหลือไม่เพียงพอ (คงเหลือ: " . $product['stock'] . " เครื่อง)");
        }

        $price = $product['price'];
        $total += $price * $qty;

        $cart_items_data[] = [
            'product_id' => $product_id,
            'quantity'   => $qty,
            'price'      => $price
        ];
    }

    // สร้างคำสั่งซื้อใหม่ (กำหนดสถานะเริ่มต้นเป็น 'รอดำเนินการ')
    $order_stmt = $conn->prepare("INSERT INTO orders (user_id, total_price, status) VALUES (?, ?, 'รอดำเนินการ')");
    $order_stmt->bind_param("id", $user_id, $total);
    $order_stmt->execute();
    $order_id = $conn->insert_id;
    $order_stmt->close();

    // บันทึกรายการสินค้าในคำสั่งซื้อ และตัดสต็อกสินค้า
    foreach ($cart_items_data as $c_item) {
        $insert_item = $conn->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
        $insert_item->bind_param("iiid", $order_id, $c_item['product_id'], $c_item['quantity'], $c_item['price']);
        $insert_item->execute();
        $insert_item->close();

        $update_stock = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
        $update_stock->bind_param("ii", $c_item['quantity'], $c_item['product_id']);
        $update_stock->execute();
        $update_stock->close();
    }

    // ยืนยันการบันทึกข้อมูลทั้งหมด
    $conn->commit();

    // ล้างตะกร้าสินค้า
    unset($_SESSION['cart']);

} catch (Exception $e) {
    $conn->rollback();
    header("Location: error.php?code=400&title=เกิดข้อผิดพลาดในการสั่งซื้อ&message=" . urlencode($e->getMessage()));
    exit();
}

// 4. ดึงข้อมูลร้านค้าจากตาราง store_settings เพื่อสร้าง QR Code PromptPay ตามยอดชำระจริง ($total)
$store_res = $conn->query("SELECT store_name, phone, qr_code FROM store_settings WHERE id = 1");
$store_info = ($store_res && $store_res->num_rows > 0) ? $store_res->fetch_assoc() : [];

$store_name = !empty($store_info['store_name']) ? $store_info['store_name'] : 'AirStore';
$promptpay_phone = !empty($store_info['phone']) ? $store_info['phone'] : '063-416-8254';
$fallback_qr = !empty($store_info['qr_code']) ? $store_info['qr_code'] : 'images/qrcode.jpg';

// สร้าง URL รูปภาพ QR Code ที่ล็อกยอดชำระ $total บาท อัตโนมัติ
$dynamic_qr_url = getPromptPayQrImageUrl($promptpay_phone, $total, 240);
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>สั่งซื้อสำเร็จ - <?= htmlspecialchars($store_name) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      display: flex;
      flex-direction: column;
      min-height: 100vh;
      background-color: #f8f9fa;
    }
    main {
      flex: 1;
    }
    .success-card {
      max-width: 580px;
      width: 100%;
      border-radius: 16px;
    }
    .qr-box {
      background: linear-gradient(180deg, #f0f7ff 0%, #ffffff 100%);
      border: 2px solid #cfe2ff;
      border-radius: 14px;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5 d-flex align-items-center justify-content-center">
  <div class="card p-4 p-md-5 shadow-sm border-0 text-center success-card bg-white">
    <div class="mb-2">
      <span class="display-4 text-success">✅</span>
    </div>
    
    <h2 class="fw-bold text-success mb-2">การสั่งซื้อเสร็จสมบูรณ์</h2>
    <p class="text-muted small mb-3">ขอบคุณที่เลือกใช้บริการกับ <?= htmlspecialchars($store_name) ?></p>

    <div class="alert alert-light border py-2 mb-3">
      รหัสคำสั่งซื้อของคุณคือ <strong class="fs-4 text-primary">#<?= $order_id ?></strong><br>
      ยอดชำระสุทธิ: <strong class="text-danger fs-4"><?= number_format($total, 2) ?> ฿</strong>
    </div>

    <!-- ส่วนสแกน QR Code PromptPay ล็อกยอดเงินอัตโนมัติ -->
    <div class="qr-box p-3 mb-4">
      <span class="badge bg-primary px-3 py-2 mb-2">🇹🇭 สแกนจ่ายผ่าน Thai QR PromptPay</span>
      <div class="small text-secondary mb-2">
        ชื่อบัญชีร้าน: <strong><?= htmlspecialchars($store_name) ?></strong> | พร้อมเพย์: <strong><?= htmlspecialchars($promptpay_phone) ?></strong>
      </div>

      <div class="my-2">
        <img src="<?= htmlspecialchars($dynamic_qr_url) ?>" 
             alt="PromptPay QR Code" 
             class="img-fluid border rounded-3 p-2 bg-white shadow-sm"
             style="width: 220px; height: 220px;"
             onerror="this.src='<?= htmlspecialchars($fallback_qr) ?>';">
      </div>

      <div class="small text-primary fw-semibold mt-2">
        💡 ระบบระบุยอดเงิน <span class="text-danger fw-bold"><?= number_format($total, 2) ?> บาท</span> ใน QR Code ให้อัตโนมัติแล้ว
      </div>
    </div>

    <div class="d-grid gap-2">
      <!-- ปุ่มตรงไปหน้าแนบสลิปทันที -->
      <a href="upload_payment.php?order_id=<?= $order_id ?>" class="btn btn-success btn-lg shadow-sm fw-bold">
        💳 แนบสลิป / แจ้งชำระเงินทันที
      </a>
      
      <!-- ปุ่มดูรายการคำสั่งซื้อทั้งหมด -->
      <a href="my_orders.php" class="btn btn-outline-secondary">
        ดูรายการคำสั่งซื้อทั้งหมดของฉัน
      </a>
    </div>
  </div>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>