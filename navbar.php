<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename($_SERVER['PHP_SELF']);

// ดึงชื่อร้านและโลโก้จากตาราง store_settings
$nav_store_name = 'AirStore';
$nav_logo = '';
if (isset($conn) && $conn instanceof mysqli) {
    $res_nav = @$conn->query("SELECT store_name, logo FROM store_settings WHERE id = 1");
    if ($res_nav && $res_nav->num_rows > 0) {
        $row_nav = $res_nav->fetch_assoc();
        $nav_store_name = !empty($row_nav['store_name']) ? $row_nav['store_name'] : 'AirStore';
        $nav_logo = $row_nav['logo'] ?? '';
    }
}

// คำนวณจำนวนสินค้าในตะกร้าจากตาราง cart ในฐานข้อมูล MySQL โดยตรง
$nav_cart_count = 0;
if (isset($_SESSION['user_id']) && isset($conn) && $conn instanceof mysqli) {
    $uid_nav = (int)$_SESSION['user_id'];
    $qty_col = 'quantity';
    $col_chk = @$conn->query("SHOW COLUMNS FROM cart LIKE 'qty'");
    if ($col_chk && $col_chk->num_rows > 0) {
        $qty_col = 'qty';
    }

    $res_c = @$conn->query("SELECT COALESCE(SUM($qty_col), 0) AS total_qty FROM cart WHERE user_id = $uid_nav");
    if ($res_c && $row_c = $res_c->fetch_assoc()) {
        $nav_cart_count = (int)$row_c['total_qty'];
    }
}

// นับตัวเลขแจ้งเตือนสำหรับเมนู Admin บนหน้าบ้าน
$front_pending_orders = 0;
$front_low_stock      = 0;
$front_unread_msgs    = 0;
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin' && isset($conn) && $conn instanceof mysqli) {
    $r1 = @$conn->query("SELECT COUNT(*) AS c FROM orders WHERE status = 'รอตรวจสอบ'");
    if ($r1) $front_pending_orders = (int)($r1->fetch_assoc()['c'] ?? 0);

    $r2 = @$conn->query("SELECT COUNT(*) AS c FROM products WHERE stock <= 5");
    if ($r2) $front_low_stock = (int)($r2->fetch_assoc()['c'] ?? 0);

    $chk_m = @$conn->query("SHOW TABLES LIKE 'contact_messages'");
    if ($chk_m && $chk_m->num_rows > 0) {
        $r3 = @$conn->query("SELECT COUNT(*) AS c FROM contact_messages WHERE status = 'unread'");
        if ($r3) $front_unread_msgs = (int)($r3->fetch_assoc()['c'] ?? 0);
    }
}
$front_admin_alerts = $front_pending_orders + $front_low_stock + $front_unread_msgs;
?>
<!-- โหลดธีมกลาง Modern UI -->
<link rel="stylesheet" href="assets/css/theme.css?v=<?= time() ?>">
<script>
  if (localStorage.getItem('airstore_theme') === 'dark') {
    document.documentElement.setAttribute('data-theme', 'dark');
  }
</script>

<!-- ตั้งค่าโลโก้บนแท็บเบราว์เซอร์ (Favicon) -->
<?php if (!empty($nav_logo) && file_exists($nav_logo)): ?>
  <link rel="icon" href="<?= htmlspecialchars($nav_logo) ?>?v=<?= time() ?>">
<?php else: ?>
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>❄️</text></svg>">
<?php endif; ?>

<style>
  /* เอฟเฟกต์ตัววัตถุที่ลอยเข้าตะกร้า */
  .fly-to-cart-item {
    position: fixed;
    z-index: 9999;
    pointer-events: none;
    border-radius: 14px;
    box-shadow: 0 10px 25px rgba(13, 110, 253, 0.35);
    object-fit: cover;
    transition: all 0.75s cubic-bezier(0.22, 1, 0.36, 1);
  }

  /* เอฟเฟกต์ปุ่มตะกร้าสั่น + เด้งรับเมื่อสินค้าลอยมาถึง */
  @keyframes cartBounce {
    0%   { transform: scale(1); }
    30%  { transform: scale(1.28) rotate(-8deg); color: #38bdf8 !important; }
    60%  { transform: scale(0.95) rotate(6deg); }
    100% { transform: scale(1) rotate(0deg); }
  }
  .cart-arrived-anim {
    animation: cartBounce 0.55s ease;
  }
</style>

<nav class="navbar navbar-expand-xl navbar-dark navbar-airstore sticky-top shadow-sm" style="z-index: 1050;">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2 text-nowrap me-3" href="index.php">
      <?php if (!empty($nav_logo) && file_exists($nav_logo)): ?>
        <img src="<?= htmlspecialchars($nav_logo) ?>" alt="Logo" height="32" class="rounded-2 bg-white p-1">
      <?php else: ?>
        <i class="bi bi-snow2 text-info" style="-webkit-text-fill-color: initial;"></i>
      <?php endif; ?>
      <span><?= htmlspecialchars($nav_store_name) ?></span>
    </a>

    <button class="navbar-toggler border-0" type="button" onclick="document.getElementById('mainNavbarNav').classList.toggle('show')">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNavbarNav">
      <ul class="navbar-nav me-auto mb-2 mb-xl-0 gap-1" style="font-size: 0.92rem;">
        <li class="nav-item">
          <a class="nav-link text-nowrap px-2 <?= $current_page === 'index.php' ? 'active' : '' ?>" href="index.php">
            <i class="bi bi-house-door me-1"></i>หน้าแรก
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link text-nowrap px-2 <?= in_array($current_page, ['product.php', 'product_detail.php']) ? 'active' : '' ?>" href="product.php">
            <i class="bi bi-grid me-1"></i>สินค้าทั้งหมด
          </a>
        </li>

        <?php if (isset($_SESSION['user_id'])): ?>
          <li class="nav-item">
            <a id="navCartLink" class="nav-link text-nowrap px-2 <?= $current_page === 'cart.php' ? 'active' : '' ?>" href="cart.php">
              <i class="bi bi-cart3 me-1"></i>ตะกร้า
              <span id="navCartBadge" class="badge rounded-pill bg-info text-dark ms-1 <?= $nav_cart_count > 0 ? '' : 'd-none' ?>" style="font-size: 0.72rem;">
                <?= $nav_cart_count ?>
              </span>
            </a>
          </li>
          <li class="nav-item">
            <a class="nav-link text-nowrap px-2 <?= in_array($current_page, ['my_orders.php', 'order_detail.php', 'upload_payment.php']) ? 'active' : '' ?>" href="my_orders.php">
              <i class="bi bi-box-seam me-1"></i>คำสั่งซื้อ
            </a>
          </li>
        <?php endif; ?>

        <li class="nav-item">
          <a class="nav-link text-nowrap px-2 <?= $current_page === 'contact.php' ? 'active' : '' ?>" href="contact.php">
            <i class="bi bi-chat-dots me-1"></i>ติดต่อเรา
          </a>
        </li>

        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
          <li class="nav-item dropdown position-relative" id="frontAdminDropdownWrapper">
            <button type="button"
                    class="nav-link dropdown-toggle text-warning fw-semibold text-nowrap px-2 bg-transparent border-0 d-inline-flex align-items-center"
                    id="frontAdminNavBtn"
                    aria-expanded="false">
              <i class="bi bi-gear-fill me-1"></i>จัดการระบบ
              <?php if ($front_admin_alerts > 0): ?>
                <span class="badge rounded-pill bg-danger ms-1"><?= $front_admin_alerts ?></span>
              <?php endif; ?>
            </button>
            <ul class="dropdown-menu shadow-lg border-0 rounded-3 mt-2" id="frontAdminNavMenu" style="z-index: 1060; min-width: 235px;">
              <li>
                <a class="dropdown-item py-2" href="admin/dashboard.php">
                  <i class="bi bi-speedometer2 me-2 text-primary"></i>หน้าหลัก Admin
                </a>
              </li>
              <li>
                <a class="dropdown-item d-flex justify-content-between align-items-center py-2" href="admin/manage_products.php">
                  <span><i class="bi bi-snow2 me-2 text-info"></i>จัดการสินค้า</span>
                  <?php if ($front_low_stock > 0): ?>
                    <span class="badge rounded-pill bg-warning text-dark"><?= $front_low_stock ?></span>
                  <?php endif; ?>
                </a>
              </li>
              <li>
                <a class="dropdown-item d-flex justify-content-between align-items-center py-2" href="admin/manage_orders.php">
                  <span><i class="bi bi-receipt me-2 text-success"></i>จัดการคำสั่งซื้อ</span>
                  <?php if ($front_pending_orders > 0): ?>
                    <span class="badge rounded-pill bg-danger"><?= $front_pending_orders ?></span>
                  <?php endif; ?>
                </a>
              </li>
              <li>
                <a class="dropdown-item d-flex justify-content-between align-items-center py-2" href="admin/messages.php">
                  <span><i class="bi bi-envelope-exclamation me-2 text-primary"></i>ข้อความลูกค้า</span>
                  <?php if ($front_unread_msgs > 0): ?>
                    <span class="badge rounded-pill bg-primary"><?= $front_unread_msgs ?></span>
                  <?php endif; ?>
                </a>
              </li>
              <li>
                <a class="dropdown-item py-2" href="admin/manage_users.php">
                  <i class="bi bi-people me-2 text-warning"></i>จัดการผู้ใช้งาน
                </a>
              </li>
              <li><hr class="dropdown-divider"></li>
              <li>
                <a class="dropdown-item py-2" href="admin/report_orders.php">
                  <i class="bi bi-graph-up-arrow me-2 text-danger"></i>รายงานยอดขาย
                </a>
              </li>
              <li>
                <a class="dropdown-item py-2" href="admin/store_settings.php">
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
            <a class="btn btn-outline-danger btn-sm text-light text-nowrap px-2" href="logout.php">
              <i class="bi bi-box-arrow-right me-1"></i>ออกจากระบบ
            </a>
          </li>
        <?php else: ?>
          <li class="nav-item">
            <a class="nav-link text-nowrap" href="login.php">เข้าสู่ระบบ</a>
          </li>
          <li class="nav-item">
            <a class="btn btn-primary btn-sm text-white text-nowrap px-3 py-2" href="register.php">สมัครสมาชิก</a>
          </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<script>
document.addEventListener('DOMContentLoaded', function () {
  applyThemeButtonState();

  const btn = document.getElementById('frontAdminNavBtn');
  const menu = document.getElementById('frontAdminNavMenu');
  const wrapper = document.getElementById('frontAdminDropdownWrapper');

  if (btn && menu) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      const isShown = menu.classList.toggle('show');
      btn.setAttribute('aria-expanded', isShown ? 'true' : 'false');
    });

    document.addEventListener('click', function (e) {
      if (wrapper && !wrapper.contains(e.target)) {
        menu.classList.remove('show');
        btn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  // ========================================================
  // ระบบแอนิเมชันลอยเข้าตะกร้า (Fly-to-Cart - ป้องกันการส่งซ้ำ)
  // ========================================================
  const cartNavLink = document.getElementById('navCartLink');
  if (cartNavLink) {
    let isAddingToCart = false;

    function playFlyToCart(sourceEl, addedQty = 1) {
      const cartRect = cartNavLink.getBoundingClientRect();
      const startRect = sourceEl
        ? sourceEl.getBoundingClientRect()
        : { left: window.innerWidth / 2, top: window.innerHeight / 2, width: 60, height: 60 };

      let flyer;
      if (sourceEl && sourceEl.tagName === 'IMG') {
        flyer = sourceEl.cloneNode(true);
        flyer.style.width = Math.min(startRect.width, 110) + 'px';
        flyer.style.height = Math.min(startRect.height, 110) + 'px';
      } else {
        flyer = document.createElement('div');
        flyer.textContent = '❄️';
        flyer.style.width = '48px';
        flyer.style.height = '48px';
        flyer.style.background = 'linear-gradient(135deg, #0d6efd, #0284c7)';
        flyer.style.color = '#fff';
        flyer.style.fontSize = '1.5rem';
        flyer.style.display = 'flex';
        flyer.style.alignItems = 'center';
        flyer.style.justifyContent = 'center';
      }

      flyer.className = 'fly-to-cart-item';
      flyer.style.left = (startRect.left + startRect.width / 2 - 30) + 'px';
      flyer.style.top = (startRect.top + startRect.height / 2 - 30) + 'px';
      flyer.style.opacity = '0.95';
      document.body.appendChild(flyer);

      // สั่งให้เคลื่อนที่โค้งไปยังเมนูตะกร้า
      requestAnimationFrame(() => {
        flyer.style.left = (cartRect.left + cartRect.width / 2 - 12) + 'px';
        flyer.style.top = (cartRect.top + cartRect.height / 2 - 12) + 'px';
        flyer.style.width = '24px';
        flyer.style.height = '24px';
        flyer.style.opacity = '0.25';
        flyer.style.transform = 'rotate(20deg) scale(0.4)';
      });

      // เมื่อลอยถึงตะกร้า: ลบตัวลอย + เด้งปุ่มตะกร้า + อัปเดตตัวเลข Badge เพียงครั้งเดียว
      setTimeout(() => {
        flyer.remove();
        cartNavLink.classList.remove('cart-arrived-anim');
        void cartNavLink.offsetWidth;
        cartNavLink.classList.add('cart-arrived-anim');

        const badge = document.getElementById('navCartBadge');
        if (badge) {
          const currentNum = parseInt(badge.textContent) || 0;
          badge.textContent = currentNum + addedQty;
          badge.classList.remove('d-none');
        }
      }, 750);
    }

    // 1. ดักจับฟอร์มกดปุ่ม "เพิ่มลงตะกร้า"
    document.querySelectorAll('form').forEach(form => {
      const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
      const isCartForm =
        (form.getAttribute('action') || '').includes('cart') ||
        (submitBtn && submitBtn.textContent.includes('ตะกร้า'));

      if (!isCartForm || form.dataset.flyBound === '1') return;
      form.dataset.flyBound = '1';

      form.addEventListener('submit', function (e) {
        e.preventDefault();
        e.stopImmediatePropagation();

        if (isAddingToCart) return;
        isAddingToCart = true;

        const container = form.closest('.card, .row, main') || document;
        const productImg = container.querySelector('img');
        const qtyInput = form.querySelector('input[name="quantity"], input[name="qty"], input[type="number"]');
        const addedQty = qtyInput ? Math.max(1, parseInt(qtyInput.value) || 1) : 1;

        playFlyToCart(productImg || submitBtn, addedQty);

        const formData = new FormData(form);
        if (submitBtn && submitBtn.name) {
          formData.append(submitBtn.name, submitBtn.value || '1');
        }

        fetch(form.getAttribute('action') || window.location.href, {
          method: (form.getAttribute('method') || 'POST').toUpperCase(),
          body: formData
        })
        .finally(() => {
          setTimeout(() => { isAddingToCart = false; }, 400);
        });
      });
    });

    // 2. กรณีลิงก์ <a href="...cart..."> กดเพิ่มลงตะกร้า
    document.querySelectorAll('a[href*="add_to_cart"], a[href*="cart.php?add"]').forEach(link => {
      if (link.dataset.flyBound === '1') return;
      link.dataset.flyBound = '1';

      link.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopImmediatePropagation();

        if (isAddingToCart) return;
        isAddingToCart = true;

        const container = link.closest('.card, .row, main') || document;
        const productImg = container.querySelector('img');
        playFlyToCart(productImg || link, 1);

        fetch(link.href)
          .finally(() => {
            setTimeout(() => { isAddingToCart = false; }, 400);
          });
      });
    });
  }
});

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