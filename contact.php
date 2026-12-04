<?php
session_start();
include 'includes/db.php';

// ดึงข้อมูลร้านค้าจากตาราง store_settings
$store_name = 'AirStore';
$store_phone = '063-416-8254';
$store_address = '332 ถนนพิชิตรังสรรค์ ตำบลในเมือง อำเภอเมือง จังหวัดอุบลราชธานี 34000';

$res_store = $conn->query("SELECT * FROM store_settings WHERE id = 1");
if ($res_store && $res_store->num_rows > 0) {
    $store_data = $res_store->fetch_assoc();
    if (!empty($store_data['store_name'])) $store_name = $store_data['store_name'];
    if (!empty($store_data['phone']))      $store_phone = $store_data['phone'];
    if (!empty($store_data['address']))    $store_address = $store_data['address'];
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>ติดต่อเรา - <?= htmlspecialchars($store_name) ?></title>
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
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5">
  <div class="text-center mb-4">
    <h2 class="fw-bold text-dark">📞 ติดต่อเรา</h2>
    <p class="text-muted small">สอบถามข้อมูลสินค้า นัดหมายติดตั้ง หรือบริการหลังการขาย</p>
  </div>

  <div class="row justify-content-center">
    <div class="col-md-7 col-lg-6">
      <div class="card p-4 p-md-5 shadow-sm border-0 rounded-4 bg-white">
        <h5 class="mb-4 text-primary fw-bold border-bottom pb-3">
          🏪 ข้อมูลติดต่อ <?= htmlspecialchars($store_name) ?>
        </h5>
        
        <div class="row mb-3">
          <div class="col-auto fw-bold text-secondary" style="min-width: 95px;">โทรศัพท์:</div>
          <div class="col fw-semibold text-dark">
            <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9]/', '', $store_phone)) ?>" class="text-decoration-none text-dark">
              <?= htmlspecialchars($store_phone) ?>
            </a>
          </div>
        </div>

        <div class="row mb-3">
          <div class="col-auto fw-bold text-secondary" style="min-width: 95px;">อีเมล:</div>
          <div class="col">
            <div>65201280088@utc.ac.th</div>
            <div>68319092004@utc.ac.th</div>
            <div>sawattrakul@gmail.com</div>
          </div>
        </div>

        <div class="row mb-2">
          <div class="col-auto fw-bold text-secondary" style="min-width: 95px;">ที่อยู่:</div>
          <div class="col" style="line-height: 1.6;">
            <?= nl2br(htmlspecialchars($store_address)) ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<?php include 'includes/footer.php'; ?>

<!-- โหลด Bootstrap JS Bundle เพื่อให้เมนู Dropdown ใน navbar ทำงานได้ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>