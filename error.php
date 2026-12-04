<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error_title = $_GET['title'] ?? 'ข้อผิดพลาด!';
$error_message = $_GET['message'] ?? 'ขออภัย ไม่สามารถดำเนินการได้';
$error_code = $_GET['code'] ?? 'Error';
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($error_title) ?> | AirStore</title>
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
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main>
  <div class="text-center">
    <h1 class="display-1 text-danger"><?= htmlspecialchars($error_code) ?></h1>
    <h2 class="mb-4"><?= htmlspecialchars($error_title) ?></h2>
    <p class="fs-5 mb-4"><?= htmlspecialchars($error_message) ?></p>
    <a href="index.php" class="btn btn-primary">กลับสู่หน้าแรก</a>
  </div>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
