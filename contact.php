<?php
session_start();
include 'includes/db.php';

// ดึงข้อมูลร้านค้าจากตาราง store_settings
$store_name = 'AirStore';
$store_phone = '063-416-8254';
$store_address = '332 ถนนพิชิตรังสรรค์ ตำบลในเมือง อำเภอเมือง จังหวัดอุบลราชธานี 34000';

$res_store = $conn->query("SELECT * FROM store_settings WHERE id = 1");
if ($res_store && $res_store->num_rows > 0) {
    $store_data = $res_store->fetch_assoc();
    if (!empty($store_data['store_name'])) $store_name = $store_data['store_name'];
    if (!empty($store_data['phone']))      $store_phone = $store_data['phone'];
    if (!empty($store_data['address']))    $store_address = $store_data['address'];
}

$emails = [
    '65201280088@utc.ac.th',
    '68319092004@utc.ac.th',
    'sawattrakul@gmail.com',
];

$sent_success = false;
$form_errors = [];
$sender_name  = '';
$sender_email = '';
$sender_phone = '';
$topic = 'สอบถามข้อมูลสินค้า';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sender_name  = trim($_POST['sender_name'] ?? '');
    $sender_email = trim($_POST['sender_email'] ?? '');
    $sender_phone = trim($_POST['sender_phone'] ?? '');
    $topic        = trim($_POST['topic'] ?? 'สอบถามข้อมูลสินค้า');
    $message      = trim($_POST['message'] ?? '');

    if (mb_strlen($sender_name) < 2) {
        $form_errors[] = 'กรุณากรอกชื่อผู้ติดต่ออย่างน้อย 2 ตัวอักษร';
    }
    if (!filter_var($sender_email, FILTER_VALIDATE_EMAIL)) {
        $form_errors[] = 'รูปแบบอีเมลผู้ติดต่อไม่ถูกต้อง';
    }
    $phone_only_digits = preg_replace('/[^0-9]/', '', $sender_phone);
    if (strlen($phone_only_digits) < 9 || strlen($phone_only_digits) > 10) {
        $form_errors[] = 'กรุณากรอกเบอร์โทรศัพท์สำหรับติดต่อกลับให้ถูกต้อง (9-10 หลัก)';
    }
    if (mb_strlen($message) < 10) {
        $form_errors[] = 'กรุณากรอกรายละเอียดข้อความอย่างน้อย 10 ตัวอักษร';
    }

    if (empty($form_errors)) {
        // บันทึกลงตาราง contact_messages หากมีอยู่แล้วในฐานข้อมูล
        $chk_tbl = @$conn->query("SHOW TABLES LIKE 'contact_messages'");
        if ($chk_tbl && $chk_tbl->num_rows > 0) {
            // ตรวจสอบว่ามีคอลัมน์ sender_phone หรือยัง เพื่อไม่ให้พังหากยังไม่รัน ALTER TABLE
            $has_phone_col = false;
            $c_chk = @$conn->query("SHOW COLUMNS FROM contact_messages LIKE 'sender_phone'");
            if ($c_chk && $c_chk->num_rows > 0) {
                $has_phone_col = true;
            }

            if ($has_phone_col) {
                $stmt = $conn->prepare("INSERT INTO contact_messages (sender_name, sender_email, sender_phone, topic, message) VALUES (?, ?, ?, ?, ?)");
                if ($stmt) {
                    $stmt->bind_param("sssss", $sender_name, $sender_email, $sender_phone, $topic, $message);
                    $stmt->execute();
                    $stmt->close();
                }
            } else {
                $stmt = $conn->prepare("INSERT INTO contact_messages (sender_name, sender_email, topic, message) VALUES (?, ?, ?, ?)");
                if ($stmt) {
                    $stmt->bind_param("ssss", $sender_name, $sender_email, $topic, $message);
                    $stmt->execute();
                    $stmt->close();
                }
            }
        }
        $sent_success = true;
        $sender_name = '';
        $sender_email = '';
        $sender_phone = '';
        $message = '';
    }
}

$phone_digits = preg_replace('/[^0-9]/', '', $store_phone);
$map_query = urlencode($store_address);
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>ติดต่อเรา - <?= htmlspecialchars($store_name) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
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
    .contact-hero {
      background: linear-gradient(135deg, #0d6efd 0%, #0a4ec3 100%);
      color: #fff;
      border-radius: 1.25rem;
    }
    .info-icon {
      width: 42px;
      height: 42px;
      border-radius: 0.75rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background-color: rgba(13, 110, 253, 0.1);
      color: #0d6efd;
      flex-shrink: 0;
    }
    .map-frame {
      width: 100%;
      height: 320px;
      border: 0;
      border-radius: 1rem;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5">
  <!-- ส่วนหัว -->
  <div class="contact-hero p-4 p-md-5 mb-4 shadow-sm text-center">
    <span class="badge bg-white text-primary fw-semibold px-3 py-2 rounded-pill mb-2">
      <i class="bi bi-headset me-1"></i> ศูนย์บริการลูกค้า
    </span>
    <h1 class="fw-bold mb-2">ติดต่อ <?= htmlspecialchars($store_name) ?></h1>
    <p class="mb-0 opacity-90">สอบถามข้อมูลเครื่องปรับอากาศ คำนวณ BTU นัดหมายติดตั้ง หรือบริการหลังการขาย</p>
  </div>

  <!-- แถบช่องทางติดต่อด่วน 3 ช่อง -->
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="card border-0 shadow-sm rounded-4 h-100 p-3 bg-white">
        <div class="d-flex align-items-center gap-3">
          <div class="info-icon fs-5"><i class="bi bi-telephone-fill"></i></div>
          <div>
            <div class="small text-muted">สายด่วนโทรศัพท์</div>
            <a href="tel:<?= htmlspecialchars($phone_digits) ?>" class="fw-bold text-dark text-decoration-none fs-6">
              <?= htmlspecialchars($store_phone) ?>
            </a>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card border-0 shadow-sm rounded-4 h-100 p-3 bg-white">
        <div class="d-flex align-items-center gap-3">
          <div class="info-icon fs-5"><i class="bi bi-clock-fill"></i></div>
          <div>
            <div class="small text-muted">เวลาทำการ</div>
            <div class="fw-bold text-dark fs-6">ทุกวัน 08:30 – 18:00 น.</div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card border-0 shadow-sm rounded-4 h-100 p-3 bg-white">
        <div class="d-flex align-items-center gap-3">
          <div class="info-icon fs-5"><i class="bi bi-shield-check"></i></div>
          <div>
            <div class="small text-muted">การรับประกัน</div>
            <div class="fw-bold text-dark fs-6">ติดตั้งมาตรฐาน &amp; ดูแลหลังขาย</div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ข้อมูลติดต่อ + ฟอร์มส่งข้อความ -->
  <div class="row g-4 mb-4">
    <div class="col-lg-5">
      <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
        <h5 class="fw-bold text-primary border-bottom pb-3 mb-4">
          <i class="bi bi-shop me-2"></i>ข้อมูลติดต่อ <?= htmlspecialchars($store_name) ?>
        </h5>

        <div class="d-flex gap-3 mb-3">
          <div class="info-icon"><i class="bi bi-telephone"></i></div>
          <div>
            <div class="small text-muted fw-semibold">โทรศัพท์</div>
            <a href="tel:<?= htmlspecialchars($phone_digits) ?>" class="fw-bold text-dark text-decoration-none">
              <?= htmlspecialchars($store_phone) ?>
            </a>
          </div>
        </div>

        <div class="d-flex gap-3 mb-3">
          <div class="info-icon"><i class="bi bi-envelope"></i></div>
          <div class="flex-grow-1">
            <div class="small text-muted fw-semibold mb-1">อีเมล</div>
            <?php foreach ($emails as $em): ?>
              <div class="d-flex align-items-center justify-content-between small py-1">
                <a href="mailto:<?= htmlspecialchars($em) ?>" class="text-dark text-decoration-none">
                  <?= htmlspecialchars($em) ?>
                </a>
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 copy-email-btn"
                        data-email="<?= htmlspecialchars($em) ?>" title="คัดลอกอีเมล">
                  <i class="bi bi-clipboard"></i>
                </button>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="d-flex gap-3 mb-4">
          <div class="info-icon"><i class="bi bi-geo-alt"></i></div>
          <div>
            <div class="small text-muted fw-semibold">ที่อยู่</div>
            <div class="text-dark small" style="line-height: 1.65;">
              <?= nl2br(htmlspecialchars($store_address)) ?>
            </div>
          </div>
        </div>

        <div class="mt-auto d-flex flex-wrap gap-2">
          <a href="https://www.google.com/maps/search/?api=1&query=<?= $map_query ?>" target="_blank" rel="noopener"
             class="btn btn-outline-primary btn-sm rounded-3">
            <i class="bi bi-map me-1"></i> เปิดใน Google Maps
          </a>
          <a href="product.php" class="btn btn-light btn-sm border rounded-3">
            <i class="bi bi-snow me-1"></i> ดูสินค้าทั้งหมด
          </a>
        </div>
      </div>
    </div>

    <div class="col-lg-7">
      <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
        <h5 class="fw-bold text-primary border-bottom pb-3 mb-4">
          <i class="bi bi-chat-dots me-2"></i>ส่งข้อความถึงร้านค้า
        </h5>

        <?php if ($sent_success): ?>
          <div class="alert alert-success rounded-3 small">
            <i class="bi bi-check-circle-fill me-1"></i>
            รับข้อความเรียบร้อยแล้วครับ ทีมงาน <?= htmlspecialchars($store_name) ?> จะติดต่อกลับโดยเร็วที่สุด
          </div>
        <?php endif; ?>

        <?php if (!empty($form_errors)): ?>
          <div class="alert alert-danger rounded-3 small">
            <ul class="mb-0 ps-3">
              <?php foreach ($form_errors as $err): ?>
                <li><?= htmlspecialchars($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="POST" action="">
          <div class="row g-3">
            <div class="col-md-6">
              <label for="sender_name" class="form-label small fw-semibold">ชื่อผู้ติดต่อ <span class="text-danger">*</span></label>
              <input type="text" id="sender_name" name="sender_name" class="form-control"
                     value="<?= htmlspecialchars($sender_name) ?>" placeholder="เช่น คุณกรพล" required>
            </div>
            <div class="col-md-6">
              <label for="sender_email" class="form-label small fw-semibold">อีเมลสำหรับตอบกลับ <span class="text-danger">*</span></label>
              <input type="email" id="sender_email" name="sender_email" class="form-control"
                     value="<?= htmlspecialchars($sender_email) ?>" placeholder="name@example.com" required>
            </div>
            <div class="col-md-6">
              <label for="sender_phone" class="form-label small fw-semibold">เบอร์โทรศัพท์สำหรับติดต่อกลับ <span class="text-danger">*</span></label>
              <input type="tel" id="sender_phone" name="sender_phone" class="form-control"
                     value="<?= htmlspecialchars($sender_phone) ?>" placeholder="เช่น 08x-xxx-xxxx" required>
            </div>
            <div class="col-md-6">
              <label for="topic" class="form-label small fw-semibold">หัวข้อที่ต้องการติดต่อ</label>
              <select id="topic" name="topic" class="form-select">
                <?php foreach (['สอบถามข้อมูลสินค้า', 'คำนวณ BTU / เลือกรุ่นแอร์', 'นัดหมายติดตั้ง / ย้ายแอร์', 'บริการหลังการขาย / ล้างแอร์', 'อื่นๆ'] as $opt): ?>
                  <option value="<?= htmlspecialchars($opt) ?>" <?= $topic === $opt ? 'selected' : '' ?>>
                    <?= htmlspecialchars($opt) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label for="message" class="form-label small fw-semibold">รายละเอียด <span class="text-danger">*</span></label>
              <textarea id="message" name="message" rows="4" class="form-control"
                        placeholder="ระบุขนาดห้อง รุ่นที่สนใจ หรือช่วงเวลาที่สะดวก..." required><?= htmlspecialchars($message) ?></textarea>
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold rounded-3">
                <i class="bi bi-send me-1"></i> ส่งข้อความ
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- แผนที่ + คำถามที่พบบ่อย -->
  <div class="row g-4">
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-geo-alt-fill me-2"></i>แผนที่ร้าน</h5>
        <iframe class="map-frame" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                src="https://www.google.com/maps?q=<?= $map_query ?>&output=embed"></iframe>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100">
        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-question-circle-fill me-2"></i>คำถามที่พบบ่อย</h5>
        <div class="accordion accordion-flush" id="faqAccordion">
          <div class="accordion-item">
            <h2 class="accordion-header">
              <button class="accordion-button collapsed small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                สั่งซื้อแอร์แล้วรวมบริการติดตั้งไหม?
              </button>
            </h2>
            <div id="faq1" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
              <div class="accordion-body small text-muted">
                สามารถตรวจสอบรายละเอียดแพ็กเกจติดตั้งได้ในหน้ารายละเอียดสินค้า หรือแจ้งทีมงานเพื่อประเมินหน้างานก่อนสั่งซื้อได้ครับ
              </div>
            </div>
          </div>
          <div class="accordion-item">
            <h2 class="accordion-header">
              <button class="accordion-button collapsed small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                ติดตามสถานะคำสั่งซื้อได้ที่ไหน?
              </button>
            </h2>
            <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
              <div class="accordion-body small text-muted">
                เข้าสู่ระบบแล้วไปที่เมนู <strong>คำสั่งซื้อ</strong> เพื่อดูสถานะการชำระเงิน การจัดส่ง และสลิปโอนเงินได้เลยครับ
              </div>
            </div>
          </div>
          <div class="accordion-item">
            <h2 class="accordion-header">
              <button class="accordion-button collapsed small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                หากต้องการนัดล้างแอร์หรือแจ้งซ่อมต้องทำอย่างไร?
              </button>
            </h2>
            <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
              <div class="accordion-body small text-muted">
                ส่งข้อความผ่านฟอร์มด้านข้างโดยเลือกหัวข้อ <strong>บริการหลังการขาย / ล้างแอร์</strong> หรือโทรสายด่วนของร้านได้ครับ
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.copy-email-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const email = btn.dataset.email || '';
    navigator.clipboard?.writeText(email).then(() => {
      const icon = btn.querySelector('i');
      if (icon) {
        icon.className = 'bi bi-check2 text-success';
        setTimeout(() => { icon.className = 'bi bi-clipboard'; }, 1500);
      }
    });
  });
});
</script>
</body>
</html>