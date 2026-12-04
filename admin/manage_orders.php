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
        // ดึงสถานะปัจจุบันมาตรวจสอบก่อน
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
                // รักษาค่าแท็บสถานะเดิมไว้หลังอัปเดต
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

// 2. นับจำนวนคำสั่งซื้อในแต่ละสถานะเพื่อแสดงบนปุ่มแท็บด้านบน
$status_counts = [
    'all'                 => 0,
    'รอตรวจสอบ'           => 0,
    'ชำระเงินแล้ว'        => 0,
    'จัดส่งแล้ว'          => 0,
    'รอดำเนินการ'         => 0,
    'หลักฐานไม่ถูกต้อง'   => 0,
    'ยกเลิก'              => 0,
];

$cnt_sql = "SELECT TRIM(o.status) AS st, COUNT(*) AS total FROM orders o JOIN users u ON o.user_id = u.id GROUP BY TRIM(o.status)";
$cnt_res = $conn->query($cnt_sql);
if ($cnt_res) {
    while ($c_row = $cnt_res->fetch_assoc()) {
        $st_name = $c_row['st'];
        $status_counts['all'] += (int)$c_row['total'];
        if (isset($status_counts[$st_name])) {
            $status_counts[$st_name] += (int)$c_row['total'];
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

$sql .= " ORDER BY o.created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// กำหนดรายการปุ่มแท็บสถานะทั้งหมด
$tabs_config = [
    ''                  => ['label' => 'ทั้งหมด',            'icon' => '📋', 'count' => $status_counts['all'],               'active_btn' => 'btn-dark'],
    'รอตรวจสอบ'         => ['label' => 'รอตรวจสอบ',          'icon' => '🔍', 'count' => $status_counts['รอตรวจสอบ'],         'active_btn' => 'btn-warning text-dark'],
    'ชำระเงินแล้ว'      => ['label' => 'ชำระเงินแล้ว',       'icon' => '💳', 'count' => $status_counts['ชำระเงินแล้ว'],      'active_btn' => 'btn-success'],
    'จัดส่งแล้ว'        => ['label' => 'จัดส่งแล้ว',         'icon' => '🚚', 'count' => $status_counts['จัดส่งแล้ว'],        'active_btn' => 'btn-primary'],
    'รอดำเนินการ'       => ['label' => 'รอดำเนินการ',        'icon' => '⏳', 'count' => $status_counts['รอดำเนินการ'],       'active_btn' => 'btn-secondary'],
    'หลักฐานไม่ถูกต้อง' => ['label' => 'หลักฐานไม่ถูกต้อง',  'icon' => '⚠️', 'count' => $status_counts['หลักฐานไม่ถูกต้อง'], 'active_btn' => 'btn-danger'],
    'ยกเลิก'            => ['label' => 'ยกเลิก',             'icon' => '❌', 'count' => $status_counts['ยกเลิก'],            'active_btn' => 'btn-danger'],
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
    .table thead th {
      background-color: #212529;
      color: #ffffff;
      font-weight: 600;
      border: none;
    }
    .badge-status {
      font-size: 0.85rem;
      padding: 0.45em 0.75em;
      border-radius: 6px;
      font-weight: 500;
    }
    .status-process { background-color: #ffc107; color: #212529; }
    .status-pending { background-color: #fd7e14; color: #ffffff; }
    .status-paid { background-color: #198754; color: #ffffff; }
    .status-shipped { background-color: #0d6efd; color: #ffffff; }
    .status-cancelled { background-color: #dc3545; color: #ffffff; }
    .status-tab-pill {
      border-radius: 10px !important;
      font-weight: 500;
      transition: all 0.18s ease;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container-fluid container-lg py-5">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1 text-dark">📋 จัดการคำสั่งซื้อ</h2>
      <p class="text-muted small mb-0">คลิกเลือกแถบสถานะเพื่อตรวจสอบสลิปโอนเงิน ที่อยู่จัดส่ง และอัปเดตสถานะออเดอร์</p>
    </div>
    <a href="dashboard.php" class="btn btn-outline-secondary btn-sm px-3">⬅️ กลับแดชบอร์ด</a>
  </div>

  <!-- ข้อความแจ้งเตือน -->
  <?php if ($msg === 'updated'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
      ✅ อัปเดตสถานะคำสั่งซื้อเรียบร้อยแล้ว
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif ($err): ?>
    <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
      ❌ <?= htmlspecialchars($err) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <!-- ==================== แถบปุ่มกดเลือกสถานะ (Status Tabs) ==================== -->
  <div class="card card-custom p-3 bg-white mb-4">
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
          <span><?= $tab['icon'] ?> <?= $tab['label'] ?></span>
          <span class="badge rounded-pill <?= $is_active ? 'bg-white text-dark' : 'bg-secondary text-white' ?>">
            <?= number_format($tab['count']) ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>

    <!-- แบบฟอร์มค้นหาเพิ่มเติม -->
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
        <button type="submit" class="btn btn-primary flex-grow-1">🔍 ค้นหา</button>
        <?php if ($search_order_id !== '' || $search_username !== '' || $search_status !== ''): ?>
          <a href="manage_orders.php" class="btn btn-outline-secondary">ล้างทั้งหมด</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- ตารางรายการคำสั่งซื้อ -->
  <div class="card card-custom p-4 bg-white">
    <div class="mb-3 d-flex justify-content-between align-items-center">
      <span class="fw-bold text-dark">
        กำลังแสดงสถานะ: 
        <span class="text-primary"><?= $search_status !== '' ? htmlspecialchars($search_status) : 'ทุกสถานะ (ทั้งหมด)' ?></span>
      </span>
    </div>

    <div class="table-responsive">
      <table id="ordersTable" class="table table-bordered table-hover align-middle mb-0">
        <thead class="text-center">
          <tr>
            <th style="width: 70px;">รหัส</th>
            <th style="width: 130px;">ผู้สั่งซื้อ</th>
            <th style="width: 130px;">สถานะ</th>
            <th style="width: 130px;">ยอดรวม</th>
            <th style="width: 100px;">ที่อยู่</th>
            <th style="width: 150px;">วันที่สั่งซื้อ</th>
            <th style="width: 100px;">สลิปโอนเงิน</th>
            <th style="width: 150px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($order = $result->fetch_assoc()): ?>
              <?php
                $raw_status = trim($order['status']);
                $badge_class = match ($raw_status) {
                  'ชำระเงินแล้ว', 'paid'        => 'status-paid',
                  'จัดส่งแล้ว', 'shipped'        => 'status-shipped',
                  'ยกเลิก', 'หลักฐานไม่ถูกต้อง' => 'status-cancelled',
                  'รอดำเนินการ', 'pending'       => 'status-process',
                  'รอตรวจสอบ'                   => 'status-pending',
                  default                       => 'status-pending'
                };

                // จัดการเส้นทางของรูปภาพสลิป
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
                <td class="text-center fw-bold text-muted">#<?= $order['id'] ?></td>
                <td class="fw-semibold text-dark"><?= htmlspecialchars($order['username']) ?></td>
                <td class="text-center">
                  <span class="badge badge-status <?= $badge_class ?>"><?= htmlspecialchars($raw_status) ?></span>
                </td>
                <td class="text-end fw-bold text-danger"><?= number_format($order['total_price'], 2) ?> ฿</td>
                
                <!-- ปุ่มดูที่อยู่จัดส่ง -->
                <td class="text-center">
                  <?php if (!empty($order['shipping_address'])): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary show-address-btn" 
                            data-username="<?= htmlspecialchars($order['username']) ?>" 
                            data-address="<?= htmlspecialchars($order['shipping_address'], ENT_QUOTES) ?>">
                      📍 ดูที่อยู่
                    </button>
                  <?php else: ?>
                    <span class="text-muted small">-</span>
                  <?php endif; ?>
                </td>

                <td class="text-center text-muted small"><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></td>

                <!-- ปุ่มดูสลิป -->
                <td class="text-center">
                  <?php if (!empty($slip_url)): ?>
                    <button type="button" class="btn btn-sm btn-outline-info show-slip-btn" 
                            data-order-id="<?= $order['id'] ?>"
                            data-slip-url="<?= $slip_url ?>">
                      🧾 ดูสลิป
                    </button>
                  <?php else: ?>
                    <span class="badge bg-light text-muted border">ยังไม่แนบ</span>
                  <?php endif; ?>
                </td>

                <!-- ปุ่มจัดการ -->
                <td class="text-center">
                  <div class="btn-group btn-group-sm">
                    <a href="view_order.php?id=<?= $order['id'] ?>" class="btn btn-info text-white">รายละเอียด</a>
                    <button type="button" class="btn btn-warning update-status-btn"
                            data-order-id="<?= $order['id'] ?>"
                            data-current-status="<?= htmlspecialchars($raw_status) ?>">
                      ปรับสถานะ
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
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title fw-bold" id="addressModalLabel">📍 ที่อยู่จัดส่ง</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body p-4 fs-6" id="addressModalBody" style="line-height: 1.7;"></div>
      <div class="modal-footer bg-light">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ปิด</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal 2: พรีวิวรูปสลิปการโอนเงิน -->
<div class="modal fade" id="slipModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title fw-bold" id="slipModalTitle">🧾 หลักฐานการโอนเงิน</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body text-center p-3">
        <img id="slipImage" src="" class="img-fluid rounded border shadow-sm" alt="สลิปโอนเงิน" style="max-height: 70vh; object-fit: contain;">
      </div>
      <div class="modal-footer bg-light justify-content-between">
        <a id="openOriginalSlip" href="" target="_blank" class="btn btn-outline-primary btn-sm">เปิดรูปขนาดเต็ม ↗</a>
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ปิด</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal 3: ปรับสถานะคำสั่งซื้อด่วน -->
<div class="modal fade" id="updateStatusModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-warning">
        <h5 class="modal-title fw-bold text-dark">⚙️ ปรับสถานะคำสั่งซื้อ</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <form method="POST" action="">
        <input type="hidden" name="action" value="quick_update_status">
        <input type="hidden" name="order_id" id="modalOrderId">
        <div class="modal-body p-4">
          <p class="text-muted small mb-3">
            กำลังเปลี่ยนสถานะให้กับคำสั่งซื้อ: <strong id="modalOrderText" class="text-dark"></strong>
          </p>
          <div class="mb-3">
            <label for="statusSelect" class="form-label fw-bold small">เลือกสถานะใหม่:</label>
            <select name="status" id="statusSelect" class="form-select" required>
              <option value="รอตรวจสอบ">รอตรวจสอบ (ลูกค้ายื่นสลิปแล้ว)</option>
              <option value="ชำระเงินแล้ว">ชำระเงินแล้ว (ยอดเงินเข้าแล้ว)</option>
              <option value="จัดส่งแล้ว">จัดส่งแล้ว (ส่งสินค้าแล้ว)</option>
              <option value="รอดำเนินการ">รอดำเนินการ (ยังไม่แนบสลิป)</option>
              <option value="หลักฐานไม่ถูกต้อง">หลักฐานไม่ถูกต้อง</option>
              <option value="ยกเลิก">ยกเลิก (ระบบจะคืนสต็อกสินค้าให้อัตโนมัติ)</option>
            </select>
          </div>
        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" class="btn btn-warning btn-sm fw-bold">บันทึกสถานะ</button>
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

    // 1. แสดงที่อยู่จัดส่ง
    $(document).on('click', '.show-address-btn', function() {
      var username = $(this).data('username');
      var address = $(this).data('address');
      $('#addressModalLabel').text('📍 ที่อยู่จัดส่งของ ' + username);
      $('#addressModalBody').html(address.replace(/\n/g, "<br>"));
      new bootstrap.Modal(document.getElementById('addressModal')).show();
    });

    // 2. ดูรูปสลิป
    $(document).on('click', '.show-slip-btn', function() {
      var orderId = $(this).data('order-id');
      var slipUrl = $(this).data('slip-url');
      $('#slipModalTitle').text('🧾 สลิปคำสั่งซื้อ #' + orderId);
      $('#slipImage').attr('src', slipUrl);
      $('#openOriginalSlip').attr('href', slipUrl);
      new bootstrap.Modal(document.getElementById('slipModal')).show();
    });

    // 3. ปรับสถานะด่วน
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