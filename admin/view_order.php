<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';

// ฟังก์ชันแปลงเส้นทางรูปภาพสินค้า ป้องกันรูปภาพแตก
function getOrderProductImg($image_name) {
    if (empty($image_name)) {
        return '../images/no-image.jpg';
    }
    $clean_name = basename($image_name);
    if (file_exists("../uploads/" . $clean_name)) {
        return "../uploads/" . htmlspecialchars($clean_name);
    } elseif (file_exists("../../uploads/" . $clean_name)) {
        return "../../uploads/" . htmlspecialchars($clean_name);
    } elseif (file_exists("../" . $image_name)) {
        return "../" . htmlspecialchars($image_name);
    }
    return 'https://placehold.co/80x80?text=Air';
}

// รองรับการส่งค่าทั้ง ?id= และ ?order_id=
$order_id = isset($_GET['id']) ? intval($_GET['id']) : (isset($_GET['order_id']) ? intval($_GET['order_id']) : 0);
$success = '';
$error = '';

if ($order_id <= 0) {
    die("<div class='container py-5'><div class='alert alert-danger'>ไม่พบรหัสคำสั่งซื้อ</div></div>");
}

// เมื่อมีการส่งฟอร์มอัปเดตสถานะจากหน้านี้
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_status'])) {
    $new_status = trim($_POST['status'] ?? '');
    $allowed_statuses = ['รอดำเนินการ', 'รอตรวจสอบ', 'ชำระเงินแล้ว', 'จัดส่งแล้ว', 'หลักฐานไม่ถูกต้อง', 'ยกเลิก'];

    if (in_array($new_status, $allowed_statuses)) {
        // ดึงสถานะเดิมมาตรวจสอบ
        $chk_stmt = $conn->prepare("SELECT status FROM orders WHERE id = ?");
        $chk_stmt->bind_param("i", $order_id);
        $chk_stmt->execute();
        $old_status = trim($chk_stmt->get_result()->fetch_assoc()['status'] ?? '');
        $chk_stmt->close();

        // กรณีเปลี่ยนเป็น 'ยกเลิก' ให้คืนสต็อกสินค้า
        if ($new_status === 'ยกเลิก' && $old_status !== 'ยกเลิก') {
            $items_sql = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
            $items_sql->bind_param("i", $order_id);
            $items_sql->execute();
            $items_res = $items_sql->get_result();

            while ($item = $items_res->fetch_assoc()) {
                $up_stock = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
                $up_stock->bind_param("ii", $item['quantity'], $item['product_id']);
                $up_stock->execute();
                $up_stock->close();
            }
            $items_sql->close();
        }
        // กรณีเปลี่ยนจาก 'ยกเลิก' กลับเป็นสถานะอื่น ให้หักสต็อกสินค้าใหม่
        elseif ($old_status === 'ยกเลิก' && $new_status !== 'ยกเลิก') {
            $items_sql = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
            $items_sql->bind_param("i", $order_id);
            $items_sql->execute();
            $items_res = $items_sql->get_result();

            while ($item = $items_res->fetch_assoc()) {
                $up_stock = $conn->prepare("UPDATE products SET stock = GREATEST(0, stock - ?) WHERE id = ?");
                $up_stock->bind_param("ii", $item['quantity'], $item['product_id']);
                $up_stock->execute();
                $up_stock->close();
            }
            $items_sql->close();
        }

        // อัปเดตสถานะลงตาราง orders
        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $new_status, $order_id);

        if ($stmt->execute()) {
            $success = "อัปเดตสถานะเป็น \"$new_status\" เรียบร้อยแล้ว";
            $updated_new_status = $new_status;
        } else {
            $error = "เกิดข้อผิดพลาดในการอัปเดต: " . $conn->error;
        }
        $stmt->close();
    } else {
        $error = "สถานะที่เลือกไม่ถูกต้อง";
    }
}

// ดึงข้อมูลคำสั่งซื้อและข้อมูลลูกค้า
$query = $conn->prepare("
    SELECT o.*, u.username 
    FROM orders o 
    LEFT JOIN users u ON o.user_id = u.id 
    WHERE o.id = ?
");
$query->bind_param("i", $order_id);
$query->execute();
$order_res = $query->get_result();

if ($order_res->num_rows === 0) {
    die("<div class='container py-5'><div class='alert alert-danger'>ไม่พบคำสั่งซื้อนี้ในระบบ</div></div>");
}
$order = $order_res->fetch_assoc();
$query->close();

// หากมีการอัปเดต ให้ใช้ค่าใหม่ทันที
if (isset($updated_new_status)) {
    $order['status'] = $updated_new_status;
}

// ดึงรายการสินค้าในคำสั่งซื้อนี้
$items_query = $conn->prepare("
    SELECT oi.*, p.name AS product_name, p.image 
    FROM order_items oi 
    LEFT JOIN products p ON oi.product_id = p.id 
    WHERE oi.order_id = ?
");
$items_query->bind_param("i", $order_id);
$items_query->execute();
$items = $items_query->get_result();

// กำหนดสีของ Badge สถานะให้ตรงกับ manage_orders.php
$raw_status = trim($order['status']);
$badge_class = match ($raw_status) {
    'ชำระเงินแล้ว'                  => 'bg-success text-white',
    'จัดส่งแล้ว'                    => 'bg-primary text-white',
    'รอตรวจสอบ'                     => 'bg-warning text-dark',
    'รอดำเนินการ'                   => 'bg-secondary text-white',
    'ยกเลิก', 'หลักฐานไม่ถูกต้อง'  => 'bg-danger text-white',
    default                         => 'bg-dark text-white'
};

// ตรวจสอบเส้นทางรูปสลิปโอนเงิน
$proof_path = '';
if (!empty($order['payment_proof'])) {
    $clean_slip = basename($order['payment_proof']);
    if (file_exists("../" . $order['payment_proof'])) {
        $proof_path = "../" . $order['payment_proof'];
    } elseif (file_exists("../uploads/payments/" . $clean_slip)) {
        $proof_path = "../uploads/payments/" . $clean_slip;
    } elseif (file_exists("../uploads/" . $clean_slip)) {
        $proof_path = "../uploads/" . $clean_slip;
    } else {
        $proof_path = "../" . $order['payment_proof'];
    }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>รายละเอียดคำสั่งซื้อ #<?= $order['id'] ?> - AirStore</title>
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
    .badge-status { 
      font-size: 0.95em; 
      padding: 0.45em 0.8em; 
      border-radius: 6px;
    }
    .product-img-thumb {
      width: 60px;
      height: 60px;
      object-fit: contain;
      background: #ffffff;
      padding: 3px;
      border-radius: 6px;
    }
    .slip-thumb-clickable {
      max-height: 180px;
      cursor: pointer;
      transition: transform 0.2s ease;
    }
    .slip-thumb-clickable:hover {
      transform: scale(1.03);
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-5">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="fw-bold mb-0">📦 รายละเอียดคำสั่งซื้อ #<?= $order['id'] ?></h2>
    <a href="manage_orders.php" class="btn btn-outline-secondary">⬅️ กลับไปหน้ารายการ</a>
  </div>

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

  <div class="row g-4 mb-4">
    <!-- กล่องข้อมูลคำสั่งซื้อและลูกค้า -->
    <div class="col-md-6">
      <div class="card shadow-sm h-100 border-0">
        <div class="card-body p-4">
          <h5 class="card-title text-primary fw-bold mb-3">📋 ข้อมูลคำสั่งซื้อ</h5>
          <p class="mb-2"><strong>ลูกค้า:</strong> <?= htmlspecialchars($order['username'] ?? 'ไม่ระบุ') ?></p>
          <p class="mb-2"><strong>วันที่สั่งซื้อ:</strong> <?= date("d/m/Y H:i", strtotime($order['created_at'])) ?></p>
          <p class="mb-2"><strong>ยอดรวมสุทธิ:</strong> <span class="text-danger fw-bold fs-5"><?= number_format($order['total_price'], 2) ?> ฿</span></p>
          <p class="mb-0">
            <strong>สถานะปัจจุบัน:</strong> 
            <span class="badge <?= $badge_class ?> badge-status ms-1"><?= htmlspecialchars($raw_status) ?></span>
          </p>
        </div>
      </div>
    </div>

    <!-- ฟอร์มอัปเดตสถานะ -->
    <div class="col-md-6">
      <div class="card shadow-sm h-100 border-0 border-top border-warning border-3">
        <div class="card-body p-4">
          <h5 class="card-title text-dark fw-bold mb-3">⚡ อัปเดตสถานะคำสั่งซื้อ</h5>
          <form method="POST" action="">
            <input type="hidden" name="update_status" value="1">
            <div class="mb-3">
              <label for="status" class="form-label text-secondary small fw-bold">เลือกสถานะใหม่:</label>
              <select name="status" id="status" class="form-select" required>
                <option value="รอตรวจสอบ" <?= $raw_status === 'รอตรวจสอบ' ? 'selected' : '' ?>>รอตรวจสอบ (ลูกค้ายื่นสลิปแล้ว)</option>
                <option value="ชำระเงินแล้ว" <?= $raw_status === 'ชำระเงินแล้ว' ? 'selected' : '' ?>>ชำระเงินแล้ว (ยอดเงินเข้าแล้ว)</option>
                <option value="จัดส่งแล้ว" <?= $raw_status === 'จัดส่งแล้ว' ? 'selected' : '' ?>>จัดส่งแล้ว (ส่งสินค้าแล้ว)</option>
                <option value="รอดำเนินการ" <?= $raw_status === 'รอดำเนินการ' ? 'selected' : '' ?>>รอดำเนินการ (ยังไม่แนบสลิป)</option>
                <option value="หลักฐานไม่ถูกต้อง" <?= $raw_status === 'หลักฐานไม่ถูกต้อง' ? 'selected' : '' ?>>หลักฐานไม่ถูกต้อง</option>
                <option value="ยกเลิก" <?= $raw_status === 'ยกเลิก' ? 'selected' : '' ?>>ยกเลิก (คืนสต็อกสินค้าอัตโนมัติ)</option>
              </select>
            </div>
            <button type="submit" class="btn btn-success fw-bold w-100">บันทึกการเปลี่ยนแปลง</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- ที่อยู่จัดส่ง -->
  <div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-4">
      <h5 class="card-title fw-bold mb-2">📍 ที่อยู่จัดส่ง</h5>
      <p class="text-secondary mb-0" style="line-height: 1.8;">
        <?= !empty($order['shipping_address']) ? nl2br(htmlspecialchars($order['shipping_address'])) : '<span class="text-muted">ไม่มีข้อมูลที่อยู่จัดส่ง</span>' ?>
      </p>
    </div>
  </div>

  <!-- หลักฐานการชำระเงิน (สลิป) เปิดดูแบบ Popup Modal ในหน้าเดิม -->
  <div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-4">
      <h5 class="card-title fw-bold mb-3">🧾 หลักฐานการชำระเงิน</h5>
      <?php if (!empty($proof_path)): ?>
        <div class="d-flex flex-wrap align-items-center gap-3">
          <img src="<?= htmlspecialchars($proof_path) ?>" 
               alt="หลักฐานการโอน" 
               class="img-thumbnail shadow-sm slip-thumb-clickable"
               data-bs-toggle="modal" 
               data-bs-target="#adminSlipViewModal"
               title="คลิกเพื่อขยายดูภาพสลิป"
               onerror="this.src='https://placehold.co/120x160?text=Slip';">
          <div>
            <p class="text-muted small mb-2">คลิกที่ภาพสลิปหรือกดปุ่มด้านล่างเพื่อขยายดูรายละเอียดการโอนเงิน</p>
            <button type="button" class="btn btn-outline-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#adminSlipViewModal">
              🔍 ขยายดูภาพสลิปขนาดใหญ่
            </button>
          </div>
        </div>
      <?php else: ?>
        <p class="text-muted mb-0">ยังไม่มีการแนบหลักฐานการชำระเงิน</p>
      <?php endif; ?>
    </div>
  </div>

  <!-- ตารางรายการสินค้า -->
  <div class="card shadow-sm border-0">
    <div class="card-body p-4">
      <h5 class="card-title fw-bold mb-3">📦 รายการสินค้าที่สั่งซื้อ</h5>
      <div class="table-responsive">
        <table class="table table-bordered align-middle text-center mb-0">
          <thead class="table-dark">
            <tr>
              <th style="width: 80px;">รูปภาพ</th>
              <th class="text-start">สินค้า</th>
              <th style="width: 130px;">ราคา/หน่วย</th>
              <th style="width: 100px;">จำนวน</th>
              <th style="width: 150px;">รวม</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($items && $items->num_rows > 0): ?>
              <?php while ($item = $items->fetch_assoc()): ?>
                <?php $item_img_src = getOrderProductImg($item['image']); ?>
                <tr>
                  <td>
                    <img src="<?= $item_img_src ?>" 
                         class="product-img-thumb border shadow-sm" 
                         alt="รูปสินค้า"
                         onerror="this.src='https://placehold.co/80x80?text=Air';">
                  </td>
                  <td class="text-start fw-bold"><?= htmlspecialchars($item['product_name'] ?? 'สินค้าถูกลบไปแล้ว') ?></td>
                  <td class="text-end"><?= number_format($item['price'], 2) ?> ฿</td>
                  <td><?= $item['quantity'] ?></td>
                  <td class="text-end fw-bold text-danger"><?= number_format($item['price'] * $item['quantity'], 2) ?> ฿</td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="5" class="text-muted py-3">ไม่พบรายการสินค้า</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</main>

<!-- Modal พรีวิวรูปสลิปขนาดใหญ่ในหน้าเดิม -->
<?php if (!empty($proof_path)): ?>
<div class="modal fade" id="adminSlipViewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title fw-bold">🧾 สลิปคำสั่งซื้อ #<?= $order['id'] ?> (<?= htmlspecialchars($order['username'] ?? '') ?>)</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body text-center p-3 bg-light">
        <div class="mb-2 d-flex justify-content-center gap-2">
          <span class="badge <?= $badge_class ?>"><?= htmlspecialchars($raw_status) ?></span>
          <span class="badge bg-white text-danger border">ยอดสั่งซื้อ: <?= number_format($order['total_price'], 2) ?> ฿</span>
        </div>
        <img src="<?= htmlspecialchars($proof_path) ?>" 
             alt="สลิปโอนเงิน" 
             class="img-fluid rounded-3 border bg-white shadow-sm" 
             style="max-height: 68vh; object-fit: contain;"
             onerror="this.src='https://placehold.co/300x450?text=ไม่พบรูปสลิป';">
      </div>
      <div class="modal-footer bg-white justify-content-between">
        <a href="<?= htmlspecialchars($proof_path) ?>" download class="btn btn-outline-primary btn-sm">⬇️ บันทึกรูปสลิป</a>
        <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>