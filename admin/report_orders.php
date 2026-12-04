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
    
    // ตัด ../ หรือ uploads/ ด้านหน้าออกก่อนเพื่อความแน่นอน
    $clean_name = basename($image_name);
    
    // ตรวจสอบตำแหน่งไฟล์จริงในระบบ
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
$day_sales = $stmt_day->get_result()->fetch_assoc()['total'];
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
$month_sales = $stmt_month->get_result()->fetch_assoc()['total'];
$stmt_month->close();

// 3. TOP 5 สินค้าขายดี (อิงตามยอดจ่ายจริง และเรียงตามคำสั่งซื้อล่าสุด)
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

// 4. สถิติสินค้าทั้งหมด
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
      background-color: #f8f9fa;
    }
    main {
      flex: 1;
    }
    .thumb-img {
      width: 50px;
      height: 50px;
      object-fit: contain;
      background: #ffffff;
      border-radius: 6px;
      padding: 3px;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-5">
  <h2 class="text-center mb-4 fw-bold text-dark">📊 รายงานยอดขาย</h2>

  <!-- กล่องยอดขายรายวันและรายเดือน -->
  <div class="row mb-4 g-3 justify-content-center">
    <div class="col-md-6 col-lg-5">
      <div class="card text-bg-primary shadow-sm h-100 border-0">
        <div class="card-body text-center d-flex flex-column justify-content-center p-4">
          <h5 class="card-title text-white-50">ยอดขายวันนี้ (<?= date('d/m/Y') ?>)</h5>
          <p class="display-6 fw-bold mb-0"><?= number_format($day_sales, 2) ?> ฿</p>
        </div>
      </div>
    </div>
    <div class="col-md-6 col-lg-5">
      <div class="card text-bg-success shadow-sm h-100 border-0">
        <div class="card-body text-center d-flex flex-column justify-content-center p-4">
          <h5 class="card-title text-white-50">ยอดขายเดือนนี้ (<?= date('m/Y') ?>)</h5>
          <p class="display-6 fw-bold mb-0"><?= number_format($month_sales, 2) ?> ฿</p>
        </div>
      </div>
    </div>
  </div>

  <!-- แถบหัวข้อ TOP 5 และปุ่มดูสินค้าทั้งหมด -->
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0 fw-bold">🏆 TOP 5 สินค้าขายดี</h4>
    <button type="button" class="btn btn-outline-primary btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#allProductsModal">
      🔎 ดูสถิติสินค้าทั้งหมด
    </button>
  </div>

  <!-- ตาราง TOP 5 -->
  <div class="table-responsive shadow-sm rounded mb-5">
    <table class="table table-bordered table-hover text-center align-middle mb-0 bg-white">
      <thead class="table-dark">
        <tr>
          <th style="width: 70px;">อันดับ</th>
          <th style="width: 80px;">รูปภาพ</th>
          <th class="text-start">ชื่อสินค้า</th>
          <th style="width: 160px;">แบรนด์ / BTU</th>
          <th style="width: 180px;">จำนวนที่ขาย (เครื่อง)</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($top_products && $top_products->num_rows > 0): ?>
          <?php $rank = 1; while ($row = $top_products->fetch_assoc()): ?>
            <?php $img_src = getProductImageUrl($row['image']); ?>
            <tr>
              <td class="fw-bold fs-5 text-secondary"><?= $rank++ ?></td>
              <td>
                <img src="<?= $img_src ?>" class="thumb-img border shadow-sm" alt="รูปสินค้า">
              </td>
              <td class="text-start ps-3 fw-bold text-dark">
                <?= htmlspecialchars($row['name']) ?>
              </td>
              <td>
                <span class="badge bg-light text-dark border"><?= htmlspecialchars($row['brand']) ?></span>
                <span class="text-muted small"><?= number_format($row['btu']) ?> BTU</span>
              </td>
              <td class="fw-bold text-success fs-5"><?= number_format($row['qty_sold']) ?></td>
            </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="5" class="text-muted py-4">ยังไม่มีข้อมูลการขาย</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</main>

<!-- Modal: รายละเอียดสินค้าทั้งหมด -->
<div class="modal fade" id="allProductsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title fw-bold">📦 รายละเอียดสถิติสินค้าทั้งหมด</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered table-hover text-center align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width: 70px;">ID</th>
                <th style="width: 80px;">รูปภาพ</th>
                <th class="text-start">ชื่อสินค้า</th>
                <th style="width: 140px;">แบรนด์ / BTU</th>
                <th style="width: 120px;">ราคา/เครื่อง</th>
                <th style="width: 110px;">คงเหลือ</th>
                <th style="width: 120px;">ขายแล้ว</th>
                <th style="width: 150px;">ยอดขายรวม</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($all_products_stat && $all_products_stat->num_rows > 0): ?>
                <?php while ($prod = $all_products_stat->fetch_assoc()): ?>
                  <?php $prod_img_src = getProductImageUrl($prod['image']); ?>
                  <tr>
                    <td class="text-muted fw-bold"><?= $prod['id'] ?></td>
                    <td>
                      <img src="<?= $prod_img_src ?>" class="thumb-img border" alt="รูปสินค้า">
                    </td>
                    <td class="text-start ps-3 fw-bold text-dark">
                      <?= htmlspecialchars($prod['name']) ?>
                    </td>
                    <td>
                      <?= htmlspecialchars($prod['brand']) ?><br>
                      <small class="text-muted"><?= number_format($prod['btu']) ?> BTU</small>
                    </td>
                    <td class="text-end"><?= number_format($prod['price'], 2) ?> ฿</td>
                    <td>
                      <?= (int)$prod['stock'] > 0 ? $prod['stock'] . ' เครื่อง' : '<span class="badge bg-danger">หมด</span>' ?>
                    </td>
                    <td class="fw-bold <?= $prod['total_sold'] > 0 ? 'text-success' : 'text-muted' ?>">
                      <?= number_format($prod['total_sold']) ?>
                    </td>
                    <td class="text-end fw-bold text-primary">
                      <?= number_format($prod['total_revenue'], 2) ?> ฿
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
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
      </div>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>

<!-- Bootstrap Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>