<?php
// ป้องกัน Browser แคชหน้าเว็บ เพื่อให้เห็นสถานะล่าสุดทันทีที่รีเฟรช
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

session_start();
include 'includes/db.php';

// ==================== ฟังก์ชันสร้าง QR Code PromptPay ล็อกยอดเงินอัตโนมัติ ====================
function crc16_promptpay($data) {
    $crc = 0xFFFF;
    for ($i = 0; $i < strlen($data); $i++) {
        $x = (($crc >> 8) ^ ord($data[$i])) & 0xFF;
        $x ^= $x >> 4;
        $crc = (($crc << 8) ^ ($x << 12) ^ ($x << 5) ^ $x) & 0xFFFF;
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

function generatePromptPayPayload($target, $amount = 0) {
    $target = preg_replace('/[^0-9]/', '', $target);

    if (strlen($target) == 10) {
        $target_formatted = '0066' . substr($target, 1);
        $sub_tag = '01';
    } elseif (strlen($target) == 13) {
        $target_formatted = $target;
        $sub_tag = '02';
    } else {
        return '';
    }

    $aid = '0016A000000677010111';
    $acc = $sub_tag . str_pad(strlen($target_formatted), 2, '0', STR_PAD_LEFT) . $target_formatted;
    $merchant_info = $aid . $acc;
    $tag29 = '29' . str_pad(strlen($merchant_info), 2, '0', STR_PAD_LEFT) . $merchant_info;

    $poi_method = ($amount > 0) ? '010212' : '010211';
    $payload = '000201' . $poi_method . $tag29 . '5303764' . '5802TH';

    if ($amount > 0) {
        $amount_str = number_format((float)$amount, 2, '.', '');
        $payload .= '54' . str_pad(strlen($amount_str), 2, '0', STR_PAD_LEFT) . $amount_str;
    }

    $payload .= '6304';
    $payload .= crc16_promptpay($payload);

    return $payload;
}

function getPromptPayQrImageUrl($target, $amount = 0, $size = 240) {
    $payload = generatePromptPayPayload($target, $amount);
    if (empty($payload)) {
        return 'images/qrcode.jpg';
    }
    return "https://api.qrserver.com/v1/create-qr-code/?size={$size}x{$size}&data=" . urlencode($payload);
}

// ถ้าไม่ได้เข้าสู่ระบบ ให้ redirect ไปหน้า login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// ดึงข้อมูลร้านค้าจาก store_settings เพื่อใช้สร้าง QR Code PromptPay
$store_res = $conn->query("SELECT store_name, phone, qr_code FROM store_settings WHERE id = 1");
$store_info = ($store_res && $store_res->num_rows > 0) ? $store_res->fetch_assoc() : [];
$store_name = !empty($store_info['store_name']) ? $store_info['store_name'] : 'AirStore';
$promptpay_phone = !empty($store_info['phone']) ? $store_info['phone'] : '063-416-8254';
$fallback_qr = !empty($store_info['qr_code']) ? $store_info['qr_code'] : 'images/qrcode.jpg';

// นับจำนวนออเดอร์แยกตามสถานะของลูกค้ารายนี้
$status_counts = [
    'all'                 => 0,
    'รอดำเนินการ'         => 0,
    'รอตรวจสอบ'           => 0,
    'ชำระเงินแล้ว'        => 0,
    'จัดส่งแล้ว'          => 0,
    'หลักฐานไม่ถูกต้อง'   => 0,
    'ยกเลิก'              => 0,
];

$cnt_stmt = $conn->prepare("SELECT TRIM(status) AS st, COUNT(*) AS cnt FROM orders WHERE user_id = ? GROUP BY TRIM(status)");
$cnt_stmt->bind_param("i", $user_id);
$cnt_stmt->execute();
$cnt_res = $cnt_stmt->get_result();
while ($c_row = $cnt_res->fetch_assoc()) {
    $st_name = $c_row['st'];
    $status_counts['all'] += (int)$c_row['cnt'];
    if (isset($status_counts[$st_name])) {
        $status_counts[$st_name] += (int)$c_row['cnt'];
    }
}
$cnt_stmt->close();

// รับค่าตัวกรองสถานะจากแท็บ
$filter_status = trim($_GET['status'] ?? '');

// ดึงรายการคำสั่งซื้อของลูกค้าตามสถานะที่เลือก
if ($filter_status !== '') {
    $sql = "SELECT * FROM orders WHERE user_id = ? AND TRIM(status) = ? ORDER BY created_at DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $user_id, $filter_status);
} else {
    $sql = "SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
}
$stmt->execute();
$result = $stmt->get_result();

// รายการแท็บสถานะ
$customer_tabs = [
    ''                  => ['label' => 'ทั้งหมด',            'icon' => '📋', 'count' => $status_counts['all'],               'active_btn' => 'btn-dark'],
    'รอดำเนินการ'       => ['label' => 'รอดำเนินการ',        'icon' => '⏳', 'count' => $status_counts['รอดำเนินการ'],       'active_btn' => 'btn-warning text-dark'],
    'รอตรวจสอบ'         => ['label' => 'รอตรวจสอบ',          'icon' => '🔍', 'count' => $status_counts['รอตรวจสอบ'],         'active_btn' => 'btn-info text-dark'],
    'ชำระเงินแล้ว'      => ['label' => 'ชำระเงินแล้ว',       'icon' => '💳', 'count' => $status_counts['ชำระเงินแล้ว'],      'active_btn' => 'btn-success'],
    'จัดส่งแล้ว'        => ['label' => 'จัดส่งแล้ว',         'icon' => '🚚', 'count' => $status_counts['จัดส่งแล้ว'],        'active_btn' => 'btn-primary'],
    'หลักฐานไม่ถูกต้อง' => ['label' => 'หลักฐานไม่ถูกต้อง',  'icon' => '⚠️', 'count' => $status_counts['หลักฐานไม่ถูกต้อง'], 'active_btn' => 'btn-danger'],
    'ยกเลิก'            => ['label' => 'ยกเลิก',             'icon' => '❌', 'count' => $status_counts['ยกเลิก'],            'active_btn' => 'btn-danger'],
];
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>คำสั่งซื้อของฉัน - <?= htmlspecialchars($store_name) ?></title>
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
    .badge-status {
      font-size: 0.85rem;
      padding: 0.45em 0.75em;
      border-radius: 6px;
      font-weight: 500;
    }
    .status-process { background-color: #ffc107; color: #212529; } /* รอดำเนินการ */
    .status-pending { background-color: #fd7e14; color: #ffffff; } /* รอตรวจสอบ */
    .status-paid { background-color: #198754; color: #ffffff; }    /* ชำระเงินแล้ว */
    .status-shipped { background-color: #0d6efd; color: #ffffff; } /* จัดส่งแล้ว */
    .status-cancelled { background-color: #dc3545; color: #ffffff; } /* ยกเลิก / หลักฐานไม่ถูกต้อง */
    
    .table thead th {
      background-color: #212529;
      color: #ffffff;
      font-weight: 600;
      border: none;
    }
    .table-hover tbody tr:hover {
      background-color: #f8f9fa;
    }
    .status-tab-pill {
      border-radius: 10px !important;
      font-weight: 500;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5">
  <!-- หัวข้อหน้า -->
  <div class="text-center mb-4">
    <h2 class="fw-bold text-dark">📋 คำสั่งซื้อของฉัน</h2>
    <p class="text-muted">ตรวจสอบสถานะ ติดตามการจัดส่ง สแกนจ่าย QR และแนบหลักฐานการชำระเงิน</p>
  </div>

  <!-- การแจ้งเตือนออเดอร์ค้างตรวจสอบ / หลักฐานไม่ถูกต้อง -->
  <?php if ($status_counts['รอตรวจสอบ'] > 0): ?>
    <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center justify-content-center mb-3 py-3" role="alert">
      <span class="fs-4 me-2">🔔</span>
      <div class="fs-6">
        คุณมีคำสั่งซื้อที่ <strong>รอการตรวจสอบหลักฐาน <?= $status_counts['รอตรวจสอบ'] ?> รายการ</strong> เจ้าหน้าที่จะดำเนินการโดยเร็วที่สุด
      </div>
    </div>
  <?php endif; ?>

  <?php if ($status_counts['หลักฐานไม่ถูกต้อง'] > 0): ?>
    <div class="alert alert-danger border-0 shadow-sm d-flex align-items-center justify-content-center mb-4 py-3" role="alert">
      <span class="fs-4 me-2">⚠️</span>
      <div class="fs-6">
        พบคำสั่งซื้อที่ <strong>หลักฐานไม่ถูกต้อง <?= $status_counts['หลักฐานไม่ถูกต้อง'] ?> รายการ</strong> กรุณาตรวจสอบและอัปโหลดสลิปใหม่อีกครั้ง
      </div>
    </div>
  <?php endif; ?>

  <?php if ($status_counts['all'] > 0): ?>
    <div class="card card-custom p-4 bg-white mb-4">
      
      <!-- แถบปุ่มเลือกสถานะคำสั่งซื้อ -->
      <div class="d-flex flex-wrap gap-2 pb-3 mb-3 border-bottom">
        <?php foreach ($customer_tabs as $st_key => $tab): ?>
          <?php
            if ($st_key === 'หลักฐานไม่ถูกต้อง' && $tab['count'] === 0 && $filter_status !== $st_key) {
                continue;
            }
            $is_active = ($filter_status === $st_key);
            $btn_cls = $is_active ? $tab['active_btn'] . ' fw-bold shadow-sm' : 'btn-light border text-dark';
            $tab_url = 'my_orders.php' . ($st_key !== '' ? '?status=' . urlencode($st_key) : '');
          ?>
          <a href="<?= $tab_url ?>" class="btn btn-sm status-tab-pill px-3 py-2 d-flex align-items-center gap-2 <?= $btn_cls ?>">
            <span><?= $tab['icon'] ?> <?= $tab['label'] ?></span>
            <span class="badge rounded-pill <?= $is_active ? 'bg-white text-dark' : 'bg-secondary text-white' ?>">
              <?= number_format($tab['count']) ?>
            </span>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- แถบค้นหารหัสคำสั่งซื้อ -->
      <div class="row align-items-center mb-3 g-2">
        <div class="col-md-6">
          <h5 class="fw-bold mb-0 text-secondary">
            รายการคำสั่งซื้อ: <span class="text-primary"><?= $filter_status !== '' ? htmlspecialchars($filter_status) : 'ทั้งหมด' ?></span>
          </h5>
        </div>
        <div class="col-md-6 text-md-end">
          <div class="d-inline-flex align-items-center gap-2 w-100 justify-content-md-end">
            <label for="searchOrderId" class="form-label mb-0 text-nowrap fw-semibold small text-muted">ค้นหารหัสออเดอร์:</label>
            <input type="text" id="searchOrderId" class="form-control form-control-sm" style="max-width: 220px;" placeholder="พิมพ์เลขรหัสคำสั่งซื้อ...">
          </div>
        </div>
      </div>

      <!-- ตารางแสดงคำสั่งซื้อ -->
      <div class="table-responsive">
        <table id="ordersTable" class="table table-bordered table-hover align-middle mb-0">
          <thead class="text-center">
            <tr>
              <th style="width: 110px;">รหัสคำสั่งซื้อ</th>
              <th style="width: 135px;">ยอดรวม</th>
              <th style="width: 135px;">สถานะ</th>
              <th style="width: 150px;">วันที่สั่งซื้อ</th>
              <th style="width: 185px;">ชำระเงิน / หลักฐาน</th>
              <th style="width: 155px;">ดำเนินการ</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($order = $result->fetch_assoc()): ?>
              <?php
                $raw_status = trim($order['status']);
                $status = htmlspecialchars($raw_status);

                $status_class = match ($raw_status) {
                  'ชำระเงินแล้ว', 'ชำระแล้ว', 'จ่ายแล้ว', 'paid' => 'status-paid',
                  'จัดส่งแล้ว', 'shipped'                          => 'status-shipped',
                  'ยกเลิก', 'cancelled', 'หลักฐานไม่ถูกต้อง'       => 'status-cancelled',
                  'รอดำเนินการ', 'pending'                        => 'status-process',
                  'รอตรวจสอบ'                                     => 'status-pending',
                  default                                         => 'status-pending'
                };

                $status_order = match ($raw_status) {
                  'รอดำเนินการ', 'pending'                        => 1,
                  'หลักฐานไม่ถูกต้อง'                             => 2,
                  'รอตรวจสอบ'                                     => 3,
                  'ชำระเงินแล้ว', 'ชำระแล้ว', 'จ่ายแล้ว', 'paid' => 4,
                  'จัดส่งแล้ว', 'shipped'                          => 5,
                  'ยกเลิก', 'cancelled'                           => 6,
                  default                                         => 7
                };

                $order_qr_url = getPromptPayQrImageUrl($promptpay_phone, $order['total_price'], 240);
              ?>
              <tr>
                <td class="text-center fw-bold text-primary">#<?= $order['id'] ?></td>
                <td class="text-end fw-semibold text-danger"><?= number_format($order['total_price'], 2) ?> ฿</td>
                <td class="text-center" data-order="<?= $status_order ?>">
                  <span class="badge badge-status <?= $status_class ?>"><?= $status ?></span>
                </td>
                <td class="text-center text-muted" style="font-size: 0.9rem;">
                  <?= date("d/m/Y H:i", strtotime($order['created_at'])) ?>
                </td>
                <td class="text-center">
                  <?php if (in_array($raw_status, ['ยกเลิก', 'cancelled'])): ?>
                    <span class="text-muted">–</span>
                  <?php elseif ($raw_status === 'หลักฐานไม่ถูกต้อง'): ?>
                    <div class="d-inline-flex gap-1">
                      <button type="button" class="btn btn-sm btn-outline-primary show-qr-btn"
                              data-order-id="<?= $order['id'] ?>"
                              data-amount="<?= number_format($order['total_price'], 2) ?>"
                              data-qr-url="<?= htmlspecialchars($order_qr_url) ?>">
                        📱 QR
                      </button>
                      <a href="upload_payment.php?order_id=<?= $order['id'] ?>" class="btn btn-sm btn-warning fw-bold">
                        🔄 แนบใหม่
                      </a>
                    </div>
                  <?php elseif (!empty($order['payment_proof'])): ?>
                    <!-- เรียกใช้หน้าต่างดูสลิปขนาดใหญ่ + ซูมขยายส่วนกลาง (includes/slip_modal.php) -->
                    <button type="button" class="btn btn-sm btn-outline-info"
                            onclick="openSlipViewer('<?= htmlspecialchars($order['payment_proof'], ENT_QUOTES) ?>', '🧾 สลิปคำสั่งซื้อ #<?= $order['id'] ?>', 'สถานะ: <?= htmlspecialchars($raw_status, ENT_QUOTES) ?> | ยอดชำระ: <?= number_format($order['total_price'], 2) ?> บาท')">
                      🔍 ดูสลิป
                    </button>
                  <?php else: ?>
                    <div class="d-inline-flex gap-1">
                      <button type="button" class="btn btn-sm btn-outline-primary show-qr-btn"
                              data-order-id="<?= $order['id'] ?>"
                              data-amount="<?= number_format($order['total_price'], 2) ?>"
                              data-qr-url="<?= htmlspecialchars($order_qr_url) ?>"
                              title="สแกนจ่าย QR พร้อมเพย์ล็อกยอดเงิน">
                        📱 QR จ่าย
                      </button>
                      <a href="upload_payment.php?order_id=<?= $order['id'] ?>" class="btn btn-sm btn-primary">
                        💳 แนบสลิป
                      </a>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="text-center">
                  <div class="d-inline-flex gap-1">
                    <a href="order_detail.php?order_id=<?= $order['id'] ?>" class="btn btn-sm btn-outline-secondary">
                      รายละเอียด
                    </a>
                    <?php if (empty($order['payment_proof']) && !in_array($raw_status, ['ชำระเงินแล้ว', 'ชำระแล้ว', 'จ่ายแล้ว', 'paid', 'ยกเลิก', 'cancelled', 'จัดส่งแล้ว', 'shipped'])): ?>
                      <form method="POST" action="cancel_order.php" class="d-inline">
                        <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                onclick="return confirm('คุณแน่ใจว่าต้องการยกเลิกคำสั่งซื้อนี้หรือไม่?');">
                          ยกเลิก
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>

    </div>

    <!-- กล่องสรุปความหมายสถานะคำสั่งซื้อ -->
    <div class="card card-custom p-4 bg-white">
      <h6 class="fw-bold mb-3 text-dark">💡 คำอธิบายสถานะคำสั่งซื้อ</h6>
      <div class="row g-3 small">
        <div class="col-md-6 col-lg-4 d-flex align-items-center">
          <span class="badge badge-status status-process me-2">รอดำเนินการ</span>
          <span class="text-muted">รอการชำระเงินและแนบสลิป</span>
        </div>
        <div class="col-md-6 col-lg-4 d-flex align-items-center">
          <span class="badge badge-status status-pending me-2">รอตรวจสอบ</span>
          <span class="text-muted">ส่งหลักฐานแล้ว รอแอดมินยืนยัน</span>
        </div>
        <div class="col-md-6 col-lg-4 d-flex align-items-center">
          <span class="badge badge-status status-paid me-2">ชำระเงินแล้ว</span>
          <span class="text-muted">ตรวจสอบหลักฐานเรียบร้อย</span>
        </div>
        <div class="col-md-6 col-lg-4 d-flex align-items-center">
          <span class="badge badge-status status-shipped me-2">จัดส่งแล้ว</span>
          <span class="text-muted">สินค้าอยู่ระหว่างนำส่ง/ส่งแล้ว</span>
        </div>
        <div class="col-md-6 col-lg-4 d-flex align-items-center">
          <span class="badge badge-status status-cancelled me-2">ยกเลิก</span>
          <span class="text-muted">คำสั่งซื้อถูกยกเลิกแล้ว</span>
        </div>
      </div>
    </div>

  <?php else: ?>
    <!-- หน้าเปล่ากรณีไม่มีคำสั่งซื้อ -->
    <div class="card card-custom p-5 text-center bg-white">
      <div class="display-3 text-muted mb-3">🛍️</div>
      <h4 class="fw-bold text-dark mb-2">ยังไม่มีรายการคำสั่งซื้อ</h4>
      <p class="text-muted mb-4">คุณยังไม่มีประวัติการสั่งซื้อเครื่องปรับอากาศในระบบ</p>
      <div>
        <a href="product.php" class="btn btn-primary px-4 py-2">เลือกซื้อสินค้าตอนนี้</a>
      </div>
    </div>
  <?php endif; ?>
</main>

<!-- Modal: แสดง QR Code PromptPay ล็อกยอดเงินตามออเดอร์ -->
<div class="modal fade" id="qrPayModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title fw-bold" id="qrModalTitle">🇹🇭 สแกนจ่าย PromptPay</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body text-center p-4">
        <div class="small text-secondary mb-2">
          ชื่อบัญชีร้าน: <strong><?= htmlspecialchars($store_name) ?></strong> | พร้อมเพย์: <strong><?= htmlspecialchars($promptpay_phone) ?></strong>
        </div>
        <img id="qrModalImage" src="" alt="PromptPay QR Code" 
             class="img-fluid border rounded-3 p-2 bg-white shadow-sm my-2"
             style="width: 230px; height: 230px;"
             onerror="this.src='<?= htmlspecialchars($fallback_qr) ?>';">
        <div class="alert alert-info py-2 mt-3 mb-0">
          ยอดที่ระบุใน QR Code: <strong class="fs-5 text-danger" id="qrModalAmount">0.00</strong> <strong class="text-danger">บาท</strong>
          <div class="small text-muted">ยอดเงินจะขึ้นในแอปธนาคารอัตโนมัติโดยไม่ต้องพิมพ์เอง</div>
        </div>
      </div>
      <div class="modal-footer bg-light justify-content-between">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ปิด</button>
        <a id="qrModalUploadBtn" href="#" class="btn btn-success btn-sm fw-bold px-3">💳 โอนแล้ว -> แนบสลิปทันที</a>
      </div>
    </div>
  </div>
</div>

<!-- โหลดหน้าต่างดูรูปสลิปขนาดใหญ่ส่วนกลาง (รองรับการคลิกซูมขยาย 100%) -->
<?php include 'includes/slip_modal.php'; ?>

<?php include 'includes/footer.php'; ?>

<!-- 1. jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<!-- 2. Bootstrap Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- 3. DataTables -->
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
  $(document).ready(function () {
    $.fn.dataTable.ext.errMode = 'none';

    var table = $('#ordersTable').DataTable({
      "language": {
        "lengthMenu": "แสดง _MENU_ รายการต่อหน้า",
        "info": "แสดง _START_ ถึง _END_ จาก _TOTAL_ รายการ",
        "zeroRecords": "ไม่พบรหัสคำสั่งซื้อที่ค้นหา",
        "emptyTable": "ไม่พบรายการคำสั่งซื้อในสถานะนี้",
        "paginate": {
          "first": "หน้าแรก",
          "last": "หน้าสุดท้าย",
          "next": "ถัดไป",
          "previous": "ก่อนหน้า"
        }
      },
      "order": [[3, "desc"]],
      "dom": 'lrtip'
    });

    $('#searchOrderId').on('keyup', function () {
      table.column(0).search(this.value).draw();
    });

    // เปิด Popup แสดง QR Code PromptPay ล็อกยอดเงินตามออเดอร์
    $(document).on('click', '.show-qr-btn', function () {
      var orderId = $(this).data('order-id');
      var amount = $(this).data('amount');
      var qrUrl = $(this).data('qr-url');

      $('#qrModalTitle').text('🇹🇭 ชำระเงินคำสั่งซื้อ #' + orderId);
      $('#qrModalImage').attr('src', qrUrl);
      $('#qrModalAmount').text(amount);
      $('#qrModalUploadBtn').attr('href', 'upload_payment.php?order_id=' + orderId);

      new bootstrap.Modal(document.getElementById('qrPayModal')).show();
    });
  });
</script>

</body>
</html>