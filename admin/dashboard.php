<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';

// 1. สรุปตัวเลขภาพรวม
$product_count = $conn->query("SELECT COUNT(*) as count FROM products")->fetch_assoc()['count'] ?? 0;
$order_count = $conn->query("SELECT COUNT(*) as count FROM orders")->fetch_assoc()['count'] ?? 0;
$user_count = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'] ?? 0;

// ยอดขายรวม (เฉพาะออเดอร์ที่ชำระเงินแล้ว หรือ จัดส่งแล้ว)
$revenue_sql = "SELECT SUM(total_price) as total FROM orders WHERE status IN ('ชำระเงินแล้ว', 'ชำระแล้ว', 'จ่ายแล้ว', 'paid', 'จัดส่งแล้ว', 'shipped')";
$total_revenue = $conn->query($revenue_sql)->fetch_assoc()['total'] ?? 0;

// 2. นับจำนวนงานค้าง (ออเดอร์รอตรวจสอบสลิป & สินค้าใกล้หมด)
$pending_orders = $conn->query("SELECT COUNT(*) as count FROM orders WHERE status = 'รอตรวจสอบ'")->fetch_assoc()['count'] ?? 0;
$low_stock_count = $conn->query("SELECT COUNT(*) as count FROM products WHERE stock <= 5")->fetch_assoc()['count'] ?? 0;

// 3. ดึงคำสั่งซื้อล่าสุด 5 รายการ (Join กับตาราง users เพื่อเอาชื่อลูกค้า)
$recent_orders_sql = "SELECT o.*, u.username 
                      FROM orders o 
                      LEFT JOIN users u ON o.user_id = u.id 
                      ORDER BY o.created_at DESC LIMIT 5";
$recent_orders = $conn->query($recent_orders_sql);

// 4. ดึงรายการสินค้าใกล้หมดสต็อก (เหลือน้อยกว่าหรือเท่ากับ 5 เครื่อง)
$low_stock_sql = "SELECT id, name, brand, stock FROM products WHERE stock <= 5 ORDER BY stock ASC LIMIT 5";
$low_stock_items = $conn->query($low_stock_sql);
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>แดชบอร์ดผู้ดูแลระบบ - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    html, body {
      height: 100%;
    }
    body {
      display: flex;
      flex-direction: column;
      background-color: #f4f7fb;
    }
    main {
      flex: 1;
    }
    .icon-box {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.4rem;
    }
    .bg-icon-blue { background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%); color: #0284c7; }
    .bg-icon-green { background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%); color: #059669; }
    .bg-icon-cyan { background: linear-gradient(135deg, #cffafe 0%, #a5f3fc 100%); color: #0891b2; }
    .bg-icon-amber { background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); color: #d97706; }
  </style>
</head>
<body>

<!-- เรียกใช้แถบเมนูกลางของ Admin (โหลด theme.css + ฟอนต์ Prompt + โลโก้ร้าน + Favicon อัตโนมัติ) -->
<?php include 'navbar_admin.php'; ?>

<main class="container py-4">
  
  <!-- ส่วนหัวต้อนรับ & ปุ่มเมนูลัด (Quick Actions) -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
      <h2 class="fw-bold text-dark mb-1">📊 แดชบอร์ดผู้ดูแลระบบ</h2>
      <p class="text-muted small mb-0">ภาพรวมข้อมูลร้านค้า คำสั่งซื้อ และสถานะคลังสินค้า AirStore</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="add_product.php" class="btn btn-primary btn-sm px-3 fw-semibold shadow-sm">➕ เพิ่มสินค้าใหม่</a>
      <a href="manage_orders.php?status=<?= urlencode('รอตรวจสอบ') ?>" class="btn btn-success btn-sm px-3 fw-semibold shadow-sm">
        💳 ตรวจสลิป 
        <?php if ($pending_orders > 0): ?>
          <span class="badge bg-white text-dark ms-1"><?= $pending_orders ?></span>
        <?php endif; ?>
      </a>
      <a href="report_orders.php" class="btn btn-outline-primary btn-sm px-3 fw-semibold">📈 รายงานยอดขาย</a>
      <a href="store_settings.php" class="btn btn-outline-secondary btn-sm px-3 fw-semibold">⚙️ ตั้งค่าร้านค้า</a>
    </div>
  </div>

  <!-- แถบแจ้งเตือนงานด่วน (แยกปุ่มกดดำเนินการคนละส่วนอย่างชัดเจน) -->
  <?php if ($pending_orders > 0 || $low_stock_count > 0): ?>
    <div class="alert alert-warning border-0 shadow-sm rounded-4 d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
      <div class="d-flex align-items-center gap-2">
        <span class="fs-4">🔔</span>
        <div>
          <strong>แจ้งเตือนระบบ:</strong>
          <?php if ($pending_orders > 0): ?>
            มีคำสั่งซื้อรอตรวจสอบสลิป <span class="badge bg-danger"><?= $pending_orders ?> รายการ</span>
          <?php endif; ?>
          <?php if ($low_stock_count > 0): ?>
            <?= $pending_orders > 0 ? ' และ ' : '' ?>มีสินค้าใกล้หมดสต็อก <span class="badge bg-dark"><?= $low_stock_count ?> รุ่น</span>
          <?php endif; ?>
        </div>
      </div>

      <!-- กลุ่มปุ่มแยกตามประเภทงาน -->
      <div class="d-flex flex-wrap gap-2">
        <?php if ($pending_orders > 0): ?>
          <a href="manage_orders.php?status=<?= urlencode('รอตรวจสอบ') ?>" class="btn btn-sm btn-danger fw-bold px-3 shadow-sm">
            💳 ตรวจสลิป (<?= $pending_orders ?>) →
          </a>
        <?php endif; ?>

        <?php if ($low_stock_count > 0): ?>
          <a href="manage_products.php" class="btn btn-sm btn-dark fw-bold px-3 shadow-sm">
            📦 เติมสต็อกสินค้า (<?= $low_stock_count ?>) →
          </a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- การ์ดสรุปข้อมูล 4 คอลัมน์ (Modern Stat Cards) -->
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
      <div class="card stat-card bg-white h-100 p-3">
        <div class="card-body d-flex flex-column justify-content-between">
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
        <div class="card-body d-flex flex-column justify-content-between">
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
        <div class="card-body d-flex flex-column justify-content-between">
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
        <div class="card-body d-flex flex-column justify-content-between">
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

  <!-- ส่วนล่าง: ตารางออเดอร์ล่าสุด (ซ้าย) + สินค้าใกล้หมดสต็อก (ขวา) -->
  <div class="row g-4">
    
    <!-- ตารางคำสั่งซื้อล่าสุด 5 รายการ -->
    <div class="col-lg-8">
      <div class="card section-card bg-white h-100 overflow-hidden">
        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0 text-dark">🕒 คำสั่งซื้อล่าสุด 5 รายการ</h6>
          <a href="manage_orders.php" class="small text-decoration-none fw-semibold">ดูทั้งหมด »</a>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="small">
                <tr>
                  <th class="ps-3">รหัส</th>
                  <th>ลูกค้า</th>
                  <th class="text-end">ยอดรวม</th>
                  <th class="text-center">สถานะ</th>
                  <th class="text-center">จัดการ</th>
                </tr>
              </thead>
              <tbody class="small">
                <?php if ($recent_orders && $recent_orders->num_rows > 0): ?>
                  <?php while ($ord = $recent_orders->fetch_assoc()): ?>
                    <?php
                      $st = trim($ord['status']);
                      $badge = match ($st) {
                        'ชำระเงินแล้ว', 'ชำระแล้ว', 'จ่ายแล้ว', 'paid' => 'bg-success',
                        'จัดส่งแล้ว', 'shipped'                          => 'bg-primary',
                        'ยกเลิก', 'cancelled', 'หลักฐานไม่ถูกต้อง'       => 'bg-danger',
                        'รอตรวจสอบ'                                     => 'bg-warning text-dark',
                        default                                         => 'bg-secondary'
                      };
                    ?>
                    <tr>
                      <td class="ps-3 fw-bold text-primary">#<?= $ord['id'] ?></td>
                      <td class="fw-medium"><?= htmlspecialchars($ord['username'] ?? 'ไม่ระบุผู้ใช้') ?></td>
                      <td class="text-end fw-semibold text-danger"><?= number_format($ord['total_price'], 2) ?> ฿</td>
                      <td class="text-center">
                        <span class="badge <?= $badge ?> px-2 py-1"><?= htmlspecialchars($st) ?></span>
                      </td>
                      <td class="text-center">
                        <a href="view_order.php?order_id=<?= $ord['id'] ?>" class="btn btn-sm btn-outline-secondary py-0 px-2">ดู</a>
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

    <!-- กล่องแจ้งเตือนสินค้าใกล้หมดสต็อก -->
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
                <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                  <div class="me-2">
                    <div class="fw-semibold small text-dark"><?= htmlspecialchars($stk['name']) ?></div>
                    <span class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($stk['brand']) ?></span>
                  </div>
                  <?php if ((int)$stk['stock'] <= 0): ?>
                    <span class="badge bg-danger rounded-pill px-2">หมดสต็อก</span>
                  <?php else: ?>
                    <span class="badge bg-warning text-dark rounded-pill px-2">เหลือ <?= $stk['stock'] ?></span>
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

</main>

<?php include '../includes/footer.php'; ?>
</body>
</html>