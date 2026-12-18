<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';

// จัดการอัปเดตสถานะด่วนผ่านฟอร์มในหน้านี้
$msg = $_GET['msg'] ?? '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'quick_update_status') {
    $order_id = (int)($_POST['order_id'] ?? 0);
    $new_status = trim($_POST['status'] ?? '');

    $allowed_statuses = ['รอดำเนินการ', 'รอตรวจสอบ', 'ชำระเงินแล้ว', 'จัดส่งแล้ว', 'ยกเลิก', 'หลักฐานไม่ถูกต้อง'];

    if ($order_id > 0 && in_array($new_status, $allowed_statuses)) {
        $check_stmt = $conn->prepare("SELECT status FROM orders WHERE id = ?");
        $check_stmt->bind_param("i", $order_id);
        $check_stmt->execute();
        $curr_order = $check_stmt->get_result()->fetch_assoc();
        $check_stmt->close();

        if ($curr_order) {
            $old_status = trim($curr_order['status']);

            // หากเปลี่ยนเป็น "ยกเลิก" และสถานะเดิมไม่ใช่ยกเลิก ให้คืนสต็อกสินค้า
            if ($new_status === 'ยกเลิก' && $old_status !== 'ยกเลิก') {
                $items_stmt = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
                $items_stmt->bind_param("i", $order_id);
                $items_stmt->execute();
                $items_res = $items_stmt->get_result();

                while ($item = $items_res->fetch_assoc()) {
                    $up_stock = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
                    $up_stock->bind_param("ii", $item['quantity'], $item['product_id']);
                    $up_stock->execute();
                    $up_stock->close();
                }
                $items_stmt->close();
            }

            // หากสถานะเดิมเคยยกเลิก แล้วเปลี่ยนกลับเป็นสถานะปกติ ให้ตัดสต็อกสินค้าคืน
            if ($old_status === 'ยกเลิก' && $new_status !== 'ยกเลิก') {
                $items_stmt = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
                $items_stmt->bind_param("i", $order_id);
                $items_stmt->execute();
                $items_res = $items_stmt->get_result();

                while ($item = $items_res->fetch_assoc()) {
                    $deduct_stock = $conn->prepare("UPDATE products SET stock = GREATEST(0, stock - ?) WHERE id = ?");
                    $deduct_stock->bind_param("ii", $item['quantity'], $item['product_id']);
                    $deduct_stock->execute();
                    $deduct_stock->close();
                }
                $items_stmt->close();
            }

            // บันทึกสถานะใหม่ลง orders
            $up_stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $up_stmt->bind_param("si", $new_status, $order_id);
            if ($up_stmt->execute()) {
                $up_stmt->close();
                $redirect_status = !empty($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '';
                header("Location: manage_orders.php?msg=updated" . $redirect_status);
                exit();
            } else {
                $err = "เกิดข้อผิดพลาดในการอัปเดตสถานะ: " . $conn->error;
            }
        }
    } else {
        $err = "ข้อมูลคำสั่งซื้อหรือสถานะไม่ถูกต้อง";
    }
}

// 1. รับค่าตัวกรอง
$search_order_id = trim($_GET['order_id'] ?? '');
$search_username = trim($_GET['username'] ?? '');
$search_status   = trim($_GET['status'] ?? '');

// 2. นับจำนวนคำสั่งซื้อในแต่ละสถานะและยอดขายรวม (ไม่รวมที่ยกเลิก)
$status_counts = [
    'all'               => 0,
    'รอตรวจสอบ'         => 0,
    'ชำระเงินแล้ว'      => 0,
    'จัดส่งแล้ว'        => 0,
    'รอดำเนินการ'       => 0,
    'หลักฐานไม่ถูกต้อง' => 0,
    'ยกเลิก'            => 0,
];
$total_active_sales = 0.0;

$cnt_sql = "SELECT TRIM(o.status) AS st, COUNT(*) AS total, COALESCE(SUM(o.total_price), 0) AS sum_price
            FROM orders o
            JOIN users u ON o.user_id = u.id
            GROUP BY TRIM(o.status)";
$cnt_res = $conn->query($cnt_sql);
if ($cnt_res) {
    while ($c_row = $cnt_res->fetch_assoc()) {
        $st_name = $c_row['st'];
        $cnt_val = (int)$c_row['total'];
        $sum_val = (float)$c_row['sum_price'];
        $status_counts['all'] += $cnt_val;
        if (isset($status_counts[$st_name])) {
            $status_counts[$st_name] += $cnt_val;
        }
        if ($st_name !== 'ยกเลิก' && $st_name !== 'หลักฐานไม่ถูกต้อง') {
            $total_active_sales += $sum_val;
        }
    }
}

// 3. ดึงรายการคำสั่งซื้อตามเงื่อนไขที่เลือก
$sql = "SELECT o.id, o.user_id, o.status, o.total_price, o.created_at, o.payment_proof, o.shipping_address, u.username
        FROM orders o
        JOIN users u ON o.user_id = u.id
        WHERE 1=1";

$params = [];
$types = '';

if (!empty($search_order_id)) {
    $sql .= " AND o.id = ?";
    $params[] = (int)$search_order_id;
    $types .= 'i';
}

if (!empty($search_username)) {
    $sql .= " AND u.username LIKE ?";
    $params[] = '%' . $search_username . '%';
    $types .= 's';
}

if (!empty($search_status)) {
    $sql .= " AND TRIM(o.status) = ?";
    $params[] = $search_status;
    $types .= 's';
}

$sql .= " ORDER BY o.id DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$tabs_config = [
    ''                  => ['label' => 'ทั้งหมด',           'icon' => 'bi-grid-fill',                'count' => $status_counts['all'],               'active_btn' => 'btn-dark'],
    'รอตรวจสอบ'         => ['label' => 'รอตรวจสอบ',         'icon' => 'bi-hourglass-split',          'count' => $status_counts['รอตรวจสอบ'],         'active_btn' => 'btn-warning text-dark'],
    'ชำระเงินแล้ว'      => ['label' => 'ชำระเงินแล้ว',      'icon' => 'bi-credit-card-2-front-fill', 'count' => $status_counts['ชำระเงินแล้ว'],      'active_btn' => 'btn-success'],
    'จัดส่งแล้ว'        => ['label' => 'จัดส่งแล้ว',        'icon' => 'bi-truck',                    'count' => $status_counts['จัดส่งแล้ว'],        'active_btn' => 'btn-primary'],
    'รอดำเนินการ'       => ['label' => 'รอดำเนินการ',       'icon' => 'bi-clock-history',            'count' => $status_counts['รอดำเนินการ'],       'active_btn' => 'btn-secondary'],
    'หลักฐานไม่ถูกต้อง' => ['label' => 'หลักฐานไม่ถูกต้อง', 'icon' => 'bi-exclamation-triangle-fill','count' => $status_counts['หลักฐานไม่ถูกต้อง'], 'active_btn' => 'btn-danger'],
    'ยกเลิก'            => ['label' => 'ยกเลิก',            'icon' => 'bi-x-circle-fill',            'count' => $status_counts['ยกเลิก'],            'active_btn' => 'btn-danger'],
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>จัดการคำสั่งซื้อ - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <style>
    body {
      display: flex;
      flex-direction: column;
      min-height: 100vh;
    }
    main {
      flex: 1;
    }
    .stat-box {
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      background: #ffffff;
      text-decoration: none;
      color: inherit;
      display: block;
      transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .stat-box:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08);
    }
    .card-custom {
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      background: #ffffff;
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.04);
    }
    .table thead th {
      background-color: #0f172a;
      color: #ffffff;
      font-weight: 600;
      border: none;
      padding: 12px 10px;
      white-space: nowrap;
    }
    .badge-status {
      font-size: 0.82rem;
      padding: 0.45em 0.75em;
      border-radius: 8px;
      font-weight: 600;
    }
    .status-process { background-color: #e2e8f0; color: #334155; }
    .status-pending { background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
    .status-paid { background-color: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .status-shipped { background-color: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }
    .status-cancelled { background-color: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .status-tab-pill {
      border-radius: 10px !important;
      font-weight: 500;
      transition: all 0.18s ease;
    }

    [data-theme="dark"] .stat-box,
    [data-theme="dark"] .card-custom {
      background-color: #1e293b;
      border-color: #334155;
      color: #f1f5f9;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container-fluid container-lg py-4 py-md-5">

  <!-- ส่วนหัวหน้า -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
      <h2 class="fw-bold mb-1 text-dark">
        <i class="bi bi-receipt-cutoff text-primary me-2"></i>จัดการคำสั่งซื้อ
      </h2>
      <p class="text-muted small mb-0">คลิกเลือกแถบสถานะเพื่อตรวจสอบสลิปโอนเงิน ที่อยู่จัดส่ง และอัปเดตสถานะออเดอร์</p>
    </div>
    <a href="dashboard.php" class="btn btn-outline-secondary btn-sm px-3 py-2 fw-semibold">
      <i class="bi bi-arrow-left me-1"></i> กลับแดชบอร์ด
    </a>
  </div>

  <!-- การ์ดสรุปยอดสำคัญ -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <a href="manage_orders.php" class="stat-box p-3">
        <div class="text-muted small fw-semibold">คำสั่งซื้อทั้งหมด</div>
        <div class="fs-4 fw-bold text-dark mt-1"><?= number_format($status_counts['all']) ?> <span class="fs-6 fw-normal">รายการ</span></div>
      </a>
    </div>
    <div class="col-6 col-md-3">
      <a href="?status=<?= urlencode('รอตรวจสอบ') ?>" class="stat-box p-3">
        <div class="text-muted small fw-semibold">รอตรวจสอบสลิป</div>
        <div class="fs-4 fw-bold text-warning-emphasis mt-1"><?= number_format($status_counts['รอตรวจสอบ']) ?> <span class="fs-6 fw-normal">รายการ</span></div>
      </a>
    </div>
    <div class="col-6 col-md-3">
      <a href="?status=<?= urlencode('จัดส่งแล้ว') ?>" class="stat-box p-3">
        <div class="text-muted small fw-semibold">จัดส่งแล้ว</div>
        <div class="fs-4 fw-bold text-primary mt-1"><?= number_format($status_counts['จัดส่งแล้ว']) ?> <span class="fs-6 fw-normal">รายการ</span></div>
      </a>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-box p-3">
        <div class="text-muted small fw-semibold">ยอดสั่งซื้อสุทธิ (ไม่รวมยกเลิก)</div>
        <div class="fs-5 fw-bold text-success mt-1"><?= number_format($total_active_sales, 2) ?> ฿</div>
      </div>
    </div>
  </div>

  <!-- ข้อความแจ้งเตือน -->
  <?php if ($msg === 'updated'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm mb-4" role="alert">
      <i class="bi bi-check-circle-fill me-1"></i> อัปเดตสถานะคำสั่งซื้อเรียบร้อยแล้ว
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif ($err): ?>
    <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-4" role="alert">
      <i class="bi bi-x-octagon-fill me-1"></i> <?= htmlspecialchars($err) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <!-- แถบปุ่มกดเลือกสถานะ + ฟอร์มค้นหา -->
  <div class="card-custom p-4 mb-4">
    <div class="d-flex flex-wrap gap-2 pb-3 mb-3 border-bottom">
      <?php foreach ($tabs_config as $st_key => $tab): ?>
        <?php
          $is_active = ($search_status === $st_key);
          $btn_cls = $is_active ? $tab['active_btn'] . ' fw-bold shadow-sm' : 'btn-light border text-dark';
          $query_arr = [];
          if ($st_key !== '') $query_arr['status'] = $st_key;
          if ($search_order_id !== '') $query_arr['order_id'] = $search_order_id;
          if ($search_username !== '') $query_arr['username'] = $search_username;
          $tab_url = 'manage_orders.php' . (!empty($query_arr) ? '?' . http_build_query($query_arr) : '');
        ?>
        <a href="<?= $tab_url ?>" class="btn btn-sm status-tab-pill px-3 py-2 d-flex align-items-center gap-2 <?= $btn_cls ?>">
          <i class="bi <?= $tab['icon'] ?>"></i>
          <span><?= $tab['label'] ?></span>
          <span class="badge rounded-pill <?= $is_active ? 'bg-white text-dark' : 'bg-secondary text-white' ?>">
            <?= number_format($tab['count']) ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>

    <form method="GET" action="manage_orders.php" class="row g-3 align-items-end">
      <?php if ($search_status !== ''): ?>
        <input type="hidden" name="status" value="<?= htmlspecialchars($search_status) ?>">
      <?php endif; ?>
      <div class="col-md-4">
        <label class="form-label fw-bold small text-secondary">รหัสคำสั่งซื้อ</label>
        <input type="number" name="order_id" class="form-control" placeholder="เช่น 24" value="<?= htmlspecialchars($search_order_id) ?>">
      </div>
      <div class="col-md-5">
        <label class="form-label fw-bold small text-secondary">ชื่อผู้ใช้งาน</label>
        <input type="text" name="username" class="form-control" placeholder="ค้นหาชื่อลูกค้า..." value="<?= htmlspecialchars($search_username) ?>">
      </div>
      <div class="col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-grow-1 fw-semibold">
          <i class="bi bi-search me-1"></i> ค้นหา
        </button>
        <?php if ($search_order_id !== '' || $search_username !== '' || $search_status !== ''): ?>
          <a href="manage_orders.php" class="btn btn-outline-secondary">ล้างทั้งหมด</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- ตารางรายการคำสั่งซื้อ -->
  <div class="card-custom p-4">
    <div class="mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span class="fw-bold text-dark">
        กำลังแสดงสถานะ:
        <span class="text-primary"><?= $search_status !== '' ? htmlspecialchars($search_status) : 'ทุกสถานะ (ทั้งหมด)' ?></span>
      </span>
    </div>

    <div class="table-responsive">
      <table id="ordersTable" class="table table-hover align-middle mb-0">
        <thead class="text-center">
          <tr>
            <th style="width: 75px;">รหัส</th>
            <th style="width: 135px;">ผู้สั่งซื้อ</th>
            <th style="width: 145px;">สถานะ</th>
            <th style="width: 135px;">ยอดรวม</th>
            <th style="width: 110px;">ที่อยู่</th>
            <th style="width: 155px;">วันที่สั่งซื้อ</th>
            <th style="width: 115px;">สลิปโอนเงิน</th>
            <th style="width: 175px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($order = $result->fetch_assoc()): ?>
              <?php
                $order_id_num = (int)$order['id'];
                $raw_status = trim($order['status']);
                $badge_class = match ($raw_status) {
                  'ชำระเงินแล้ว', 'paid'        => 'status-paid',
                  'จัดส่งแล้ว', 'shipped'        => 'status-shipped',
                  'ยกเลิก', 'หลักฐานไม่ถูกต้อง' => 'status-cancelled',
                  'รอดำเนินการ', 'pending'       => 'status-process',
                  'รอตรวจสอบ'                   => 'status-pending',
                  default                       => 'status-pending'
                };

                $slip_url = '';
                if (!empty($order['payment_proof'])) {
                    if (str_starts_with($order['payment_proof'], 'uploads/')) {
                        $slip_url = '../' . htmlspecialchars($order['payment_proof']);
                    } else {
                        $slip_url = htmlspecialchars($order['payment_proof']);
                    }
                }
              ?>
              <tr>
                <td class="text-center fw-bold text-muted" data-order="<?= $order_id_num ?>">#<?= $order_id_num ?></td>
                <td class="fw-semibold text-dark">
                  <i class="bi bi-person-circle text-secondary me-1"></i><?= htmlspecialchars($order['username']) ?>
                </td>
                <td class="text-center">
                  <span class="badge badge-status <?= $badge_class ?>"><?= htmlspecialchars($raw_status) ?></span>
                </td>
                <td class="text-end fw-bold text-danger" data-order="<?= (float)$order['total_price'] ?>">
                  <?= number_format((float)$order['total_price'], 2) ?> ฿
                </td>

                <td class="text-center">
                  <?php if (!empty($order['shipping_address'])): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary show-address-btn"
                            data-username="<?= htmlspecialchars($order['username']) ?>"
                            data-address="<?= htmlspecialchars($order['shipping_address'], ENT_QUOTES) ?>">
                      <i class="bi bi-geo-alt me-1"></i>ดูที่อยู่
                    </button>
                  <?php else: ?>
                    <span class="text-muted small">-</span>
                  <?php endif; ?>
                </td>

                <td class="text-center text-muted small" data-order="<?= strtotime($order['created_at']) ?>">
                  <?= date('d/m/Y H:i', strtotime($order['created_at'])) ?>
                </td>

                <td class="text-center">
                  <?php if (!empty($slip_url)): ?>
                    <button type="button" class="btn btn-sm btn-outline-info show-slip-btn"
                            data-order-id="<?= $order_id_num ?>"
                            data-slip-url="<?= $slip_url ?>">
                      <i class="bi bi-receipt me-1"></i>ดูสลิป
                    </button>
                  <?php else: ?>
                    <span class="badge bg-light text-muted border">ยังไม่แนบ</span>
                  <?php endif; ?>
                </td>

                <td class="text-center">
                  <div class="btn-group btn-group-sm">
                    <a href="view_order.php?id=<?= $order_id_num ?>" class="btn btn-info text-white fw-semibold">
                      <i class="bi bi-eye"></i> รายละเอียด
                    </a>
                    <button type="button" class="btn btn-warning fw-semibold update-status-btn"
                            data-order-id="<?= $order_id_num ?>"
                            data-current-status="<?= htmlspecialchars($raw_status) ?>">
                      <i class="bi bi-sliders"></i> ปรับสถานะ
                    </button>
                  </div>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<!-- Modal 1: แสดงที่อยู่จัดส่ง -->
<div class="modal fade" id="addressModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title fw-bold" id="addressModalLabel">
          <i class="bi bi-geo-alt-fill me-1"></i> ที่อยู่จัดส่ง
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body p-4 fs-6" id="addressModalBody" style="line-height: 1.75;"></div>
      <div class="modal-footer bg-light">
        <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">ปิด</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal 2: พรีวิวรูปสลิปการโอนเงิน -->
<div class="modal fade" id="slipModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title fw-bold" id="slipModalTitle">
          <i class="bi bi-receipt me-1"></i> หลักฐานการโอนเงิน
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body text-center p-3 bg-light">
        <img id="slipImage" src="" class="img-fluid rounded border shadow-sm bg-white" alt="สลิปโอนเงิน" style="max-height: 70vh; object-fit: contain;">
      </div>
      <div class="modal-footer bg-light justify-content-between">
        <a id="openOriginalSlip" href="" target="_blank" class="btn btn-outline-primary btn-sm fw-semibold">
          เปิดรูปขนาดเต็ม <i class="bi bi-box-arrow-up-right ms-1"></i>
        </a>
        <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">ปิด</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal 3: ปรับสถานะคำสั่งซื้อด่วน -->
<div class="modal fade" id="updateStatusModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg overflow-hidden">
      <div class="modal-header bg-warning text-dark">
        <h5 class="modal-title fw-bold">
          <i class="bi bi-sliders2 me-1"></i> ปรับสถานะคำสั่งซื้อ
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <form method="POST" action="">
        <input type="hidden" name="action" value="quick_update_status">
        <input type="hidden" name="order_id" id="modalOrderId">
        <div class="modal-body p-4">
          <div class="d-flex justify-content-between align-items-center bg-light rounded-3 p-3 mb-3 border">
            <span class="text-muted small">คำสั่งซื้อที่เลือก:</span>
            <strong id="modalOrderText" class="text-dark fs-6"></strong>
          </div>

          <div class="mb-3">
            <label for="statusSelect" class="form-label fw-bold small text-secondary">เลือกสถานะใหม่:</label>
            <select name="status" id="statusSelect" class="form-select form-select-lg fs-6" required>
              <option value="รอตรวจสอบ">รอตรวจสอบ (ลูกค้ายื่นสลิปแล้ว)</option>
              <option value="ชำระเงินแล้ว">ชำระเงินแล้ว (ยอดเงินเข้าแล้ว)</option>
              <option value="จัดส่งแล้ว">จัดส่งแล้ว (ส่งสินค้าแล้ว)</option>
              <option value="รอดำเนินการ">รอดำเนินการ (ยังไม่แนบสลิป)</option>
              <option value="หลักฐานไม่ถูกต้อง">หลักฐานไม่ถูกต้อง</option>
              <option value="ยกเลิก">ยกเลิก (ระบบคืนสต็อกสินค้าอัตโนมัติ)</option>
            </select>
          </div>

          <div class="small text-muted">
            <i class="bi bi-info-circle me-1"></i>
            หากเปลี่ยนเป็น <strong>ยกเลิก</strong> ระบบจะคืนสต็อกสินค้าให้อัตโนมัติ และหากเปลี่ยนกลับเป็นสถานะปกติจะหักสต็อกคืนให้ครับ
          </div>
        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" class="btn btn-warning btn-sm px-4 fw-bold">
            <i class="bi bi-check-lg me-1"></i> บันทึกสถานะ
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
  $(document).ready(function () {
    $.fn.dataTable.ext.errMode = 'none';

    $('#ordersTable').DataTable({
      "searching": false,
      "pageLength": 10,
      "order": [[0, "desc"]],
      "language": {
        "lengthMenu": "แสดง _MENU_ รายการต่อหน้า",
        "zeroRecords": "ไม่พบข้อมูลคำสั่งซื้อที่ค้นหา",
        "emptyTable": "ไม่พบข้อมูลคำสั่งซื้อในสถานะนี้",
        "info": "แสดง _START_ ถึง _END_ จาก _TOTAL_ รายการ",
        "infoEmpty": "ไม่มีข้อมูล",
        "paginate": {
          "first": "หน้าแรก",
          "last": "หน้าสุดท้าย",
          "next": "ถัดไป",
          "previous": "ก่อนหน้า"
        }
      }
    });

    $(document).on('click', '.show-address-btn', function() {
      var username = $(this).data('username');
      var address = $(this).data('address');
      $('#addressModalLabel').html('<i class="bi bi-geo-alt-fill me-1"></i> ที่อยู่จัดส่งของ ' + username);
      $('#addressModalBody').html(address.replace(/\n/g, "<br>"));
      new bootstrap.Modal(document.getElementById('addressModal')).show();
    });

    $(document).on('click', '.show-slip-btn', function() {
      var orderId = $(this).data('order-id');
      var slipUrl = $(this).data('slip-url');
      $('#slipModalTitle').html('<i class="bi bi-receipt me-1"></i> สลิปคำสั่งซื้อ #' + orderId);
      $('#slipImage').attr('src', slipUrl);
      $('#openOriginalSlip').attr('href', slipUrl);
      new bootstrap.Modal(document.getElementById('slipModal')).show();
    });

    $(document).on('click', '.update-status-btn', function() {
      var orderId = $(this).data('order-id');
      var currentStatus = $(this).data('current-status');
      document.getElementById('modalOrderId').value = orderId;
      $('#modalOrderText').text('#' + orderId);
      $('#statusSelect').val(currentStatus);
      new bootstrap.Modal(document.getElementById('updateStatusModal')).show();
    });
  });
</script>
</body>
</html>