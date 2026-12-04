<?php
session_start();
include 'includes/db.php';

// ฟังก์ชันแปลงเส้นทางรูปภาพสินค้าให้แสดงผลถูกต้องเสมอ
function getDetailProductImage($image_name) {
    if (empty($image_name)) {
        return 'images/no-image.jpg';
    }
    $clean_name = basename($image_name);
    if (file_exists("uploads/" . $clean_name)) {
        return "uploads/" . htmlspecialchars($clean_name);
    } elseif (file_exists($image_name)) {
        return htmlspecialchars($image_name);
    }
    return 'images/no-image.jpg';
}

// รับค่า id และแปลงเป็นตัวเลขเพื่อความปลอดภัย (ปลดล็อกให้ Guest เข้าดูรายละเอียดได้)
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id > 0) {
    // ใช้ Prepared Statements ป้องกัน SQL Injection
    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $product = $result->fetch_assoc();
    } else {
        $not_found = true;
    }
    $stmt->close();
} else {
    $not_found = true;
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title><?= isset($product) ? htmlspecialchars($product['name']) . " - AirStore" : "ไม่พบสินค้า" ?></title>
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
    .product-img-box {
      background-color: #fff;
      border-radius: 12px;
      padding: 2rem;
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 350px;
    }
    .product-img {
      max-height: 320px;
      max-width: 100%;
      object-fit: contain;
    }
    .spec-item {
      padding: 0.5rem 0;
      border-bottom: 1px dashed #e9ecef;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5">
  <?php if (isset($not_found)): ?>
    <div class="text-center py-5">
      <h3 class="text-danger mb-3">❌ ไม่พบข้อมูลสินค้านี้ในระบบ</h3>
      <a href="product.php" class="btn btn-secondary">← กลับไปยังหน้ารายการสินค้า</a>
    </div>
  <?php else: ?>
    <!-- ปุ่มย้อนกลับ -->
    <div class="mb-4">
      <a href="product.php" class="btn btn-outline-secondary btn-sm">← กลับไปยังร้านค้า</a>
    </div>

    <div class="card shadow-sm border-0 p-4 rounded-4">
      <div class="row g-4">
        <!-- ฝั่งซ้าย: รูปภาพสินค้า -->
        <div class="col-md-5">
          <div class="product-img-box border shadow-sm">
            <?php 
              $img_src = getDetailProductImage($product['image']);
            ?>
            <img src="<?= $img_src ?>" 
                 alt="<?= htmlspecialchars($product['name']) ?>" 
                 class="product-img"
                 onerror="this.src='https://placehold.co/400x300?text=AirStore';">
          </div>
        </div>

        <!-- ฝั่งขวา: รายละเอียดและการสั่งซื้อ -->
        <div class="col-md-7 d-flex flex-column">
          <span class="badge bg-primary w-auto align-self-start mb-2 px-3 py-2"><?= htmlspecialchars($product['brand']) ?></span>
          <h2 class="fw-bold mb-3"><?= htmlspecialchars($product['name']) ?></h2>

          <div class="mb-3">
            <span class="text-danger fw-bold fs-2"><?= number_format($product['price'], 2) ?> ฿</span>
          </div>

          <!-- ตารางสเปกย่อ -->
          <div class="mb-4">
            <div class="spec-item d-flex justify-content-between">
              <span class="text-muted">ขนาดทำความเย็น (BTU):</span>
              <strong><?= number_format($product['btu']) ?> BTU</strong>
            </div>
            <div class="spec-item d-flex justify-content-between">
              <span class="text-muted">แบรนด์:</span>
              <strong><?= htmlspecialchars($product['brand']) ?></strong>
            </div>
            <div class="spec-item d-flex justify-content-between">
              <span class="text-muted">สถานะสินค้า:</span>
              <?php if ((int)$product['stock'] > 0): ?>
                <span class="text-success fw-bold">มีสินค้า (คงเหลือ <?= $product['stock'] ?> เครื่อง)</span>
              <?php else: ?>
                <span class="text-danger fw-bold">สินค้าหมดชั่วคราว</span>
              <?php endif; ?>
            </div>
          </div>

          <!-- รายละเอียดสินค้า -->
          <div class="mb-4">
            <h6 class="fw-bold text-secondary">รายละเอียดสินค้า:</h6>
            <p class="text-muted" style="white-space: pre-line;">
              <?= !empty($product['description']) ? htmlspecialchars($product['description']) : 'ไม่มีข้อมูลรายละเอียดเพิ่มเติม' ?>
            </p>
          </div>

          <!-- ส่วนสั่งซื้อ / หยิบใส่ตะกร้า -->
          <div class="mt-auto pt-3 border-top">
            <?php if ((int)$product['stock'] > 0): ?>
              
              <?php if (isset($_SESSION['user_id'])): ?>
                <!-- กรณีเข้าสู่ระบบแล้ว: แสดงปุ่มเพิ่มลงตะกร้า -->
                <form action="add_to_cart.php" method="post" class="row g-2 align-items-center">
                  <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                  
                  <div class="col-auto">
                    <label for="quantity" class="col-form-label fw-bold">จำนวน:</label>
                  </div>
                  <div class="col-auto">
                    <input type="number" id="quantity" name="quantity" class="form-control text-center" 
                           value="1" min="1" max="<?= (int)$product['stock'] ?>" style="width: 80px;">
                  </div>
                  <div class="col-auto flex-grow-1">
                    <button type="submit" class="btn btn-success btn-lg w-100 fw-semibold shadow-sm">
                      🛒 เพิ่มลงตะกร้าสินค้า
                    </button>
                  </div>
                </form>
              <?php else: ?>
                <!-- กรณียังไม่ได้เข้าสู่ระบบ (Guest): แสดงปุ่มให้ล็อกอินเพื่อสั่งซื้อ -->
                <div class="p-3 bg-light rounded-3 border">
                  <div class="small text-muted mb-2">💡 กรุณาเข้าสู่ระบบก่อนทำการหยิบสินค้าใส่ตะกร้าและสั่งซื้อ</div>
                  <div class="d-flex flex-wrap gap-2">
                    <a href="login.php?redirect=<?= urlencode('product_detail.php?id=' . $product['id']) ?>" class="btn btn-warning btn-lg flex-grow-1 fw-bold shadow-sm">
                      🔒 เข้าสู่ระบบเพื่อสั่งซื้อสินค้า
                    </a>
                    <a href="register.php" class="btn btn-outline-primary btn-lg px-4">
                      สมัครสมาชิก
                    </a>
                  </div>
                </div>
              <?php endif; ?>

            <?php else: ?>
              <div class="alert alert-danger text-center mb-0">
                ❌ ขออภัย สินค้านี้หมดชั่วคราว ไม่สามารถสั่งซื้อได้
              </div>
            <?php endif; ?>
          </div>

        </div>
      </div>
    </div>
  <?php endif; ?>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>