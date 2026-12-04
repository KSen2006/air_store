<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
include 'includes/db.php';

// API อัปเดตจำนวนสินค้าในตะกร้าแบบ AJAX (+ / -)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_qty') {
    header('Content-Type: application/json');
    $p_id  = (int)($_POST['product_id'] ?? 0);
    $delta = (int)($_POST['delta'] ?? 0);

    if ($p_id <= 0 || !isset($_SESSION['cart'][$p_id])) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบสินค้าในตะกร้า']);
        exit();
    }

    // ตรวจสอบราคาและสต็อกสินค้าล่าสุดจากฐานข้อมูล
    $stmt_chk = $conn->prepare("SELECT price, stock FROM products WHERE id = ?");
    $stmt_chk->bind_param("i", $p_id);
    $stmt_chk->execute();
    $prod = $stmt_chk->get_result()->fetch_assoc();
    $stmt_chk->close();

    if (!$prod) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลสินค้าในระบบ']);
        exit();
    }

    $current_qty = (int)($_SESSION['cart'][$p_id]['quantity'] ?? 1);
    $max_stock   = max(1, (int)$prod['stock']);
    $new_qty     = $current_qty + $delta;

    if ($new_qty < 1) {
        $new_qty = 1;
    } elseif ($new_qty > $max_stock) {
        echo json_encode([
            'success' => false,
            'message' => "สินค้าคงเหลือในสต็อกสูงสุด {$max_stock} ชิ้น"
        ]);
        exit();
    }

    $_SESSION['cart'][$p_id]['quantity'] = $new_qty;
    $subtotal = (float)$prod['price'] * $new_qty;

    // คำนวณจำนวนสินค้าทั้งหมดในตะกร้าเพื่ออัปเดตตัวเลขบน Navbar
    $total_cart_items = 0;
    foreach ($_SESSION['cart'] as $item) {
        $total_cart_items += (int)($item['quantity'] ?? 1);
    }

    echo json_encode([
        'success'          => true,
        'new_qty'          => $new_qty,
        'max_stock'        => $max_stock,
        'subtotal'         => $subtotal,
        'subtotal_fmt'     => number_format($subtotal, 2),
        'total_cart_items' => $total_cart_items
    ]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>ตะกร้าสินค้า - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      display: flex;
      flex-direction: column;
      min-height: 100vh;
      background-color: #f8f9fa;
    }
    main {
      flex: 1;
    }
    .cart-card {
      border: none;
      border-radius: 12px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
      background-color: #ffffff;
    }
    .product-thumb {
      width: 70px;
      height: 70px;
      object-fit: contain;
      background-color: #fff;
      padding: 4px;
      border-radius: 8px;
    }
    .table thead th {
      background-color: #212529;
      color: #ffffff;
      font-weight: 600;
      border: none;
    }
    .qty-control-group {
      display: inline-flex;
      align-items: center;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
      overflow: hidden;
      background: #f8fafc;
    }
    .qty-btn {
      width: 32px;
      height: 32px;
      border: none;
      background: transparent;
      font-weight: 700;
      font-size: 1.05rem;
      color: #0f172a;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      transition: background-color 0.15s, color 0.15s;
    }
    .qty-btn:hover:not(:disabled) {
      background-color: #0d6efd;
      color: #ffffff;
    }
    .qty-btn:disabled {
      opacity: 0.35;
      cursor: not-allowed;
    }
    .qty-value-box {
      min-width: 38px;
      text-align: center;
      font-weight: 700;
      font-size: 0.95rem;
      color: #0f172a;
      background: #ffffff;
      padding: 4px 6px;
      border-left: 1px solid #e2e8f0;
      border-right: 1px solid #e2e8f0;
    }
    [data-theme="dark"] .qty-control-group {
      background: #1e293b;
      border-color: #475569;
    }
    [data-theme="dark"] .qty-btn {
      color: #f8fafc;
    }
    [data-theme="dark"] .qty-value-box {
      background: #0f172a;
      color: #f8fafc;
      border-color: #334155;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-5">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="fw-bold mb-0">🛒 ตะกร้าสินค้า</h2>
    <a href="product.php" class="btn btn-outline-primary btn-sm">← เลือกซื้อสินค้าเพิ่ม</a>
  </div>

  <?php if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])): ?>
    <div class="card cart-card text-center p-5">
      <div class="display-3 text-muted mb-3">🛒</div>
      <h4 class="fw-bold text-dark mb-2">ตะกร้าของคุณว่างเปล่า</h4>
      <p class="text-muted mb-4">ยังไม่มีสินค้าในตะกร้า เลือกชมเครื่องปรับอากาศรุ่นต่างๆ ได้ทันที</p>
      <div>
        <a href="product.php" class="btn btn-primary px-4 py-2">เลือกซื้อสินค้าตอนนี้</a>
      </div>
    </div>
  <?php else: ?>

    <form id="cartForm" action="checkout.php" method="POST">
      <div class="card cart-card p-4 mb-4">
        
        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="selectAllCheckbox" checked>
            <label class="form-check-label fw-bold text-secondary" for="selectAllCheckbox">
              เลือกสินค้าทั้งหมด
            </label>
          </div>
          <a href="clear_cart.php" class="btn btn-outline-danger btn-sm" onclick="return confirm('คุณแน่ใจว่าต้องการล้างตะกร้าทั้งหมด?')">
            ล้างตะกร้าทั้งหมด
          </a>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="text-center">
              <tr>
                <th style="width: 50px;">เลือก</th>
                <th style="width: 100px;">รูปภาพ</th>
                <th class="text-start">สินค้า</th>
                <th style="width: 140px;">ราคา/หน่วย</th>
                <th style="width: 155px;">จำนวน</th>
                <th style="width: 150px;">ราคารวม</th>
                <th style="width: 90px;">จัดการ</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $stmt = $conn->prepare("SELECT id, name, brand, btu, price, stock, image FROM products WHERE id = ?");
              foreach ($_SESSION['cart'] as $product_id => $cart_item):
                  $p_id = (int) $product_id;
                  $qty = (int) $cart_item['quantity'];

                  $stmt->bind_param("i", $p_id);
                  $stmt->execute();
                  $res = $stmt->get_result();

                  if ($res && $res->num_rows > 0):
                      $product = $res->fetch_assoc();
                      $max_stock = max(1, (int)$product['stock']);
                      $subtotal = $product['price'] * $qty;
                      $img_src = !empty($product['image']) ? htmlspecialchars($product['image']) : 'images/no-image.jpg';
              ?>
                <tr id="cart-row-<?= $p_id ?>">
                  <td class="text-center">
                    <input class="form-check-input product-checkbox" type="checkbox" 
                           name="selected_products[<?= $p_id ?>]" 
                           value="<?= $qty ?>" 
                           id="product<?= $p_id ?>" 
                           data-subtotal="<?= $subtotal ?>" checked>
                  </td>
                  <td class="text-center">
                    <img src="<?= $img_src ?>" alt="<?= htmlspecialchars($product['name']) ?>" class="product-thumb border">
                  </td>
                  <td class="text-start">
                    <label for="product<?= $p_id ?>" class="form-check-label d-block fw-bold text-dark">
                      <?= htmlspecialchars($product['name']) ?>
                    </label>
                    <small class="text-muted">
                      แบรนด์: <?= htmlspecialchars($product['brand']) ?> | <?= number_format($product['btu']) ?> BTU
                      <span class="ms-1 text-info">(คงเหลือ <?= number_format($max_stock) ?> เครื่อง)</span>
                    </small>
                  </td>
                  <td class="text-end fw-semibold text-secondary">
                    ฿<?= number_format($product['price'], 2) ?>
                  </td>
                  <td class="text-center">
                    <div class="qty-control-group">
                      <button type="button"
                              class="qty-btn btn-qty-minus"
                              data-id="<?= $p_id ?>"
                              onclick="changeCartQty(<?= $p_id ?>, -1)"
                              <?= $qty <= 1 ? 'disabled' : '' ?>
                              title="ลดจำนวน">−</button>
                      <span id="qty-val-<?= $p_id ?>" class="qty-value-box"><?= $qty ?></span>
                      <button type="button"
                              class="qty-btn btn-qty-plus"
                              data-id="<?= $p_id ?>"
                              onclick="changeCartQty(<?= $p_id ?>, 1)"
                              <?= $qty >= $max_stock ? 'disabled' : '' ?>
                              title="เพิ่มจำนวน">+</button>
                    </div>
                  </td>
                  <td class="text-end fw-bold text-danger fs-6">
                    ฿<span id="subtotal-val-<?= $p_id ?>"><?= number_format($subtotal, 2) ?></span>
                  </td>
                  <td class="text-center">
                    <a href="remove_from_cart.php?id=<?= $p_id ?>" class="btn btn-outline-danger btn-sm" title="ลบสินค้านี้">
                      ✕
                    </a>
                  </td>
                </tr>
              <?php
                  else:
              ?>
                <tr>
                  <td colspan="7" class="text-center text-muted py-3">
                    ไม่พบข้อมูลสินค้ารหัส <?= $p_id ?> (สินค้าอาจถูกลบออกจากระบบ) 
                    <a href="remove_from_cart.php?id=<?= $p_id ?>" class="btn btn-danger btn-sm ms-2">ลบออก</a>
                  </td>
                </tr>
              <?php
                  endif;
              endforeach;
              $stmt->close();
              ?>
            </tbody>
          </table>
        </div>

      </div>

      <!-- สรุปยอดเงินและปุ่มชำระเงิน -->
      <div class="card cart-card p-4">
        <div class="row align-items-center">
          <div class="col-md-6 mb-3 mb-md-0">
            <span class="text-muted small">
              * คุณสามารถเลือกเฉพาะรายการที่ต้องการสั่งซื้อในครั้งนี้ได้ ยอดเงินจะคำนวณตามสินค้าที่เลือกเท่านั้น
            </span>
          </div>
          <div class="col-md-6 text-md-end">
            <h4 class="mb-3 text-secondary">
              ยอดรวมที่เลือก: <strong class="text-danger fs-2">฿<span id="selected-total">0.00</span></strong>
            </h4>
            <button type="submit" id="checkoutBtn" class="btn btn-success btn-lg px-4 py-2 shadow-sm">
              💳 ไปชำระเงินรายการที่เลือก
            </button>
          </div>
        </div>
      </div>
    </form>

  <?php endif; ?>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  let isUpdatingQty = false;

  function changeCartQty(productId, delta) {
    if (isUpdatingQty) return;
    isUpdatingQty = true;

    const formData = new FormData();
    formData.append('action', 'update_qty');
    formData.append('product_id', productId);
    formData.append('delta', delta);

    fetch('cart.php', {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(data => {
      if (!data.success) {
        if (data.message) alert(data.message);
        return;
      }

      // 1. อัปเดตตัวเลขจำนวนสินค้าในแถว
      const qtyBox = document.getElementById('qty-val-' + productId);
      if (qtyBox) qtyBox.textContent = data.new_qty;

      // 2. อัปเดตปุ่ม - / + (ปิดปุ่มเมื่อถึงต่ำสุด 1 หรือสูงสุดตามสต็อก)
      const row = document.getElementById('cart-row-' + productId);
      if (row) {
        const minusBtn = row.querySelector('.btn-qty-minus');
        const plusBtn  = row.querySelector('.btn-qty-plus');
        if (minusBtn) minusBtn.disabled = (data.new_qty <= 1);
        if (plusBtn)  plusBtn.disabled  = (data.new_qty >= data.max_stock);
      }

      // 3. อัปเดตราคารวมของรายการนี้
      const subBox = document.getElementById('subtotal-val-' + productId);
      if (subBox) subBox.textContent = data.subtotal_fmt;

      // 4. อัปเดตค่า value และ data-subtotal ของ checkbox เพื่อคำนวณยอดรวมและส่งไป checkout.php
      const chk = document.getElementById('product' + productId);
      if (chk) {
        chk.value = data.new_qty;
        chk.setAttribute('data-subtotal', data.subtotal);
      }

      // 5. อัปเดตตัวเลขจำนวนสินค้าบน Navbar
      const navBadge = document.getElementById('navCartBadge');
      if (navBadge) {
        navBadge.textContent = data.total_cart_items;
        if (data.total_cart_items > 0) {
          navBadge.classList.remove('d-none');
        } else {
          navBadge.classList.add('d-none');
        }
      }

      // 6. คำนวณยอดรวมสุทธิที่เลือกใหม่
      updateSelectedTotal();
    })
    .catch(() => {
      alert('เกิดข้อผิดพลาดในการอัปเดตจำนวนสินค้า');
    })
    .finally(() => {
      isUpdatingQty = false;
    });
  }

  function updateSelectedTotal() {
    let total = 0;
    let anyChecked = false;
    let allChecked = true;
    const checkboxes = document.querySelectorAll('.product-checkbox');

    checkboxes.forEach(function(checkbox) {
      if (checkbox.checked) {
        total += parseFloat(checkbox.getAttribute('data-subtotal')) || 0;
        anyChecked = true;
      } else {
        allChecked = false;
      }
    });

    document.getElementById('selected-total').textContent = total.toLocaleString('th-TH', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
    
    const selectAll = document.getElementById('selectAllCheckbox');
    if (selectAll) {
      selectAll.checked = checkboxes.length > 0 && allChecked;
    }

    const checkoutBtn = document.getElementById('checkoutBtn');
    if (checkoutBtn) {
      checkoutBtn.disabled = !anyChecked;
    }
  }

  document.querySelectorAll('.product-checkbox').forEach(function(checkbox) {
    checkbox.addEventListener('change', updateSelectedTotal);
  });

  const selectAll = document.getElementById('selectAllCheckbox');
  if (selectAll) {
    selectAll.addEventListener('change', function() {
      const isChecked = this.checked;
      document.querySelectorAll('.product-checkbox').forEach(function(checkbox) {
        checkbox.checked = isChecked;
      });
      updateSelectedTotal();
    });
  }

  updateSelectedTotal();
</script>

</body>
</html>