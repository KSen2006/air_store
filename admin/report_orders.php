<?php
session_start();

// กำหนด Timezone ประเทศไทย
date_default_timezone_set('Asia/Bangkok');

include '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// ตั้งค่า Timezone ให้กับการเชื่อมต่อ MySQL เป็นเวลาไทย
$conn->query("SET time_zone = '+07:00'");

// ฟังก์ชันแปลงเส้นทางรูปภาพให้ถูกต้อง ไม่ว่าจะเก็บแบบมี uploads/ หรือไม่มีก็ตาม
function getProductImageUrl($image_name) {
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

    return '../images/no-image.jpg';
}

// วันที่และเดือนปัจจุบันตามเวลาไทย
$today = date('Y-m-d');
$current_month = date('m');
$current_year = date('Y');

// 1. สรุปยอดขายรายวัน (วันนี้)
$stmt_day = $conn->prepare("
    SELECT IFNULL(SUM(total_price), 0) AS total
    FROM orders
    WHERE TRIM(status) IN ('ชำระเงินแล้ว', 'จัดส่งแล้ว')
      AND DATE(created_at) = ?
");
$stmt_day->bind_param("s", $today);
$stmt_day->execute();
$day_sales = (float)$stmt_day->get_result()->fetch_assoc()['total'];
$stmt_day->close();

// 2. สรุปยอดขายรายเดือน (เดือนปัจจุบัน)
$stmt_month = $conn->prepare("
    SELECT IFNULL(SUM(total_price), 0) AS total
    FROM orders
    WHERE TRIM(status) IN ('ชำระเงินแล้ว', 'จัดส่งแล้ว')
      AND MONTH(created_at) = ?
      AND YEAR(created_at) = ?
");
$stmt_month->bind_param("ss", $current_month, $current_year);
$stmt_month->execute();
$month_sales = (float)$stmt_month->get_result()->fetch_assoc()['total'];
$stmt_month->close();

// 3. สรุปยอดขายรวมทั้งหมด และจำนวนเครื่องที่ขายได้รวม (เฉพาะออเดอร์ที่ชำระเงินแล้ว / จัดส่งแล้ว)
$summary_res = $conn->query("
    SELECT
        COALESCE((SELECT SUM(total_price) FROM orders WHERE TRIM(status) IN ('ชำระเงินแล้ว', 'จัดส่งแล้ว')), 0) AS total_revenue,
        COALESCE((
            SELECT SUM(oi.quantity)
            FROM order_items oi
            JOIN orders o ON oi.order_id = o.id
            WHERE TRIM(o.status) IN ('ชำระเงินแล้ว', 'จัดส่งแล้ว')
        ), 0) AS total_units
");
$summary_row = $summary_res ? $summary_res->fetch_assoc() : ['total_revenue' => 0, 'total_units' => 0];
$total_revenue_all = (float)$summary_row['total_revenue'];
$total_units_all   = (int)$summary_row['total_units'];

// 4. TOP 5 สินค้าขายดี (อิงตามยอดจ่ายจริง และเรียงตามคำสั่งซื้อล่าสุด)
$top_products = $conn->query("
    SELECT
        p.id,
        p.name,
        p.brand,
        p.btu,
        p.image,
        p.price,
        SUM(oi.quantity) AS qty_sold,
        MAX(o.created_at) AS last_order_date
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    JOIN orders o ON oi.order_id = o.id
    WHERE TRIM(o.status) IN ('ชำระเงินแล้ว', 'จัดส่งแล้ว')
    GROUP BY oi.product_id
    ORDER BY qty_sold DESC, last_order_date DESC
    LIMIT 5
");

// 5. สถิติสินค้าทั้งหมด
$all_products_stat = $conn->query("
    SELECT p.id, p.name, p.brand, p.btu, p.image, p.price, p.stock,
           IFNULL(SUM(CASE WHEN TRIM(o.status) IN ('ชำระเงินแล้ว', 'จัดส่งแล้ว') THEN oi.quantity ELSE 0 END), 0) AS total_sold,
           IFNULL(SUM(CASE WHEN TRIM(o.status) IN ('ชำระเงินแล้ว', 'จัดส่งแล้ว') THEN oi.quantity * oi.price ELSE 0 END), 0) AS total_revenue
    FROM products p
    LEFT JOIN order_items oi ON p.id = oi.product_id
    LEFT JOIN orders o ON oi.order_id = o.id
    GROUP BY p.id
    ORDER BY total_sold DESC, p.id DESC
");
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>รายงานยอดขาย - AirStore</title>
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
    .report-card {
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      background-color: #ffffff;
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
      transition: transform 0.18s ease, box-shadow 0.18s ease;
    }
    .report-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
    }
    .report-card .card-label {
      color: #475569 !important;
      font-weight: 600;
      font-size: 0.9rem;
    }
    .report-card .card-sub {
      color: #64748b !important;
      font-size: 0.78rem;
    }
    .report-card .card-value-day {
      color: #1d4ed8 !important;
    }
    .report-card .card-value-month {
      color: #15803d !important;
    }
    .report-card .card-value-all {
      color: #0f172a !important;
    }
    .report-card .card-value-units {
      color: #0369a1 !important;
    }
    .report-card .card-icon {
      color: #94a3b8 !important;
    }
    .table-card {
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      background: #ffffff;
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.04);
      overflow: hidden;
    }
    .table thead th {
      background-color: #0f172a;
      color: #ffffff;
      font-weight: 600;
      border: none;
      padding: 12px 10px;
      white-space: nowrap;
    }
    .thumb-img {
      width: 52px;
      height: 52px;
      object-fit: contain;
      background: #ffffff;
      border-radius: 8px;
      padding: 4px;
    }
    .rank-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 34px;
      height: 34px;
      border-radius: 50%;
      font-weight: 700;
    }
    .rank-1 { background: #fef08a; color: #854d0e; }
    .rank-2 { background: #e2e8f0; color: #334155; }
    .rank-3 { background: #fed7aa; color: #9a3412; }
    .rank-other { background: #f1f5f9; color: #475569; }

    [data-theme="dark"] .report-card,
    [data-theme="dark"] .table-card {
      background-color: #1e293b;
      border-color: #334155;
      color: #f1f5f9;
    }
    [data-theme="dark"] .report-card .card-label {
      color: #cbd5e1 !important;
    }
    [data-theme="dark"] .report-card .card-sub,
    [data-theme="dark"] .report-card .card-icon {
      color: #94a3b8 !important;
    }
    [data-theme="dark"] .report-card .card-value-day {
      color: #60a5fa !important;
    }
    [data-theme="dark"] .report-card .card-value-month {
      color: #4ade80 !important;
    }
    [data-theme="dark"] .report-card .card-value-all {
      color: #f8fafc !important;
    }
    [data-theme="dark"] .report-card .card-value-units {
      color: #38bdf8 !important;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-4 py-md-5">

  <!-- ส่วนหัวหน้า -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
      <h2 class="fw-bold mb-1 text-dark">
        <i class="bi bi-bar-chart-line-fill text-primary me-2"></i>รายงานยอดขาย
      </h2>
      <p class="text-muted small mb-0">สรุปยอดขายเฉพาะคำสั่งซื้อที่ชำระเงินแล้วหรือจัดส่งแล้ว (เวลาไทย)</p>
    </div>
    <a href="dashboard.php" class="btn btn-outline-secondary btn-sm px-3 py-2 fw-semibold">
      <i class="bi bi-arrow-left me-1"></i> กลับแดชบอร์ด
    </a>
  </div>

  <!-- การ์ดสรุปยอดขาย -->
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
      <div class="card report-card h-100">
        <div class="card-body p-4 d-flex flex-column justify-content-between">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="card-label">ยอดขายวันนี้</div>
              <div class="card-sub"><?= date('d/m/Y') ?></div>
            </div>
            <i class="bi bi-calendar-check fs-4 card-icon"></i>
          </div>
          <div class="fs-3 fw-bold mt-3 card-value-day"><?= number_format($day_sales, 2) ?> ฿</div>
        </div>
      </div>
    </div>

    <div class="col-sm-6 col-xl-3">
      <div class="card report-card h-100">
        <div class="card-body p-4 d-flex flex-column justify-content-between">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="card-label">ยอดขายเดือนนี้</div>
              <div class="card-sub"><?= date('m/Y') ?></div>
            </div>
            <i class="bi bi-graph-up-arrow fs-4 card-icon"></i>
          </div>
          <div class="fs-3 fw-bold mt-3 card-value-month"><?= number_format($month_sales, 2) ?> ฿</div>
        </div>
      </div>
    </div>

    <div class="col-sm-6 col-xl-3">
      <div class="card report-card h-100">
        <div class="card-body p-4 d-flex flex-column justify-content-between">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="card-label">ยอดขายสะสมทั้งหมด</div>
              <div class="card-sub">ทุกช่วงเวลา</div>
            </div>
            <i class="bi bi-cash-stack fs-4 card-icon"></i>
          </div>
          <div class="fs-3 fw-bold mt-3 card-value-all"><?= number_format($total_revenue_all, 2) ?> ฿</div>
        </div>
      </div>
    </div>

    <div class="col-sm-6 col-xl-3">
      <div class="card report-card h-100">
        <div class="card-body p-4 d-flex flex-column justify-content-between">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="card-label">จำนวนที่ขายได้รวม</div>
              <div class="card-sub">หน่วยนับเป็นเครื่อง</div>
            </div>
            <i class="bi bi-snow2 fs-4 card-icon"></i>
          </div>
          <div class="fs-3 fw-bold mt-3 card-value-units"><?= number_format($total_units_all) ?> <span class="fs-6 fw-normal">เครื่อง</span></div>
        </div>
      </div>
    </div>
  </div>

  <!-- หัวข้อ TOP 5 และปุ่มดูสถิติสินค้าทั้งหมด -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <h4 class="mb-0 fw-bold text-dark">
      <i class="bi bi-trophy-fill text-warning me-2"></i>TOP 5 สินค้าขายดี
    </h4>
    <button type="button" class="btn btn-outline-primary btn-sm px-3 py-2 fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#allProductsModal">
      <i class="bi bi-grid-3x3-gap me-1"></i> ดูสถิติสินค้าทั้งหมด
    </button>
  </div>

  <!-- ตาราง TOP 5 -->
  <div class="table-card mb-5">
    <div class="table-responsive">
      <table class="table table-hover text-center align-middle mb-0">
        <thead>
          <tr>
            <th style="width: 80px;">อันดับ</th>
            <th style="width: 85px;">รูปภาพ</th>
            <th class="text-start">ชื่อสินค้า</th>
            <th style="width: 210px;">แบรนด์ / BTU</th>
            <th style="width: 180px;">จำนวนที่ขาย (เครื่อง)</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($top_products && $top_products->num_rows > 0): ?>
            <?php $rank = 1; while ($row = $top_products->fetch_assoc()): ?>
              <?php
                $img_src = getProductImageUrl($row['image']);
                $rank_cls = match ($rank) {
                  1 => 'rank-1',
                  2 => 'rank-2',
                  3 => 'rank-3',
                  default => 'rank-other'
                };
              ?>
              <tr>
                <td>
                  <span class="rank-badge <?= $rank_cls ?>"><?= $rank ?></span>
                </td>
                <td>
                  <img src="<?= $img_src ?>" class="thumb-img border shadow-sm" alt="รูปสินค้า">
                </td>
                <td class="text-start fw-bold text-dark">
                  <?= htmlspecialchars($row['name']) ?>
                </td>
                <td>
                  <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1">
                    <?= htmlspecialchars($row['brand']) ?>
                  </span>
                  <span class="small text-muted fw-semibold"><?= number_format((int)$row['btu']) ?> BTU</span>
                </td>
                <td class="fw-bold text-success fs-5">
                  <?= number_format((int)$row['qty_sold']) ?> <span class="fs-6 fw-normal text-muted">เครื่อง</span>
                </td>
              </tr>
              <?php $rank++; ?>
            <?php endwhile; ?>
          <?php else: ?>
            <tr>
              <td colspan="5" class="text-muted py-5">ยังไม่มีข้อมูลการขาย</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<!-- Modal: รายละเอียดสินค้าทั้งหมด -->
<div class="modal fade" id="allProductsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title fw-bold">
          <i class="bi bi-box-seam me-1"></i> รายละเอียดสถิติสินค้าทั้งหมด
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-0">
        <div class="table-responsive">
          <table class="table table-hover text-center align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width: 75px;">ID</th>
                <th style="width: 85px;">รูปภาพ</th>
                <th class="text-start">ชื่อสินค้า</th>
                <th style="width: 165px;">แบรนด์ / BTU</th>
                <th style="width: 130px;">ราคา/เครื่อง</th>
                <th style="width: 115px;">คงเหลือ</th>
                <th style="width: 115px;">ขายแล้ว</th>
                <th style="width: 155px;">ยอดขายรวม</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($all_products_stat && $all_products_stat->num_rows > 0): ?>
                <?php while ($prod = $all_products_stat->fetch_assoc()): ?>
                  <?php $prod_img_src = getProductImageUrl($prod['image']); ?>
                  <tr>
                    <td class="text-muted fw-bold">#<?= (int)$prod['id'] ?></td>
                    <td>
                      <img src="<?= $prod_img_src ?>" class="thumb-img border" alt="รูปสินค้า">
                    </td>
                    <td class="text-start fw-bold text-dark">
                      <?= htmlspecialchars($prod['name']) ?>
                    </td>
                    <td>
                      <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= htmlspecialchars($prod['brand']) ?></span><br>
                      <small class="text-muted"><?= number_format((int)$prod['btu']) ?> BTU</small>
                    </td>
                    <td class="text-end"><?= number_format((float)$prod['price'], 2) ?> ฿</td>
                    <td>
                      <?= (int)$prod['stock'] > 0
                        ? '<span class="badge bg-success-subtle text-success border border-success-subtle">' . number_format((int)$prod['stock']) . ' เครื่อง</span>'
                        : '<span class="badge bg-danger">หมด</span>' ?>
                    </td>
                    <td class="fw-bold <?= (int)$prod['total_sold'] > 0 ? 'text-success' : 'text-muted' ?>">
                      <?= number_format((int)$prod['total_sold']) ?>
                    </td>
                    <td class="text-end fw-bold text-primary">
                      <?= number_format((float)$prod['total_revenue'], 2) ?> ฿
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="8" class="text-muted py-4">ไม่พบข้อมูลสินค้าในระบบ</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer bg-light">
        <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
      </div>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>