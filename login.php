<?php
session_start();
include 'includes/db.php';

// สำรองฟังก์ชันตรวจสอบรหัสผ่าน (รองรับทั้ง AES-256 ENC:, Bcrypt และ Plain text)
if (!defined('AIRSTORE_CIPHER_KEY')) {
    define('AIRSTORE_CIPHER_KEY', 'AirStore_Secret_Key_2026_Kornpol');
}
if (!function_exists('decryptUserPassword')) {
    function decryptUserPassword($stored_password) {
        if (strpos((string)$stored_password, 'ENC:') === 0) {
            $raw = base64_decode(substr($stored_password, 4));
            if ($raw === false || strlen($raw) <= 16) return null;
            $iv  = substr($raw, 0, 16);
            $enc = substr($raw, 16);
            $key = hash('sha256', AIRSTORE_CIPHER_KEY, true);
            $dec = openssl_decrypt($enc, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
            return ($dec !== false) ? $dec : null;
        }
        return null;
    }
}
if (!function_exists('verifyUserPassword')) {
    function verifyUserPassword($input_password, $stored_password) {
        if (strpos((string)$stored_password, 'ENC:') === 0) {
            $dec = decryptUserPassword($stored_password);
            return ($dec !== null && hash_equals($dec, (string)$input_password));
        }
        if (preg_match('/^\$2[ayb]\$\d{2}\$/', (string)$stored_password)) {
            return password_verify($input_password, $stored_password);
        }
        return ((string)$input_password === (string)$stored_password);
    }
}

// หากเข้าสู่ระบบอยู่แล้ว ให้เปลี่ยนเส้นทางทันที
if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: index.php");
    }
    exit();
}

$errors = [];
$verified_msg = isset($_GET['verified']) ? 'ยืนยันอีเมลสำเร็จแล้ว! สามารถเข้าสู่ระบบได้ทันที' : '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $login_id = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    // ตรวจสอบความยาวข้อมูลที่กรอก
    if (strlen($login_id) < 5) {
        $errors[] = "ชื่อผู้ใช้หรืออีเมลต้องมีอย่างน้อย 5 ตัวอักษร";
    }

    if (strlen($password) < 5) {
        $errors[] = "รหัสผ่านต้องมีอย่างน้อย 5 ตัวอักษร";
    }

    if (empty($errors)) {
        // ค้นหาบัญชีที่ตรงกับ username หรือ email โดยให้บัญชีที่ยืนยันแล้ว (is_verified = 1) ขึ้นก่อน
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? OR email = ? ORDER BY COALESCE(is_verified, 0) DESC, id DESC");
        $stmt->bind_param("ss", $login_id, $login_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (!empty($rows)) {
            $matched_verified_user = null;
            $matched_unverified_user = null;

            foreach ($rows as $row) {
                if (verifyUserPassword($password, $row['password'])) {
                    $is_ver = isset($row['is_verified']) ? (int)$row['is_verified'] : 1;
                    if ($is_ver === 1) {
                        $matched_verified_user = $row;
                        break;
                    } elseif ($matched_unverified_user === null) {
                        $matched_unverified_user = $row;
                    }
                }
            }

            if ($matched_verified_user !== null) {
                // ล้างค่าค้างที่เกี่ยวกับการรอ OTP หากล็อกอินด้วยบัญชีที่ยืนยันแล้วสำเร็จ
                unset($_SESSION['pending_verify_email'], $_SESSION['demo_otp_preview']);

                $_SESSION['user_id'] = $matched_verified_user['id'];
                $_SESSION['username'] = $matched_verified_user['username'];
                $_SESSION['role'] = $matched_verified_user['role'];

                if ($matched_verified_user['role'] === 'admin') {
                    header("Location: admin/dashboard.php");
                } else {
                    header("Location: index.php");
                }
                exit();
            } elseif ($matched_unverified_user !== null && !empty($matched_unverified_user['email'])) {
                // ไปหน้ายืนยัน OTP เฉพาะกรณีที่รหัสผ่านตรงกับบัญชีที่ยังไม่ยืนยันตัวตนเท่านั้น
                $_SESSION['pending_verify_email'] = $matched_unverified_user['email'];
                header("Location: verify_email.php");
                exit();
            } else {
                $errors[] = "รหัสผ่านไม่ถูกต้อง";
            }
        } else {
            $errors[] = "ไม่พบบัญชีผู้ใช้หรืออีเมลนี้ในระบบ";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>เข้าสู่ระบบ - AirStore</title>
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
          <div class="d-inline-flex align-items-center justify-content-center rounded-4 bg-primary bg-opacity-10 text-primary mb-3" style="width: 58px; height: 58px; font-size: 1.8rem;">
            <i class="bi bi-shield-lock-fill"></i>
          </div>
          <h3 class="fw-bold text-dark mb-1">เข้าสู่ระบบ</h3>
          <p class="text-muted small mb-0">ยินดีต้อนรับกลับสู่ระบบ AirStore</p>
        </div>

        <?php if ($verified_msg !== ''): ?>
          <div class="alert alert-success shadow-sm alert-dismissible fade show mb-4 small" role="alert">
            <i class="bi bi-check-circle-fill me-1"></i> <?= htmlspecialchars($verified_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
          </div>
        <?php endif; ?>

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
            <label for="username" class="form-label fw-bold text-secondary small">ชื่อผู้ใช้ (Username) หรือ อีเมล (Email)</label>
            <input type="text" id="username" name="username" class="form-control form-control-lg fs-6" 
                   placeholder="กรอกชื่อผู้ใช้ หรืออีเมล..." value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required autofocus>
          </div>

          <div class="mb-4">
            <label for="password" class="form-label fw-bold text-secondary small">รหัสผ่าน (Password)</label>
            <div class="input-group">
              <input type="password" id="password" name="password" class="form-control form-control-lg fs-6" 
                     placeholder="กรอกรหัสผ่าน..." required>
              <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn" title="แสดง/ซ่อนรหัสผ่าน">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>

          <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold shadow-sm mb-3">
            <i class="bi bi-box-arrow-in-right me-1"></i> เข้าสู่ระบบ
          </button>

          <div class="text-center mt-3 pt-3 border-top">
            <span class="text-muted small">ยังไม่มีบัญชีผู้ใช้งาน? </span>
            <a href="register.php" class="text-decoration-none fw-bold">สมัครสมาชิกที่นี่</a>
          </div>
        </form>

      </div>

    </div>
  </div>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// สลับการแสดง/ซ่อนรหัสผ่าน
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