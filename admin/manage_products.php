<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';

// ฟังก์ชันแปลงเส้นทางรูปภาพให้ถูกต้อง
function getProductImg($image_name) {
    if (empty($image_name)) {
        return '../images/no-image.jpg';
    }
    $clean = basename($image_name);
    if (file_exists("../uploads/" . $clean)) {
        return "../uploads/" . htmlspecialchars($clean);
    } elseif (file_exists("../../uploads/" . $clean)) {
        return "../../uploads/" . htmlspecialchars($clean);
    } elseif (file_exists("../" . $image_name)) {
        return "../" . htmlspecialchars($image_name);
    }
    return '../images/no-image.jpg';
}

// จัดการลบสินค้า (Force Delete พร้อมตรวจสอบคำยืนยันขั้นที่ 2)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_product') {
    $delete_id = (int)($_POST['product_id'] ?? 0);
    $confirm_text = trim($_POST['confirm_text'] ?? '');

    if ($confirm_text !== 'DELETE') {
        header("Location: manage_products.php?err=invalid_confirm");
        exit();
    }

    if ($delete_id > 0) {
        try {
            // 1. ดึงชื่อรูปภาพเพื่อลบไฟล์จริงออกจากเครื่อง
            $stmt_img = $conn->prepare("SELECT image FROM products WHERE id = ?");
            $stmt_img->bind_param("i", $delete_id);
            $stmt_img->execute();
            $img_res = $stmt_img->get_result()->fetch_assoc();
            $stmt_img->close();

            if (!empty($img_res['image'])) {
                $clean_img = basename($img_res['image']);
                if (file_exists("../uploads/" . $clean_img)) {
                    @unlink("../uploads/" . $clean_img);
                }
            }

            // 2. เคลียร์รายการสั่งซื้อที่เชื่อมกับสินค้านี้ใน order_items ก่อน
            $stmt_del_items = $conn->prepare("DELETE FROM order_items WHERE product_id = ?");
            $stmt_del_items->bind_param("i", $delete_id);
            $stmt_del_items->execute();
            $stmt_del_items->close();

            // 3. ดำเนินการลบสินค้าออกจากตาราง products
            $stmt_del = $conn->prepare("DELETE FROM products WHERE id = ?");
            $stmt_del->bind_param("i", $delete_id);
            $stmt_del->execute();
            $stmt_del->close();

            header("Location: manage_products.php?msg=deleted");
            exit();
        } catch (mysqli_sql_exception $e) {
            header("Location: manage_products.php?err=cannot_delete");
            exit();
        }
    }
}

// ดึงสถิติภาพรวมสต็อกสินค้า
$stats = ['total' => 0, 'instock' => 0, 'low' => 0, 'out' => 0];
$res_stats = @$conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN stock > 0 THEN 1 ELSE 0 END) AS instock,
        SUM(CASE WHEN stock > 0 AND stock <= 5 THEN 1 ELSE 0 END) AS low_stock,
        SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END) AS out_stock
    FROM products
");
if ($res_stats && $s_row = $res_stats->fetch_assoc()) {
    $stats['total']   = (int)($s_row['total'] ?? 0);
    $stats['instock'] = (int)($s_row['instock'] ?? 0);
    $stats['low']     = (int)($s_row['low_stock'] ?? 0);
    $stats['out']     = (int)($s_row['out_stock'] ?? 0);
}

// 1. รับค่าตัวกรองและคำค้นหา
$search = trim($_GET['search'] ?? '');
$brand = trim($_GET['brand'] ?? '');
$btu = trim($_GET['btu'] ?? '');
$stock_status = trim($_GET['stock_status'] ?? '');

// ดึงตัวเลือกแบรนด์
$brand_options = $conn->query("SELECT DISTINCT brand FROM products WHERE brand IS NOT NULL AND brand != '' ORDER BY brand ASC");

// 2. จัดการการเรียงลำดับ (Sort)
$sortable_fields = ['id', 'name', 'brand', 'btu', 'price', 'stock'];
$sort = in_array($_GET['sort'] ?? '', $sortable_fields) ? $_GET['sort'] : 'id';
$order = ($_GET['order'] ?? '') === 'asc' ? 'ASC' : 'DESC';
$next_order = $order === 'ASC' ? 'desc' : 'asc';

// 3. กำหนดเงื่อนไข WHERE
$where_clauses = ["1=1"];
$params = [];
$types = '';

if ($search !== '') {
    $where_clauses[] = "(name LIKE ? OR brand LIKE ? OR btu LIKE ?)";
    $search_param = "%" . $search . "%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'sss';
}

if ($brand !== '') {
    $where_clauses[] = "brand = ?";
    $params[] = $brand;
    $types .= 's';
}

switch ($btu) {
    case '9000':
        $where_clauses[] = "btu BETWEEN ? AND ?";
        $params[] = 7000;
        $params[] = 10500;
        $types .= 'ii';
        break;
    case '12000':
        $where_clauses[] = "btu BETWEEN ? AND ?";
        $params[] = 10501;
        $params[] = 14000;
        $types .= 'ii';
        break;
    case '18000':
        $where_clauses[] = "btu BETWEEN ? AND ?";
        $params[] = 14001;
        $params[] = 20000;
        $types .= 'ii';
        break;
    case '24000':
        $where_clauses[] = "btu BETWEEN ? AND ?";
        $params[] = 20001;
        $params[] = 27000;
        $types .= 'ii';
        break;
    case '30000':
        $where_clauses[] = "btu > ?";
        $params[] = 27000;
        $types .= 'i';
        break;
}

if ($stock_status === 'instock') {
    $where_clauses[] = "stock > 0";
} elseif ($stock_status === 'lowstock') {
    $where_clauses[] = "stock > 0 AND stock <= 5";
} elseif ($stock_status === 'outofstock') {
    $where_clauses[] = "stock <= 0";
}

$where_sql = implode(" AND ", $where_clauses);

// 4. การแบ่งหน้า (Pagination)
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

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

$sql = "SELECT * FROM products WHERE $where_sql ORDER BY $sort $order LIMIT ? OFFSET ?";
$params_query = $params;
$params_query[] = $limit;
$params_query[] = $offset;
$types_query = $types . 'ii';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types_query, ...$params_query);
$stmt->execute();
$result = $stmt->get_result();

function makeQueryString($page_num, $sort_col, $ord, $search, $brand, $btu, $stock_status) {
    return '?' . http_build_query([
        'page' => $page_num,
        'sort' => $sort_col,
        'order' => strtolower($ord),
        'search' => $search,
        'brand' => $brand,
        'btu' => $btu,
        'stock_status' => $stock_status
    ]);
}

function renderSortIcon($col, $current_sort, $current_order) {
    if ($col !== $current_sort) {
        return '<i class="bi bi-arrow-down-up opacity-75 ms-1" style="font-size: 0.75rem;"></i>';
    }
    return $current_order === 'ASC'
        ? '<i class="bi bi-sort-up text-warning ms-1"></i>'
        : '<i class="bi bi-sort-down text-warning ms-1"></i>';
}

$has_active_filter = ($search !== '' || $brand !== '' || $btu !== '' || $stock_status !== '');
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>จัดการสินค้า - AirStore</title>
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
    .stat-card {
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      background: #ffffff;
      transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
      text-decoration: none;
      color: inherit;
      display: block;
    }
    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08);
    }
    .stat-card.active-stat {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.16);
    }
    .filter-box,
    .table-box {
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.04);
    }
    main .table-box .table > :not(caption) > thead > tr > th {
      background: #0f172a !important;
      background-color: #0f172a !important;
      color: #ffffff !important;
      font-weight: 600;
      border: none;
      padding: 12px 10px;
      white-space: nowrap;
    }
    main .table-box .table > :not(caption) > thead > tr > th a,
    main .table-box .table > :not(caption) > thead > tr > th a:visited,
    main .table-box .table > :not(caption) > thead > tr > th a:hover,
    main .table-box .table > :not(caption) > thead > tr > th a:focus {
      color: #ffffff !important;
      text-decoration: none !important;
      border-bottom: none !important;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    main .table-box .table > :not(caption) > thead > tr > th a:hover {
      color: #fbbf24 !important;
    }
    .product-thumb {
      width: 58px;
      height: 58px;
      object-fit: contain;
      background: #ffffff;
      padding: 4px;
      border-radius: 10px;
      border: 1px solid #cbd5e1;
      cursor: zoom-in;
      transition: transform 0.15s ease;
    }
    .product-thumb:hover {
      transform: scale(1.08);
    }

    [data-theme="dark"] .stat-card,
    [data-theme="dark"] .filter-box,
    [data-theme="dark"] .table-box {
      background-color: #1e293b;
      border-color: #334155;
      color: #f1f5f9;
    }
    [data-theme="dark"] .product-thumb {
      background-color: #0f172a;
      border-color: #475569;
    }

    /* บังคับหัวตารางให้พื้นเข้ม ชัดเจน และไม่มีเส้นขีดใต้ */
    main .table-box table.table thead tr th,
    main .table-box table.table thead tr th a,
    main .table-box table.table thead tr th a:link,
    main .table-box table.table thead tr th a:visited,
    main .table-box table.table thead tr th a:hover,
    main .table-box table.table thead tr th a:active,
    main .table-box table.table thead tr th a:focus {
      background-color: #0f172a !important;
      color: #ffffff !important;
      text-decoration: none !important;
      text-decoration-line: none !important;
      border-bottom: none !important;
      box-shadow: none !important;
    }
    main .table-box table.table thead tr th a:hover,
    main .table-box table.table thead tr th a:focus {
      color: #fbbf24 !important;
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
        <i class="bi bi-box-seam-fill text-primary me-2"></i>จัดการสินค้า
      </h2>
      <p class="text-muted small mb-0">ค้นหา กรองข้อมูล เพิ่ม ลบ และแก้ไขรายละเอียดเครื่องปรับอากาศในระบบ</p>
    </div>
    <div class="d-flex gap-2">
      <a href="dashboard.php" class="btn btn-outline-secondary px-3 py-2 fw-semibold">
        <i class="bi bi-arrow-left me-1"></i> แดชบอร์ด
      </a>
      <a href="add_product.php" class="btn btn-primary px-4 py-2 fw-bold shadow-sm">
        <i class="bi bi-plus-lg me-1"></i> เพิ่มสินค้าใหม่
      </a>
    </div>
  </div>

  <!-- การ์ดสรุปสถานะสต็อก (กดคลิกกรองได้ทันที) -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <a href="manage_products.php" class="stat-card p-3 <?= ($stock_status === '') ? 'active-stat' : '' ?>">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="text-muted small fw-semibold">สินค้าทั้งหมด</div>
            <div class="fs-4 fw-bold text-dark mt-1"><?= number_format($stats['total']) ?> <span class="fs-6 fw-normal">รุ่น</span></div>
          </div>
          <div class="rounded-3 bg-primary-subtle text-primary p-2 fs-4">
            <i class="bi bi-grid-fill"></i>
          </div>
        </div>
      </a>
    </div>
    <div class="col-6 col-md-3">
      <a href="?stock_status=instock" class="stat-card p-3 <?= ($stock_status === 'instock') ? 'active-stat' : '' ?>">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="text-muted small fw-semibold">พร้อมจำหน่าย</div>
            <div class="fs-4 fw-bold text-success mt-1"><?= number_format($stats['instock']) ?> <span class="fs-6 fw-normal">รุ่น</span></div>
          </div>
          <div class="rounded-3 bg-success-subtle text-success p-2 fs-4">
            <i class="bi bi-check-circle-fill"></i>
          </div>
        </div>
      </a>
    </div>
    <div class="col-6 col-md-3">
      <a href="?stock_status=lowstock" class="stat-card p-3 <?= ($stock_status === 'lowstock') ? 'active-stat' : '' ?>">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="text-muted small fw-semibold">สต็อกเหลือน้อย (≤5)</div>
            <div class="fs-4 fw-bold text-warning-emphasis mt-1"><?= number_format($stats['low']) ?> <span class="fs-6 fw-normal">รุ่น</span></div>
          </div>
          <div class="rounded-3 bg-warning-subtle text-warning-emphasis p-2 fs-4">
            <i class="bi bi-exclamation-triangle-fill"></i>
          </div>
        </div>
      </a>
    </div>
    <div class="col-6 col-md-3">
      <a href="?stock_status=outofstock" class="stat-card p-3 <?= ($stock_status === 'outofstock') ? 'active-stat' : '' ?>">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="text-muted small fw-semibold">สินค้าหมดสต็อก</div>
            <div class="fs-4 fw-bold text-danger mt-1"><?= number_format($stats['out']) ?> <span class="fs-6 fw-normal">รุ่น</span></div>
          </div>
          <div class="rounded-3 bg-danger-subtle text-danger p-2 fs-4">
            <i class="bi bi-x-circle-fill"></i>
          </div>
        </div>
      </a>
    </div>
  </div>

  <!-- แจ้งเตือนผลลัพธ์ -->
  <?php if (isset($_GET['msg']) && $_GET['msg'] === 'added'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm mb-4" role="alert">
      <i class="bi bi-check-circle-fill me-1"></i> เพิ่มสินค้าใหม่เข้าสู่ระบบเรียบร้อยแล้ว
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'updated'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm mb-4" role="alert">
      <i class="bi bi-check-circle-fill me-1"></i> อัปเดตข้อมูลสินค้าเรียบร้อยแล้ว
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm mb-4" role="alert">
      <i class="bi bi-check-circle-fill me-1"></i> ลบสินค้าออกจากระบบเรียบร้อยแล้ว
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif (isset($_GET['err']) && $_GET['err'] === 'invalid_confirm'): ?>
    <div class="alert alert-warning alert-dismissible fade show shadow-sm mb-4" role="alert">
      <i class="bi bi-exclamation-triangle-fill me-1"></i> คำยืนยันไม่ถูกต้อง ระบบได้ยกเลิกการลบสินค้า
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif (isset($_GET['err']) && $_GET['err'] === 'cannot_delete'): ?>
    <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-4" role="alert">
      <i class="bi bi-x-octagon-fill me-1"></i> ไม่สามารถลบสินค้านี้ได้ เนื่องจากเกิดข้อผิดพลาดในการเชื่อมโยงข้อมูล
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <!-- กล่องค้นหาและตัวกรอง -->
  <div class="filter-box p-4 mb-4">
    <form method="GET" action="manage_products.php">
      <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
      <input type="hidden" name="order" value="<?= strtolower($order) ?>">

      <div class="row g-3 align-items-end">
        <div class="col-md-3">
          <label class="form-label fw-bold small text-secondary">ค้นหาคำสำคัญ</label>
          <div class="input-group">
            <span class="input-group-text bg-transparent"><i class="bi bi-search"></i></span>
            <input type="text" name="search" class="form-control"
                   placeholder="ชื่อรุ่น, แบรนด์, BTU..." value="<?= htmlspecialchars($search) ?>">
          </div>
        </div>

        <div class="col-md-2">
          <label class="form-label fw-bold small text-secondary">แบรนด์สินค้า</label>
          <select name="brand" class="form-select">
            <option value="">-- ทั้งหมด --</option>
            <?php if ($brand_options): $brand_options->data_seek(0); while ($b = $brand_options->fetch_assoc()): ?>
              <option value="<?= htmlspecialchars($b['brand']) ?>" <?= $brand === $b['brand'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($b['brand']) ?>
              </option>
            <?php endwhile; endif; ?>
          </select>
        </div>

        <div class="col-md-2">
          <label class="form-label fw-bold small text-secondary">ขนาด BTU</label>
          <select name="btu" class="form-select">
            <option value="">-- ทั้งหมด --</option>
            <option value="9000" <?= $btu === '9000' ? 'selected' : '' ?>>~9,000 BTU</option>
            <option value="12000" <?= $btu === '12000' ? 'selected' : '' ?>>~12,000 BTU</option>
            <option value="18000" <?= $btu === '18000' ? 'selected' : '' ?>>~18,000 BTU</option>
            <option value="24000" <?= $btu === '24000' ? 'selected' : '' ?>>~24,000 BTU</option>
            <option value="30000" <?= $btu === '30000' ? 'selected' : '' ?>>~30,000 BTU ขึ้นไป</option>
          </select>
        </div>

        <div class="col-md-2">
          <label class="form-label fw-bold small text-secondary">สถานะสต็อก</label>
          <select name="stock_status" class="form-select">
            <option value="">-- ทั้งหมด --</option>
            <option value="instock" <?= $stock_status === 'instock' ? 'selected' : '' ?>>พร้อมจำหน่าย</option>
            <option value="lowstock" <?= $stock_status === 'lowstock' ? 'selected' : '' ?>>สต็อกเหลือน้อย (≤5)</option>
            <option value="outofstock" <?= $stock_status === 'outofstock' ? 'selected' : '' ?>>สินค้าหมด</option>
          </select>
        </div>

        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-grow-1 fw-semibold">
            <i class="bi bi-funnel-fill me-1"></i> กรองข้อมูล
          </button>
          <?php if ($has_active_filter): ?>
            <a href="manage_products.php" class="btn btn-outline-secondary" title="ล้างตัวกรอง">
              <i class="bi bi-arrow-counterclockwise"></i> ล้าง
            </a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </div>

  <!-- ตารางแสดงสินค้า -->
  <div class="table-box p-3 p-md-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
      <div class="small text-muted">
        พบสินค้าทั้งหมด <strong class="text-dark"><?= number_format($total_rows) ?></strong> รายการ
      </div>
      <?php if ($has_active_filter): ?>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
          กำลังกรองข้อมูลอยู่
        </span>
      <?php endif; ?>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="text-center">
          <tr>
            <th style="width: 75px;">
              <a href="<?= makeQueryString($page, 'id', $next_order, $search, $brand, $btu, $stock_status) ?>">
                ID <?= renderSortIcon('id', $sort, $order) ?>
              </a>
            </th>
            <th style="width: 85px;">รูปภาพ</th>
            <th class="text-start">
              <a href="<?= makeQueryString($page, 'name', $next_order, $search, $brand, $btu, $stock_status) ?>">
                ชื่อสินค้า / รุ่น <?= renderSortIcon('name', $sort, $order) ?>
              </a>
            </th>
            <th style="width: 140px;">
              <a href="<?= makeQueryString($page, 'brand', $next_order, $search, $brand, $btu, $stock_status) ?>">
                แบรนด์ <?= renderSortIcon('brand', $sort, $order) ?>
              </a>
            </th>
            <th style="width: 135px;">
              <a href="<?= makeQueryString($page, 'btu', $next_order, $search, $brand, $btu, $stock_status) ?>">
                ขนาด BTU <?= renderSortIcon('btu', $sort, $order) ?>
              </a>
            </th>
            <th style="width: 145px;">
              <a href="<?= makeQueryString($page, 'price', $next_order, $search, $brand, $btu, $stock_status) ?>">
                ราคาขาย <?= renderSortIcon('price', $sort, $order) ?>
              </a>
            </th>
            <th style="width: 135px;">
              <a href="<?= makeQueryString($page, 'stock', $next_order, $search, $brand, $btu, $stock_status) ?>">
                คงเหลือ <?= renderSortIcon('stock', $sort, $order) ?>
              </a>
            </th>
            <th style="width: 175px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
              <?php
                $img_path = getProductImg($row['image']);
                $stock_val = (int)$row['stock'];
              ?>
              <tr>
                <td class="text-center fw-bold text-muted">#<?= (int)$row['id'] ?></td>
                <td class="text-center">
                  <img src="<?= $img_path ?>"
                       alt="<?= htmlspecialchars($row['name']) ?>"
                       class="product-thumb shadow-sm"
                       title="คลิกเพื่อขยายดูรูป"
                       onclick="previewThumb(this.src, '<?= htmlspecialchars($row['name'], ENT_QUOTES) ?>')"
                       onerror="this.src='https://placehold.co/60x60?text=Air';">
                </td>
                <td class="fw-bold text-dark">
                  <?= htmlspecialchars($row['name']) ?>
                </td>
                <td class="text-center">
                  <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">
                    <?= htmlspecialchars($row['brand']) ?>
                  </span>
                </td>
                <td class="text-center fw-semibold text-secondary">
                  <?= number_format((int)$row['btu']) ?> <span class="small">BTU</span>
                </td>
                <td class="text-end fw-bold text-danger">
                  <?= number_format((float)$row['price'], 2) ?> ฿
                </td>
                <td class="text-center">
                  <?php if ($stock_val > 5): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                      <?= number_format($stock_val) ?> เครื่อง
                    </span>
                  <?php elseif ($stock_val > 0): ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                      เหลือ <?= number_format($stock_val) ?> เครื่อง
                    </span>
                  <?php else: ?>
                    <span class="badge bg-danger px-2 py-1">สินค้าหมด</span>
                  <?php endif; ?>
                </td>
                <td class="text-center">
                  <div class="d-inline-flex gap-1">
                    <a href="edit_product.php?id=<?= (int)$row['id'] ?>" class="btn btn-warning btn-sm fw-semibold">
                      <i class="bi bi-pencil-square"></i> แก้ไข
                    </a>
                    <button type="button"
                            class="btn btn-danger btn-sm fw-semibold"
                            data-bs-toggle="modal"
                            data-bs-target="#deleteProductModal"
                            data-id="<?= (int)$row['id'] ?>"
                            data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES) ?>">
                      <i class="bi bi-trash3"></i> ลบ
                    </button>
                  </div>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" class="text-center text-muted py-5">
                <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
                ไม่พบข้อมูลสินค้าที่ตรงกับเงื่อนไขการค้นหาหรือตัวกรอง
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
      <div class="d-flex flex-wrap justify-content-between align-items-center mt-4 gap-2">
        <span class="text-muted small">
          หน้า <strong><?= $page ?></strong> / <strong><?= $total_pages ?></strong> (ทั้งหมด <?= number_format($total_rows) ?> รายการ)
        </span>
        <nav aria-label="Page navigation">
          <ul class="pagination pagination-sm mb-0">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= makeQueryString(max(1, $page - 1), $sort, $order, $search, $brand, $btu, $stock_status) ?>">ก่อนหน้า</a>
            </li>
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
              <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                <a class="page-link" href="<?= makeQueryString($i, $sort, $order, $search, $brand, $btu, $stock_status) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= makeQueryString(min($total_pages, $page + 1), $sort, $order, $search, $brand, $btu, $stock_status) ?>">ถัดไป</a>
            </li>
          </ul>
        </nav>
      </div>
    <?php endif; ?>
  </div>

</main>

<!-- Modal ขยายดูรูปภาพสินค้า -->
<div class="modal fade" id="thumbPreviewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header py-2">
        <h6 class="modal-title fw-bold" id="thumbPreviewTitle">ตัวอย่างรูปสินค้า</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body text-center bg-white p-4">
        <img id="thumbPreviewImg" src="" alt="Preview" style="max-width: 100%; max-height: 65vh; object-fit: contain;">
      </div>
    </div>
  </div>
</div>

<!-- Modal ยืนยันการลบสินค้า (Double Confirmation 2 ขั้นตอน) -->
<div class="modal fade" id="deleteProductModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg overflow-hidden">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title fw-bold">
          <i class="bi bi-shield-exclamation me-1"></i> ยืนยันความปลอดภัยเพื่อลบสินค้า
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="">
        <input type="hidden" name="action" value="delete_product">
        <input type="hidden" name="product_id" id="deleteProductId">

        <div class="modal-body p-4">
          <div class="text-center mb-3">
            <p class="text-muted small mb-1">คุณกำลังจะลบเครื่องปรับอากาศรุ่นนี้ออกจากระบบ:</p>
            <h5 id="deleteProductName" class="fw-bold text-danger mb-0"></h5>
          </div>

          <div class="alert alert-danger py-2 small mb-3">
            <strong>คำเตือน:</strong> การลบจะเคลียร์ประวัติในรายการคำสั่งซื้อเดิม และลบไฟล์รูปภาพออกจากเซิร์ฟเวอร์อย่างถาวร
          </div>

          <div class="mb-1">
            <label for="confirmDeleteInput" class="form-label small text-secondary fw-bold">
              พิมพ์คำว่า <span class="badge bg-dark">DELETE</span> เพื่อปลดล็อกปุ่มยืนยัน:
            </label>
            <input type="text" name="confirm_text" id="confirmDeleteInput" class="form-control text-center fw-bold" placeholder="DELETE" autocomplete="off" required>
          </div>
        </div>

        <div class="modal-footer bg-light justify-content-center gap-2">
          <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" id="btnConfirmDelete" class="btn btn-danger btn-sm px-4 fw-bold" disabled>
            ยืนยันลบถาวร
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function previewThumb(src, title) {
  document.getElementById('thumbPreviewTitle').textContent = title || 'ตัวอย่างรูปสินค้า';
  document.getElementById('thumbPreviewImg').src = src;
  new bootstrap.Modal(document.getElementById('thumbPreviewModal')).show();
}

const deleteModal = document.getElementById('deleteProductModal');
const confirmInput = document.getElementById('confirmDeleteInput');
const btnConfirm = document.getElementById('btnConfirmDelete');

if (deleteModal) {
  deleteModal.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    document.getElementById('deleteProductId').value = button.getAttribute('data-id');
    document.getElementById('deleteProductName').textContent = button.getAttribute('data-name');
    confirmInput.value = '';
    btnConfirm.disabled = true;
  });

  confirmInput.addEventListener('input', function() {
    btnConfirm.disabled = (this.value.trim() !== 'DELETE');
  });
}
</script>
</body>
</html>