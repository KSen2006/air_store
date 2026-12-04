<?php
session_start();
include 'includes/db.php';
include 'navbar.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $message = '<div class="alert alert-danger">กรุณากรอกข้อมูลให้ครบ</div>';
    } elseif ($new_password !== $confirm_password) {
        $message = '<div class="alert alert-danger">รหัสใหม่ไม่ตรงกัน</div>';
    } else {
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            if (password_verify($current_password, $row['password'])) {
                $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $update_stmt->bind_param("si", $new_hash, $user_id);
                $update_stmt->execute();
                $update_stmt->close();
                $message = '<div class="alert alert-success">เปลี่ยนรหัสผ่านเรียบร้อยแล้ว</div>';
            } else {
                $message = '<div class="alert alert-danger">รหัสผ่านเดิมไม่ถูกต้อง</div>';
            }
        }

        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>เปลี่ยนรหัสผ่าน</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    html, body {
      height: 100%;
    }
    body {
      display: flex;
      flex-direction: column;
      background-color: #f8f9fa;
    }
    main {
      flex: 1;
    }
  </style>
</head>
<body>

<main class="container py-5">
  <h2 class="mb-4">เปลี่ยนรหัสผ่าน</h2>

  <?= $message ?>

  <form method="POST" class="w-50 mx-auto">
    <div class="mb-3">
      <label>รหัสผ่านปัจจุบัน</label>
      <input type="password" name="current_password" class="form-control" required>
    </div>
    <div class="mb-3">
      <label>รหัสผ่านใหม่</label>
      <input type="password" name="new_password" class="form-control" required>
    </div>
    <div class="mb-3">
      <label>ยืนยันรหัสผ่านใหม่</label>
      <input type="password" name="confirm_password" class="form-control" required>
    </div>
    <div class="text-end">
      <button type="submit" class="btn btn-primary">เปลี่ยนรหัสผ่าน</button>
    </div>
  </form>
</main>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
