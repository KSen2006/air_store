<?php
session_start();
include 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (!isset($_GET['order_id'])) {
    echo "<div class='container py-5'><div class='alert alert-danger text-center'>ไม่พบรหัสคำสั่งซื้อ</div></div>";
    exit();
}

$order_id = (int)$_GET['order_id'];
$user_id = (int)$_SESSION['user_id'];

// 1. ดึงข้อมูลคำสั่งซื้อของลูกค้า
$sql = "SELECT * FROM orders WHERE id = ? AND user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();
$order_result = $stmt->get_result();

if ($order_result->num_rows === 0) {
    echo "<div class='container py-5 text-center'><div class='alert alert-warning'>ไม่พบคำสั่งซื้อของคุณในระบบ</div><a href='my_orders.php' class='btn btn-secondary'>กลับไปหน้ารายการ</a></div>";
    exit();
}

$order = $order_result->fetch_assoc();
$stmt->close();

// 2. ดึงรายการสินค้าที่เกี่ยวข้อง (ใช้ตาราง order_items ตามโครงสร้างระบบ)
$sql_items = "SELECT oi.*, p.name, p.image 
              FROM order_items oi 
              LEFT JOIN products p ON oi.product_id = p.id 
              WHERE oi.order_id = ?";
$stmt_items = $conn->prepare($sql_items);
$stmt_items->bind_param("i", $order_id);
$stmt_items->execute();
$items_result = $stmt_items->get_result();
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
    .order-card {
      border: none;
      border-radius: 14px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
      background-color: #ffffff;
    }
    .badge-status {
      font-size: 0.9rem;
      padding: 0.45em 0.75em;
      border-radius: 6px;
      font-weight: 500;
    }
    .status-process { background-color: #ffc107; color: #212529; } /* รอดำเนินการ */
    .status-pending { background-color: #fd7e14; color: #ffffff; } /* รอตรวจสอบ */
    .status-paid { background-color: #198754; color: #ffffff; }    /* ชำระเงินแล้ว */
    .status-shipped { background-color: #0d6efd; color: #ffffff; } /* จัดส่งแล้ว */
    .status-cancelled { background-color: #dc3545; color: #ffffff; } /* ยกเลิก / หลักฐานไม่ถูกต้อง */
    .slip-preview-thumb {
      width: 68px;
      height: 85px;
      object-fit: cover;
      border-radius: 8px;
      cursor: pointer;
      transition: transform 0.2s ease;
    }
    .slip-preview-thumb:hover {
      transform: scale(1.05);
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <a href="my_orders.php" class="btn btn-outline-secondary btn-sm shadow-sm">← กลับไปยังคำสั่งซื้อของฉัน</a>
    <span class="text-muted small">รหัสอ้างอิง: <strong class="text-primary">#<?= $order['id'] ?></strong></span>
  </div>

  <div class="row g-4">
    <!-- กล่องข้อมูลสรุปคำสั่งซื้อและที่อยู่ -->
    <div class="col-lg-5">
      <div class="card order-card p-4 h-100">
        <h5 class="fw-bold text-primary mb-3">📄 ข้อมูลคำสั่งซื้อ</h5>
        
        <div class="mb-2 d-flex justify-content-between">
          <span class="text-muted">รหัสคำสั่งซื้อ:</span>
          <strong>#<?= $order['id'] ?></strong>
        </div>

        <div class="mb-2 d-flex justify-content-between">
          <span class="text-muted">วันที่สั่งซื้อ:</span>
          <span><?= date("d/m/Y H:i", strtotime($order['created_at'])) ?></span>
        </div>

        <div class="mb-3 d-flex justify-content-between align-items-center">
          <span class="text-muted">สถานะ:</span>
          <?php
            $raw_status = trim($order['status']);
            $status_class = match ($raw_status) {
              'ชำระเงินแล้ว', 'ชำระแล้ว', 'จ่ายแล้ว', 'paid' => 'status-paid',
              'จัดส่งแล้ว', 'shipped'                          => 'status-shipped',
              'ยกเลิก', 'cancelled', 'หลักฐานไม่ถูกต้อง'       => 'status-cancelled',
              'รอดำเนินการ', 'pending'                        => 'status-process',
              'รอตรวจสอบ'                                     => 'status-pending',
              default                                         => 'status-pending'
            };
          ?>
          <span class="badge badge-status <?= $status_class ?>"><?= htmlspecialchars($raw_status) ?></span>
        </div>

        <hr class="text-muted">

        <h6 class="fw-bold text-secondary mb-2">📍 ที่อยู่จัดส่ง</h6>
        <div class="p-3 bg-light rounded mb-3 small text-secondary border">
          <?php if (!empty($order['shipping_address'])): ?>
            <?= nl2br(htmlspecialchars($order['shipping_address'])) ?>
          <?php else: ?>
            <span class="text-danger">ยังไม่ได้ระบุที่อยู่จัดส่ง</span>
          <?php endif; ?>
        </div>

        <h6 class="fw-bold text-secondary mb-2">🧾 หลักฐานการชำระเงิน</h6>
        <div>
          <?php if (!empty($order['payment_proof'])): ?>
            <?php
              $slip_js_url   = htmlspecialchars($order['payment_proof'], ENT_QUOTES);
              $slip_js_title = "🧾 สลิปคำสั่งซื้อ #" . $order['id'];
              $slip_js_sub   = "สถานะ: " . htmlspecialchars($raw_status, ENT_QUOTES) . " | ยอดชำระ: " . number_format($order['total_price'], 2) . " บาท";
            ?>
            <div class="d-flex align-items-center gap-3 p-2 bg-light rounded border">
              <img src="<?= htmlspecialchars($order['payment_proof']) ?>" 
                   alt="สลิปโอนเงิน" 
                   class="slip-preview-thumb border bg-white shadow-sm"
                   onclick="openSlipViewer('<?= $slip_js_url ?>', '<?= $slip_js_title ?>', '<?= $slip_js_sub ?>')"
                   title="คลิกเพื่อขยายดูภาพสลิป"
                   onerror="this.src='https://placehold.co/80x100?text=Slip';">
              <div class="flex-grow-1">
                <?php if ($raw_status === 'หลักฐานไม่ถูกต้อง'): ?>
                  <div class="text-danger fw-bold small mb-1">⚠️ หลักฐานไม่ถูกต้อง</div>
                  <div class="d-flex flex-wrap gap-1">
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                            onclick="openSlipViewer('<?= $slip_js_url ?>', '<?= $slip_js_title ?>', '<?= $slip_js_sub ?>')">
                      🔍 ดูสลิปเดิม
                    </button>
                    <a href="upload_payment.php?order_id=<?= $order['id'] ?>" class="btn btn-sm btn-warning fw-bold">
                      🔄 อัปโหลดใหม่
                    </a>
                  </div>
                <?php else: ?>
                  <div class="text-success fw-semibold small mb-1">✅ แนบหลักฐานเรียบร้อยแล้ว</div>
                  <button type="button" class="btn btn-sm btn-outline-primary"
                          onclick="openSlipViewer('<?= $slip_js_url ?>', '<?= $slip_js_title ?>', '<?= $slip_js_sub ?>')">
                    🔍 ขยายดูภาพสลิป
                  </button>
                <?php endif; ?>
              </div>
            </div>
          <?php else: ?>
            <div class="d-flex align-items-center justify-content-between p-2 bg-light rounded border">
              <span class="text-danger small">ยังไม่ได้แนบสลิป</span>
              <?php if (!in_array($raw_status, ['ยกเลิก', 'cancelled'])): ?>
                <a href="upload_payment.php?order_id=<?= $order['id'] ?>" class="btn btn-sm btn-primary">
                  💳 แนบสลิปโอนเงินทันที
                </a>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>

      </div>
    </div>

    <!-- กล่องตารางรายการสินค้าที่สั่งซื้อ -->
    <div class="col-lg-7">
      <div class="card order-card p-4 h-100 d-flex flex-column">
        <h5 class="fw-bold text-dark mb-3">🛍️ รายการสินค้าในออเดอร์</h5>

        <div class="table-responsive flex-grow-1">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="text-start">สินค้า</th>
                <th class="text-center" style="width: 80px;">จำนวน</th>
                <th class="text-end" style="width: 120px;">ราคา/หน่วย</th>
                <th class="text-end" style="width: 130px;">รวม</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($items_result && $items_result->num_rows > 0): ?>
                <?php while ($item = $items_result->fetch_assoc()): ?>
                  <tr>
                    <td>
                      <div class="fw-bold text-dark"><?= htmlspecialchars($item['name'] ?? 'สินค้าในระบบ') ?></div>
                    </td>
                    <td class="text-center"><?= $item['quantity'] ?></td>
                    <td class="text-end text-muted"><?= number_format($item['price'], 2) ?> ฿</td>
                    <td class="text-end fw-semibold text-dark"><?= number_format($item['price'] * $item['quantity'], 2) ?> ฿</td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="4" class="text-center text-muted py-4">ไม่มีรายการสินค้าในคำสั่งซื้อนี้</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <div class="pt-3 mt-3 border-top d-flex justify-content-between align-items-center">
          <span class="fs-5 fw-bold text-secondary">ยอดรวมสุทธิ:</span>
          <span class="fs-3 fw-bold text-danger"><?= number_format($order['total_price'], 2) ?> ฿</span>
        </div>

      </div>
    </div>
  </div>
</main>

<!-- โหลดหน้าต่างดูรูปสลิปขนาดใหญ่ส่วนกลาง (รองรับการคลิกซูมขยาย 100%) -->
<?php include 'includes/slip_modal.php'; ?>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>