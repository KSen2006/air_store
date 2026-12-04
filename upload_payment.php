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

function getPromptPayQrImageUrl($target, $amount = 0, $size = 250) {
    $payload = generatePromptPayPayload($target, $amount);
    if (empty($payload)) {
        return 'images/qrcode.jpg';
    }
    return "https://api.qrserver.com/v1/create-qr-code/?size={$size}x{$size}&data=" . urlencode($payload);
}

// 1. ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : (int)($_POST['order_id'] ?? 0);

if ($order_id <= 0) {
    header("Location: my_orders.php");
    exit();
}

// 2. ดึงข้อมูลคำสั่งซื้อและตรวจสอบว่าเป็นของลูกค้ารายนี้จริง
$stmt = $conn->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();
$order_res = $stmt->get_result();

if ($order_res->num_rows === 0) {
    $stmt->close();
    header("Location: my_orders.php");
    exit();
}
$order = $order_res->fetch_assoc();
$stmt->close();

// ดึงรายการสินค้าในคำสั่งซื้อนี้เพื่อแสดงสรุปให้ลูกค้าตรวจสอบ
$items_stmt = $conn->prepare("
    SELECT oi.quantity, oi.price, p.name, p.brand, p.btu 
    FROM order_items oi 
    LEFT JOIN products p ON oi.product_id = p.id 
    WHERE oi.order_id = ?
");
$items_stmt->bind_param("i", $order_id);
$items_stmt->execute();
$order_items = $items_stmt->get_result();

// 3. ดึงข้อมูลร้านค้าจาก store_settings เพื่อสร้าง QR Code PromptPay ล็อกยอดเงิน
$store_res = $conn->query("SELECT store_name, phone, qr_code FROM store_settings WHERE id = 1");
$store_info = ($store_res && $store_res->num_rows > 0) ? $store_res->fetch_assoc() : [];

$store_name = !empty($store_info['store_name']) ? $store_info['store_name'] : 'AirStore';
$promptpay_phone = !empty($store_info['phone']) ? $store_info['phone'] : '063-416-8254';
$fallback_qr = !empty($store_info['qr_code']) ? $store_info['qr_code'] : 'images/qrcode.jpg';

// สร้าง URL รูป QR Code ที่ระบุยอดชำระตามจริง ($order['total_price'])
$dynamic_qr_url = getPromptPayQrImageUrl($promptpay_phone, $order['total_price'], 250);

$errors = [];

// 4. ประมวลผลเมื่อลูกค้ากดส่งหลักฐานการชำระเงิน
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $shipping_address = trim($_POST['shipping_address'] ?? '');

    if (empty($shipping_address)) {
        $errors[] = "กรุณากรอกที่อยู่สำหรับจัดส่งและติดตั้งเครื่องปรับอากาศ";
    }

    $uploaded_path = $order['payment_proof'] ?? '';

    if (isset($_FILES['payment_proof']) && $_FILES['payment_proof']['error'] === UPLOAD_ERR_OK) {
        $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
        $file_ext = strtolower(pathinfo($_FILES['payment_proof']['name'], PATHINFO_EXTENSION));
        $file_size = $_FILES['payment_proof']['size'];
        $tmp_name = $_FILES['payment_proof']['tmp_name'];

        if (!in_array($file_ext, $allowed_exts)) {
            $errors[] = "รองรับเฉพาะไฟล์รูปภาพสลิปนามสกุล JPG, JPEG, PNG หรือ WEBP เท่านั้น";
        } elseif ($file_size > 5 * 1024 * 1024) {
            $errors[] = "ขนาดไฟล์สลิปต้องไม่เกิน 5MB";
        } else {
            // ด่านคัดกรองสลิปเบื้องต้น: ตรวจสอบว่าเป็นไฟล์ภาพจริงและเช็กสัดส่วนของสลิปธนาคาร
            $img_info = @getimagesize($tmp_name);
            if ($img_info === false) {
                $errors[] = "ไฟล์ที่อัปโหลดไม่ใช่รูปภาพที่ถูกต้อง กรุณาเลือกไฟล์รูปภาพสลิปโอนเงินเท่านั้น";
            } else {
                $width = $img_info[0];
                $height = $img_info[1];

                if ($width < 250 || $height < 350) {
                    $errors[] = "รูปภาพมีความละเอียดต่ำเกินไป (ขนาดเล็กกว่าสลิปมาตรฐาน) กรุณาอัปโหลดภาพสลิปที่ชัดเจน";
                } elseif ($width > ($height * 1.3)) {
                    $errors[] = "สัดส่วนรูปภาพไม่ถูกต้อง (สลิปโอนเงินต้องเป็นภาพแนวตั้ง) กรุณาตรวจสอบและเลือกไฟล์ใหม่";
                }
            }

            if (empty($errors)) {
                $upload_dir = "uploads/payments/";
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $new_filename = time() . "_" . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['payment_proof']['name']));
                $target_file = $upload_dir . $new_filename;

                if (move_uploaded_file($tmp_name, $target_file)) {
                    $uploaded_path = $target_file;
                } else {
                    $errors[] = "เกิดข้อผิดพลาดในการอัปโหลดไฟล์สลิป กรุณาลองใหม่อีกครั้ง";
                }
            }
        }
    } else {
        $errors[] = "กรุณาแนบรูปภาพสลิปหลักฐานการโอนเงิน";
    }

    if (empty($errors)) {
        // ตรวจสอบว่าตาราง orders มีคอลัมน์ admin_note หรือไม่ เพื่อล้างหมายเหตุเก่าเมื่อส่งสลิปใหม่
        $has_note_col = $conn->query("SHOW COLUMNS FROM orders LIKE 'admin_note'");
        if ($has_note_col && $has_note_col->num_rows > 0) {
            $up_stmt = $conn->prepare("UPDATE orders SET shipping_address = ?, payment_proof = ?, status = 'รอตรวจสอบ', admin_note = NULL WHERE id = ? AND user_id = ?");
        } else {
            $up_stmt = $conn->prepare("UPDATE orders SET shipping_address = ?, payment_proof = ?, status = 'รอตรวจสอบ' WHERE id = ? AND user_id = ?");
        }
        $up_stmt->bind_param("ssii", $shipping_address, $uploaded_path, $order_id, $user_id);

        if ($up_stmt->execute()) {
            $up_stmt->close();
            header("Location: my_orders.php?status=" . urlencode('รอตรวจสอบ'));
            exit();
        } else {
            $errors[] = "ไม่สามารถบันทึกข้อมูลลงฐานข้อมูลได้: " . $conn->error;
        }
        $up_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>แจ้งชำระเงินคำสั่งซื้อ #<?= $order_id ?> - <?= htmlspecialchars($store_name) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      display: flex;
      flex-direction: column;
      min-height: 100vh;
      background-color: #f4f7fb;
    }
    main {
      flex: 1;
    }
    .qr-panel {
      background: linear-gradient(180deg, #eff6ff 0%, #ffffff 100%);
      border: 2px solid #bfdbfe;
      border-radius: 16px;
    }
    #slipPreview {
      max-height: 240px;
      object-fit: contain;
      display: none;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-lg-10">

      <!-- ส่วนหัวและปุ่มย้อนกลับ -->
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
          <h2 class="fw-bold text-dark mb-1">💳 แจ้งชำระเงินและแนบหลักฐาน</h2>
          <p class="text-muted small mb-0">รหัสคำสั่งซื้อ <strong class="text-primary">#<?= $order_id ?></strong> | สแกน QR PromptPay ที่ระบุยอดชำระอัตโนมัติ</p>
        </div>
        <a href="my_orders.php" class="btn btn-outline-secondary btn-sm px-3">⬅️ กลับหน้าคำสั่งซื้อของฉัน</a>
      </div>

      <!-- แจ้งเตือนกรณีแอดมินตีกลับสลิปเดิม (หลักฐานไม่ถูกต้อง) -->
      <?php if (trim($order['status']) === 'หลักฐานไม่ถูกต้อง'): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4" role="alert">
          <h6 class="fw-bold mb-1">⚠️ หลักฐานการชำระเงินก่อนหน้านี้ไม่ถูกต้อง</h6>
          <p class="small mb-0">
            <?php if (!empty($order['admin_note'])): ?>
              <strong>หมายเหตุจากเจ้าหน้าที่:</strong> <?= htmlspecialchars($order['admin_note']) ?> — 
            <?php endif; ?>
            กรุณาตรวจสอบยอดโอนและอัปโหลดรูปภาพสลิปที่ถูกต้องใหม่อีกครั้ง
          </p>
        </div>
      <?php endif; ?>

      <!-- แจ้งเตือน Error จากระบบตรวจสอบไฟล์ -->
      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-4" role="alert">
          <ul class="mb-0 ps-3">
            <?php foreach ($errors as $e): ?>
              <li><?= htmlspecialchars($e) ?></li>
            <?php endforeach; ?>
          </ul>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <div class="row g-4">
        <!-- ฝั่งซ้าย: สแกน QR Code PromptPay ล็อกยอดเงินอัตโนมัติ + สรุปรายการ -->
        <div class="col-md-5">
          <div class="qr-panel p-4 text-center shadow-sm h-100 d-flex flex-column justify-content-between">
            <div>
              <span class="badge bg-primary px-3 py-2 mb-2">🇹🇭 Thai QR Payment (PromptPay)</span>
              <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($store_name) ?></h5>
              <p class="text-muted small mb-3">หมายเลขพร้อมเพย์: <strong><?= htmlspecialchars($promptpay_phone) ?></strong></p>

              <div class="my-2">
                <img src="<?= htmlspecialchars($dynamic_qr_url) ?>" 
                     alt="PromptPay QR Code" 
                     class="img-fluid border rounded-3 p-2 bg-white shadow-sm"
                     style="width: 230px; height: 230px;"
                     onerror="this.src='<?= htmlspecialchars($fallback_qr) ?>';">
              </div>

              <div class="alert alert-info py-2 mt-3 mb-3">
                <div class="small text-secondary">ยอดชำระที่ระบุใน QR Code อัตโนมัติ</div>
                <div class="fs-4 fw-bold text-danger"><?= number_format($order['total_price'], 2) ?> บาท</div>
                <div class="small text-muted">สแกนผ่านแอปธนาคาร ยอดเงินจะขึ้นทันทีไม่ต้องพิมพ์เอง</div>
              </div>
            </div>

            <!-- สรุปรายการสินค้าในออเดอร์ -->
            <div class="text-start border-top pt-3">
              <div class="small fw-bold text-secondary mb-2">📦 รายการสินค้าในคำสั่งซื้อนี้:</div>
              <ul class="list-unstyled small mb-0">
                <?php while ($it = $order_items->fetch_assoc()): ?>
                  <li class="d-flex justify-content-between border-bottom py-1">
                    <span class="text-truncate me-2"><?= htmlspecialchars($it['name'] ?? 'สินค้า') ?> (x<?= $it['quantity'] ?>)</span>
                    <span class="fw-semibold text-nowrap"><?= number_format($it['price'] * $it['quantity'], 2) ?> ฿</span>
                  </li>
                <?php endwhile; ?>
              </ul>
            </div>
          </div>
        </div>

        <!-- ฝั่งขวา: ฟอร์มกรอกที่อยู่จัดส่งและอัปโหลดสลิป -->
        <div class="col-md-7">
          <div class="card border-0 shadow-sm p-4 bg-white h-100">
            <h5 class="fw-bold text-dark border-bottom pb-3 mb-3">📝 ข้อมูลการจัดส่งและหลักฐานการโอนเงิน</h5>

            <form method="POST" enctype="multipart/form-data">
              <input type="hidden" name="order_id" value="<?= $order_id ?>">

              <!-- ที่อยู่จัดส่ง -->
              <div class="mb-3">
                <label for="shipping_address" class="form-label fw-bold">
                  📍 ที่อยู่สำหรับจัดส่งและติดตั้งเครื่องปรับอากาศ <span class="text-danger">*</span>
                </label>
                <textarea name="shipping_address" id="shipping_address" class="form-control" rows="4" 
                          placeholder="ระบุชื่อผู้รับ เบอร์โทรศัพท์ติดต่อ บ้านเลขที่ ถนน ตำบล อำเภอ จังหวัด และรหัสไปรษณีย์..." required><?= htmlspecialchars($_POST['shipping_address'] ?? ($order['shipping_address'] ?? '')) ?></textarea>
              </div>

              <!-- อัปโหลดสลิป -->
              <div class="mb-4">
                <label for="payment_proof" class="form-label fw-bold">
                  🧾 แนบรูปภาพสลิปการโอนเงิน (.jpg, .png, .webp) <span class="text-danger">*</span>
                </label>
                <input type="file" name="payment_proof" id="payment_proof" class="form-control" accept="image/*" required onchange="previewPaymentSlip(event)">
                <div class="form-text">ระบบตรวจสอบขนาดและสัดส่วนสลิปอัตโนมัติ (ต้องเป็นภาพแนวตั้งจากแอปธนาคาร ขนาดไม่เกิน 5MB)</div>

                <!-- แจ้งเตือนฝั่ง Client หากเลือกรูปที่ไม่ใช่สลิป -->
                <div id="clientSlipWarning" class="alert alert-danger py-2 small mt-2 d-none"></div>

                <!-- กรอบแสดงตัวอย่างสลิปที่เลือก -->
                <div class="text-center mt-3">
                  <img id="slipPreview" class="img-thumbnail shadow-sm" alt="ตัวอย่างสลิปโอนเงิน">
                </div>
              </div>

              <div class="d-grid gap-2 pt-2">
                <button type="submit" id="btnSubmitPayment" class="btn btn-success btn-lg fw-bold shadow-sm">
                  ✅ ยืนยันการแจ้งชำระเงิน
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>

    </div>
  </div>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function previewPaymentSlip(event) {
  const input = event.target;
  const preview = document.getElementById('slipPreview');
  const warningBox = document.getElementById('clientSlipWarning');

  warningBox.classList.add('d-none');
  warningBox.textContent = '';

  if (input.files && input.files[0]) {
    const file = input.files[0];

    if (file.size > 5 * 1024 * 1024) {
      warningBox.textContent = '⚠️ ขนาดไฟล์เกิน 5MB กรุณาเลือกไฟล์ใหม่';
      warningBox.classList.remove('d-none');
      input.value = '';
      preview.style.display = 'none';
      return;
    }

    const reader = new FileReader();
    reader.onload = function(e) {
      const img = new Image();
      img.onload = function() {
        // ตรวจสอบความละเอียดและสัดส่วนเบื้องต้นของสลิปธนาคาร
        if (img.width < 250 || img.height < 350) {
          warningBox.textContent = '⚠️ รูปภาพมีขนาดเล็กเกินไป กรุณาอัปโหลดรูปภาพสลิปโอนเงินที่ชัดเจน';
          warningBox.classList.remove('d-none');
          input.value = '';
          preview.style.display = 'none';
        } else if (img.width > img.height * 1.3) {
          warningBox.textContent = '⚠️ รูปภาพนี้เป็นแนวนอน (ไม่ใช่สัดส่วนสลิปโอนเงิน) กรุณาเลือกรูปสลิปแนวตั้งจากแอปธนาคาร';
          warningBox.classList.remove('d-none');
          input.value = '';
          preview.style.display = 'none';
        } else {
          preview.src = e.target.result;
          preview.style.display = 'inline-block';
        }
      };
      img.src = e.target.result;
    };
    reader.readAsDataURL(file);
  } else {
    preview.src = '';
    preview.style.display = 'none';
  }
}
</script>
</body>
</html>