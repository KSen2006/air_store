<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';
include 'navbar_admin.php';

$order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$success = '';
$error = '';

if ($order_id <= 0) {
    die("<div class='container py-5'><div class='alert alert-danger text-center'>ไม่พบรหัสคำสั่งซื้อ</div></div>");
}

// 1. ดึงข้อมูลคำสั่งซื้อ
$query = $conn->prepare("SELECT * FROM orders WHERE id = ?");
$query->bind_param("i", $order_id);
$query->execute();
$order_result = $query->get_result();

if ($order_result->num_rows === 0) {
    die("<div class='container py-5'><div class='alert alert-danger text-center'>ไม่พบคำสั่งซื้อนี้ในระบบ</div></div>");
}
$order = $order_result->fetch_assoc();
$query->close();

$old_status = trim($order['status']);

// 2. เมื่อมีการส่งฟอร์มบันทึกสถานะ
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $new_status = trim($_POST['status']);

    // ถ้าเปลี่ยนจากสถานะอื่นเป็น 'ยกเลิก' -> คืนสต็อก
    if ($new_status === 'ยกเลิก' && $old_status !== 'ยกเลิก') {
        $items_sql = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
        $items_sql->bind_param("i", $order_id);
        $items_sql->execute();
        $items_result = $items_sql->get_result();

        while ($item = $items_result->fetch_assoc()) {
            $product_id = $item['product_id'];
            $qty = $item['quantity'];

            $update_stock = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
            $update_stock->bind_param("ii", $qty, $product_id);
            $update_stock->execute();
            $update_stock->close();
        }
        $items_sql->close();
    }
    // ถ้าเปลี่ยนจาก 'ยกเลิก' กลับเป็นสถานะอื่น -> หักสต็อกสินค้าใหม่
    elseif ($old_status === 'ยกเลิก' && $new_status !== 'ยกเลิก') {
        $items_sql = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
        $items_sql->bind_param("i", $order_id);
        $items_sql->execute();
        $items_result = $items_sql->get_result();

        while ($item = $items_result->fetch_assoc()) {
            $product_id = $item['product_id'];
            $qty = $item['quantity'];

            $update_stock = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
            $update_stock->bind_param("ii", $qty, $product_id);
            $update_stock->execute();
            $update_stock->close();
        }
        $items_sql->close();
    }

    // อัปเดตสถานะคำสั่งซื้อลงฐานข้อมูล
    $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $new_status, $order_id);

    if ($stmt->execute()) {
        $success = "อัปเดตสถานะเป็น \"$new_status\" เรียบร้อยแล้ว";
        $old_status = $new_status;
        $order['status'] = $new_status; // อัปเดตค่าแสดงผลในหน้าเว็บ
    } else {
        $error = "เกิดข้อผิดพลาด: " . $conn->error;
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>อัปเดตคำสั่งซื้อ #<?= $order['id'] ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background-color: #f4f6f9; }
    .card { border-radius: 12px; }
    .badge-status { font-size: 0.9em; padding: 0.4em 0.7em; }
  </style>
</head>
<body>

<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">

      <!-- หัวข้อหน้า -->
      <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="mb-0 fw-bold">📦 อัปเดตคำสั่งซื้อ #<?= $order['id'] ?></h3>
        <a href="manage_orders.php" class="btn btn-outline-secondary btn-sm">⬅️ กลับหน้ารายการ</a>
      </div>

      <!-- ข้อความแจ้งเตือนผลการทำงาน -->
      <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
          ✅ <?= $success ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php elseif ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
          ❌ <?= $error ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <!-- กล่องฟอร์มหลัก -->
      <div class="card shadow-sm border-0 mb-3">
        <div class="card-body p-4">
          
          <!-- ข้อมูลสรุปย่อของออเดอร์ -->
          <div class="bg-light p-3 rounded mb-4 border">
            <div class="row g-2 text-muted" style="font-size: 0.95rem;">
              <div class="col-6">วันที่สั่งซื้อ: <strong class="text-dark"><?= date("d/m/Y H:i", strtotime($order['created_at'])) ?></strong></div>
              <div class="col-6 text-end">ยอดรวม: <strong class="text-danger fs-6"><?= number_format($order['total_price'], 2) ?> ฿</strong></div>
              <div class="col-12 mt-2">
                สถานะปัจจุบัน: 
                <span class="badge bg-secondary badge-status"><?= htmlspecialchars($old_status) ?></span>
              </div>
            </div>
          </div>

          <!-- ฟอร์มเลือกสถานะ -->
          <form method="POST" action="">
            <div class="mb-4">
              <label for="status" class="form-label fw-bold">เลือกสถานะที่ต้องการเปลี่ยน:</label>
              <select name="status" id="status" class="form-select form-select-lg" required>
                <option value="รอดำเนินการ" <?= $old_status === 'รอดำเนินการ' ? 'selected' : '' ?>>⏳ รอดำเนินการ</option>
                <option value="รอตรวจสอบ" <?= $old_status === 'รอตรวจสอบ' ? 'selected' : '' ?>>🔍 รอตรวจสอบ</option>
                <option value="ชำระเงินแล้ว" <?= $old_status === 'ชำระเงินแล้ว' ? 'selected' : '' ?>>💳 ชำระเงินแล้ว</option>
                <option value="จัดส่งแล้ว" <?= $old_status === 'จัดส่งแล้ว' ? 'selected' : '' ?>>🚚 จัดส่งแล้ว</option>
                <option value="ยกเลิก" <?= $old_status === 'ยกเลิก' ? 'selected' : '' ?>>❌ ยกเลิก</option>
              </select>
            </div>

            <div class="d-grid gap-2">
              <button type="submit" class="btn btn-primary btn-lg">บันทึกการเปลี่ยนแปลง</button>
              <a href="view_order.php?id=<?= $order['id'] ?>" class="btn btn-outline-info">🔎 ดูรายละเอียดสินค้า / สลิปโอนเงิน</a>
            </div>
          </form>

        </div>
      </div>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>