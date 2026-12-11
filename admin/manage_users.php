<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';
if (file_exists('../includes/mailer.php')) {
    include '../includes/mailer.php';
}

// สำรองฟังก์ชันเผื่อยังไม่ได้เพิ่มใน includes/db.php
if (!defined('AIRSTORE_CIPHER_KEY')) {
    define('AIRSTORE_CIPHER_KEY', 'AirStore_Secret_Key_2026_Kornpol');
}
if (!function_exists('encryptUserPassword')) {
    function encryptUserPassword($plain_password) {
        $key = hash('sha256', AIRSTORE_CIPHER_KEY, true);
        $iv  = openssl_random_pseudo_bytes(16);
        $encrypted = openssl_encrypt($plain_password, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return 'ENC:' . base64_encode($iv . $encrypted);
    }
}
if (!function_exists('decryptUserPassword')) {
    function decryptUserPassword($stored_password) {
        if (strpos((string)$stored_password, 'ENC:') === 0) {
            $raw = base64_decode(substr($stored_password, 4));
            if ($raw === false || strlen($raw) <= 16) return '[ข้อมูลผิดพลาด]';
            $iv  = substr($raw, 0, 16);
            $enc = substr($raw, 16);
            $key = hash('sha256', AIRSTORE_CIPHER_KEY, true);
            $dec = openssl_decrypt($enc, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
            return ($dec !== false) ? $dec : '[ถอดรหัสไม่สำเร็จ]';
        }
        if (preg_match('/^\$2[ayb]\$\d{2}\$/', (string)$stored_password)) {
            return null;
        }
        return (string)$stored_password;
    }
}
if (!function_exists('verifyUserPassword')) {
    function verifyUserPassword($input_password, $stored_password) {
        if (strpos((string)$stored_password, 'ENC:') === 0) {
            $dec = decryptUserPassword($stored_password);
            return ($dec !== null && hash_equals($dec, (string)$input_password));
        }
        if (preg_match('/^\$2[ayb]\$\d{2}\$/', (string)$stored_password)) {
            return password_verify($input_password, $stored_password);
        }
        return ((string)$input_password === (string)$stored_password);
    }
}

$current_admin_id = (int)$_SESSION['user_id'];
$msg = $_GET['msg'] ?? '';
$err = '';

// ตรวจสอบโครงสร้างคอลัมน์ในตาราง users
$has_email_col    = false;
$has_verified_col = false;
$has_otp_col      = false;
$has_otp_exp_col  = false;
$col_res = @$conn->query("SHOW COLUMNS FROM users");
if ($col_res) {
    while ($c = $col_res->fetch_assoc()) {
        if ($c['Field'] === 'email') $has_email_col = true;
        if ($c['Field'] === 'is_verified') $has_verified_col = true;
        if ($c['Field'] === 'verify_otp') $has_otp_col = true;
        if ($c['Field'] === 'otp_expires_at') $has_otp_exp_col = true;
    }
}

// 1A. API ตรวจสอบรหัสผ่านแอดมินก่อนเปิดดูข้อมูล (รหัสผ่าน / อีเมล) ของบัญชี Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_admin') {
    header('Content-Type: application/json');
    $admin_password = $_POST['admin_password'] ?? '';

    $stmt_chk = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $stmt_chk->bind_param("i", $current_admin_id);
    $stmt_chk->execute();
    $admin_data = $stmt_chk->get_result()->fetch_assoc();
    $stmt_chk->close();

    $valid = ($admin_data && verifyUserPassword($admin_password, $admin_data['password']));

    echo json_encode(['success' => $valid]);
    exit();
}

// 1B. API ตรวจสอบรหัสผ่านเดิมของผู้ใช้งานก่อนปลดล็อกช่องเปลี่ยนรหัสผ่านใหม่
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_old_password') {
    header('Content-Type: application/json');
    $target_id = (int)($_POST['target_user_id'] ?? 0);
    $old_pass  = $_POST['old_password'] ?? '';

    $stmt_chk = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $stmt_chk->bind_param("i", $target_id);
    $stmt_chk->execute();
    $target_data = $stmt_chk->get_result()->fetch_assoc();
    $stmt_chk->close();

    $valid = ($target_data && verifyUserPassword($old_pass, $target_data['password']));

    if ($valid && preg_match('/^\$2[ayb]\$\d{2}\$/', (string)$target_data['password'])) {
        $upgraded_enc = encryptUserPassword($old_pass);
        $stmt_mig = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt_mig->bind_param("si", $upgraded_enc, $target_id);
        $stmt_mig->execute();
        $stmt_mig->close();
    }

    echo json_encode(['success' => $valid]);
    exit();
}

// 2A. จัดการแก้ไขอีเมลแยกเฉพาะส่วน (บังคับยืนยัน OTP อีเมลใหม่ทุกครั้ง เพื่อป้องกันข้อมูลผิดพลาด)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_email') {
    $target_user_id  = (int)($_POST['target_user_id'] ?? 0);
    $new_email       = trim($_POST['new_email'] ?? '');
    $admin_auth_pass = $_POST['admin_email_auth_pass'] ?? '';

    if (!$has_email_col) {
        $err = "ฐานข้อมูลยังไม่มีคอลัมน์ email";
    } elseif ($target_user_id <= 0) {
        $err = "ไม่พบบัญชีผู้ใช้งานที่ต้องการแก้ไขอีเมล";
    } else {
        $stmt_target = $conn->prepare("SELECT username, role FROM users WHERE id = ?");
        $stmt_target->bind_param("i", $target_user_id);
        $stmt_target->execute();
        $target_row = $stmt_target->get_result()->fetch_assoc();
        $stmt_target->close();

        if (!$target_row) {
            $err = "ไม่พบข้อมูลผู้ใช้งานในระบบ";
        } else {
            $auth_ok = true;

            if ($target_row['role'] === 'admin') {
                $stmt_me = $conn->prepare("SELECT password FROM users WHERE id = ?");
                $stmt_me->bind_param("i", $current_admin_id);
                $stmt_me->execute();
                $me_data = $stmt_me->get_result()->fetch_assoc();
                $stmt_me->close();

                if (!$me_data || !verifyUserPassword($admin_auth_pass, $me_data['password'])) {
                    $auth_ok = false;
                    $err = "รหัสผ่านยืนยันสิทธิ์ไม่ถูกต้อง ไม่อนุญาตให้แก้ไขอีเมลบัญชี Admin";
                }
            }

            if ($auth_ok && $new_email !== '') {
                if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
                    $auth_ok = false;
                    $err = "รูปแบบอีเมลไม่ถูกต้อง กรุณาตรวจสอบอีกครั้ง";
                } else {
                    $stmt_dup = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
                    $stmt_dup->bind_param("si", $new_email, $target_user_id);
                    $stmt_dup->execute();
                    if ($stmt_dup->get_result()->num_rows > 0) {
                        $auth_ok = false;
                        $err = "อีเมลนี้ถูกใช้งานโดยบัญชีอื่นในระบบแล้ว";
                    }
                    $stmt_dup->close();
                }
            }

            if ($auth_ok) {
                if ($new_email === '') {
                    // กรณีลบอีเมลออกจากบัญชี
                    $set_parts = ["email = NULL"];
                    if ($has_verified_col) $set_parts[] = "is_verified = 0";
                    if ($has_otp_col)      $set_parts[] = "verify_otp = NULL";
                    if ($has_otp_exp_col)  $set_parts[] = "otp_expires_at = NULL";

                    $stmt_up = $conn->prepare("UPDATE users SET " . implode(', ', $set_parts) . " WHERE id = ?");
                    $stmt_up->bind_param("i", $target_user_id);

                    if ($stmt_up->execute()) {
                        $stmt_up->close();
                        header("Location: manage_users.php?msg=email_removed");
                        exit();
                    } else {
                        $err = "เกิดข้อผิดพลาดในการลบอีเมล: " . $conn->error;
                    }
                } else {
                    // กรณีเพิ่ม/เปลี่ยนอีเมลใหม่ -> บังคับสถานะเป็นรอยืนยัน OTP (is_verified = 0) และส่งรหัส OTP ไปยังอีเมลใหม่
                    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $otp_expires_at = date('Y-m-d H:i:s', strtotime('+10 minutes'));

                    if ($has_verified_col && $has_otp_col && $has_otp_exp_col) {
                        $stmt_up = $conn->prepare("UPDATE users SET email = ?, is_verified = 0, verify_otp = ?, otp_expires_at = ? WHERE id = ?");
                        $stmt_up->bind_param("sssi", $new_email, $otp, $otp_expires_at, $target_user_id);
                    } elseif ($has_verified_col) {
                        $stmt_up = $conn->prepare("UPDATE users SET email = ?, is_verified = 0 WHERE id = ?");
                        $stmt_up->bind_param("si", $new_email, $target_user_id);
                    } else {
                        $stmt_up = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
                        $stmt_up->bind_param("si", $new_email, $target_user_id);
                    }

                    if ($stmt_up->execute()) {
                        $stmt_up->close();

                        if (function_exists('sendVerificationEmail')) {
                            $mail_res = sendVerificationEmail($new_email, $target_row['username'], $otp);
                            if (($mail_res['mode'] ?? '') === 'fallback') {
                                $_SESSION['admin_demo_otp'] = $otp;
                            } else {
                                unset($_SESSION['admin_demo_otp']);
                            }
                        }

                        header("Location: manage_users.php?msg=email_pending_otp");
                        exit();
                    } else {
                        $err = "เกิดข้อผิดพลาดในการอัปเดตอีเมล: " . $conn->error;
                    }
                }
            }
        }
    }
}

// 2A-2. ส่งรหัสยืนยัน OTP ซ้ำสำหรับบัญชีที่ยังรอยืนยันอีเมล
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'resend_user_otp') {
    $target_user_id = (int)($_POST['target_user_id'] ?? 0);

    if ($target_user_id > 0 && $has_email_col) {
        $stmt_t = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
        $stmt_t->bind_param("i", $target_user_id);
        $stmt_t->execute();
        $u_row = $stmt_t->get_result()->fetch_assoc();
        $stmt_t->close();

        if ($u_row && !empty($u_row['email'])) {
            $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otp_expires_at = date('Y-m-d H:i:s', strtotime('+10 minutes'));

            if ($has_verified_col && $has_otp_col && $has_otp_exp_col) {
                $stmt_r = $conn->prepare("UPDATE users SET is_verified = 0, verify_otp = ?, otp_expires_at = ? WHERE id = ?");
                $stmt_r->bind_param("ssi", $otp, $otp_expires_at, $target_user_id);
                $stmt_r->execute();
                $stmt_r->close();
            }

            if (function_exists('sendVerificationEmail')) {
                $mail_res = sendVerificationEmail($u_row['email'], $u_row['username'], $otp);
                if (($mail_res['mode'] ?? '') === 'fallback') {
                    $_SESSION['admin_demo_otp'] = $otp;
                } else {
                    unset($_SESSION['admin_demo_otp']);
                }
            }

            header("Location: manage_users.php?msg=otp_resent");
            exit();
        } else {
            $err = "ไม่พบอีเมลของบัญชีผู้ใช้งานนี้";
        }
    }
}

// 2B. จัดการเปลี่ยนรหัสผ่านใหม่
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_password') {
    $target_user_id   = (int)($_POST['target_user_id'] ?? 0);
    $old_password     = $_POST['old_password'] ?? '';
    $new_password     = trim($_POST['new_password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    $admin_auth_pass  = $_POST['admin_pass_auth_pass'] ?? '';

    if ($target_user_id <= 0) {
        $err = "ไม่พบบัญชีผู้ใช้งานที่ต้องการเปลี่ยนรหัสผ่าน";
    } elseif (strlen($new_password) < 5) {
        $err = "รหัสผ่านใหม่ต้องมีความยาวอย่างน้อย 5 ตัวอักษร";
    } elseif ($new_password !== $confirm_password) {
        $err = "รหัสผ่านใหม่และการยืนยันรหัสผ่านไม่ตรงกัน";
    } else {
        $stmt_target = $conn->prepare("SELECT role, password FROM users WHERE id = ?");
        $stmt_target->bind_param("i", $target_user_id);
        $stmt_target->execute();
        $target_row = $stmt_target->get_result()->fetch_assoc();
        $stmt_target->close();

        if (!$target_row) {
            $err = "ไม่พบข้อมูลผู้ใช้งานในระบบ";
        } else {
            $is_legacy_bcrypt = (bool)preg_match('/^\$2[ayb]\$\d{2}\$/', (string)$target_row['password']);

            if (!$is_legacy_bcrypt && $old_password === '') {
                $err = "กรุณากรอกรหัสผ่านเดิมเพื่อยืนยันก่อนเปลี่ยนรหัสผ่านใหม่";
            } elseif (!$is_legacy_bcrypt && !verifyUserPassword($old_password, $target_row['password'])) {
                $err = "รหัสผ่านเดิมไม่ถูกต้อง ไม่สามารถเปลี่ยนรหัสผ่านใหม่ได้";
            } else {
                $auth_ok = true;

                if ($target_row['role'] === 'admin') {
                    $stmt_me = $conn->prepare("SELECT password FROM users WHERE id = ?");
                    $stmt_me->bind_param("i", $current_admin_id);
                    $stmt_me->execute();
                    $me_data = $stmt_me->get_result()->fetch_assoc();
                    $stmt_me->close();

                    if (!$me_data || !verifyUserPassword($admin_auth_pass, $me_data['password'])) {
                        $auth_ok = false;
                        $err = "รหัสผ่านยืนยันสิทธิ์ผู้ดูแลระบบไม่ถูกต้อง";
                    }
                }

                if ($auth_ok) {
                    $encrypted_password = encryptUserPassword($new_password);
                    $stmt_up = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt_up->bind_param("si", $encrypted_password, $target_user_id);

                    if ($stmt_up->execute()) {
                        $stmt_up->close();
                        header("Location: manage_users.php?msg=pass_updated");
                        exit();
                    } else {
                        $err = "เกิดข้อผิดพลาดในการอัปเดตรหัสผ่าน: " . $conn->error;
                    }
                }
            }
        }
    }
}

// 3. จัดการการลบผู้ใช้
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_user') {
    $delete_id = (int)($_POST['delete_user_id'] ?? 0);
    $admin_auth_pass = $_POST['admin_auth_pass'] ?? '';

    if ($delete_id === $current_admin_id) {
        $err = "คุณไม่สามารถลบบัญชีของตัวคุณเองที่กำลังใช้งานอยู่ได้";
    } elseif ($delete_id > 0) {
        $chk_role_stmt = $conn->prepare("SELECT username, role FROM users WHERE id = ?");
        $chk_role_stmt->bind_param("i", $delete_id);
        $chk_role_stmt->execute();
        $target_user = $chk_role_stmt->get_result()->fetch_assoc();
        $chk_role_stmt->close();

        if (!$target_user) {
            $err = "ไม่พบผู้ใช้งานที่ต้องการลบในระบบ";
        } else {
            $can_delete = true;

            if ($target_user['role'] === 'admin') {
                $chk_self = $conn->prepare("SELECT password FROM users WHERE id = ?");
                $chk_self->bind_param("i", $current_admin_id);
                $chk_self->execute();
                $self_data = $chk_self->get_result()->fetch_assoc();
                $chk_self->close();

                if (!$self_data || !verifyUserPassword($admin_auth_pass, $self_data['password'])) {
                    $can_delete = false;
                    $err = "รหัสผ่านยืนยันสิทธิ์ไม่ถูกต้อง ไม่อนุญาตให้ลบบัญชีผู้ดูแลระบบ";
                }
            }

            if ($can_delete) {
                $stmt_del = $conn->prepare("DELETE FROM users WHERE id = ?");
                $stmt_del->bind_param("i", $delete_id);
                if ($stmt_del->execute()) {
                    $stmt_del->close();
                    header("Location: manage_users.php?msg=deleted");
                    exit();
                } else {
                    $err = "ไม่สามารถลบผู้ใช้งานได้: " . $conn->error;
                }
            }
        }
    }
}

// 4. รับค่าตัวกรองและคำค้นหา
$search = trim($_GET['search'] ?? '');
$role_filter = trim($_GET['role_filter'] ?? '');

// 5. จัดการการเรียงลำดับ
$sortable_fields = ['id', 'username', 'role'];
$sort = in_array($_GET['sort'] ?? '', $sortable_fields) ? $_GET['sort'] : 'id';
$order = ($_GET['order'] ?? '') === 'asc' ? 'ASC' : 'DESC';
$next_order = $order === 'ASC' ? 'desc' : 'asc';

// 6. การแบ่งหน้า (Pagination)
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

$where_clauses = ["1=1"];
$params = [];
$types = '';

if ($search !== '') {
    if ($has_email_col) {
        $where_clauses[] = "(username LIKE ? OR email LIKE ? OR id LIKE ?)";
        $search_param = "%" . $search . "%";
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= 'sss';
    } else {
        $where_clauses[] = "(username LIKE ? OR id LIKE ?)";
        $search_param = "%" . $search . "%";
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= 'ss';
    }
}

if ($role_filter !== '') {
    $where_clauses[] = "role = ?";
    $params[] = $role_filter;
    $types .= 's';
}

$where_sql = implode(" AND ", $where_clauses);

// นับจำนวนทั้งหมด
$count_sql = "SELECT COUNT(*) AS total FROM users WHERE $where_sql";
$count_stmt = $conn->prepare($count_sql);
if ($types !== '') {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_rows = $count_stmt->get_result()->fetch_assoc()['total'];
$count_stmt->close();
$total_pages = ceil($total_rows / $limit);

// ดึงข้อมูลตามหน้า
$select_cols = "id, username, password, role";
if ($has_email_col) $select_cols .= ", email";
if ($has_verified_col) $select_cols .= ", is_verified";

$sql = "SELECT $select_cols FROM users WHERE $where_sql ORDER BY $sort $order LIMIT ? OFFSET ?";
$params_query = $params;
$params_query[] = $limit;
$params_query[] = $offset;
$types_query = $types . 'ii';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types_query, ...$params_query);
$stmt->execute();
$result = $stmt->get_result();

$demo_otp_code = $_SESSION['admin_demo_otp'] ?? '';
unset($_SESSION['admin_demo_otp']);

function makePageUrl($p, $search, $role_filter, $sort, $order) {
    return '?' . http_build_query([
        'page' => $p,
        'search' => $search,
        'role_filter' => $role_filter,
        'sort' => $sort,
        'order' => strtolower($order)
    ]);
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>จัดการผู้ใช้งาน - AirStore</title>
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
    th a {
      color: inherit;
      text-decoration: none;
      display: block;
      width: 100%;
    }
    th a:hover {
      color: #0d6efd;
    }
    .badge-role {
      font-size: 0.85rem;
      padding: 0.45em 0.75em;
      border-radius: 8px;
      font-weight: 500;
    }
    .secret-box {
      font-family: monospace;
      max-width: 175px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      display: inline-block;
      vertical-align: middle;
    }
    .badge-legacy-hash {
      background-color: rgba(245, 158, 11, 0.14);
      color: #b45309;
      border: 1px solid rgba(245, 158, 11, 0.35);
      font-size: 0.78rem;
      padding: 0.35em 0.6em;
      border-radius: 8px;
      font-weight: 600;
      cursor: pointer;
      display: inline-block;
    }
    [data-theme="dark"] .badge-legacy-hash {
      background-color: rgba(251, 191, 36, 0.16);
      color: #fcd34d;
      border-color: rgba(251, 191, 36, 0.35);
    }
    .role-badge-admin {
      background-color: rgba(220, 53, 69, 0.14);
      color: #dc3545;
      border: 1px solid rgba(220, 53, 69, 0.35);
    }
    .role-badge-customer {
      background-color: rgba(13, 110, 253, 0.12);
      color: #0d6efd;
      border: 1px solid rgba(13, 110, 253, 0.3);
    }
    [data-theme="dark"] .role-badge-admin {
      background-color: rgba(248, 113, 113, 0.18);
      color: #fca5a5;
      border-color: rgba(248, 113, 113, 0.4);
    }
    [data-theme="dark"] .role-badge-customer {
      background-color: rgba(56, 189, 248, 0.16);
      color: #7dd3fc;
      border-color: rgba(56, 189, 248, 0.35);
    }
    .status-popup-icon {
      width: 68px;
      height: 68px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 2rem;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-5">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1 text-dark">👥 จัดการผู้ใช้งาน</h2>
      <p class="text-muted small mb-0">ตรวจสอบ สลับดูข้อมูลส่วนตัว แก้ไขอีเมล เปลี่ยนรหัสผ่าน และจัดการสิทธิ์ผู้ใช้งาน</p>
    </div>
  </div>

  <!-- ข้อความแจ้งเตือนผลลัพธ์ -->
  <?php if ($msg === 'email_pending_otp'): ?>
    <div class="alert alert-warning alert-dismissible fade show shadow-sm" role="alert">
      📩 บันทึกอีเมลใหม่และส่งรหัสยืนยัน <strong>OTP 6 หลัก</strong> ไปยังอีเมลใหม่เรียบร้อยแล้ว (บัญชีนี้ต้องยืนยัน OTP ในครั้งถัดไปก่อนเข้าใช้งาน)
      <?php if ($demo_otp_code !== ''): ?>
        <span class="badge bg-dark ms-2">รหัส OTP ทดสอบ: <?= htmlspecialchars($demo_otp_code) ?></span>
      <?php endif; ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif ($msg === 'otp_resent'): ?>
    <div class="alert alert-info alert-dismissible fade show shadow-sm" role="alert">
      📨 ส่งรหัสยืนยัน <strong>OTP 6 หลัก</strong> ใหม่ไปยังอีเมลของผู้ใช้งานเรียบร้อยแล้ว
      <?php if ($demo_otp_code !== ''): ?>
        <span class="badge bg-dark ms-2">รหัส OTP ทดสอบ: <?= htmlspecialchars($demo_otp_code) ?></span>
      <?php endif; ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif ($msg === 'email_removed'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
      ✅ ลบข้อมูลอีเมลออกจากบัญชีผู้ใช้งานเรียบร้อยแล้ว
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif ($msg === 'pass_updated'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
      ✅ แก้ไขรหัสผ่านใหม่เรียบร้อยแล้ว (เข้ารหัส AES-256 และสามารถกดปุ่มดูรหัสผ่านได้ตามปกติ)
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif ($msg === 'deleted'): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
      ✅ ลบผู้ใช้งานออกจากระบบเรียบร้อยแล้ว
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php elseif ($err): ?>
    <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
      ❌ <?= htmlspecialchars($err) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <div class="card card-custom p-4">
    <!-- แถบค้นหาและตัวกรองบทบาท -->
    <form method="GET" action="manage_users.php" class="row g-2 mb-4 align-items-center justify-content-between">
      <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
      <input type="hidden" name="order" value="<?= strtolower($order) ?>">
      
      <div class="col-md-4">
        <select name="role_filter" class="form-select" onchange="this.form.submit()">
          <option value="">-- บทบาททั้งหมด --</option>
          <option value="admin" <?= $role_filter === 'admin' ? 'selected' : '' ?>>ผู้ดูแลระบบ (Admin)</option>
          <option value="customer" <?= $role_filter === 'customer' ? 'selected' : '' ?>>ลูกค้าทั่วไป (Customer)</option>
        </select>
      </div>

      <div class="col-md-6 col-lg-5">
        <div class="input-group">
          <input type="text" name="search" class="form-control" 
                 placeholder="ค้นหาชื่อผู้ใช้, อีเมล หรือ ID..." 
                 value="<?= htmlspecialchars($search) ?>">
          <button type="submit" class="btn btn-primary">🔍 ค้นหา</button>
          <?php if ($search !== '' || $role_filter !== ''): ?>
            <a href="manage_users.php" class="btn btn-outline-secondary">ล้าง</a>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <!-- ตารางรายชื่อผู้ใช้งาน -->
    <div class="table-responsive">
      <table class="table table-bordered table-hover align-middle mb-0">
        <thead class="text-center">
          <tr>
            <th style="width: 65px;">
              <a href="?<?= http_build_query(array_merge($_GET, ['sort' => 'id', 'order' => $next_order])) ?>">ID</a>
            </th>
            <th class="text-start">
              <a href="?<?= http_build_query(array_merge($_GET, ['sort' => 'username', 'order' => $next_order])) ?>">ชื่อผู้ใช้ (Username)</a>
            </th>
            <?php if ($has_email_col): ?>
              <th class="text-center" style="width: 245px;">อีเมล / สถานะยืนยัน</th>
            <?php endif; ?>
            <th style="width: 225px;">รหัสผ่าน</th>
            <th style="width: 135px;">
              <a href="?<?= http_build_query(array_merge($_GET, ['sort' => 'role', 'order' => $next_order])) ?>">บทบาท</a>
            </th>
            <th style="width: 255px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($user = $result->fetch_assoc()): ?>
              <?php
                $plain_password = decryptUserPassword($user['password']);
                $is_legacy_hash = ($plain_password === null);
                $user_email_val = $has_email_col ? ($user['email'] ?? '') : '';
              ?>
              <tr>
                <td class="text-center fw-bold text-muted"><?= $user['id'] ?></td>
                <td class="text-start fw-semibold text-dark">
                  <?= htmlspecialchars($user['username']) ?>
                  <?php if ($user['id'] == $current_admin_id): ?>
                    <span class="badge bg-primary ms-1 small">คุณ</span>
                  <?php endif; ?>
                </td>

                <!-- ช่องอีเมล: ซ่อนเป็น •••••••• ทั้งหมด และบังคับใส่รหัสผ่านหากเป็น Admin -->
                <?php if ($has_email_col): ?>
                  <td class="text-center small">
                    <?php if (!empty($user_email_val)): ?>
                      <div>
                        <span id="email-text-<?= $user['id'] ?>" class="secret-box me-1 text-dark">••••••••</span>
                        <button type="button"
                                class="btn btn-sm btn-outline-secondary py-0 px-2"
                                data-target-id="email-text-<?= $user['id'] ?>"
                                data-role="<?= $user['role'] ?>"
                                data-secret="<?= htmlspecialchars($user_email_val) ?>"
                                onclick="handleSecretView(this)">
                          👁️ ดู
                        </button>
                      </div>
                      <?php if ($has_verified_col): ?>
                        <?php if ((int)$user['is_verified'] === 1): ?>
                          <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 mt-1">✅ ยืนยันอีเมลแล้ว</span>
                        <?php else: ?>
                          <div class="mt-1 d-inline-flex align-items-center gap-1">
                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">⏳ รอยืนยัน OTP</span>
                            <form method="POST" action="" class="d-inline">
                              <input type="hidden" name="action" value="resend_user_otp">
                              <input type="hidden" name="target_user_id" value="<?= $user['id'] ?>">
                              <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none small" title="ส่งรหัส OTP ใหม่">ส่งซ้ำ</button>
                            </form>
                          </div>
                        <?php endif; ?>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="text-muted">- ไม่มีอีเมล -</span>
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
                
                <!-- ช่องรหัสผ่าน -->
                <td class="text-center">
                  <?php if (!$is_legacy_hash): ?>
                    <span id="pass-text-<?= $user['id'] ?>" class="secret-box me-1">••••••••</span>
                    <button type="button" 
                            class="btn btn-sm btn-outline-secondary py-0 px-2"
                            data-target-id="pass-text-<?= $user['id'] ?>"
                            data-role="<?= $user['role'] ?>"
                            data-secret="<?= htmlspecialchars($plain_password) ?>"
                            onclick="handleSecretView(this)">
                      👁️ ดู
                    </button>
                  <?php else: ?>
                    <span class="badge-legacy-hash"
                          data-bs-toggle="modal"
                          data-bs-target="#editPasswordModal"
                          data-userid="<?= $user['id'] ?>"
                          data-username="<?= htmlspecialchars($user['username']) ?>"
                          data-role="<?= $user['role'] ?>"
                          data-legacy="1"
                          title="บัญชีนี้ใช้รหัส Bcrypt แบบเก่า คลิกเพื่อตั้งรหัสผ่านใหม่ให้กดเปิดดูได้ทันที">
                      ⚠️ Bcrypt เก่า (คลิกตั้งรหัสใหม่)
                    </span>
                  <?php endif; ?>
                </td>

                <td class="text-center">
                  <?php if ($user['role'] === 'admin'): ?>
                    <span class="badge role-badge-admin badge-role">👑 Admin</span>
                  <?php else: ?>
                    <span class="badge role-badge-customer badge-role">👤 Customer</span>
                  <?php endif; ?>
                </td>
                
                <td class="text-center">
                  <div class="d-inline-flex flex-wrap justify-content-center gap-1">
                    <?php if ($has_email_col): ?>
                      <button type="button" class="btn btn-sm btn-info text-dark fw-semibold"
                              data-bs-toggle="modal"
                              data-bs-target="#editEmailModal"
                              data-userid="<?= $user['id'] ?>"
                              data-username="<?= htmlspecialchars($user['username']) ?>"
                              data-role="<?= $user['role'] ?>"
                              data-hasemail="<?= !empty($user_email_val) ? '1' : '0' ?>">
                        📧 อีเมล
                      </button>
                    <?php endif; ?>

                    <button type="button" class="btn btn-sm btn-warning fw-semibold" 
                            data-bs-toggle="modal" 
                            data-bs-target="#editPasswordModal"
                            data-userid="<?= $user['id'] ?>"
                            data-username="<?= htmlspecialchars($user['username']) ?>"
                            data-role="<?= $user['role'] ?>"
                            data-legacy="<?= $is_legacy_hash ? '1' : '0' ?>">
                      🔑 รหัสผ่าน
                    </button>

                    <?php if ($user['id'] != $current_admin_id): ?>
                      <button type="button" class="btn btn-sm btn-danger"
                              data-bs-toggle="modal"
                              data-bs-target="#deleteUserModal"
                              data-userid="<?= $user['id'] ?>"
                              data-username="<?= htmlspecialchars($user['username']) ?>"
                              data-role="<?= $user['role'] ?>">
                        ลบ
                      </button>
                    <?php else: ?>
                      <button type="button" class="btn btn-sm btn-secondary disabled" title="ไม่สามารถลบบัญชีตัวเองได้">ลบ</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr>
              <td colspan="<?= $has_email_col ? '6' : '5' ?>" class="text-center text-muted py-5">
                <div class="fs-4 mb-2">🔍</div>
                ไม่พบข้อมูลผู้ใช้งานที่ตรงกับเงื่อนไข
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- ส่วน Pagination (ตัวแบ่งหน้า) -->
    <?php if ($total_pages > 1): ?>
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4">
        <span class="text-muted small">
          แสดงหน้า <strong><?= $page ?></strong> จากทั้งหมด <strong><?= $total_pages ?></strong> หน้า (รวม <?= number_format($total_rows) ?> รายการ)
        </span>
        <nav aria-label="Page navigation">
          <ul class="pagination pagination-sm mb-0">
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= makePageUrl($page - 1, $search, $role_filter, $sort, $order) ?>">ก่อนหน้า</a>
            </li>

            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
              <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                <a class="page-link" href="<?= makePageUrl($i, $search, $role_filter, $sort, $order) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= makePageUrl($page + 1, $search, $role_filter, $sort, $order) ?>">ถัดไป</a>
            </li>
          </ul>
        </nav>
      </div>
    <?php endif; ?>

  </div>
</main>

<!-- Modal 1A: แก้ไขอีเมลผู้ใช้งาน -->
<div class="modal fade" id="editEmailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-info">
        <h5 class="modal-title fw-bold text-dark">📧 แก้ไขอีเมลผู้ใช้งาน</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="" id="emailForm">
        <input type="hidden" name="action" value="update_email">
        <input type="hidden" name="target_user_id" id="modalEmailUserId">
        <div class="modal-body p-4">
          <p class="text-muted small mb-3">
            กำลังแก้ไขอีเมลของ: <strong id="modalEmailUsername" class="text-dark"></strong>
            (<span id="modalEmailRoleBadge" class="badge bg-secondary"></span>)
          </p>

          <div class="mb-3">
            <label for="new_email" class="form-label fw-bold small">อีเมลใหม่ (Email):</label>
            <input type="email" name="new_email" id="new_email" class="form-control" placeholder="กรอกอีเมลใหม่ (เว้นว่างเพื่อลบอีเมล)">
            <div class="form-text small text-warning-emphasis fw-semibold mt-1" id="emailHelperText">
              ⚠️ เพื่อความปลอดภัย ระบบจะส่งรหัส OTP 6 หลักไปยังอีเมลใหม่ และผู้ใช้งานจะต้องยืนยัน OTP อีกครั้งก่อนเข้าใช้งาน
            </div>
          </div>

          <div id="adminEmailAuthSection" class="border-top pt-3 mt-3 d-none">
            <div class="alert alert-danger py-2 small mb-2">
              🔒 <strong>ยืนยันสิทธิ์ผู้ดูแลระบบ:</strong> เนื่องจากกำลังแก้ไขอีเมลของบัญชี <strong>Admin</strong> กรุณากรอกรหัสผ่านของคุณก่อนบันทึก
            </div>
            <div>
              <label for="adminEmailAuthPassInput" class="form-label fw-bold small">รหัสผ่านของคุณ (ผู้ดำเนินการ):</label>
              <input type="password" name="admin_email_auth_pass" id="adminEmailAuthPassInput" class="form-control" placeholder="กรอกรหัสผ่านของคุณ...">
            </div>
          </div>
        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" class="btn btn-info text-dark btn-sm fw-bold">บันทึกและส่งรหัสยืนยัน OTP</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal 1B: เปลี่ยนรหัสผ่านใหม่ -->
<div class="modal fade" id="editPasswordModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-warning">
        <h5 class="modal-title fw-bold text-dark">🔑 เปลี่ยนรหัสผ่านใหม่</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="" id="passwordForm">
        <input type="hidden" name="action" value="update_password">
        <input type="hidden" name="target_user_id" id="modalPassUserId">
        <div class="modal-body p-4">
          <p class="text-muted small mb-3">
            กำลังเปลี่ยนรหัสผ่านให้กับ: <strong id="modalPassUsername" class="text-dark"></strong>
            (<span id="modalPassRoleBadge" class="badge bg-secondary"></span>)
          </p>
          
          <div id="passwordModalAlert" class="alert alert-danger py-2 small d-none"></div>

          <div id="legacyBcryptNotice" class="alert alert-warning py-2 small d-none">
            ⚠️ บัญชีนี้ใช้รหัสผ่านแบบ <strong>Bcrypt เก่า</strong> (ไม่สามารถเปิดดูได้) ระบบปลดล็อกให้คุณตั้งรหัสผ่านใหม่ได้ทันทีเพื่อแปลงเป็นรูปแบบที่กดดูรหัสผ่านได้
          </div>

          <div id="oldPassSectionWrapper" class="mb-3">
            <label for="old_password" class="form-label fw-bold small">1. รหัสผ่านเดิม (จำเป็นต้องยืนยันก่อน):</label>
            <div class="input-group">
              <input type="password" name="old_password" id="old_password" class="form-control" placeholder="กรอกรหัสผ่านเดิมของบัญชีนี้...">
              <button type="button" class="btn btn-outline-primary fw-semibold" id="btnVerifyOldPass">ตรวจสอบ</button>
            </div>
            <div id="oldPassStatusText" class="form-text small text-muted">กรอกรหัสผ่านเดิมแล้วกด "ตรวจสอบ" เพื่อปลดล็อกช่องรหัสผ่านใหม่</div>
          </div>

          <div id="newPassFieldsWrapper" class="border-top pt-3 mt-3 opacity-50">
            <div class="mb-3">
              <label for="new_password" class="form-label fw-bold small" id="newPassLabel">2. รหัสผ่านใหม่ (อย่างน้อย 5 ตัวอักษร):</label>
              <input type="password" name="new_password" id="new_password" class="form-control" placeholder="ยืนยันรหัสผ่านเดิมด้านบนก่อน..." required minlength="5" disabled>
            </div>

            <div class="mb-2">
              <label for="confirm_password" class="form-label fw-bold small" id="confirmPassLabel">3. ยืนยันรหัสผ่านใหม่อีกครั้ง:</label>
              <input type="password" name="confirm_password" id="confirm_password" class="form-control" placeholder="กรอกรหัสผ่านใหม่อีกครั้งให้ตรงกัน..." required minlength="5" disabled>
            </div>

            <div id="adminPassAuthSection" class="border-top pt-3 mt-3 d-none">
              <div class="alert alert-danger py-2 small mb-2">
                🔒 <strong>ยืนยันสิทธิ์ผู้ดูแลระบบ:</strong> เนื่องจากกำลังเปลี่ยนรหัสผ่านของบัญชี <strong>Admin</strong> กรุณากรอกรหัสผ่านของคุณก่อนบันทึก
              </div>
              <div>
                <label for="adminPassAuthPassInput" class="form-label fw-bold small">รหัสผ่านของคุณ (ผู้ดำเนินการ):</label>
                <input type="password" name="admin_pass_auth_pass" id="adminPassAuthPassInput" class="form-control" placeholder="กรอกรหัสผ่านของคุณ..." disabled>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" class="btn btn-warning btn-sm fw-bold" id="btnSubmitPassword" disabled>ยืนยันการเปลี่ยนรหัสผ่าน</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal 2: ยืนยันการลบผู้ใช้ -->
<div class="modal fade" id="deleteUserModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title fw-bold">⚠️ ยืนยันการลบผู้ใช้งาน</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="" id="deleteUserForm">
        <input type="hidden" name="action" value="delete_user">
        <input type="hidden" name="delete_user_id" id="deleteUserId">
        <div class="modal-body p-4">
          <p class="text-danger fw-bold mb-2">คำเตือน: การลบนี้จะไม่สามารถย้อนกลับได้!</p>
          <p class="text-muted small mb-3">
            คุณกำลังจะลบบัญชี: <strong id="deleteTargetUsername" class="text-dark fs-6"></strong> 
            (<span id="deleteTargetRole" class="badge bg-secondary"></span>)
          </p>

          <div class="alert alert-light border small text-secondary mb-3">
            เพื่อความปลอดภัย กรุณาพิมพ์ชื่อผู้ใช้ 
            <strong id="confirmTextPrompt" class="text-danger"></strong> ลงในช่องด้านล่าง
          </div>

          <div class="mb-3">
            <label class="form-label fw-bold small">พิมพ์ชื่อผู้ใช้ให้ถูกต้อง:</label>
            <input type="text" id="confirmDeleteInput" class="form-control" placeholder="พิมพ์ชื่อผู้ใช้ที่นี่..." autocomplete="off">
          </div>

          <div id="adminAuthSection" class="border-top pt-3 mt-3 d-none">
            <div class="alert alert-danger py-2 small mb-2">
              🔒 <strong>ความปลอดภัยระดับสูง:</strong> เนื่องจากบัญชีนี้เป็น <strong>Admin</strong> กรุณากรอกรหัสผ่านของคุณเพื่อยืนยันสิทธิ์การลบ
            </div>
            <div class="mb-2">
              <label for="adminAuthPassInput" class="form-label fw-bold small">รหัสผ่านของคุณ (ผู้ดำเนินการ):</label>
              <input type="password" name="admin_auth_pass" id="adminAuthPassInput" class="form-control" placeholder="กรอกรหัสผ่านของคุณ...">
            </div>
          </div>

        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
          <button type="submit" class="btn btn-danger btn-sm fw-bold" id="btnConfirmDelete" disabled>
            ยืนยันการลบบัญชี
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal 3: ยืนยันสิทธิ์แอดมินก่อนดูข้อมูลลับ -->
<div class="modal fade" id="adminVerifyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title">🔒 ยืนยันสิทธิ์ผู้ดูแลระบบ</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        <p class="text-muted small mb-3">
          บัญชีนี้เป็นระดับ <strong>Admin</strong> เพื่อความปลอดภัย กรุณากรอกรหัสผ่านของคุณเพื่อยืนยันก่อนเปิดดูข้อมูล
        </p>
        <div id="verifyAlert" class="alert alert-danger py-2 small d-none"></div>
        <div class="mb-3">
          <label for="adminVerifyPass" class="form-label fw-bold small">รหัสผ่านของคุณ:</label>
          <input type="password" id="adminVerifyPass" class="form-control" placeholder="กรอกรหัสผ่านบัญชีของคุณ..." autofocus>
        </div>
      </div>
      <div class="modal-footer bg-light">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary btn-sm" id="btnConfirmVerify">ยืนยัน</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal 4: Popup แจ้งเตือนผลการบันทึก (เปลี่ยนรหัสผ่าน / อีเมล / ลบสำเร็จ) -->
<div class="modal fade" id="resultStatusModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content border-0 shadow-lg text-center">
      <div class="modal-body p-4">
        <div id="resultStatusIcon" class="status-popup-icon bg-success bg-opacity-10 text-success mb-3">✅</div>
        <h5 class="fw-bold text-dark mb-2" id="resultStatusTitle">ดำเนินการสำเร็จ</h5>
        <p class="text-muted small mb-4" id="resultStatusMessage"></p>
        <button type="button" class="btn btn-success w-100 fw-bold" data-bs-dismiss="modal">ตกลง</button>
      </div>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// 0. แสดง Popup แจ้งเตือนอัตโนมัติเมื่อเปลี่ยนรหัสผ่าน / อีเมล / ลบบัญชีสำเร็จ
document.addEventListener('DOMContentLoaded', function () {
  const statusMsg = <?= json_encode($msg) ?>;
  const errMsg    = <?= json_encode($err) ?>;

  if (
    statusMsg === 'pass_updated' ||
    statusMsg === 'email_pending_otp' ||
    statusMsg === 'otp_resent' ||
    statusMsg === 'email_removed' ||
    statusMsg === 'deleted' ||
    errMsg !== ''
  ) {
    const popupEl    = document.getElementById('resultStatusModal');
    const iconEl     = document.getElementById('resultStatusIcon');
    const titleEl    = document.getElementById('resultStatusTitle');
    const msgEl      = document.getElementById('resultStatusMessage');
    const confirmBtn = popupEl.querySelector('button');

    if (errMsg !== '') {
      iconEl.className = 'status-popup-icon bg-danger bg-opacity-10 text-danger mb-3';
      iconEl.textContent = '❌';
      titleEl.textContent = 'เกิดข้อผิดพลาด';
      msgEl.textContent = errMsg;
      confirmBtn.className = 'btn btn-danger w-100 fw-bold';
    } else if (statusMsg === 'pass_updated') {
      iconEl.className = 'status-popup-icon bg-success bg-opacity-10 text-success mb-3';
      iconEl.textContent = '🔑';
      titleEl.textContent = 'เปลี่ยนรหัสผ่านแล้ว';
      msgEl.textContent = 'อัปเดตรหัสผ่านใหม่และเข้ารหัสความปลอดภัยเรียบร้อยแล้ว';
      confirmBtn.className = 'btn btn-success w-100 fw-bold';
    } else if (statusMsg === 'email_pending_otp') {
      iconEl.className = 'status-popup-icon bg-warning bg-opacity-10 text-warning mb-3';
      iconEl.textContent = '📩';
      titleEl.textContent = 'ส่งรหัส OTP ยืนยันอีเมลแล้ว';
      msgEl.textContent = 'บันทึกอีเมลใหม่เรียบร้อยแล้ว ระบบได้ส่งรหัส OTP 6 หลักไปยังอีเมลดังกล่าวเพื่อให้ยืนยันตัวตนก่อนใช้งาน';
      confirmBtn.className = 'btn btn-warning text-dark w-100 fw-bold';
    } else if (statusMsg === 'otp_resent') {
      iconEl.className = 'status-popup-icon bg-info bg-opacity-10 text-info mb-3';
      iconEl.textContent = '📨';
      titleEl.textContent = 'ส่งรหัส OTP ซ้ำแล้ว';
      msgEl.textContent = 'ส่งรหัสยืนยัน OTP 6 หลักใหม่ไปยังอีเมลของผู้ใช้งานเรียบร้อยแล้ว';
      confirmBtn.className = 'btn btn-info text-dark w-100 fw-bold';
    } else if (statusMsg === 'email_removed') {
      iconEl.className = 'status-popup-icon bg-success bg-opacity-10 text-success mb-3';
      iconEl.textContent = '📧';
      titleEl.textContent = 'ลบอีเมลแล้ว';
      msgEl.textContent = 'ลบข้อมูลอีเมลออกจากบัญชีผู้ใช้งานเรียบร้อยแล้ว';
      confirmBtn.className = 'btn btn-success w-100 fw-bold';
    } else if (statusMsg === 'deleted') {
      iconEl.className = 'status-popup-icon bg-success bg-opacity-10 text-success mb-3';
      iconEl.textContent = '🗑️';
      titleEl.textContent = 'ลบบัญชีเรียบร้อยแล้ว';
      msgEl.textContent = 'ลบข้อมูลผู้ใช้งานออกจากระบบเรียบร้อยแล้ว';
      confirmBtn.className = 'btn btn-success w-100 fw-bold';
    }

    const resultModal = new bootstrap.Modal(popupEl);
    resultModal.show();

    if (window.history && window.history.replaceState) {
      const url = new URL(window.location.href);
      url.searchParams.delete('msg');
      window.history.replaceState({}, document.title, url.toString());
    }
  }
});

// 1A. จัดการ Modal แก้ไขอีเมล (ไม่แสดงอีเมลเดิมในช่องกรอก และบังคับส่ง OTP ยืนยันอีเมลใหม่ทุกครั้ง)
const editEmailModal = document.getElementById('editEmailModal');
if (editEmailModal) {
  editEmailModal.addEventListener('show.bs.modal', function (event) {
    const button   = event.relatedTarget;
    const userId   = button.getAttribute('data-userid');
    const username = button.getAttribute('data-username');
    const role     = button.getAttribute('data-role');

    document.getElementById('modalEmailUserId').value = userId;
    document.getElementById('modalEmailUsername').textContent = username;
    document.getElementById('modalEmailRoleBadge').textContent = role;

    const emailInput  = document.getElementById('new_email');
    const authSec     = document.getElementById('adminEmailAuthSection');
    const authInput   = document.getElementById('adminEmailAuthPassInput');

    emailInput.value = '';
    authInput.value  = '';

    if (role === 'admin') {
      authSec.classList.remove('d-none');
      authInput.required = true;
    } else {
      authSec.classList.add('d-none');
      authInput.required = false;
    }
  });
}

// 1B. จัดการ Modal เปลี่ยนรหัสผ่าน
let isOldPassVerified = false;
let currentPassTargetRole = 'customer';

function setNewPasswordFieldsLocked(locked) {
  const wrapper    = document.getElementById('newPassFieldsWrapper');
  const newPass    = document.getElementById('new_password');
  const confPass   = document.getElementById('confirm_password');
  const adminInput = document.getElementById('adminPassAuthPassInput');
  const submitBtn  = document.getElementById('btnSubmitPassword');

  if (locked) {
    wrapper.classList.add('opacity-50');
    newPass.disabled    = true;
    confPass.disabled   = true;
    adminInput.disabled = true;
    submitBtn.disabled  = true;
    newPass.placeholder = 'ยืนยันรหัสผ่านเดิมด้านบนก่อน...';
  } else {
    wrapper.classList.remove('opacity-50');
    newPass.disabled    = false;
    confPass.disabled   = false;
    adminInput.disabled = (currentPassTargetRole !== 'admin');
    submitBtn.disabled  = false;
    newPass.placeholder = 'กรอกรหัสผ่านใหม่ (อย่างน้อย 5 ตัวอักษร)...';
    newPass.focus();
  }
}

const editPasswordModal = document.getElementById('editPasswordModal');
if (editPasswordModal) {
  editPasswordModal.addEventListener('show.bs.modal', function (event) {
    const button   = event.relatedTarget;
    const userId   = button.getAttribute('data-userid');
    const username = button.getAttribute('data-username');
    const role     = button.getAttribute('data-role') || 'customer';
    const isLegacy = button.getAttribute('data-legacy') === '1';

    currentPassTargetRole = role;

    document.getElementById('modalPassUserId').value = userId;
    document.getElementById('modalPassUsername').textContent = username;
    document.getElementById('modalPassRoleBadge').textContent = role;

    const oldPassWrapper = document.getElementById('oldPassSectionWrapper');
    const legacyNotice   = document.getElementById('legacyBcryptNotice');
    const oldPassInput   = document.getElementById('old_password');
    const oldPassStatus  = document.getElementById('oldPassStatusText');
    const verifyBtn      = document.getElementById('btnVerifyOldPass');
    const alertBox       = document.getElementById('passwordModalAlert');
    const newPassLabel   = document.getElementById('newPassLabel');
    const confPassLabel  = document.getElementById('confirmPassLabel');

    oldPassInput.value = '';
    oldPassInput.readOnly = false;
    verifyBtn.disabled = false;
    verifyBtn.textContent = 'ตรวจสอบ';
    verifyBtn.className = 'btn btn-outline-primary fw-semibold';
    oldPassStatus.className = 'form-text small text-muted';
    oldPassStatus.textContent = 'กรอกรหัสผ่านเดิมแล้วกด "ตรวจสอบ" เพื่อปลดล็อกช่องรหัสผ่านใหม่';
    alertBox.classList.add('d-none');

    document.getElementById('new_password').value = '';
    document.getElementById('confirm_password').value = '';

    const authSec   = document.getElementById('adminPassAuthSection');
    const authInput = document.getElementById('adminPassAuthPassInput');
    authInput.value = '';

    if (role === 'admin') {
      authSec.classList.remove('d-none');
      authInput.required = true;
    } else {
      authSec.classList.add('d-none');
      authInput.required = false;
    }

    if (isLegacy) {
      isOldPassVerified = true;
      oldPassWrapper.classList.add('d-none');
      oldPassInput.required = false;
      legacyNotice.classList.remove('d-none');
      newPassLabel.textContent  = '1. รหัสผ่านใหม่ (อย่างน้อย 5 ตัวอักษร):';
      confPassLabel.textContent = '2. ยืนยันรหัสผ่านใหม่อีกครั้ง:';
      setNewPasswordFieldsLocked(false);
    } else {
      isOldPassVerified = false;
      oldPassWrapper.classList.remove('d-none');
      oldPassInput.required = true;
      legacyNotice.classList.add('d-none');
      newPassLabel.textContent  = '2. รหัสผ่านใหม่ (อย่างน้อย 5 ตัวอักษร):';
      confPassLabel.textContent = '3. ยืนยันรหัสผ่านใหม่อีกครั้ง:';
      setNewPasswordFieldsLocked(true);
    }
  });
}

document.getElementById('btnVerifyOldPass').addEventListener('click', function () {
  const targetId      = document.getElementById('modalPassUserId').value;
  const oldPass       = document.getElementById('old_password').value;
  const oldPassStatus = document.getElementById('oldPassStatusText');
  const alertBox      = document.getElementById('passwordModalAlert');
  const verifyBtn     = this;

  if (!oldPass) {
    alertBox.textContent = '⚠️ กรุณากรอกรหัสผ่านเดิมก่อนกดตรวจสอบ';
    alertBox.classList.remove('d-none');
    return;
  }

  alertBox.classList.add('d-none');
  verifyBtn.disabled = true;
  verifyBtn.textContent = 'กำลังตรวจ...';

  const formData = new FormData();
  formData.append('action', 'verify_old_password');
  formData.append('target_user_id', targetId);
  formData.append('old_password', oldPass);

  fetch('manage_users.php', {
    method: 'POST',
    body: formData
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      isOldPassVerified = true;
      document.getElementById('old_password').readOnly = true;
      verifyBtn.textContent = '✅ ผ่าน';
      verifyBtn.className = 'btn btn-success fw-semibold';
      oldPassStatus.className = 'form-text small text-success fw-semibold';
      oldPassStatus.textContent = '✅ ยืนยันรหัสผ่านเดิมถูกต้อง สามารถตั้งรหัสผ่านใหม่ด้านล่างได้แล้ว';
      setNewPasswordFieldsLocked(false);
    } else {
      isOldPassVerified = false;
      verifyBtn.disabled = false;
      verifyBtn.textContent = 'ตรวจสอบ';
      oldPassStatus.className = 'form-text small text-danger fw-semibold';
      oldPassStatus.textContent = '❌ รหัสผ่านเดิมไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
      setNewPasswordFieldsLocked(true);
    }
  })
  .catch(() => {
    verifyBtn.disabled = false;
    verifyBtn.textContent = 'ตรวจสอบ';
    alertBox.textContent = 'เกิดข้อผิดพลาดในการเชื่อมต่อเพื่อตรวจสอบรหัสผ่าน';
    alertBox.classList.remove('d-none');
  });
});

document.getElementById('old_password').addEventListener('keydown', function (e) {
  if (e.key === 'Enter' && !isOldPassVerified) {
    e.preventDefault();
    document.getElementById('btnVerifyOldPass').click();
  }
});

document.getElementById('passwordForm').addEventListener('submit', function (e) {
  const p1 = document.getElementById('new_password').value;
  const p2 = document.getElementById('confirm_password').value;
  const alertBox = document.getElementById('passwordModalAlert');

  if (!isOldPassVerified) {
    e.preventDefault();
    alertBox.textContent = '⚠️ กรุณายืนยันรหัสผ่านเดิมให้ถูกต้องก่อนบันทึก';
    alertBox.classList.remove('d-none');
    return;
  }

  if (p1 !== p2) {
    e.preventDefault();
    alertBox.textContent = '⚠️ รหัสผ่านใหม่ทั้งสองช่องไม่ตรงกัน';
    alertBox.classList.remove('d-none');
  } else {
    alertBox.classList.add('d-none');
  }
});

// 2. จัดการ Modal ลบผู้ใช้
let targetUsernameToDelete = '';
let targetRoleToDelete = '';
const deleteUserModal = document.getElementById('deleteUserModal');

if (deleteUserModal) {
  deleteUserModal.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    const userId = button.getAttribute('data-userid');
    const username = button.getAttribute('data-username');
    const role = button.getAttribute('data-role');

    targetUsernameToDelete = username;
    targetRoleToDelete = role;

    document.getElementById('deleteUserId').value = userId;
    document.getElementById('deleteTargetUsername').textContent = username;
    document.getElementById('confirmTextPrompt').textContent = `"${username}"`;
    document.getElementById('deleteTargetRole').textContent = role;
    
    const input = document.getElementById('confirmDeleteInput');
    input.value = '';

    const authSection = document.getElementById('adminAuthSection');
    const authPassInput = document.getElementById('adminAuthPassInput');
    authPassInput.value = '';

    if (role === 'admin') {
      authSection.classList.remove('d-none');
      authPassInput.required = true;
    } else {
      authSection.classList.add('d-none');
      authPassInput.required = false;
    }

    checkDeleteValidation();
  });
}

function checkDeleteValidation() {
  const nameInput = document.getElementById('confirmDeleteInput').value.trim();
  const authPassInput = document.getElementById('adminAuthPassInput').value.trim();
  const btn = document.getElementById('btnConfirmDelete');

  const isNameMatched = (nameInput === targetUsernameToDelete);

  if (targetRoleToDelete === 'admin') {
    btn.disabled = !(isNameMatched && authPassInput.length > 0);
  } else {
    btn.disabled = !isNameMatched;
  }
}

document.getElementById('confirmDeleteInput').addEventListener('input', checkDeleteValidation);
document.getElementById('adminAuthPassInput').addEventListener('input', checkDeleteValidation);

// 3. จัดการเปิด/ปิด ดูข้อมูลลับ
let currentTargetBtn = null;
const verifyModalEl = document.getElementById('adminVerifyModal');
const verifyModal = new bootstrap.Modal(verifyModalEl);

function handleSecretView(btn) {
  const targetId = btn.getAttribute('data-target-id');
  const role = btn.getAttribute('data-role');
  const textEl = document.getElementById(targetId);
  if (!textEl) return;

  if (btn.classList.contains('active-show')) {
    textEl.textContent = '••••••••';
    btn.textContent = '👁️ ดู';
    btn.classList.remove('active-show', 'btn-secondary');
    btn.classList.add('btn-outline-secondary');
    return;
  }

  if (role === 'admin') {
    currentTargetBtn = btn;
    document.getElementById('adminVerifyPass').value = '';
    document.getElementById('verifyAlert').classList.add('d-none');
    verifyModal.show();
  } else {
    revealSecret(btn);
  }
}

function revealSecret(btn) {
  const targetId = btn.getAttribute('data-target-id');
  const secretVal = btn.getAttribute('data-secret');
  const textEl = document.getElementById(targetId);
  if (!textEl) return;

  textEl.textContent = secretVal;
  btn.textContent = '🙈 ซ่อน';
  btn.classList.remove('btn-outline-secondary');
  btn.classList.add('active-show', 'btn-secondary');
}

document.getElementById('btnConfirmVerify').addEventListener('click', function () {
  const adminPass = document.getElementById('adminVerifyPass').value.trim();
  const alertBox = document.getElementById('verifyAlert');

  if (!adminPass) {
    alertBox.textContent = 'กรุณากรอกรหัสผ่านเพื่อยืนยัน';
    alertBox.classList.remove('d-none');
    return;
  }

  const formData = new FormData();
  formData.append('action', 'verify_admin');
  formData.append('admin_password', adminPass);

  fetch('manage_users.php', {
    method: 'POST',
    body: formData
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      verifyModal.hide();
      if (currentTargetBtn) {
        revealSecret(currentTargetBtn);
      }
    } else {
      alertBox.textContent = 'รหัสผ่านของคุณไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
      alertBox.classList.remove('d-none');
    }
  })
  .catch(() => {
    alertBox.textContent = 'เกิดข้อผิดพลาดในการตรวจสอบ';
    alertBox.classList.remove('d-none');
  });
});

document.getElementById('adminVerifyPass').addEventListener('keydown', function (e) {
  if (e.key === 'Enter') {
    e.preventDefault();
    document.getElementById('btnConfirmVerify').click();
  }
});
</script>

</body>
</html>