<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_admin_page = basename($_SERVER['PHP_SELF']);

// ดึงข้อมูลชื่อร้านและโลโก้จากตาราง store_settings
$admin_store_name = 'AirStore';
$admin_nav_logo = '';
if (isset($conn) && $conn instanceof mysqli) {
    $res_admin_nav = @$conn->query("SELECT store_name, logo FROM store_settings WHERE id = 1");
    if ($res_admin_nav && $res_admin_nav->num_rows > 0) {
        $row_admin_nav = $res_admin_nav->fetch_assoc();
        $admin_store_name = !empty($row_admin_nav['store_name']) ? $row_admin_nav['store_name'] : 'AirStore';
        $admin_nav_logo = $row_admin_nav['logo'] ?? '';
    }
}

// นับตัวเลขแจ้งเตือนสำหรับแถบเมนู Admin
$nav_pending_orders = 0;
$nav_low_stock      = 0;
$nav_unread_msgs    = 0;

if (isset($conn) && $conn instanceof mysqli && isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    $r1 = @$conn->query("SELECT COUNT(*) AS c FROM orders WHERE status = 'รอตรวจสอบ'");
    if ($r1) $nav_pending_orders = (int)($r1->fetch_assoc()['c'] ?? 0);

    $r2 = @$conn->query("SELECT COUNT(*) AS c FROM products WHERE stock <= 5");
    if ($r2) $nav_low_stock = (int)($r2->fetch_assoc()['c'] ?? 0);

    $chk_m = @$conn->query("SHOW TABLES LIKE 'contact_messages'");
    if ($chk_m && $chk_m->num_rows > 0) {
        $r3 = @$conn->query("SELECT COUNT(*) AS c FROM contact_messages WHERE status = 'unread'");
        if ($r3) $nav_unread_msgs = (int)($r3->fetch_assoc()['c'] ?? 0);
    }
}

$nav_admin_total_alerts = $nav_pending_orders + $nav_low_stock + $nav_unread_msgs;
?>
<!-- โหลดธีมกลาง Modern UI (เพิ่ม ?v=time() เพื่อป้องกันเบราว์เซอร์จำแคช CSS เก่า) -->
<link rel="stylesheet" href="../assets/css/theme.css?v=<?= time() ?>">
<script>
  // โหลดธีมที่บันทึกไว้ทันทีเพื่อป้องกันหน้าจอกระพริบ
  if (localStorage.getItem('airstore_theme') === 'dark') {
    document.documentElement.setAttribute('data-theme', 'dark');
  }
</script>

<!-- ตั้งค่าโลโก้บนแท็บเบราว์เซอร์ฝั่ง Admin (Favicon) -->
<?php if (!empty($admin_nav_logo) && file_exists('../' . $admin_nav_logo)): ?>
  <link rel="icon" href="../<?= htmlspecialchars($admin_nav_logo) ?>?v=<?= time() ?>">
<?php else: ?>
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>❄️</text></svg>">
<?php endif; ?>

<nav class="navbar navbar-expand-xl navbar-dark navbar-airstore sticky-top shadow-sm" style="z-index: 1050;">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2 text-nowrap me-3" href="../index.php">
      <?php if (!empty($admin_nav_logo) && file_exists('../' . $admin_nav_logo)): ?>
        <img src="../<?= htmlspecialchars($admin_nav_logo) ?>" alt="Logo" height="32" class="rounded-2 bg-white p-1">
      <?php else: ?>
        <i class="bi bi-snow2 text-info" style="-webkit-text-fill-color: initial;"></i>
      <?php endif; ?>
      <span><?= htmlspecialchars($admin_store_name) ?> <small class="fs-6 fw-normal opacity-75">Admin</small></span>
    </a>
    
    <button class="navbar-toggler border-0" type="button" onclick="document.getElementById('navbarNav').classList.toggle('show')">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav me-auto mb-2 mb-xl-0 gap-1" style="font-size: 0.92rem;">
        <li class="nav-item">
          <a class="nav-link text-nowrap px-2" href="../index.php">
            <i class="bi bi-house-door me-1"></i>หน้าแรก
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link text-nowrap px-2" href="../product.php">
            <i class="bi bi-grid me-1"></i>สินค้า
          </a>
        </li>

        <?php if (isset($_SESSION['user_id'])): ?>
          <li class="nav-item">
            <a class="nav-link text-nowrap px-2" href="../cart.php">
              <i class="bi bi-cart3 me-1"></i>ตะกร้า
            </a>
          </li>
          <li class="nav-item">
            <a class="nav-link text-nowrap px-2" href="../my_orders.php">
              <i class="bi bi-box-seam me-1"></i>คำสั่งซื้อ
            </a>
          </li>
        <?php endif; ?>

        <li class="nav-item">
          <a class="nav-link text-nowrap px-2" href="../contact.php">
            <i class="bi bi-chat-dots me-1"></i>ติดต่อเรา
          </a>
        </li>

        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
          <li class="nav-item dropdown position-relative" id="adminDropdownWrapper">
            <button type="button"
                    class="nav-link dropdown-toggle text-warning fw-semibold text-nowrap px-2 bg-transparent border-0 d-inline-flex align-items-center"
                    id="adminNavBtn"
                    aria-expanded="false">
              <i class="bi bi-gear-fill me-1"></i>จัดการระบบ
              <?php if ($nav_admin_total_alerts > 0): ?>
                <span class="badge rounded-pill bg-danger ms-1"><?= $nav_admin_total_alerts ?></span>
              <?php endif; ?>
            </button>
            <ul class="dropdown-menu shadow-lg border-0 rounded-3 mt-2" id="adminNavMenu" style="z-index: 1060; min-width: 235px;">
              <li>
                <a class="dropdown-item py-2 <?= $current_admin_page === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php">
                  <i class="bi bi-speedometer2 me-2 text-primary"></i>หน้าหลัก Admin
                </a>
              </li>
              <li>
                <a class="dropdown-item d-flex justify-content-between align-items-center py-2 <?= $current_admin_page === 'manage_products.php' ? 'active' : '' ?>" href="manage_products.php">
                  <span><i class="bi bi-snow2 me-2 text-info"></i>จัดการสินค้า</span>
                  <?php if ($nav_low_stock > 0): ?>
                    <span class="badge rounded-pill bg-warning text-dark"><?= $nav_low_stock ?></span>
                  <?php endif; ?>
                </a>
              </li>
              <li>
                <a class="dropdown-item d-flex justify-content-between align-items-center py-2 <?= $current_admin_page === 'manage_orders.php' ? 'active' : '' ?>" href="manage_orders.php">
                  <span><i class="bi bi-receipt me-2 text-success"></i>จัดการคำสั่งซื้อ</span>
                  <?php if ($nav_pending_orders > 0): ?>
                    <span class="badge rounded-pill bg-danger"><?= $nav_pending_orders ?></span>
                  <?php endif; ?>
                </a>
              </li>
              <li>
                <a class="dropdown-item d-flex justify-content-between align-items-center py-2 <?= $current_admin_page === 'messages.php' ? 'active' : '' ?>" href="messages.php">
                  <span><i class="bi bi-envelope-exclamation me-2 text-primary"></i>ข้อความลูกค้า</span>
                  <?php if ($nav_unread_msgs > 0): ?>
                    <span class="badge rounded-pill bg-primary"><?= $nav_unread_msgs ?></span>
                  <?php endif; ?>
                </a>
              </li>
              <li>
                <a class="dropdown-item py-2 <?= $current_admin_page === 'manage_users.php' ? 'active' : '' ?>" href="manage_users.php">
                  <i class="bi bi-people me-2 text-warning"></i>จัดการผู้ใช้งาน
                </a>
              </li>
              <li><hr class="dropdown-divider"></li>
              <li>
                <a class="dropdown-item py-2 <?= $current_admin_page === 'report_orders.php' ? 'active' : '' ?>" href="report_orders.php">
                  <i class="bi bi-graph-up-arrow me-2 text-danger"></i>รายงานยอดขาย
                </a>
              </li>
              <li>
                <a class="dropdown-item py-2 <?= $current_admin_page === 'store_settings.php' ? 'active' : '' ?>" href="store_settings.php">
                  <i class="bi bi-shop me-2 text-secondary"></i>ตั้งค่าร้านค้า
                </a>
              </li>
            </ul>
          </li>
        <?php endif; ?>
      </ul>

      <ul class="navbar-nav ms-auto mb-2 mb-xl-0 align-items-center gap-2">
        <!-- ปุ่มสลับธีม Light / Dark -->
        <li class="nav-item">
          <button type="button" id="themeToggleBtn" onclick="toggleSiteTheme()"
                  class="btn btn-sm btn-outline-light border-opacity-25 text-nowrap px-2 py-1"
                  title="สลับโหมดสว่าง / โหมดมืด">
            <i class="bi bi-moon-stars-fill text-info me-1"></i>มืด
          </button>
        </li>

        <?php if (isset($_SESSION['user_id'])): ?>
          <li class="nav-item">
            <?php
              $iconHtml = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin')
                ? '<i class="bi bi-shield-fill-check text-warning me-1"></i>'
                : '<i class="bi bi-person-circle text-info me-1"></i>';
              $username = htmlspecialchars($_SESSION['username'] ?? 'ผู้ใช้');
            ?>
            <span class="badge bg-white bg-opacity-10 text-light border border-light border-opacity-25 px-2 py-2 fw-normal text-nowrap" style="font-size: 0.85rem;">
              <?= $iconHtml ?><?= $username ?>
            </span>
          </li>
          <li class="nav-item">
            <a class="btn btn-outline-danger btn-sm text-light text-nowrap px-2" href="../logout.php">
              <i class="bi bi-box-arrow-right me-1"></i>ออกจากระบบ
            </a>
          </li>
        <?php else: ?>
          <li class="nav-item">
            <a class="nav-link text-nowrap" href="../login.php">เข้าสู่ระบบ</a>
          </li>
          <li class="nav-item">
            <a class="btn btn-primary btn-sm text-white text-nowrap px-3 py-2" href="../register.php">สมัครสมาชิก</a>
          </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<script>
document.addEventListener('DOMContentLoaded', function () {
  applyThemeButtonState();

  const adminBtn = document.getElementById('adminNavBtn');
  const adminMenu = document.getElementById('adminNavMenu');
  const adminWrapper = document.getElementById('adminDropdownWrapper');

  if (adminBtn && adminMenu) {
    adminBtn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      const isShown = adminMenu.classList.toggle('show');
      adminBtn.setAttribute('aria-expanded', isShown ? 'true' : 'false');
    });

    document.addEventListener('click', function (e) {
      if (adminWrapper && !adminWrapper.contains(e.target)) {
        adminMenu.classList.remove('show');
        adminBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }
});

// ฟังก์ชันอัปเดตข้อความปุ่มและสลับธีม Light / Dark
function applyThemeButtonState() {
  const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
  const btn = document.getElementById('themeToggleBtn');
  if (btn) {
    btn.innerHTML = isDark
      ? '<i class="bi bi-sun-fill text-warning me-1"></i>สว่าง'
      : '<i class="bi bi-moon-stars-fill text-info me-1"></i>มืด';
  }
}

function toggleSiteTheme() {
  const html = document.documentElement;
  if (html.getAttribute('data-theme') === 'dark') {
    html.removeAttribute('data-theme');
    localStorage.setItem('airstore_theme', 'light');
  } else {
    html.setAttribute('data-theme', 'dark');
    localStorage.setItem('airstore_theme', 'dark');
  }
  applyThemeButtonState();
}
</script>