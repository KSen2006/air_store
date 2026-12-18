<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';

function fetchScalarInt(mysqli $conn, string $sql, string $key = 'count'): int {
    $res = @$conn->query($sql);
    if (!$res) return 0;
    $row = $res->fetch_assoc();
    return (int)($row[$key] ?? 0);
}

function fetchScalarFloat(mysqli $conn, string $sql, string $key = 'total'): float {
    $res = @$conn->query($sql);
    if (!$res) return 0.0;
    $row = $res->fetch_assoc();
    return (float)($row[$key] ?? 0.0);
}

// 1. สรุปตัวเลขภาพรวม
$product_count = fetchScalarInt($conn, "SELECT COUNT(*) AS count FROM products");
$order_count   = fetchScalarInt($conn, "SELECT COUNT(*) AS count FROM orders");
$user_count    = fetchScalarInt($conn, "SELECT COUNT(*) AS count FROM users");

// ยอดขายรวม (เฉพาะออเดอร์ที่ชำระเงินแล้ว หรือจัดส่งแล้ว)
$revenue_sql   = "SELECT COALESCE(SUM(total_price), 0) AS total FROM orders WHERE status IN ('ชำระเงินแล้ว', 'ชำระแล้ว', 'จ่ายแล้ว', 'paid', 'จัดส่งแล้ว', 'shipped')";
$total_revenue = fetchScalarFloat($conn, $revenue_sql);

// 2. นับจำนวนงานค้าง (ออเดอร์รอตรวจสอบสลิป & สินค้าใกล้หมด/หมดสต็อก)
$pending_orders   = fetchScalarInt($conn, "SELECT COUNT(*) AS count FROM orders WHERE status = 'รอตรวจสอบ'");
$low_stock_count  = fetchScalarInt($conn, "SELECT COUNT(*) AS count FROM products WHERE stock <= 5");
$out_of_stock_cnt = fetchScalarInt($conn, "SELECT COUNT(*) AS count FROM products WHERE stock <= 0");

// ข้อความติดต่อจากลูกค้า (ตาราง contact_messages)
$unread_messages = 0;
$recent_messages = null;
$has_messages_table = false;
$chk_msg_tbl = @$conn->query("SHOW TABLES LIKE 'contact_messages'");
if ($chk_msg_tbl && $chk_msg_tbl->num_rows > 0) {
    $has_messages_table = true;
    $unread_messages = fetchScalarInt($conn, "SELECT COUNT(*) AS count FROM contact_messages WHERE status = 'unread'");
    $recent_messages = @$conn->query("SELECT id, sender_name, sender_email, topic, message, status, created_at
                                     FROM contact_messages
                                     ORDER BY (status = 'unread') DESC, created_at DESC, id DESC
                                     LIMIT 5");
}

// 3. ดึงคำสั่งซื้อล่าสุด 5 รายการ
$recent_orders_sql = "SELECT o.id, o.user_id, o.total_price, o.status, o.created_at, u.username
                      FROM orders o
                      LEFT JOIN users u ON o.user_id = u.id
                      ORDER BY o.created_at DESC, o.id DESC LIMIT 5";
$recent_orders = @$conn->query($recent_orders_sql);

// 4. ดึงรายการสินค้าใกล้หมดสต็อก (stock <= 5)
$low_stock_sql = "SELECT id, name, brand, stock FROM products WHERE stock <= 5 ORDER BY stock ASC, id DESC LIMIT 5";
$low_stock_items = @$conn->query($low_stock_sql);
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>แดชบอร์ดผู้ดูแลระบบ - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    html, body { height: 100%; }
    body {
      display: flex;
      flex-direction: column;
      background-color: #f4f7fb;
    }
    main { flex: 1; }
    .icon-box {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.4rem;
      flex-shrink: 0;
    }
    .bg-icon-blue  { background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%); color: #0284c7; }
    .bg-icon-green { background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%); color: #059669; }
    .bg-icon-cyan  { background: linear-gradient(135deg, #cffafe 0%, #a5f3fc 100%); color: #0891b2; }
    .bg-icon-amber { background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); color: #d97706; }
    .stat-card, .section-card {
      border: 0;
      border-radius: 1rem;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
    }
    .notice-card-msg {
      background-color: #ffffff;
      border: 1px solid #bfdbfe;
      border-left: 5px solid #0d6efd;
    }
    .notice-card-warn {
      background-color: #fffbeb;
      border: 1px solid #fde68a;
      border-left: 5px solid #d97706;
    }
    .quick-btn-report {
      background-color: #ffffff !important;
      color: #0d6efd !important;
      border: 1px solid #0d6efd !important;
    }
    .quick-btn-report:hover {
      background-color: #0d6efd !important;
      color: #ffffff !important;
    }
    .quick-btn-settings {
      background-color: #ffffff !important;
      color: #1e293b !important;
      border: 1px solid #94a3b8 !important;
    }
    .quick-btn-settings:hover {
      background-color: #334155 !important;
      color: #ffffff !important;
      border-color: #334155 !important;
    }
    .table td, .table th { white-space: nowrap; }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-4">

  <!-- ส่วนหัวต้อนรับ & ปุ่มเมนูลัด -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
      <h2 class="fw-bold text-dark mb-1">📊 แดชบอร์ดผู้ดูแลระบบ</h2>
      <p class="text-muted small mb-0">ภาพรวมข้อมูลร้านค้า คำสั่งซื้อ และสถานะคลังสินค้า AirStore</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="add_product.php" class="btn btn-primary btn-sm px-3 fw-semibold shadow-sm">➕ เพิ่มสินค้าใหม่</a>
      <a href="report_orders.php" class="btn btn-sm px-3 fw-semibold shadow-sm quick-btn-report">📈 รายงานยอดขาย</a>
      <a href="store_settings.php" class="btn btn-sm px-3 fw-semibold shadow-sm quick-btn-settings">⚙️ ตั้งค่าร้านค้า</a>
      <a href="messages.php" class="btn <?= $unread_messages > 0 ? 'btn-info text-dark' : 'btn-outline-primary' ?> btn-sm px-3 fw-semibold shadow-sm">
        ✉️ ข้อความลูกค้า
        <?php if ($unread_messages > 0): ?>
          <span class="badge rounded-pill bg-danger text-white ms-1"><?= $unread_messages ?></span>
        <?php endif; ?>
      </a>
    </div>
  </div>

  <!-- แจ้งเตือนข้อความใหม่จากหน้าติดต่อเรา -->
  <?php if ($unread_messages > 0): ?>
    <div class="notice-card-msg shadow-sm rounded-4 d-flex flex-wrap align-items-center justify-content-between gap-3 p-3 mb-3">
      <div class="d-flex align-items-center gap-2">
        <span class="fs-4">✉️</span>
        <div class="small text-dark">
          <strong>มีข้อความทักถามใหม่:</strong>
          ลูกค้าส่งข้อความเข้ามา <span class="badge bg-primary text-white"><?= $unread_messages ?> ข้อความ</span> ที่ยังไม่ได้อ่าน
        </div>
      </div>
      <a href="messages.php?status=unread" class="btn btn-sm btn-primary fw-bold px-3 shadow-sm">
        เปิดอ่านข้อความ →
      </a>
    </div>
  <?php endif; ?>

  <!-- แถบแจ้งเตือนงานด่วน -->
  <?php if ($pending_orders > 0 || $low_stock_count > 0): ?>
    <div class="notice-card-warn shadow-sm rounded-4 d-flex flex-wrap align-items-center justify-content-between gap-3 p-3 mb-4">
      <div class="d-flex align-items-center gap-2">
        <span class="fs-4">🔔</span>
        <div class="small text-dark">
          <strong>แจ้งเตือนระบบ:</strong>
          <?php if ($pending_orders > 0): ?>
            คำสั่งซื้อรอตรวจสอบสลิป <span class="badge bg-danger text-white"><?= $pending_orders ?> รายการ</span>
          <?php endif; ?>
          <?php if ($low_stock_count > 0): ?>
            <?= $pending_orders > 0 ? '• ' : '' ?>สินค้าใกล้หมด/หมดสต็อก <span class="badge bg-dark text-white"><?= $low_stock_count ?> รุ่น</span>
            <?php if ($out_of_stock_cnt > 0): ?>
              <span class="text-danger fw-semibold">(หมดแล้ว <?= $out_of_stock_cnt ?>)</span>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>

      <div class="d-flex flex-wrap gap-2">
        <?php if ($pending_orders > 0): ?>
          <a href="manage_orders.php?status=<?= urlencode('รอตรวจสอบ') ?>" class="btn btn-sm btn-danger fw-bold px-3 shadow-sm">
            💳 ตรวจสลิป (<?= $pending_orders ?>) →
          </a>
        <?php endif; ?>
        <?php if ($low_stock_count > 0): ?>
          <a href="manage_products.php?filter=low_stock" class="btn btn-sm btn-dark fw-bold px-3 shadow-sm">
            📦 เติมสต็อก (<?= $low_stock_count ?>) →
          </a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- การ์ดสรุปข้อมูล 4 คอลัมน์ -->
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
      <div class="card stat-card bg-white h-100 p-3">
        <div class="card-body d-flex flex-column justify-content-between p-1">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <div>
              <div class="text-muted small fw-semibold">จำนวนสินค้าทั้งหมด</div>
              <h2 class="fw-bold text-dark mt-1 mb-0"><?= number_format($product_count) ?> <span class="fs-6 fw-normal text-muted">รุ่น</span></h2>
            </div>
            <div class="icon-box bg-icon-blue">❄️</div>
          </div>
          <a href="manage_products.php" class="btn btn-sm btn-outline-primary w-100 mt-3">จัดการสินค้า</a>
        </div>
      </div>
    </div>

    <div class="col-sm-6 col-lg-3">
      <div class="card stat-card bg-white h-100 p-3">
        <div class="card-body d-flex flex-column justify-content-between p-1">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <div>
              <div class="text-muted small fw-semibold">คำสั่งซื้อทั้งหมด</div>
              <h2 class="fw-bold text-dark mt-1 mb-0"><?= number_format($order_count) ?> <span class="fs-6 fw-normal text-muted">รายการ</span></h2>
            </div>
            <div class="icon-box bg-icon-green">🛒</div>
          </div>
          <a href="manage_orders.php" class="btn btn-sm btn-outline-primary w-100 mt-3">ดูคำสั่งซื้อ</a>
        </div>
      </div>
    </div>

    <div class="col-sm-6 col-lg-3">
      <div class="card stat-card bg-white h-100 p-3">
        <div class="card-body d-flex flex-column justify-content-between p-1">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <div>
              <div class="text-muted small fw-semibold">ยอดขายที่ยืนยันแล้ว</div>
              <h3 class="fw-bold text-primary mt-1 mb-0"><?= number_format($total_revenue, 0) ?> ฿</h3>
            </div>
            <div class="icon-box bg-icon-cyan">💰</div>
          </div>
          <a href="report_orders.php" class="btn btn-sm btn-outline-primary w-100 mt-3">ดูรายงานสรุป</a>
        </div>
      </div>
    </div>

    <div class="col-sm-6 col-lg-3">
      <div class="card stat-card bg-white h-100 p-3">
        <div class="card-body d-flex flex-column justify-content-between p-1">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <div>
              <div class="text-muted small fw-semibold">ผู้ใช้งานทั้งหมด</div>
              <h2 class="fw-bold text-dark mt-1 mb-0"><?= number_format($user_count) ?> <span class="fs-6 fw-normal text-muted">คน</span></h2>
            </div>
            <div class="icon-box bg-icon-amber">👥</div>
          </div>
          <a href="manage_users.php" class="btn btn-sm btn-outline-primary w-100 mt-3">จัดการผู้ใช้</a>
        </div>
      </div>
    </div>
  </div>

  <!-- ส่วนล่าง: ออเดอร์ล่าสุด (ซ้าย) + สินค้าใกล้หมดสต็อก (ขวา) -->
  <div class="row g-4 mb-4">
    <div class="col-lg-8">
      <div class="card section-card bg-white h-100 overflow-hidden">
        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0 text-dark">🕒 คำสั่งซื้อล่าสุด 5 รายการ</h6>
          <a href="manage_orders.php" class="small text-decoration-none fw-semibold">ดูทั้งหมด »</a>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="small table-light">
                <tr>
                  <th class="ps-3">รหัส</th>
                  <th>ลูกค้า</th>
                  <th class="text-end">ยอดรวม</th>
                  <th class="text-center">สถานะ</th>
                  <th class="text-center pe-3">จัดการ</th>
                </tr>
              </thead>
              <tbody class="small">
                <?php if ($recent_orders && $recent_orders->num_rows > 0): ?>
                  <?php while ($ord = $recent_orders->fetch_assoc()): ?>
                    <?php
                      $st = trim((string)$ord['status']);
                      $badge = match ($st) {
                        'ชำระเงินแล้ว', 'ชำระแล้ว', 'จ่ายแล้ว', 'paid' => 'bg-success',
                        'จัดส่งแล้ว', 'shipped'                          => 'bg-primary',
                        'ยกเลิก', 'cancelled', 'หลักฐานไม่ถูกต้อง'       => 'bg-danger',
                        'รอตรวจสอบ'                                     => 'bg-warning text-dark',
                        default                                         => 'bg-secondary'
                      };
                    ?>
                    <tr>
                      <td class="ps-3 fw-bold text-primary">#<?= (int)$ord['id'] ?></td>
                      <td class="fw-medium"><?= htmlspecialchars($ord['username'] ?? 'ไม่ระบุผู้ใช้') ?></td>
                      <td class="text-end fw-semibold text-danger"><?= number_format((float)$ord['total_price'], 2) ?> ฿</td>
                      <td class="text-center">
                        <span class="badge <?= $badge ?> px-2 py-1"><?= htmlspecialchars($st) ?></span>
                      </td>
                      <td class="text-center pe-3">
                        <a href="view_order.php?order_id=<?= (int)$ord['id'] ?>" class="btn btn-sm btn-outline-primary py-1 px-2">ดู</a>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="5" class="text-center py-4 text-muted">ยังไม่มีรายการคำสั่งซื้อ</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card section-card bg-white h-100">
        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0 text-danger">⚠️ สินค้าใกล้หมดสต็อก</h6>
          <a href="manage_products.php" class="small text-decoration-none fw-semibold">เติมสต็อก »</a>
        </div>
        <div class="card-body">
          <?php if ($low_stock_items && $low_stock_items->num_rows > 0): ?>
            <ul class="list-group list-group-flush">
              <?php while ($stk = $low_stock_items->fetch_assoc()): ?>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
                  <div class="min-w-0">
                    <div class="fw-semibold small text-dark text-truncate"><?= htmlspecialchars($stk['name']) ?></div>
                    <span class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($stk['brand']) ?></span>
                  </div>
                  <?php if ((int)$stk['stock'] <= 0): ?>
                    <span class="badge bg-danger rounded-pill px-2 flex-shrink-0">หมดสต็อก</span>
                  <?php else: ?>
                    <span class="badge bg-warning text-dark rounded-pill px-2 flex-shrink-0">เหลือ <?= (int)$stk['stock'] ?></span>
                  <?php endif; ?>
                </li>
              <?php endwhile; ?>
            </ul>
          <?php else: ?>
            <div class="text-center py-4 text-muted small">
              <div class="fs-3 mb-1">✅</div>
              สต็อกสินค้าทุกรุ่นอยู่ในเกณฑ์ปกติ
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- กล่องข้อความติดต่อจากลูกค้าล่าสุด -->
  <?php if ($has_messages_table): ?>
    <div class="card section-card bg-white overflow-hidden">
      <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0 text-dark">
          ✉️ ข้อความทักถามจากลูกค้าล่าสุด
          <?php if ($unread_messages > 0): ?>
            <span class="badge bg-primary ms-1"><?= $unread_messages ?> ใหม่</span>
          <?php endif; ?>
        </h6>
        <a href="messages.php" class="small text-decoration-none fw-semibold">จัดการทั้งหมด »</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="small table-light">
              <tr>
                <th class="ps-3">ผู้ติดต่อ</th>
                <th>หัวข้อ</th>
                <th>ข้อความย่อ</th>
                <th class="text-center">สถานะ</th>
                <th class="text-center pe-3">เวลา</th>
              </tr>
            </thead>
            <tbody class="small">
              <?php if ($recent_messages && $recent_messages->num_rows > 0): ?>
                <?php while ($m = $recent_messages->fetch_assoc()): ?>
                  <?php $is_unread = ($m['status'] === 'unread'); ?>
                  <tr class="<?= $is_unread ? 'table-info bg-opacity-25' : '' ?>">
                    <td class="ps-3">
                      <div class="fw-semibold text-dark"><?= htmlspecialchars($m['sender_name']) ?></div>
                      <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($m['sender_email']) ?></div>
                    </td>
                    <td class="fw-medium"><?= htmlspecialchars($m['topic']) ?></td>
                    <td class="text-muted" style="max-width: 320px; white-space: normal;">
                      <?= htmlspecialchars(mb_strimwidth($m['message'], 0, 90, '...')) ?>
                    </td>
                    <td class="text-center">
                      <?php if ($is_unread): ?>
                        <span class="badge bg-primary">ยังไม่อ่าน</span>
                      <?php else: ?>
                        <span class="badge bg-secondary">ตอบกลับแล้ว</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-center pe-3 text-muted">
                      <?= htmlspecialchars(date('d/m H:i', strtotime($m['created_at']))) ?>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5" class="text-center py-4 text-muted">ยังไม่มีข้อความติดต่อจากลูกค้า</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  <?php endif; ?>

</main>

<?php include '../includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>