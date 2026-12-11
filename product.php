<?php
session_start();
// ปลดล็อกให้ลูกค้าทั่วไป (Guest) เข้าชมและค้นหาสินค้าได้โดยไม่ต้องบังคับล็อกอิน
include 'includes/db.php';

// ฟังก์ชันแปลงเส้นทางรูปภาพสำหรับหน้าลูกค้า (Root Directory)
function getFrontProductImage($image_name) {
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

// 1. รับค่าจากฟอร์มกรองและค้นหา (รองรับทั้ง keyword และ search)
$keyword = trim($_GET['keyword'] ?? ($_GET['search'] ?? ''));
$brand = trim($_GET['brand'] ?? '');
$btu = trim($_GET['btu'] ?? '');
$price_range = trim($_GET['price_range'] ?? '');
$stock_filter = trim($_GET['stock_filter'] ?? '');

// 2. รับค่าจำนวนรายการต่อหน้า (20, 50, 100) และหน้าปัจจุบัน
$allowed_limits = [20, 50, 100];
$limit = (isset($_GET['limit']) && in_array((int)$_GET['limit'], $allowed_limits)) ? (int)$_GET['limit'] : 20;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// ดึงตัวเลือกแบรนด์จากฐานข้อมูล
$brand_options = $conn->query("SELECT DISTINCT brand FROM products WHERE brand IS NOT NULL AND brand != '' ORDER BY brand ASC");

// 3. ประกอบเงื่อนไข WHERE และตัวแปรสำหรับ bind
$where_sql = "1=1";
$params = [];
$types = '';

if ($keyword !== '') {
    $where_sql .= " AND (name LIKE ? OR brand LIKE ?)";
    $kw_param = "%" . $keyword . "%";
    $params[] = $kw_param;
    $params[] = $kw_param;
    $types .= 'ss';
}

if ($brand !== '') {
    $where_sql .= " AND brand = ?";
    $params[] = $brand;
    $types .= 's';
}

switch ($btu) {
    case '9000':
        $where_sql .= " AND btu BETWEEN ? AND ?";
        $params[] = 7000;
        $params[] = 10500;
        $types .= 'ii';
        break;
    case '12000':
        $where_sql .= " AND btu BETWEEN ? AND ?";
        $params[] = 10501;
        $params[] = 14000;
        $types .= 'ii';
        break;
    case '15000':
        $where_sql .= " AND btu BETWEEN ? AND ?";
        $params[] = 14001;
        $params[] = 16500;
        $types .= 'ii';
        break;
    case '18000':
        $where_sql .= " AND btu BETWEEN ? AND ?";
        $params[] = 16501;
        $params[] = 20500;
        $types .= 'ii';
        break;
    case '24000':
        $where_sql .= " AND btu BETWEEN ? AND ?";
        $params[] = 20501;
        $params[] = 27000;
        $types .= 'ii';
        break;
    case '30000':
        $where_sql .= " AND btu > ?";
        $params[] = 27000;
        $types .= 'i';
        break;
}

switch ($price_range) {
    case 'lt10000':
        $where_sql .= " AND price < ?";
        $params[] = 10000;
        $types .= 'i';
        break;
    case '10000-15000':
        $where_sql .= " AND price BETWEEN ? AND ?";
        $params[] = 10000;
        $params[] = 15000;
        $types .= 'ii';
        break;
    case '15000-20000':
        $where_sql .= " AND price BETWEEN ? AND ?";
        $params[] = 15000;
        $params[] = 20000;
        $types .= 'ii';
        break;
    case '20000-25000':
        $where_sql .= " AND price BETWEEN ? AND ?";
        $params[] = 20000;
        $params[] = 25000;
        $types .= 'ii';
        break;
    case '25000-30000':
        $where_sql .= " AND price BETWEEN ? AND ?";
        $params[] = 25000;
        $params[] = 30000;
        $types .= 'ii';
        break;
    case 'gt30000':
        $where_sql .= " AND price > ?";
        $params[] = 30000;
        $types .= 'i';
        break;
}

switch ($stock_filter) {
    case 'instock':
        $where_sql .= " AND stock > 0";
        break;
    case 'outofstock':
        $where_sql .= " AND stock <= 0";
        break;
}

// 4. นับจำนวนสินค้าทั้งหมดตามเงื่อนไขที่กรอง
$count_sql = "SELECT COUNT(*) AS total FROM products WHERE $where_sql";
$count_stmt = $conn->prepare($count_sql);
if ($types !== '') {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_rows = (int)$count_stmt->get_result()->fetch_assoc()['total'];
$count_stmt->close();

$total_pages = max(1, (int)ceil($total_rows / $limit));

if ($page > $total_pages) {
    $page = $total_pages;
    $offset = ($page - 1) * $limit;
}

// 5. ดึงข้อมูลสินค้าตามหน้าและจำนวนที่เลือก
$sql = "SELECT * FROM products WHERE $where_sql ORDER BY id DESC LIMIT ? OFFSET ?";
$params_query = $params;
$params_query[] = $limit;
$params_query[] = $offset;
$types_query = $types . 'ii';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types_query, ...$params_query);
$stmt->execute();
$result = $stmt->get_result();

function buildPageUrl($target_page, $target_limit) {
    $query = $_GET;
    $query['page'] = $target_page;
    $query['limit'] = $target_limit;
    return '?' . http_build_query($query);
}

$has_filters = ($keyword !== '' || $brand !== '' || $btu !== '' || $price_range !== '' || $stock_filter !== '');
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>สินค้าเครื่องปรับอากาศ - AirStore</title>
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
    .page-hero {
      background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%);
      border: 1px solid #dbeafe;
      border-radius: 18px;
      padding: 1.5rem;
    }
    .filter-card {
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.04);
      background-color: #ffffff;
    }
    .product-card {
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
      background-color: #ffffff;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
      overflow: hidden;
    }
    .product-card:hover {
      transform: translateY(-5px);
      border-color: #93c5fd;
      box-shadow: 0 12px 24px rgba(15, 23, 42, 0.09);
    }
    .product-img-box {
      height: 195px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #ffffff;
      padding: 1rem;
      border-bottom: 1px solid #f1f5f9;
      position: relative;
    }
    .product-img {
      max-height: 100%;
      max-width: 100%;
      object-fit: contain;
      transition: transform 0.25s ease;
    }
    .product-card:hover .product-img {
      transform: scale(1.04);
    }
    .product-title-clamp {
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      min-height: 2.65rem;
    }

    [data-theme="dark"] .page-hero {
      background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
      border-color: #334155;
    }
    [data-theme="dark"] .filter-card,
    [data-theme="dark"] .product-card {
      background-color: #1e293b;
      border-color: #334155;
      color: #f1f5f9;
    }
    [data-theme="dark"] .product-img-box {
      background-color: #0f172a;
      border-bottom-color: #334155;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-4 py-md-5">

  <!-- ส่วนหัวหน้าร้าน -->
  <div class="page-hero mb-4 text-center">
    <h2 class="fw-bold text-dark mb-1">
      <i class="bi bi-snow2 text-primary me-2"></i>สินค้าเครื่องปรับอากาศ
    </h2>
    <p class="text-muted small mb-0">เลือกชมเครื่องปรับอากาศคุณภาพ กรองตามแบรนด์ ขนาด BTU งบประมาณ และความพร้อมจัดส่ง</p>
  </div>

  <!-- แถบแจ้งเตือนเมื่อกดค้นหามาจากเครื่องคำนวณ BTU หน้าแรก -->
  <?php if ($btu !== ''): ?>
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2 shadow-sm rounded-3 mb-4" role="alert">
      <div>
        <i class="bi bi-calculator-fill me-1"></i>
        กำลังแสดงรุ่นเครื่องปรับอากาศที่เหมาะสมสำหรับขนาด <strong>~<?= number_format((int)$btu) ?> BTU</strong>
        <?= $stock_filter === 'instock' ? '<span class="badge bg-success ms-1">เฉพาะรุ่นพร้อมส่ง</span>' : '' ?>
      </div>
      <a href="product.php?limit=<?= $limit ?>" class="btn btn-sm btn-outline-primary fw-semibold">แสดงทุกรุ่น</a>
    </div>
  <?php endif; ?>

  <!-- ฟอร์มกรองและค้นหา (กรองอัตโนมัติเมื่อเปลี่ยนตัวเลือก / กดค้นหาหรือ Enter เมื่อพิมพ์คำค้นหา) -->
  <div class="filter-card p-4 mb-4">
    <form id="filterProductForm" method="GET" action="product.php" class="row g-3 align-items-end">
      <input type="hidden" name="limit" value="<?= $limit ?>">

      <div class="col-md-3">
        <label class="form-label fw-bold small text-secondary">ค้นหาชื่อสินค้า</label>
        <div class="input-group">
          <span class="input-group-text bg-transparent"><i class="bi bi-search"></i></span>
          <input type="text" id="filterKeywordInput" name="keyword" class="form-control" placeholder="พิมพ์ชื่อรุ่น หรือแบรนด์..." value="<?= htmlspecialchars($keyword) ?>">
        </div>
      </div>

      <div class="col-md-2">
        <label class="form-label fw-bold small text-secondary">แบรนด์</label>
        <select name="brand" class="form-select auto-filter-select">
          <option value="">-- ทั้งหมด --</option>
          <?php if ($brand_options): $brand_options->data_seek(0); while ($row = $brand_options->fetch_assoc()): ?>
            <option value="<?= htmlspecialchars($row['brand']) ?>" <?= $brand === $row['brand'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($row['brand']) ?>
            </option>
          <?php endwhile; endif; ?>
        </select>
      </div>

      <div class="col-md-2">
        <label class="form-label fw-bold small text-secondary">ขนาด BTU</label>
        <select name="btu" class="form-select auto-filter-select">
          <option value="">-- ทั้งหมด --</option>
          <option value="9000" <?= $btu === '9000' ? 'selected' : '' ?>>~9,000 BTU</option>
          <option value="12000" <?= $btu === '12000' ? 'selected' : '' ?>>~12,000 BTU</option>
          <option value="15000" <?= $btu === '15000' ? 'selected' : '' ?>>~15,000 BTU</option>
          <option value="18000" <?= $btu === '18000' ? 'selected' : '' ?>>~18,000 BTU</option>
          <option value="24000" <?= $btu === '24000' ? 'selected' : '' ?>>~24,000 BTU</option>
          <option value="30000" <?= $btu === '30000' ? 'selected' : '' ?>>~30,000 BTU ขึ้นไป</option>
        </select>
      </div>

      <div class="col-md-2">
        <label class="form-label fw-bold small text-secondary">ช่วงราคา</label>
        <select name="price_range" class="form-select auto-filter-select">
          <option value="">-- ทั้งหมด --</option>
          <option value="lt10000" <?= $price_range === 'lt10000' ? 'selected' : '' ?>>ต่ำกว่า 10,000</option>
          <option value="10000-15000" <?= $price_range === '10000-15000' ? 'selected' : '' ?>>10,000 - 15,000</option>
          <option value="15000-20000" <?= $price_range === '15000-20000' ? 'selected' : '' ?>>15,000 - 20,000</option>
          <option value="20000-25000" <?= $price_range === '20000-25000' ? 'selected' : '' ?>>20,000 - 25,000</option>
          <option value="25000-30000" <?= $price_range === '25000-30000' ? 'selected' : '' ?>>25,000 - 30,000</option>
          <option value="gt30000" <?= $price_range === 'gt30000' ? 'selected' : '' ?>>มากกว่า 30,000</option>
        </select>
      </div>

      <div class="col-md-1">
        <label class="form-label fw-bold small text-secondary">สถานะ</label>
        <select name="stock_filter" class="form-select auto-filter-select">
          <option value="">ทั้งหมด</option>
          <option value="instock" <?= $stock_filter === 'instock' ? 'selected' : '' ?>>มีสินค้า</option>
          <option value="outofstock" <?= $stock_filter === 'outofstock' ? 'selected' : '' ?>>หมด</option>
        </select>
      </div>

      <div class="col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-grow-1 fw-semibold">
          <i class="bi bi-funnel-fill me-1"></i> ค้นหา
        </button>
        <?php if ($has_filters): ?>
          <a href="product.php?limit=<?= $limit ?>" class="btn btn-outline-secondary" title="ล้างตัวกรอง">ล้าง</a>
        <?php endif; ?>
      </div>
    </form>

    <?php if ($has_filters): ?>
      <div class="mt-3 pt-3 border-top d-flex flex-wrap align-items-center gap-2 small">
        <span class="text-muted fw-semibold">ตัวกรองที่เลือก:</span>
        <?php if ($keyword !== ''): ?>
          <span class="badge bg-secondary-subtle text-dark border">คำค้นหา: <?= htmlspecialchars($keyword) ?></span>
        <?php endif; ?>
        <?php if ($brand !== ''): ?>
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle">แบรนด์: <?= htmlspecialchars($brand) ?></span>
        <?php endif; ?>
        <?php if ($btu !== ''): ?>
          <span class="badge bg-info-subtle text-dark border border-info-subtle">BTU: ~<?= number_format((int)$btu) ?></span>
        <?php endif; ?>
        <?php if ($price_range !== ''): ?>
          <span class="badge bg-light text-dark border">ช่วงราคา: <?= htmlspecialchars($price_range) ?></span>
        <?php endif; ?>
        <?php if ($stock_filter !== ''): ?>
          <span class="badge bg-success-subtle text-success border border-success-subtle">
            <?= $stock_filter === 'instock' ? 'เฉพาะมีสินค้า' : 'สินค้าหมด' ?>
          </span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- แถบแสดงจำนวนสินค้าและตัวเลือก 20 / 50 / 100 -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div class="text-muted small">
      พบสินค้าทั้งหมด <strong class="text-dark"><?= number_format($total_rows) ?></strong> รายการ
      (หน้า <strong><?= $page ?></strong> จาก <?= $total_pages ?>)
    </div>

    <div class="d-flex align-items-center gap-2">
      <label for="limitSelect" class="form-label mb-0 small text-secondary fw-bold text-nowrap">แสดงหน้าละ:</label>
      <select id="limitSelect" class="form-select form-select-sm w-auto shadow-sm" onchange="window.location.href=this.value">
        <?php foreach ($allowed_limits as $opt): ?>
          <option value="<?= buildPageUrl(1, $opt) ?>" <?= $limit === $opt ? 'selected' : '' ?>>
            <?= $opt ?> รายการ
          </option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <!-- แสดงรายการสินค้า (แถวละ 4 คอลัมน์) -->
  <div class="row g-4">
    <?php if ($result && $result->num_rows > 0): ?>
      <?php while ($row = $result->fetch_assoc()): ?>
        <?php
          $img_src = getFrontProductImage($row['image']);
          $stock_val = (int)$row['stock'];
        ?>
        <div class="col-sm-6 col-md-4 col-lg-3">
          <div class="card product-card h-100">
            <a href="product_detail.php?id=<?= $row['id'] ?>" class="text-decoration-none">
              <div class="product-img-box">
                <img src="<?= $img_src ?>"
                     class="product-img"
                     alt="<?= htmlspecialchars($row['name']) ?>"
                     onerror="this.src='https://placehold.co/300x200?text=AirStore';">
              </div>
            </a>

            <div class="card-body d-flex flex-column p-3">
              <div class="d-flex justify-content-between align-items-center gap-1 mb-2">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 text-truncate">
                  <?= htmlspecialchars($row['brand']) ?>
                </span>
                <span class="badge bg-light text-secondary border px-2 py-1 text-nowrap">
                  <?= number_format((int)$row['btu']) ?> BTU
                </span>
              </div>

              <h6 class="card-title fw-bold text-dark mb-2 product-title-clamp">
                <a href="product_detail.php?id=<?= $row['id'] ?>" class="text-decoration-none text-dark">
                  <?= htmlspecialchars($row['name']) ?>
                </a>
              </h6>

              <div class="text-danger fw-bold fs-5 mb-2">
                <?= number_format((float)$row['price'], 2) ?> ฿
              </div>

              <div class="mb-3">
                <?php if ($stock_val > 10): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <i class="bi bi-check-circle me-1"></i>มีสินค้า (<?= number_format($stock_val) ?> เครื่อง)
                  </span>
                <?php elseif ($stock_val > 0): ?>
                  <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                    <i class="bi bi-exclamation-circle me-1"></i>ใกล้หมด (เหลือ <?= number_format($stock_val) ?> เครื่อง)
                  </span>
                <?php else: ?>
                  <span class="badge bg-danger">สินค้าหมดชั่วคราว</span>
                <?php endif; ?>
              </div>

              <div class="mt-auto pt-1">
                <a href="product_detail.php?id=<?= $row['id'] ?>" class="btn btn-primary btn-sm w-100 fw-semibold">
                  <i class="bi bi-eye me-1"></i> ดูรายละเอียดสินค้า
                </a>
              </div>
            </div>
          </div>
        </div>
      <?php endwhile; ?>
    <?php else: ?>
      <div class="col-12 text-center py-5">
        <div class="card filter-card p-5">
          <i class="bi bi-search fs-1 text-muted mb-2"></i>
          <h5 class="text-muted fw-bold">ไม่พบสินค้าที่ตรงกับเงื่อนไขการค้นหา</h5>
          <p class="text-muted small mb-3">ลองเปลี่ยนคำค้นหา ปรับช่วง BTU หรือช่วงราคา แล้วลองใหม่อีกครั้ง</p>
          <div>
            <a href="product.php?limit=<?= $limit ?>" class="btn btn-primary px-4">ดูสินค้าทั้งหมด</a>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- ระบบแบ่งหน้า Pagination (1 ... 2 3 4 ... 5) -->
  <?php if ($total_pages > 1): ?>
    <nav aria-label="Product pagination" class="mt-5">
      <ul class="pagination justify-content-center shadow-sm">
        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= buildPageUrl(max(1, $page - 1), $limit) ?>">« ก่อนหน้า</a>
        </li>

        <?php
        $adjacents = 1;

        if ($page > ($adjacents + 2)) {
            echo '<li class="page-item"><a class="page-link" href="' . buildPageUrl(1, $limit) . '">1</a></li>';
            if ($page > ($adjacents + 3)) {
                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            }
        }

        $start_loop = max(1, $page - $adjacents);
        $end_loop = min($total_pages, $page + $adjacents);

        for ($i = $start_loop; $i <= $end_loop; $i++) {
            $active = ($i == $page) ? 'active' : '';
            echo '<li class="page-item ' . $active . '"><a class="page-link" href="' . buildPageUrl($i, $limit) . '">' . $i . '</a></li>';
        }

        if ($page < ($total_pages - $adjacents - 1)) {
            if ($page < ($total_pages - $adjacents - 2)) {
                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            }
            echo '<li class="page-item"><a class="page-link" href="' . buildPageUrl($total_pages, $limit) . '">' . $total_pages . '</a></li>';
        }
        ?>

        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= buildPageUrl(min($total_pages, $page + 1), $limit) ?>">ถัดไป »</a>
        </li>
      </ul>
    </nav>
  <?php endif; ?>

</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const filterForm = document.getElementById('filterProductForm');

if (filterForm) {
  // กรองทันทีเฉพาะตอนเปลี่ยนค่าใน Dropdown (ปล่อยให้พิมพ์ในช่องค้นหาและกดปุ่มค้นหาหรือ Enter เอง)
  filterForm.querySelectorAll('.auto-filter-select').forEach(selectEl => {
    selectEl.addEventListener('change', function() {
      filterForm.submit();
    });
  });
}
</script>
</body>
</html>