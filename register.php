<?php
session_start();
include 'includes/db.php';
include 'includes/mailer.php';

// ฟังก์ชันเข้ารหัสรหัสผ่านแบบ AES-256 (ENC:...) เพื่อให้หน้าแอดมินกดดูรหัสผ่านได้
if (!defined('AIRSTORE_CIPHER_KEY')) {
    define('AIRSTORE_CIPHER_KEY', 'AirStore_Secret_Key_2026_Kornpol');
}
if (!function_exists('encryptUserPassword')) {
    function encryptUserPassword($plain_password) {
        $key = hash('sha256', AIRSTORE_CIPHER_KEY, true);
        $iv  = openssl_random_pseudo_bytes(16);
        $encrypted = openssl_encrypt($plain_password, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return 'ENC:' . base64_encode($iv . $encrypted);
    }
}

// หากเข้าสู่ระบบอยู่แล้ว ให้เปลี่ยนเส้นทางกลับหน้าหลักทันที
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');

    // ตรวจสอบความถูกต้องของข้อมูล
    if (strlen($username) < 5) {
        $errors[] = "ชื่อผู้ใช้ต้องมีอย่างน้อย 5 ตัวอักษร";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "รูปแบบอีเมลไม่ถูกต้อง";
    }

    if (strlen($password) < 5) {
        $errors[] = "รหัสผ่านต้องมีอย่างน้อย 5 ตัวอักษร";
    }

    if ($password !== $confirm_password) {
        $errors[] = "รหัสผ่านและยืนยันรหัสผ่านไม่ตรงกัน";
    }

    // ตรวจสอบเฉพาะบัญชีที่ยืนยัน OTP แล้ว (is_verified = 1) เท่านั้นที่นับเป็นสมาชิก
    $pending_row_id = null;

    if (empty($errors)) {
        // 1) เช็กว่า username ซ้ำกับสมาชิกที่ยืนยันตัวตนแล้ว (is_verified = 1) หรือไม่
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND is_verified = 1 LIMIT 1");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $username_messages = [
                "ไม่สามารถใช้ชื่อผู้ใช้นี้ได้ กรุณาเปลี่ยนชื่อผู้ใช้ใหม่",
                "ไม่สามารถดำเนินการสมัครด้วยชื่อผู้ใช้นี้ได้"
            ];
            $errors[] = $username_messages[array_rand($username_messages)];
        }
        $stmt->close();
    }

    if (empty($errors)) {
        // 2) หากมีแถวที่ยังไม่ยืนยัน OTP (is_verified = 0) ที่ใช้ username หรือ email เดียวกัน ให้ดึงมาอัปเดตต่อ
        $stmt = $conn->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND is_verified = 0 ORDER BY id ASC LIMIT 1");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $res_pending = $stmt->get_result();
        if ($row_pending = $res_pending->fetch_assoc()) {
            $pending_row_id = (int)$row_pending['id'];
        }
        $stmt->close();
    }

    // บันทึกสมาชิกใหม่ หรืออัปเดตแถวที่ยังไม่ยืนยัน OTP เพื่อส่งรหัสใหม่
    if (empty($errors)) {
        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otp_expires_at = date('Y-m-d H:i:s', strtotime('+10 minutes'));
        $encrypted_password = encryptUserPassword($password);

        if ($pending_row_id !== null) {
            $stmt = $conn->prepare("UPDATE users SET username = ?, email = ?, password = ?, verify_otp = ?, otp_expires_at = ? WHERE id = ? AND is_verified = 0");
            $stmt->bind_param("sssssi", $username, $email, $encrypted_password, $otp, $otp_expires_at, $pending_row_id);
            $ok = $stmt->execute();
            $err_msg = $conn->error;
            $stmt->close();
        } else {
            $role = 'customer';
            $is_verified = 0;
            $stmt = $conn->prepare("INSERT INTO users (username, email, password, role, is_verified, verify_otp, otp_expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssiss", $username, $email, $encrypted_password, $role, $is_verified, $otp, $otp_expires_at);
            $ok = $stmt->execute();
            $err_msg = $conn->error;
            $stmt->close();
        }

        if ($ok) {
            // ส่งรหัสยืนยันตัวตนไปยังอีเมล
            $mail_res = sendVerificationEmail($email, $username, $otp);

            $_SESSION['pending_verify_email'] = $email;
            if (($mail_res['mode'] ?? '') === 'fallback') {
                $_SESSION['demo_otp_preview'] = $otp;
            }

            header("Location: verify_email.php");
            exit();
        } else {
            $errors[] = "เกิดข้อผิดพลาดในการลงทะเบียน: " . $err_msg;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>สมัครสมาชิก - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      display: flex;
      flex-direction: column;
      min-height: 100vh;
    }
    main {
      flex: 1;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5 d-flex align-items-center justify-content-center">
  <div class="row w-100 justify-content-center">
    <div class="col-md-7 col-lg-5">

      <div class="card card-custom p-4 p-md-5">
        
        <div class="text-center mb-4">
          <div class="d-inline-flex align-items-center justify-content-center rounded-4 bg-success bg-opacity-10 text-success mb-3" style="width: 58px; height: 58px; font-size: 1.8rem;">
            <i class="bi bi-person-plus-fill"></i>
          </div>
          <h3 class="fw-bold text-dark mb-1">สมัครสมาชิก</h3>
          <p class="text-muted small mb-0">สร้างบัญชีผู้ใช้งานใหม่และยืนยันอีเมลเพื่อเริ่มช้อปกับ AirStore</p>
        </div>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger shadow-sm alert-dismissible fade show mb-4 small" role="alert">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $err): ?>
                <li><?= htmlspecialchars($err) ?></li>
              <?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
          </div>
        <?php endif; ?>

        <form method="POST" action="">
          <div class="mb-3">
            <label for="username" class="form-label fw-bold text-secondary small">ชื่อผู้ใช้ (Username) <span class="text-danger">*</span></label>
            <input type="text" id="username" name="username" class="form-control form-control-lg fs-6" 
                   placeholder="อย่างน้อย 5 ตัวอักษร..." value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required minlength="5" autofocus>
          </div>

          <div class="mb-3">
            <label for="email" class="form-label fw-bold text-secondary small">อีเมล (Email สำหรับรับรหัสยืนยันตัวตน) <span class="text-danger">*</span></label>
            <input type="email" id="email" name="email" class="form-control form-control-lg fs-6" 
                   placeholder="example@gmail.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
          </div>

          <div class="mb-3">
            <label for="password" class="form-label fw-bold text-secondary small">รหัสผ่าน (Password) <span class="text-danger">*</span></label>
            <div class="input-group">
              <input type="password" id="password" name="password" class="form-control form-control-lg fs-6" 
                     placeholder="อย่างน้อย 5 ตัวอักษร..." required minlength="5">
              <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn" title="แสดง/ซ่อนรหัสผ่าน">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>

          <div class="mb-4">
            <label for="confirm_password" class="form-label fw-bold text-secondary small">ยืนยันรหัสผ่านอีกครั้ง <span class="text-danger">*</span></label>
            <input type="password" id="confirm_password" name="confirm_password" class="form-control form-control-lg fs-6" 
                   placeholder="กรอกรหัสผ่านซ้ำอีกครั้ง..." required minlength="5">
          </div>

          <button type="submit" class="btn btn-success btn-lg w-100 fw-bold shadow-sm mb-3">
            <i class="bi bi-envelope-check-fill me-1"></i> สมัครสมาชิกและรับรหัสยืนยัน
          </button>

          <div class="text-center mt-3 pt-3 border-top">
            <span class="text-muted small">มีบัญชีผู้ใช้งานอยู่แล้ว? </span>
            <a href="login.php" class="text-decoration-none fw-bold">เข้าสู่ระบบที่นี่</a>
          </div>
        </form>

      </div>

    </div>
  </div>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// สลับแสดง/ซ่อนรหัสผ่าน
const togglePasswordBtn = document.getElementById('togglePasswordBtn');
const passwordInput = document.getElementById('password');

if (togglePasswordBtn && passwordInput) {
  togglePasswordBtn.addEventListener('click', function () {
    const isPassword = passwordInput.getAttribute('type') === 'password';
    passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
    this.innerHTML = isPassword ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
  });
}
</script>

</body>
</html>