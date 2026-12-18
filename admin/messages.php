<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';

$msg = '';
$err = '';

// ตรวจสอบว่ามีตาราง contact_messages หรือยัง
$has_table = false;
$chk = @$conn->query("SHOW TABLES LIKE 'contact_messages'");
if ($chk && $chk->num_rows > 0) {
    $has_table = true;
}

// จัดการอัปเดตสถานะ / ลบข้อความ
if ($has_table && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $msg_id = (int)($_POST['msg_id'] ?? 0);

    if ($msg_id > 0) {
        if ($action === 'mark_replied') {
            $stmt = $conn->prepare("UPDATE contact_messages SET status = 'replied' WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $msg_id);
                $stmt->execute();
                $stmt->close();
                $msg = "ทำเครื่องหมายว่าตอบกลับแล้วเรียบร้อย";
            }
        } elseif ($action === 'mark_unread') {
            $stmt = $conn->prepare("UPDATE contact_messages SET status = 'unread' WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $msg_id);
                $stmt->execute();
                $stmt->close();
                $msg = "เปลี่ยนสถานะกลับเป็นยังไม่อ่านแล้ว";
            }
        } elseif ($action === 'delete') {
            $stmt = $conn->prepare("DELETE FROM contact_messages WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $msg_id);
                $stmt->execute();
                $stmt->close();
                $msg = "ลบข้อความเรียบร้อยแล้ว";
            }
        }
    }
}

$status_filter = $_GET['status'] ?? 'all';
if (!in_array($status_filter, ['all', 'unread', 'replied'], true)) {
    $status_filter = 'all';
}
$search = trim($_GET['search'] ?? '');

$rows = [];
$unread_count = 0;
$replied_count = 0;
$total_count = 0;

if ($has_table) {
    $c1 = @$conn->query("SELECT COUNT(*) AS c FROM contact_messages");
    if ($c1) $total_count = (int)($c1->fetch_assoc()['c'] ?? 0);

    $c2 = @$conn->query("SELECT COUNT(*) AS c FROM contact_messages WHERE status = 'unread'");
    if ($c2) $unread_count = (int)($c2->fetch_assoc()['c'] ?? 0);

    $replied_count = max(0, $total_count - $unread_count);

    $where = ["1=1"];
    $params = [];
    $types = '';

    if ($status_filter !== 'all') {
        $where[] = "status = ?";
        $params[] = $status_filter;
        $types .= 's';
    }
    if ($search !== '') {
        $where[] = "(sender_name LIKE ? OR sender_email LIKE ? OR topic LIKE ? OR message LIKE ?)";
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'ssss';
    }

    $sql = "SELECT id, sender_name, sender_email, topic, message, status, created_at
            FROM contact_messages
            WHERE " . implode(' AND ', $where) . "
            ORDER BY (status = 'unread') DESC, created_at DESC, id DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>ข้อความติดต่อจากลูกค้า - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    html, body { height: 100%; }
    body {
      display: flex;
      flex-direction: column;
      background-color: #f4f7fb;
    }
    main { flex: 1; }
    .section-card {
      border: 0;
      border-radius: 1rem;
      box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
    }
    .msg-body-cell {
      max-width: 300px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .modal-msg-box {
      white-space: pre-line;
      word-break: break-word;
      background-color: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 0.75rem;
      padding: 1rem;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
      <h2 class="fw-bold text-dark mb-1">✉️ ข้อความติดต่อจากลูกค้า</h2>
      <p class="text-muted small mb-0">ตรวจสอบและจัดการข้อความที่ส่งมาจากหน้าติดต่อเรา</p>
    </div>
    <a href="dashboard.php" class="btn btn-outline-secondary btn-sm px-3">← กลับแดชบอร์ด</a>
  </div>

  <?php if ($msg !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
      <?= htmlspecialchars($msg) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <?php if ($err !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show rounded-3 small" role="alert">
      <?= htmlspecialchars($err) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <?php if (!$has_table): ?>
    <div class="card section-card bg-white p-4">
      <h5 class="fw-bold text-danger mb-2">ยังไม่มีตาราง <code>contact_messages</code> ในฐานข้อมูล</h5>
      <p class="text-muted small mb-3">รันคำสั่ง SQL ด้านล่างใน phpMyAdmin เพื่อเริ่มเก็บข้อความจากหน้าติดต่อเรา:</p>
      <pre class="bg-light p-3 rounded-3 small mb-0">CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_name VARCHAR(120) NOT NULL,
    sender_email VARCHAR(160) NOT NULL,
    topic VARCHAR(120) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('unread', 'replied') NOT NULL DEFAULT 'unread',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;</pre>
    </div>
  <?php else: ?>
    <!-- แท็บตัวกรอง & ช่องค้นหา -->
    <div class="card section-card bg-white p-3 mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex flex-wrap gap-2">
          <a href="messages.php?status=all" class="btn btn-sm <?= $status_filter === 'all' ? 'btn-primary' : 'btn-outline-primary' ?>">
            ทั้งหมด <span class="badge bg-white text-dark ms-1"><?= $total_count ?></span>
          </a>
          <a href="messages.php?status=unread" class="btn btn-sm <?= $status_filter === 'unread' ? 'btn-danger' : 'btn-outline-danger' ?>">
            ยังไม่อ่าน <span class="badge bg-white text-dark ms-1"><?= $unread_count ?></span>
          </a>
          <a href="messages.php?status=replied" class="btn btn-sm <?= $status_filter === 'replied' ? 'btn-success' : 'btn-outline-success' ?>">
            ตอบกลับแล้ว <span class="badge bg-white text-dark ms-1"><?= $replied_count ?></span>
          </a>
        </div>

        <form method="GET" action="messages.php" class="d-flex gap-2">
          <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
          <input type="text" name="search" class="form-control form-control-sm" style="width: 240px;"
                 placeholder="ค้นหาชื่อ, อีเมล, หัวข้อ..." value="<?= htmlspecialchars($search) ?>">
          <button type="submit" class="btn btn-sm btn-primary">ค้นหา</button>
          <?php if ($search !== ''): ?>
            <a href="messages.php?status=<?= urlencode($status_filter) ?>" class="btn btn-sm btn-outline-secondary">ล้าง</a>
          <?php endif; ?>
        </form>
      </div>
    </div>

    <!-- ตารางข้อความ -->
    <div class="card section-card bg-white overflow-hidden">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="small table-light">
            <tr>
              <th class="ps-3">#</th>
              <th>ผู้ติดต่อ</th>
              <th>หัวข้อ</th>
              <th>ข้อความ</th>
              <th class="text-center">สถานะ</th>
              <th class="text-center">เวลา</th>
              <th class="text-center pe-3">จัดการ</th>
            </tr>
          </thead>
          <tbody class="small">
            <?php if (!empty($rows)): ?>
              <?php foreach ($rows as $r): ?>
                <?php $is_unread = ($r['status'] === 'unread'); ?>
                <tr class="<?= $is_unread ? 'table-info bg-opacity-25' : '' ?>">
                  <td class="ps-3 fw-bold text-muted"><?= (int)$r['id'] ?></td>
                  <td>
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($r['sender_name']) ?></div>
                    <a href="mailto:<?= htmlspecialchars($r['sender_email']) ?>" class="text-decoration-none">
                      <?= htmlspecialchars($r['sender_email']) ?>
                    </a>
                  </td>
                  <td class="fw-medium"><?= htmlspecialchars($r['topic']) ?></td>
                  <td class="msg-body-cell text-dark" title="<?= htmlspecialchars($r['message']) ?>">
                    <?= htmlspecialchars($r['message']) ?>
                  </td>
                  <td class="text-center">
                    <?php if ($is_unread): ?>
                      <span class="badge bg-primary">ยังไม่อ่าน</span>
                    <?php else: ?>
                      <span class="badge bg-success">ตอบกลับแล้ว</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-center text-muted">
                    <?= htmlspecialchars(date('d/m/Y H:i', strtotime($r['created_at']))) ?>
                  </td>
                  <td class="text-center pe-3">
                    <div class="d-inline-flex gap-1">
                      <button type="button"
                              class="btn btn-sm btn-outline-primary py-0 px-2 btn-view-msg"
                              data-bs-toggle="modal"
                              data-bs-target="#messageDetailModal"
                              data-id="<?= (int)$r['id'] ?>"
                              data-name="<?= htmlspecialchars($r['sender_name'], ENT_QUOTES) ?>"
                              data-email="<?= htmlspecialchars($r['sender_email'], ENT_QUOTES) ?>"
                              data-topic="<?= htmlspecialchars($r['topic'], ENT_QUOTES) ?>"
                              data-message="<?= htmlspecialchars($r['message'], ENT_QUOTES) ?>"
                              data-status="<?= htmlspecialchars($r['status'], ENT_QUOTES) ?>"
                              data-time="<?= htmlspecialchars(date('d/m/Y H:i', strtotime($r['created_at'])), ENT_QUOTES) ?>">
                        ดู
                      </button>
                      <form method="POST" action="" class="d-inline">
                        <input type="hidden" name="msg_id" value="<?= (int)$r['id'] ?>">
                        <?php if ($is_unread): ?>
                          <input type="hidden" name="action" value="mark_replied">
                          <button type="submit" class="btn btn-sm btn-success py-0 px-2">ตอบกลับแล้ว</button>
                        <?php else: ?>
                          <input type="hidden" name="action" value="mark_unread">
                          <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2">ทำเป็นยังไม่อ่าน</button>
                        <?php endif; ?>
                      </form>
                      <form method="POST" action="" class="d-inline" onsubmit="return confirm('ยืนยันลบข้อความนี้?');">
                        <input type="hidden" name="msg_id" value="<?= (int)$r['id'] ?>">
                        <input type="hidden" name="action" value="delete">
                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">ลบ</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="7" class="text-center py-5 text-muted">ไม่พบข้อความติดต่อตามเงื่อนไขที่เลือก</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</main>

<!-- Modal แสดงรายละเอียดข้อความเต็ม -->
<div class="modal fade" id="messageDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">✉️ รายละเอียดข้อความ #<span id="modalMsgId"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 small mb-3">
          <div class="col-md-6"><strong>ผู้ติดต่อ:</strong> <span id="modalMsgName"></span></div>
          <div class="col-md-6"><strong>อีเมล:</strong> <a id="modalMsgEmailLink" href="#" class="text-decoration-none"></a></div>
          <div class="col-md-6"><strong>หัวข้อ:</strong> <span id="modalMsgTopic"></span></div>
          <div class="col-md-6"><strong>เวลา:</strong> <span id="modalMsgTime"></span></div>
        </div>
        <div class="small fw-semibold text-secondary mb-1">ข้อความทั้งหมด:</div>
        <div id="modalMsgBody" class="modal-msg-box small text-dark"></div>
      </div>
      <div class="modal-footer justify-content-between">
        <a id="modalReplyMailto" href="#" class="btn btn-outline-primary btn-sm">ตอบกลับทางอีเมล</a>
        <div class="d-flex gap-2">
          <form method="POST" action="" id="modalStatusForm" class="d-inline">
            <input type="hidden" name="msg_id" id="modalStatusMsgId">
            <input type="hidden" name="action" id="modalStatusAction" value="mark_replied">
            <button type="submit" class="btn btn-success btn-sm" id="modalStatusBtn">ทำเครื่องหมายว่าตอบกลับแล้ว</button>
          </form>
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ปิด</button>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const msgModal = document.getElementById('messageDetailModal');
if (msgModal) {
  msgModal.addEventListener('show.bs.modal', function (event) {
    const btn = event.relatedTarget;
    if (!btn) return;

    const id = btn.dataset.id || '';
    const name = btn.dataset.name || '';
    const email = btn.dataset.email || '';
    const topic = btn.dataset.topic || '';
    const message = btn.dataset.message || '';
    const status = btn.dataset.status || 'unread';
    const time = btn.dataset.time || '';

    document.getElementById('modalMsgId').textContent = id;
    document.getElementById('modalMsgName').textContent = name;
    document.getElementById('modalMsgTopic').textContent = topic;
    document.getElementById('modalMsgTime').textContent = time;
    document.getElementById('modalMsgBody').textContent = message;

    const emailLink = document.getElementById('modalMsgEmailLink');
    emailLink.textContent = email;
    emailLink.href = 'mailto:' + encodeURIComponent(email);

    const replyBtn = document.getElementById('modalReplyMailto');
    replyBtn.href = 'mailto:' + encodeURIComponent(email) + '?subject=' + encodeURIComponent('Re: ' + topic);

    document.getElementById('modalStatusMsgId').value = id;
    const actionInput = document.getElementById('modalStatusAction');
    const statusBtn = document.getElementById('modalStatusBtn');
    if (status === 'unread') {
      actionInput.value = 'mark_replied';
      statusBtn.textContent = 'ทำเครื่องหมายว่าตอบกลับแล้ว';
      statusBtn.className = 'btn btn-success btn-sm';
    } else {
      actionInput.value = 'mark_unread';
      statusBtn.textContent = 'ทำเป็นยังไม่อ่าน';
      statusBtn.className = 'btn btn-outline-secondary btn-sm';
    }
  });
}
</script>
</body>
</html>