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

// กดปุ่มขอส่งรหัส OTP ใหม่ (เลือกแถวที่ยังไม่ยืนยันตัวตน is_verified = 0 ตัวล่าสุดของอีเมลนี้)
if (isset($_POST['resend_otp'])) {
    $stmt = $conn->prepare("SELECT id, username, is_verified FROM users WHERE email = ? AND COALESCE(is_verified, 0) = 0 ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($u) {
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
    } else {
        $err = "ไม่พบบัญชีที่รอยืนยัน OTP สำหรับอีเมลนี้";
    }
}

// กดปุ่มยืนยันรหัส OTP 6 หลัก (ค้นหาแถวที่ยังไม่ยืนยันและรหัส OTP ตรงกับที่กรอก)
if (isset($_POST['verify_code'])) {
    $input_otp = trim($_POST['otp'] ?? '');

    $stmt = $conn->prepare("SELECT id, is_verified, verify_otp, otp_expires_at FROM users WHERE email = ? AND COALESCE(is_verified, 0) = 0 ORDER BY id DESC");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $pending_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (empty($pending_rows)) {
        // ตรวจสอบว่ามีบัญชีที่ยืนยันแล้วอยู่หรือไม่
        $chk_v = $conn->prepare("SELECT id FROM users WHERE email = ? AND is_verified = 1 LIMIT 1");
        $chk_v->bind_param("s", $email);
        $chk_v->execute();
        $has_verified = ($chk_v->get_result()->num_rows > 0);
        $chk_v->close();

        if ($has_verified) {
            unset($_SESSION['pending_verify_email'], $_SESSION['demo_otp_preview']);
            header("Location: login.php?verified=1");
            exit();
        } else {
            $err = "ไม่พบบัญชีอีเมลนี้ในระบบ";
        }
    } else {
        $matched_row = null;
        $any_expired = false;

        foreach ($pending_rows as $row) {
            if ((string)$input_otp === (string)($row['verify_otp'] ?? '')) {
                if (!empty($row['otp_expires_at']) && strtotime($row['otp_expires_at']) < time()) {
                    $any_expired = true;
                } else {
                    $matched_row = $row;
                    break;
                }
            }
        }

        if ($matched_row !== null) {
            $up = $conn->prepare("UPDATE users SET is_verified = 1, verify_otp = NULL, otp_expires_at = NULL WHERE id = ?");
            $up->bind_param("i", $matched_row['id']);
            $up->execute();
            $up->close();

            unset($_SESSION['pending_verify_email'], $_SESSION['demo_otp_preview']);
            header("Location: login.php?verified=1");
            exit();
        } elseif ($any_expired) {
            $err = "รหัส OTP หมดอายุแล้ว กรุณากดขอรหัสใหม่อีกครั้ง";
        } else {
            $err = "รหัส OTP ไม่ถูกต้อง กรุณาตรวจสอบอีกครั้ง";
        }
    }
}

// ดึงรหัส OTP ล่าสุดของแถวที่ยังไม่ยืนยันมาแสดงในโหมดทดสอบหากยังไม่มีใน session
if (empty($_SESSION['demo_otp_preview'])) {
    $q_otp = $conn->prepare("SELECT verify_otp FROM users WHERE email = ? AND COALESCE(is_verified, 0) = 0 AND verify_otp IS NOT NULL ORDER BY id DESC LIMIT 1");
    $q_otp->bind_param("s", $email);
    $q_otp->execute();
    $otp_row = $q_otp->get_result()->fetch_assoc();
    $q_otp->close();
    if ($otp_row && !empty($otp_row['verify_otp'])) {
        $_SESSION['demo_otp_preview'] = $otp_row['verify_otp'];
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

        <!-- กล่องจำลองข้อความอีเมลเมื่อทดสอบบน Localhost -->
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