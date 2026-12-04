<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';

$error_msg = '';

// ดึงข้อมูลร้านค้า (กำหนดค่าเริ่มต้นกัน Error กรณียังไม่มีข้อมูลในตาราง)
$res = $conn->query("SELECT * FROM store_settings WHERE id = 1");
$settings = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : [
    'store_name' => 'AirStore',
    'phone'      => '',
    'address'    => '',
    'logo'       => '',
    'qr_code'    => ''
];

// ฟังก์ชันจัดการอัปโหลดรูปภาพอย่างปลอดภัย
function uploadSettingImage($file_input, $prefix, $old_path) {
    if (empty($_FILES[$file_input]['name'])) {
        return ['status' => true, 'path' => $old_path];
    }

    $allowed_ext = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $ext = strtolower(pathinfo($_FILES[$file_input]['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed_ext)) {
        return ['status' => false, 'msg' => 'รองรับเฉพาะไฟล์รูปภาพ (.jpg, .png, .webp) เท่านั้น'];
    }

    if (!is_dir('../uploads')) {
        mkdir('../uploads', 0755, true);
    }

    $new_filename = 'uploads/' . $prefix . '_' . time() . '.' . $ext;
    if (move_uploaded_file($_FILES[$file_input]['tmp_name'], '../' . $new_filename)) {
        // ลบไฟล์เก่าทิ้งถ้ามีอยู่จริงและไม่ใช่ไฟล์เริ่มต้นของระบบ
        if (!empty($old_path) && file_exists('../' . $old_path) && strpos($old_path, 'images/') === false) {
            @unlink('../' . $old_path);
        }
        return ['status' => true, 'path' => $new_filename];
    }

    return ['status' => false, 'msg' => 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์'];
}

// อัปเดตข้อมูลร้านเมื่อกดบันทึก
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $store_name = trim($_POST['store_name']);
    $phone      = trim($_POST['phone']);
    $address    = trim($_POST['address']);

    $upload_logo = uploadSettingImage('logo', 'logo', $settings['logo']);
    $upload_qr   = uploadSettingImage('qr_code', 'qrcode', $settings['qr_code']);

    if (!$upload_logo['status']) {
        $error_msg = $upload_logo['msg'];
    } elseif (!$upload_qr['status']) {
        $error_msg = $upload_qr['msg'];
    } else {
        $logo    = $upload_logo['path'];
        $qr_code = $upload_qr['path'];

        // ตรวจสอบว่ามีแถว id = 1 อยู่แล้วหรือไม่
        $check = $conn->query("SELECT id FROM store_settings WHERE id = 1");
        if ($check && $check->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE store_settings SET store_name=?, phone=?, address=?, logo=?, qr_code=? WHERE id = 1");
            $stmt->bind_param("sssss", $store_name, $phone, $address, $logo, $qr_code);
        } else {
            $stmt = $conn->prepare("INSERT INTO store_settings (id, store_name, phone, address, logo, qr_code) VALUES (1, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $store_name, $phone, $address, $logo, $qr_code);
        }

        if ($stmt->execute()) {
            header("Location: store_settings.php?success=1");
            exit();
        } else {
            $error_msg = "ไม่สามารถบันทึกข้อมูลลงฐานข้อมูลได้: " . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>ตั้งค่าข้อมูลร้านค้า - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    html, body {
      height: 100%;
    }
    body {
      display: flex;
      flex-direction: column;
    }
    main {
      flex: 1;
    }
    .preview-box {
      background-color: #f8fafc;
      border: 2px dashed #cbd5e1;
      border-radius: 12px;
      padding: 1.25rem;
      text-align: center;
      min-height: 180px;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      transition: border-color 0.2s, background-color 0.2s;
    }
    .preview-box:hover {
      border-color: #0d6efd;
    }
    [data-theme="dark"] .preview-box {
      background-color: rgba(15, 23, 42, 0.7);
      border-color: #475569;
    }
    [data-theme="dark"] .preview-box:hover {
      border-color: #38bdf8;
    }
    .preview-img {
      max-height: 130px;
      max-width: 100%;
      object-fit: contain;
      border-radius: 8px;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-lg-10">

      <!-- ส่วนหัวหน้า -->
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
          <h2 class="fw-bold text-dark mb-1">⚙️ ตั้งค่าข้อมูลร้านค้า</h2>
          <p class="text-muted small mb-0">จัดการชื่อร้าน ช่องทางติดต่อ โลโก้ และ QR Code สำหรับรับชำระเงิน</p>
        </div>
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm px-3">⬅️ กลับหน้าแดชบอร์ด</a>
      </div>

      <!-- แจ้งเตือนสถานะ -->
      <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
          <strong>✅ สำเร็จ!</strong> บันทึกข้อมูลการตั้งค่าร้านค้าเรียบร้อยแล้ว
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <?php if ($error_msg !== ''): ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4" role="alert">
          <strong>⚠️ เกิดข้อผิดพลาด:</strong> <?= htmlspecialchars($error_msg) ?>
        </div>
      <?php endif; ?>

      <form method="POST" enctype="multipart/form-data">
        <div class="row g-4">
          
          <!-- ฝั่งซ้าย: ข้อมูลทั่วไปของร้าน -->
          <div class="col-lg-7">
            <div class="card settings-card h-100">
              <div class="card-header border-bottom py-3">
                <h6 class="fw-bold mb-0 text-primary">🏪 ข้อมูลทั่วไปและช่องทางติดต่อ</h6>
              </div>
              <div class="card-body p-4">
                <div class="mb-3">
                  <label class="form-label fw-semibold text-secondary small">ชื่อร้านค้า <span class="text-danger">*</span></label>
                  <input type="text" name="store_name" class="form-control" placeholder="ระบุชื่อร้านค้า..." value="<?= htmlspecialchars($settings['store_name']) ?>" required>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-semibold text-secondary small">เบอร์โทรศัพท์ติดต่อ <span class="text-danger">*</span></label>
                  <input type="text" name="phone" class="form-control" placeholder="เช่น 063-416-8254" value="<?= htmlspecialchars($settings['phone']) ?>" required>
                </div>

                <div class="mb-0">
                  <label class="form-label fw-semibold text-secondary small">ที่อยู่ร้านค้า <span class="text-danger">*</span></label>
                  <textarea name="address" class="form-control" rows="4" placeholder="ระบุที่อยู่สำหรับแสดงหน้าติดต่อเราและใบเสร็จ..." required><?= htmlspecialchars($settings['address']) ?></textarea>
                </div>
              </div>
            </div>
          </div>

          <!-- ฝั่งขวา: โลโก้ และ QR Code ชำระเงิน -->
          <div class="col-lg-5">
            <div class="card settings-card h-100">
              <div class="card-header border-bottom py-3">
                <h6 class="fw-bold mb-0 text-primary">🖼️ โลโก้ & QR Code ชำระเงิน</h6>
              </div>
              <div class="card-body p-4">
                
                <!-- โลโก้ร้าน -->
                <div class="mb-4">
                  <label class="form-label fw-semibold text-secondary small">โลโก้ร้านค้าปัจจุบัน</label>
                  <div class="preview-box mb-2">
                    <?php 
                      $logo_src = (!empty($settings['logo']) && file_exists('../' . $settings['logo'])) 
                                  ? '../' . htmlspecialchars($settings['logo']) 
                                  : 'https://placehold.co/200x100?text=No+Logo';
                    ?>
                    <img id="logoPreview" src="<?= $logo_src ?>" class="preview-img" alt="Logo Preview">
                  </div>
                  <input type="file" name="logo" id="logoInput" class="form-control form-control-sm" accept="image/*">
                  <div class="form-text text-muted" style="font-size: 0.75rem;">แนะนำไฟล์ PNG พื้นหลังโปร่งใส (ขนาดไม่เกิน 2MB)</div>
                </div>

                <!-- QR Code ชำระเงิน -->
                <div class="mb-0">
                  <label class="form-label fw-semibold text-secondary small">QR Code รับชำระเงิน (PromptPay / บัญชีร้าน)</label>
                  <div class="preview-box mb-2">
                    <?php 
                      $qr_src = (!empty($settings['qr_code']) && file_exists('../' . $settings['qr_code'])) 
                                ? '../' . htmlspecialchars($settings['qr_code']) 
                                : 'https://placehold.co/150x150?text=No+QR+Code';
                    ?>
                    <img id="qrPreview" src="<?= $qr_src ?>" class="preview-img" alt="QR Code Preview">
                  </div>
                  <input type="file" name="qr_code" id="qrInput" class="form-control form-control-sm" accept="image/*">
                  <div class="form-text text-muted" style="font-size: 0.75rem;">รูปนี้จะแสดงให้ลูกค้าสแกนโอนเงินในหน้าชำระเงิน</div>
                </div>

              </div>
            </div>
          </div>

          <!-- ปุ่มบันทึกข้อมูล -->
          <div class="col-12">
            <div class="card settings-card p-3">
              <div class="d-flex justify-content-end gap-2">
                <a href="dashboard.php" class="btn btn-outline-secondary px-4">ยกเลิก</a>
                <button type="submit" class="btn btn-primary px-5 fw-bold shadow-sm">💾 บันทึกการตั้งค่า</button>
              </div>
            </div>
          </div>

        </div>
      </form>

    </div>
  </div>
</main>

<?php include '../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // แสดงตัวอย่างรูปภาพทันทีเมื่อเลือกไฟล์ใหม่
  function bindImagePreview(inputId, previewId) {
    const input = document.getElementById(inputId);
    const preview = document.getElementById(previewId);
    if (input && preview) {
      input.addEventListener('change', function (e) {
        const file = e.target.files[0];
        if (file) {
          const reader = new FileReader();
          reader.onload = function (event) {
            preview.src = event.target.result;
          };
          reader.readAsDataURL(file);
        }
      });
    }
  }

  bindImagePreview('logoInput', 'logoPreview');
  bindImagePreview('qrInput', 'qrPreview');
</script>
</body>
</html>