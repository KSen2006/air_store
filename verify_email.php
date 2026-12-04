<?php
session_start();
include 'includes/db.php';
include 'includes/mailer.php';

$email = trim($_GET['email'] ?? ($_SESSION['pending_verify_email'] ?? ''));
if ($email === '') {
    header("Location: login.php");
    exit();
}

$msg = '';
$err = '';

// กดปุ่มขอส่งรหัส OTP ใหม่
if (isset($_POST['resend_otp'])) {
    $stmt = $conn->prepare("SELECT id, username, is_verified FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($u && (int)$u['is_verified'] === 0) {
        $new_otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $new_exp = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        $up = $conn->prepare("UPDATE users SET verify_otp = ?, otp_expires_at = ? WHERE id = ?");
        $up->bind_param("ssi", $new_otp, $new_exp, $u['id']);
        $up->execute();
        $up->close();

        $mail_res = sendVerificationEmail($email, $u['username'], $new_otp);
        if (($mail_res['mode'] ?? '') === 'fallback') {
            $_SESSION['demo_otp_preview'] = $new_otp;
        } else {
            unset($_SESSION['demo_otp_preview']);
        }
        $msg = "ส่งรหัส OTP ชุดใหม่ไปยังอีเมลเรียบร้อยแล้ว";
    }
}

// กดปุ่มยืนยันรหัส OTP 6 หลัก
if (isset($_POST['verify_code'])) {
    $input_otp = trim($_POST['otp'] ?? '');

    $stmt = $conn->prepare("SELECT id, is_verified, verify_otp, otp_expires_at FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        $err = "ไม่พบบัญชีอีเมลนี้ในระบบ";
    } elseif ((int)$user['is_verified'] === 1) {
        header("Location: login.php?verified=1");
        exit();
    } elseif ($input_otp !== $user['verify_otp']) {
        $err = "รหัส OTP ไม่ถูกต้อง กรุณาตรวจสอบอีกครั้ง";
    } elseif (strtotime($user['otp_expires_at']) < time()) {
        $err = "รหัส OTP หมดอายุแล้ว กรุณากดขอรหัสใหม่อีกครั้ง";
    } else {
        $up = $conn->prepare("UPDATE users SET is_verified = 1, verify_otp = NULL, otp_expires_at = NULL WHERE id = ?");
        $up->bind_param("i", $user['id']);
        $up->execute();
        $up->close();

        unset($_SESSION['pending_verify_email'], $_SESSION['demo_otp_preview']);
        header("Location: login.php?verified=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>ยืนยันอีเมล - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { display: flex; flex-direction: column; min-height: 100vh; }
    main { flex: 1; display: flex; align-items: center; }
    .otp-input {
      font-size: 1.75rem;
      letter-spacing: 0.65rem;
      font-weight: 700;
      text-align: center;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5">
  <div class="row justify-content-center w-100 mx-0">
    <div class="col-md-6 col-lg-5">
      <div class="card card-custom p-4 p-md-5 text-center">
        <div class="d-inline-flex align-items-center justify-content-center rounded-4 bg-info bg-opacity-10 text-info mx-auto mb-3" style="width: 60px; height: 60px; font-size: 1.85rem;">
          <i class="bi bi-envelope-paper-fill"></i>
        </div>
        <h3 class="fw-bold text-dark mb-1">ยืนยันอีเมลของคุณ</h3>
        <p class="text-muted small mb-3">
          เราได้ส่งรหัสยืนยัน 6 หลักไปยังอีเมล<br>
          <strong class="text-primary"><?= htmlspecialchars($email) ?></strong>
        </p>

        <!-- กล่องจำลองข้อความอีเมลเมื่อทดสอบบน Localhost (กรณี SMTP ยังไม่ได้ต่อเน็ตหรือไม่ได้ใส่ PHPMailer) -->
        <?php if (!empty($_SESSION['demo_otp_preview'])): ?>
          <div class="alert alert-info border-info small text-start mb-3">
            <div class="fw-bold mb-1"><i class="bi bi-terminal-fill me-1"></i> โหมดทดสอบ Localhost (จำลองกล่องจดหมาย):</div>
            รหัส OTP ของคุณคือ: <span class="badge bg-primary fs-6 ms-1"><?= htmlspecialchars($_SESSION['demo_otp_preview']) ?></span>
          </div>
        <?php endif; ?>

        <?php if ($msg): ?>
          <div class="alert alert-success py-2 small"><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>
        <?php if ($err): ?>
          <div class="alert alert-danger py-2 small"><?= htmlspecialchars($err) ?></div>
        <?php endif; ?>

        <form method="POST" class="mb-3">
          <div class="mb-3">
            <input type="text" name="otp" class="form-control otp-input" maxlength="6" pattern="\d{6}" placeholder="000000" required autofocus>
          </div>
          <button type="submit" name="verify_code" class="btn btn-primary w-100 py-2 fw-bold">
            <i class="bi bi-check-circle-fill me-1"></i> ยืนยันตัวตน
          </button>
        </form>

        <form method="POST">
          <button type="submit" name="resend_otp" class="btn btn-link btn-sm text-decoration-none">
            <i class="bi bi-arrow-clockwise me-1"></i> ไม่ได้รับอีเมล? ส่งรหัส OTP ใหม่อีกครั้ง
          </button>
        </form>
      </div>
    </div>
  </div>
</main>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>