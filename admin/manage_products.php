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

    // ตรวจสอบการยืนยันขั้นที่ 2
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

// กรองช่วง BTU แบบ ~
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
} elseif ($stock_status === 'outofstock') {
    $where_clauses[] = "stock <= 0";
}

$where_sql = implode(" AND ", $where_clauses);

// 4. การแบ่งหน้า (Pagination)
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// นับจำนวนแถวทั้งหมด
$count_sql = "SELECT COUNT(*) AS total FROM products WHERE $where_sql";
$count_stmt = $conn->prepare($count_sql);
if ($types !== '') {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_rows = $count_stmt->get_result()->fetch_assoc()['total'];
$count_stmt->close();
$total_pages = ceil($total_rows / $limit);

// ดึงข้อมูลสินค้าตามหน้า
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
      background-color: #f4f6f9;
    }
    main {
      flex: 1;
    }
    .card-custom {
      border: none;
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }
    th a {
      color: white;
      text-decoration: none;
      display: block;
      width: 100%;
    }
    th a:hover {
      color: #ffc107;
    }
    .table thead th {
      background-color: #212529;
      color: #ffffff;
      font-weight: 600;
      border: none;
    }
    .product-thumb {
      width: 55px;
      height: 55px;
      object-fit: contain;
      background: #ffffff;
      padding: 3px;
      border-radius: 6px;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-5">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1 text-dark">📦 จัดการสินค้า</h2>
      <p class="text-muted small mb-0">ค้นหา กรองข้อมูล เพิ่ม ลบ และแก้ไขรายละเอียดเครื่องปรับอากาศในระบบ</p>
    </div>
    <a href="add_product.php" class="btn btn-success shadow-sm px-3 fw-bold">
      ➕ เพิ่มสินค้าใหม่
    </a>
  </div>

  <!-- กล่องแสดงข้อความแจ้งเตือนผลลัพธ์ -->
  <?php if (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
      ✅ ลบสินค้าออกจากระบบเรียบร้อยแล้ว
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif (isset($_GET['err']) && $_GET['err'] === 'invalid_confirm'): ?>
    <div class="alert alert-warning alert-dismissible fade show shadow-sm" role="alert">
      ⚠️ คำยืนยันไม่ถูกต้อง ระบบได้ยกเลิกการลบสินค้า
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif (isset($_GET['err']) && $_GET['err'] === 'cannot_delete'): ?>
    <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
      ❌ ไม่สามารถลบสินค้านี้ได้ เนื่องจากเกิดข้อผิดพลาดในการเชื่อมโยงข้อมูล
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <!-- กล่องฟอร์มค้นหาและตัวกรอง -->
  <div class="card card-custom p-4 bg-white mb-4">
    <form method="GET" action="manage_products.php">
      <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
      <input type="hidden" name="order" value="<?= strtolower($order) ?>">
      
      <div class="row g-3 align-items-end">
        <div class="col-md-3">
          <label class="form-label fw-bold small text-secondary">ค้นหาคำสำคัญ</label>
          <input type="text" name="search" class="form-control" 
                 placeholder="ชื่อรุ่น, แบรนด์..." value="<?= htmlspecialchars($search) ?>">
        </div>

        <div class="col-md-2">
          <label class="form-label fw-bold small text-secondary">แบรนด์</label>
          <select name="brand" class="form-select">
            <option value="">-- ทั้งหมด --</option>
            <?php $brand_options->data_seek(0); while ($b = $brand_options->fetch_assoc()): ?>
              <option value="<?= htmlspecialchars($b['brand']) ?>" <?= $brand === $b['brand'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($b['brand']) ?>
              </option>
            <?php endwhile; ?>
          </select>
        </div>

        <!-- ตัวกรอง BTU แบบช่วง ~ -->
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
          <label class="form-label fw-bold small text-secondary">สถานะสินค้า</label>
          <select name="stock_status" class="form-select">
            <option value="">-- ทั้งหมด --</option>
            <option value="instock" <?= $stock_status === 'instock' ? 'selected' : '' ?>>มีสินค้า</option>
            <option value="outofstock" <?= $stock_status === 'outofstock' ? 'selected' : '' ?>>สินค้าหมด</option>
          </select>
        </div>

        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-grow-1">🔍 กรองข้อมูล</button>
          <?php if ($search !== '' || $brand !== '' || $btu !== '' || $stock_status !== ''): ?>
            <a href="manage_products.php" class="btn btn-outline-secondary">ล้าง</a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </div>

  <!-- ตารางแสดงสินค้า -->
  <div class="card card-custom p-4 bg-white">
    <div class="table-responsive">
      <table class="table table-bordered table-hover align-middle mb-0">
        <thead class="text-center">
          <tr>
            <th style="width: 70px;">
              <a href="<?= makeQueryString($page, 'id', $next_order, $search, $brand, $btu, $stock_status) ?>">ID</a>
            </th>
            <th style="width: 80px;">รูปภาพ</th>
            <th class="text-start">
              <a href="<?= makeQueryString($page, 'name', $next_order, $search, $brand, $btu, $stock_status) ?>">ชื่อสินค้า</a>
            </th>
            <th style="width: 130px;">
              <a href="<?= makeQueryString($page, 'brand', $next_order, $search, $brand, $btu, $stock_status) ?>">แบรนด์</a>
            </th>
            <th style="width: 130px;">
              <a href="<?= makeQueryString($page, 'btu', $next_order, $search, $brand, $btu, $stock_status) ?>">BTU</a>
            </th>
            <th style="width: 140px;">
              <a href="<?= makeQueryString($page, 'price', $next_order, $search, $brand, $btu, $stock_status) ?>">ราคา</a>
            </th>
            <th style="width: 120px;">
              <a href="<?= makeQueryString($page, 'stock', $next_order, $search, $brand, $btu, $stock_status) ?>">คงเหลือ</a>
            </th>
            <th style="width: 140px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
              <?php $img_path = getProductImg($row['image']); ?>
              <tr>
                <td class="text-center fw-bold text-muted"><?= $row['id'] ?></td>
                <td class="text-center">
                  <img src="<?= $img_path ?>" alt="รูปสินค้า" class="product-thumb border shadow-sm" onerror="this.src='https://placehold.co/60x60?text=Air';">
                </td>
                <td class="text-start fw-bold text-dark">
                  <?= htmlspecialchars($row['name']) ?>
                </td>
                <td class="text-center">
                  <span class="badge bg-light text-dark border px-2 py-1"><?= htmlspecialchars($row['brand']) ?></span>
                </td>
                <td class="text-center fw-semibold text-secondary">
                  <?= number_format($row['btu']) ?>
                </td>
                <td class="text-end fw-bold text-danger">
                  <?= number_format($row['price'], 2) ?> ฿
                </td>
                <td class="text-center">
                  <?php if ((int)$row['stock'] > 10): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1"><?= $row['stock'] ?> เครื่อง</span>
                  <?php elseif ((int)$row['stock'] > 0): ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1"><?= $row['stock'] ?> เครื่อง</span>
                  <?php else: ?>
                    <span class="badge bg-danger px-2 py-1">สินค้าหมด</span>
                  <?php endif; ?>
                </td>
                <td class="text-center">
                  <div class="btn-group btn-group-sm">
                    <a href="edit_product.php?id=<?= $row['id'] ?>" class="btn btn-warning">แก้ไข</a>
                    <button type="button" class="btn btn-danger" 
                            data-bs-toggle="modal" 
                            data-bs-target="#deleteProductModal"
                            data-id="<?= $row['id'] ?>"
                            data-name="<?= htmlspecialchars($row['name']) ?>">
                      ลบ
                    </button>
                  </div>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr>
              <td colspan="8" class="text-center text-muted py-5">
                <div class="fs-4 mb-2">🔍</div>
                ไม่พบข้อมูลสินค้าที่ตรงกับเงื่อนไขการกรอง
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- ส่วน Pagination (แบ่งหน้า) -->
    <?php if ($total_pages > 1): ?>
      <div class="d-flex justify-content-between align-items-center mt-4">
        <span class="text-muted small">
          แสดงหน้า <strong><?= $page ?></strong> จากทั้งหมด <strong><?= $total_pages ?></strong> หน้า (รวม <?= number_format($total_rows) ?> รายการ)
        </span>
        <nav aria-label="Page navigation">
          <ul class="pagination pagination-sm mb-0">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= makeQueryString($page - 1, $sort, $order, $search, $brand, $btu, $stock_status) ?>">ก่อนหน้า</a>
            </li>

            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
              <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                <a class="page-link" href="<?= makeQueryString($i, $sort, $order, $search, $brand, $btu, $stock_status) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= makeQueryString($page + 1, $sort, $order, $search, $brand, $btu, $stock_status) ?>">ถัดไป</a>
            </li>
          </ul>
        </nav>
      </div>
    <?php endif; ?>

  </div>
</main>

<!-- Modal ยืนยันการลบสินค้า (ระบบ Double Confirmation 2 ขั้นตอน) -->
<div class="modal fade" id="deleteProductModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title fw-bold">⚠️ ยืนยันความปลอดภัยเพื่อลบสินค้า</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="">
        <input type="hidden" name="action" value="delete_product">
        <input type="hidden" name="product_id" id="deleteProductId">
        
        <div class="modal-body p-4">
          <div class="text-center mb-3">
            <p class="text-muted mb-1">คุณกำลังจะลบเครื่องปรับอากาศรุ่นนี้ออกจากระบบ:</p>
            <h5 id="deleteProductName" class="fw-bold text-danger"></h5>
          </div>

          <div class="alert alert-danger py-2 small mb-3">
            <strong>คำเตือน:</strong> การลบจะรวมถึงการเคลียร์ประวัติในรายการคำสั่งซื้อเดิม และลบไฟล์รูปภาพออกจากเซิร์ฟเวอร์อย่างถาวร
          </div>

          <!-- ช่องพิมพ์คำยืนยันขั้นที่ 2 -->
          <div class="mb-3">
            <label for="confirmDeleteInput" class="form-label small text-secondary fw-bold">
              พิมพ์คำว่า <span class="badge bg-dark">DELETE</span> เพื่อปลดล็อกปุ่มยืนยัน:
            </label>
            <input type="text" name="confirm_text" id="confirmDeleteInput" class="form-control text-center fw-bold" placeholder="DELETE" autocomplete="off" required>
          </div>
        </div>

        <div class="modal-footer bg-light justify-content-center">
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
const deleteModal = document.getElementById('deleteProductModal');
const confirmInput = document.getElementById('confirmDeleteInput');
const btnConfirm = document.getElementById('btnConfirmDelete');

if (deleteModal) {
  // เมื่อเปิด Modal ให้รีเซ็ตค่าและส่ง ID สินค้าเข้าไป
  deleteModal.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    document.getElementById('deleteProductId').value = button.getAttribute('data-id');
    document.getElementById('deleteProductName').textContent = button.getAttribute('data-name');
    
    // รีเซ็ตช่องพิมพ์และล็อกปุ่มไว้ก่อน
    confirmInput.value = '';
    btnConfirm.disabled = true;
  });

  // ปลดล็อกปุ่มลบเมื่อพิมพ์คำว่า DELETE ครบถ้วน
  confirmInput.addEventListener('input', function() {
    if (this.value.trim() === 'DELETE') {
      btnConfirm.disabled = false;
    } else {
      btnConfirm.disabled = true;
    }
  });
}
</script>
</body>
</html>