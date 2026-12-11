<?php
session_start();
include 'includes/db.php';

// ดึงข้อมูลชื่อร้านจาก store_settings
$store_name = 'AirStore';
$res_store = @$conn->query("SELECT store_name FROM store_settings WHERE id = 1");
if ($res_store && $res_store->num_rows > 0) {
    $row_st = $res_store->fetch_assoc();
    if (!empty($row_st['store_name'])) {
        $store_name = $row_st['store_name'];
    }
}

// ฟังก์ชันช่วยหาเส้นทางรูปภาพสินค้า
function getHomeProductImg($image_name) {
    if (empty($image_name)) {
        return 'https://placehold.co/400x300/eff6ff/0284c7?text=Air+Conditioner';
    }
    $clean_name = basename($image_name);
    if (file_exists("uploads/" . $clean_name)) {
        return "uploads/" . htmlspecialchars($clean_name);
    } elseif (file_exists($image_name)) {
        return htmlspecialchars($image_name);
    }
    return 'https://placehold.co/400x300/eff6ff/0284c7?text=Air+Conditioner';
}

// ดึงสินค้าแนะนำ 8 รายการ (สุ่มจากสินค้าที่มีสต็อก)
$featured_sql = "SELECT * FROM products WHERE stock > 0 ORDER BY RAND() LIMIT 8";
$featured_res = $conn->query($featured_sql);
if (!$featured_res || $featured_res->num_rows === 0) {
    $featured_res = $conn->query("SELECT * FROM products ORDER BY id DESC LIMIT 8");
}

// ดึงรายชื่อแบรนด์ที่มีในร้าน
$brands_res = $conn->query("SELECT DISTINCT brand FROM products WHERE brand IS NOT NULL AND brand != '' ORDER BY brand ASC");
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($store_name) ?> - ศูนย์รวมเครื่องปรับอากาศและบริการติดตั้งครบวงจร</title>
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
    /* Hero Section แบบ Flagship Tech Store */
    .hero-flagship {
      background: linear-gradient(135deg, #060d1a 0%, #0f294a 52%, #0284c7 100%);
      border-radius: 26px;
      position: relative;
      overflow: hidden;
      border: 1px solid rgba(56, 189, 248, 0.25);
      box-shadow: 0 24px 48px -12px rgba(7, 19, 36, 0.35);
    }
    .hero-glow-1 {
      position: absolute;
      top: -100px;
      right: -60px;
      width: 380px;
      height: 380px;
      background: radial-gradient(circle, rgba(56, 189, 248, 0.35) 0%, transparent 70%);
      border-radius: 50%;
      pointer-events: none;
    }
    .hero-glow-2 {
      position: absolute;
      bottom: -120px;
      left: 15%;
      width: 340px;
      height: 340px;
      background: radial-gradient(circle, rgba(37, 99, 235, 0.32) 0%, transparent 70%);
      border-radius: 50%;
      pointer-events: none;
    }
    .hero-stat-pill {
      background: rgba(255, 255, 255, 0.08);
      backdrop-filter: blur(8px);
      border: 1px solid rgba(255, 255, 255, 0.14);
      border-radius: 14px;
      padding: 10px 16px;
    }

    /* กล่องคำนวณ BTU แบบ Frosted Glass */
    .btu-calc-card {
      background: rgba(255, 255, 255, 0.97);
      backdrop-filter: blur(16px);
      border-radius: 20px;
      border: 1px solid rgba(255, 255, 255, 0.6);
      box-shadow: 0 20px 40px rgba(0, 0, 0, 0.22);
    }

    /* การ์ดจุดเด่นบริการ */
    .feature-box {
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(10px);
      border-radius: 18px;
      border: 1px solid rgba(203, 213, 225, 0.7);
      transition: all 0.25s ease;
    }
    .feature-box:hover {
      transform: translateY(-5px);
      box-shadow: 0 14px 28px rgba(2, 132, 199, 0.12);
      border-color: #38bdf8;
    }
    .feature-icon {
      width: 52px;
      height: 52px;
      border-radius: 14px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.45rem;
      color: #0284c7;
      background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
    }

    /* ปุ่มเลือกแบรนด์ */
    .brand-pill {
      background: rgba(255, 255, 255, 0.92);
      border: 1px solid #cbd5e1;
      border-radius: 12px;
      padding: 9px 18px;
      font-weight: 600;
      font-size: 0.92rem;
      color: #1e293b;
      text-decoration: none;
      transition: all 0.22s ease;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    .brand-pill:hover {
      background: linear-gradient(135deg, #0284c7, #2563eb);
      color: #ffffff;
      border-color: transparent;
      transform: translateY(-2px);
      box-shadow: 0 8px 18px rgba(2, 132, 199, 0.25);
    }

    /* การ์ดสินค้าโฉมใหม่ */
    .product-img-wrap {
      height: 195px;
      background: #ffffff;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 18px;
      position: relative;
      border-bottom: 1px solid #f1f5f9;
      border-radius: 17px 17px 0 0;
    }
    .product-img-wrap img {
      max-height: 100%;
      max-width: 100%;
      object-fit: contain;
      transition: transform 0.35s cubic-bezier(0.22, 1, 0.36, 1);
    }
    .product-card-modern:hover .product-img-wrap img {
      transform: scale(1.07);
    }
    .eco-badge {
      position: absolute;
      bottom: 10px;
      right: 10px;
      background: linear-gradient(135deg, #10b981, #059669);
      color: #fff;
      font-size: 0.7rem;
      font-weight: 600;
      padding: 3px 8px;
      border-radius: 6px;
      box-shadow: 0 2px 6px rgba(16, 185, 129, 0.3);
    }

    /* ทางเข้าลับ Secret Minigame */
    .secret-minigame-trigger {
      position: fixed;
      bottom: 22px;
      right: 22px;
      width: 42px;
      height: 42px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.25rem;
      color: #0284c7;
      text-decoration: none;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.45);
      backdrop-filter: blur(6px);
      border: 1px solid rgba(14, 165, 233, 0.2);
      opacity: 0.3;
      z-index: 1030;
      transition: all 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
    }
    .secret-minigame-trigger:hover {
      opacity: 1;
      transform: scale(1.18) rotate(45deg);
      background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
      box-shadow: 0 8px 20px rgba(2, 132, 199, 0.3);
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-4 py-md-5">

  <!-- 1. HERO BANNER + โปรแกรมคำนวณ BTU มาตรฐานวิศวกรรม -->
  <section class="hero-flagship p-4 p-lg-5 text-white mb-5">
    <div class="hero-glow-1"></div>
    <div class="hero-glow-2"></div>

    <div class="row align-items-center g-4 position-relative">
      
      <!-- ฝั่งซ้าย: ข้อความต้อนรับ ปุ่มหลัก และแถบสถิติ -->
      <div class="col-lg-6">
        <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-3" 
             style="background: rgba(56, 189, 248, 0.16); border: 1px solid rgba(56, 189, 248, 0.35); color: #7dd3fc; font-size: 0.85rem; font-weight: 500;">
          <i class="bi bi-snow2"></i> ประหยัดไฟเบอร์ 5 • มาตรฐานงานติดตั้งระดับมืออาชีพ
        </div>

        <h1 class="display-5 fw-bold mb-3" style="line-height: 1.22; letter-spacing: -0.5px;">
          สัมผัสความเย็นเหนือระดับ<br>
          กับ <span style="background: linear-gradient(90deg, #38bdf8, #72efdd); -webkit-background-clip: text; -webkit-text-fill-color: transparent;"><?= htmlspecialchars($store_name) ?></span>
        </h1>

        <p class="text-light opacity-75 mb-4" style="font-size: 1.02rem; max-width: 560px; line-height: 1.65;">
          ศูนย์รวมเครื่องปรับอากาศแบรนด์ชั้นนำ Daikin, Mitsubishi, Carrier, LG และ Samsung 
          สินค้าใหม่แกะกล่องรับประกันศูนย์ 100% พร้อมทีมช่างผู้เชี่ยวชาญดูแลครบวงจร
        </p>

        <div class="d-flex flex-wrap gap-3 mb-4">
          <a href="product.php" class="btn btn-warning btn-lg fw-bold px-4 rounded-3">
            <i class="bi bi-bag-check-fill me-1"></i> เลือกชมสินค้าทั้งหมด
          </a>
          <a href="contact.php" class="btn btn-outline-light btn-lg px-4 rounded-3">
            <i class="bi bi-headset me-1"></i> ปรึกษา / นัดคิวติดตั้ง
          </a>
        </div>

        <!-- แถบจุดเด่นย่อย 3 ช่อง -->
        <div class="row g-2 pt-2" style="max-width: 560px;">
          <div class="col-4">
            <div class="hero-stat-pill text-center">
              <div class="fw-bold fs-5 text-info">100%</div>
              <div class="small text-light opacity-75" style="font-size: 0.75rem;">ประกันศูนย์แท้</div>
            </div>
          </div>
          <div class="col-4">
            <div class="hero-stat-pill text-center">
              <div class="fw-bold fs-5 text-info">24 ชม.</div>
              <div class="small text-light opacity-75" style="font-size: 0.75rem;">นัดคิวจัดส่งไว</div>
            </div>
          </div>
          <div class="col-4">
            <div class="hero-stat-pill text-center">
              <div class="fw-bold fs-5 text-info">เบอร์ 5</div>
              <div class="small text-light opacity-75" style="font-size: 0.75rem;">ประหยัดพลังงาน</div>
            </div>
          </div>
        </div>
      </div>

      <!-- ฝั่งขวา: เครื่องคำนวณขนาด BTU ตามขนาดและสภาพแวดล้อมห้อง -->
      <div class="col-lg-6">
        <div class="btu-calc-card p-4 text-dark">
          <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
            <div class="d-flex align-items-center gap-3">
              <div class="rounded-3 bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; font-size: 1.35rem;">
                <i class="bi bi-calculator-fill"></i>
              </div>
              <div>
                <h5 class="fw-bold mb-0 text-primary">คำนวณขนาด BTU อัจฉริยะ</h5>
                <small class="text-muted">คำนวณตามขนาดพื้นที่ ความสูงเพดาน ทิศแดด และจำนวนคน</small>
              </div>
            </div>
            <button type="button" id="btnResetBtu" class="btn btn-sm btn-outline-secondary" title="รีเซ็ตค่าเริ่มต้น">
              <i class="bi bi-arrow-counterclockwise"></i>
            </button>
          </div>

          <!-- แถวที่ 1: กว้าง / ยาว / ความสูงเพดาน -->
          <div class="row g-2 mb-2">
            <div class="col-4">
              <label class="form-label small fw-semibold text-secondary mb-1">กว้าง (ม.)</label>
              <input type="number" id="roomWidth" class="form-control form-control-sm" placeholder="4" min="1" max="50" step="0.5" value="4">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold text-secondary mb-1">ยาว (ม.)</label>
              <input type="number" id="roomLength" class="form-control form-control-sm" placeholder="5" min="1" max="50" step="0.5" value="5">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold text-secondary mb-1">สูงเพดาน (ม.)</label>
              <input type="number" id="roomHeight" class="form-control form-control-sm" placeholder="2.8" min="2" max="10" step="0.1" value="2.8">
            </div>
          </div>

          <!-- แถวที่ 2: ลักษณะห้อง -->
          <div class="mb-2">
            <label class="form-label small fw-semibold text-secondary mb-1">ลักษณะการใช้งานห้อง</label>
            <select id="roomType" class="form-select form-select-sm">
              <option value="750">ห้องนอน (ใช้กลางคืนเป็นหลัก • ตัวคูณ 750)</option>
              <option value="850">ห้องนั่งเล่น / ห้องทำงาน (ใช้กลางวัน • ตัวคูณ 850)</option>
              <option value="1000">ร้านค้า / สำนักงาน / ห้องประชุม (เปิดประตูบ่อย • ตัวคูณ 1,000)</option>
            </select>
          </div>

          <!-- แถวที่ 3: ทิศรับแดด / จำนวนคน / ระบบแอร์ -->
          <div class="row g-2 mb-3">
            <div class="col-sm-5">
              <label class="form-label small fw-semibold text-secondary mb-1">ทิศทางแสงแดด</label>
              <select id="sunExposure" class="form-select form-select-sm">
                <option value="1.00">ร่ม / ทิศเหนือ-ตะวันออก (+0%)</option>
                <option value="1.10">โดนแดดปานกลาง (+10%)</option>
                <option value="1.15">โดนแดดบ่ายจัด ทิศตะวันตก/ใต้ (+15%)</option>
              </select>
            </div>
            <div class="col-6 col-sm-3">
              <label class="form-label small fw-semibold text-secondary mb-1">จำนวนคน</label>
              <div class="input-group input-group-sm">
                <input type="number" id="peopleCount" class="form-control" min="1" max="50" step="1" value="2">
                <span class="input-group-text">คน</span>
              </div>
            </div>
            <div class="col-6 col-sm-4">
              <label class="form-label small fw-semibold text-secondary mb-1">ระบบแอร์</label>
              <select id="acSystem" class="form-select form-select-sm">
                <option value="inverter">Inverter (ประหยัดไฟ)</option>
                <option value="fixed">Fixed Speed (ธรรมดา)</option>
              </select>
            </div>
          </div>

          <!-- กล่องสรุปผลคำนวณ -->
          <div class="p-3 rounded-4 bg-primary bg-opacity-10 border border-primary border-opacity-25 text-center mb-3">
            <div class="small text-secondary">
              พื้นที่ <strong id="areaResult">20</strong> ตร.ม. • ค่าคำนวณจริง <strong id="rawBtuResult">15,000</strong> BTU
            </div>
            <div class="fs-3 fw-bold text-primary my-1" id="btuResult">15,000 BTU</div>
            <div class="small fw-semibold text-dark" id="btuRangeSuggest">แนะนำรุ่นมาตรฐานขนาด 15,000 BTU (Inverter)</div>
            <div class="text-muted mt-1" style="font-size: 0.74rem;" id="btuFormulaDetail">
              ฐาน 15,000 BTU
            </div>
          </div>

          <a href="product.php?btu=15000&stock_filter=instock" id="btnFindByBtu" class="btn btn-primary w-100 fw-bold py-2">
            <i class="bi bi-search me-1"></i> ค้นหาแอร์ขนาด 15,000 BTU ที่พร้อมส่ง
          </a>
        </div>
      </div>

    </div>
  </section>

  <!-- 2. จุดเด่นบริการของร้าน 4 คอลัมน์ -->
  <section class="mb-5">
    <div class="row g-3">
      <div class="col-sm-6 col-lg-3">
        <div class="feature-box p-3 h-100 d-flex align-items-center gap-3">
          <div class="feature-icon flex-shrink-0"><i class="bi bi-truck"></i></div>
          <div>
            <h6 class="fw-bold mb-1 text-dark">จัดส่งรวดเร็วตรงเวลา</h6>
            <p class="small text-muted mb-0">ส่งตรงถึงหน้าบ้าน นัดวันเวลาที่สะดวกได้</p>
          </div>
        </div>
      </div>
      <div class="col-sm-6 col-lg-3">
        <div class="feature-box p-3 h-100 d-flex align-items-center gap-3">
          <div class="feature-icon flex-shrink-0"><i class="bi bi-tools"></i></div>
          <div>
            <h6 class="fw-bold mb-1 text-dark">ทีมช่างติดตั้งมาตรฐาน</h6>
            <p class="small text-muted mb-0">ติดตั้งประณีต พร้อมรับประกันงานติดตั้ง</p>
          </div>
        </div>
      </div>
      <div class="col-sm-6 col-lg-3">
        <div class="feature-box p-3 h-100 d-flex align-items-center gap-3">
          <div class="feature-icon flex-shrink-0"><i class="bi bi-shield-check"></i></div>
          <div>
            <h6 class="fw-bold mb-1 text-dark">ประกันศูนย์แท้ 100%</h6>
            <p class="small text-muted mb-0">สินค้าใหม่แกะกล่อง มีใบรับประกันจากศูนย์</p>
          </div>
        </div>
      </div>
      <div class="col-sm-6 col-lg-3">
        <div class="feature-box p-3 h-100 d-flex align-items-center gap-3">
          <div class="feature-icon flex-shrink-0"><i class="bi bi-qr-code-scan"></i></div>
          <div>
            <h6 class="fw-bold mb-1 text-dark">ชำระเงินสะดวกปลอดภัย</h6>
            <p class="small text-muted mb-0">รองรับ Thai QR PromptPay ล็อกยอดอัตโนมัติ</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 3. เลือกช้อปตามแบรนด์ชั้นนำ -->
  <?php if ($brands_res && $brands_res->num_rows > 0): ?>
  <section class="mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h4 class="fw-bold text-dark mb-0"><i class="bi bi-tags-fill text-primary me-2"></i>เลือกซื้อตามแบรนด์ชั้นนำ</h4>
      <a href="product.php" class="small text-decoration-none fw-semibold">ดูทั้งหมด <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="product.php" class="brand-pill"><i class="bi bi-grid-fill"></i> ทุกแบรนด์</a>
      <?php while ($b = $brands_res->fetch_assoc()): ?>
        <a href="product.php?brand=<?= urlencode($b['brand']) ?>" class="brand-pill">
          <i class="bi bi-snow2 text-info"></i> <?= htmlspecialchars($b['brand']) ?>
        </a>
      <?php endwhile; ?>
    </div>
  </section>
  <?php endif; ?>

  <!-- 4. สินค้าแนะนำสำหรับคุณ -->
  <section class="mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h3 class="fw-bold text-dark mb-1"><i class="bi bi-stars text-warning me-2"></i>สินค้าแนะนำสำหรับคุณ</h3>
        <p class="text-muted small mb-0">คัดสรรเครื่องปรับอากาศรุ่นยอดนิยม เย็นเร็ว ประหยัดไฟเบอร์ 5</p>
      </div>
      <div class="d-flex gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm px-3">
          <i class="bi bi-shuffle me-1"></i> สุ่มรายการใหม่
        </a>
        <a href="product.php" class="btn btn-primary btn-sm px-3 fw-semibold">
          ดูสินค้าทั้งหมด <i class="bi bi-arrow-right ms-1"></i>
        </a>
      </div>
    </div>

    <div class="row g-4">
      <?php if ($featured_res && $featured_res->num_rows > 0): ?>
        <?php while ($p = $featured_res->fetch_assoc()): ?>
          <?php
            $p_img = getHomeProductImg($p['image'] ?? '');
            $p_stock = (int)($p['stock'] ?? 0);
          ?>
          <div class="col-sm-6 col-md-4 col-lg-3">
            <div class="product-card-modern h-100 d-flex flex-column">
              
              <!-- รูปสินค้า + ป้าย BTU / แบรนด์ -->
              <a href="product_detail.php?id=<?= $p['id'] ?>" class="product-img-wrap text-decoration-none">
                <?php if (!empty($p['brand'])): ?>
                  <span class="badge bg-dark position-absolute top-0 start-0 m-2 px-2 py-1">
                    <?= htmlspecialchars($p['brand']) ?>
                  </span>
                <?php endif; ?>
                <?php if (!empty($p['btu'])): ?>
                  <span class="badge bg-info text-dark fw-bold position-absolute top-0 end-0 m-2 px-2 py-1">
                    <?= number_format((int)$p['btu']) ?> BTU
                  </span>
                <?php endif; ?>
                <span class="eco-badge"><i class="bi bi-lightning-charge-fill"></i> เบอร์ 5</span>
                <img src="<?= $p_img ?>" alt="<?= htmlspecialchars($p['name']) ?>"
                     onerror="this.src='https://placehold.co/400x300/eff6ff/0284c7?text=Air+Conditioner';">
              </a>

              <!-- รายละเอียดสินค้า -->
              <div class="p-3 d-flex flex-column flex-grow-1 justify-content-between">
                <div>
                  <a href="product_detail.php?id=<?= $p['id'] ?>" class="text-decoration-none text-dark">
                    <h6 class="fw-bold mb-1" style="line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                      <?= htmlspecialchars($p['name']) ?>
                    </h6>
                  </a>
                  <div class="small text-muted mb-2">
                    <?php if ($p_stock > 0): ?>
                      <span class="text-success"><i class="bi bi-check-circle-fill"></i> พร้อมส่ง (เหลือ <?= $p_stock ?> เครื่อง)</span>
                    <?php else: ?>
                      <span class="text-danger"><i class="bi bi-x-circle-fill"></i> สินค้าหมดชั่วคราว</span>
                    <?php endif; ?>
                  </div>
                </div>

                <div>
                  <div class="fs-5 fw-bold text-danger mb-3">
                    ฿<?= number_format($p['price'], 0) ?> <small class="fs-6 fw-normal text-muted">บาท</small>
                  </div>

                  <div class="d-grid gap-2">
                    <a href="product_detail.php?id=<?= $p['id'] ?>" class="btn btn-outline-primary btn-sm fw-semibold">
                      <i class="bi bi-eye me-1"></i> ดูรายละเอียด
                    </a>
                    <?php if ($p_stock > 0): ?>
                      <a href="cart.php?action=add&id=<?= $p['id'] ?>" class="btn btn-primary btn-sm fw-semibold">
                        <i class="bi bi-cart-plus-fill me-1"></i> ใส่ตะกร้าสินค้า
                      </a>
                    <?php else: ?>
                      <button class="btn btn-secondary btn-sm" disabled>สินค้าหมด</button>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

            </div>
          </div>
        <?php endwhile; ?>
      <?php else: ?>
        <div class="col-12">
          <div class="alert alert-light text-center py-5 border rounded-4">
            ยังไม่มีรายการสินค้าในระบบ
          </div>
        </div>
      <?php endif; ?>
    </div>
  </section>

</main>

<!-- ทางเข้าลับ (Secret Minigame) มุมขวาล่าง -->
<a href="minigame.php" 
   class="secret-minigame-trigger" 
   title="โซนคลายร้อน" 
   aria-label="Secret Minigame">
  <i class="bi bi-snow2"></i>
</a>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// พิกัดขนาด BTU มาตรฐานของเครื่องปรับอากาศในท้องตลาด
const STANDARD_BTU_SIZES = [9000, 12000, 15000, 18000, 24000, 30000, 36000];

function calculateAirBTU() {
  const w         = Math.max(0, parseFloat(document.getElementById('roomWidth').value) || 0);
  const l         = Math.max(0, parseFloat(document.getElementById('roomLength').value) || 0);
  const h         = Math.max(2, parseFloat(document.getElementById('roomHeight').value) || 2.8);
  const factor    = parseInt(document.getElementById('roomType').value) || 750;
  const sunFactor = parseFloat(document.getElementById('sunExposure').value) || 1.00;
  const people    = Math.max(1, parseInt(document.getElementById('peopleCount').value) || 2);
  const acSystem  = document.getElementById('acSystem').value || 'inverter';

  // 1. พื้นที่ห้อง (ตร.ม.) และค่า BTU พื้นฐาน
  const area    = w * l;
  const baseBtu = area * factor;

  // 2. ตัวคูณปรับแก้ความสูงเพดาน (มาตรฐานอิงที่ความสูง 3.0 เมตร หากสูงกว่า 3 เมตรคิดสัดส่วนเพิ่ม)
  const heightFactor = (h > 3.0) ? (h / 3.0) : 1.0;

  // 3. ภาระความร้อนจากจำนวนคน (มาตรฐานรองรับ 2 คน เกินจากนั้นบวก 600 BTU/คน)
  const extraPeople    = Math.max(0, people - 2);
  const extraPeopleBtu = extraPeople * 600;

  // 4. รวมค่า BTU ที่คำนวณได้จริง
  const rawBtu = Math.round((baseBtu * heightFactor * sunFactor) + extraPeopleBtu);

  // 5. เทียบหาขนาดแอร์มาตรฐานที่เหมาะสม
  const tolerance = (acSystem === 'inverter') ? 1.05 : 1.00;
  let recommendedBtu = STANDARD_BTU_SIZES[STANDARD_BTU_SIZES.length - 1];
  for (let i = 0; i < STANDARD_BTU_SIZES.length; i++) {
    if (rawBtu <= STANDARD_BTU_SIZES[i] * tolerance) {
      recommendedBtu = STANDARD_BTU_SIZES[i];
      break;
    }
  }

  // หาขนาดถัดไปสำหรับแนะนำช่วงรุ่น
  const recIndex = STANDARD_BTU_SIZES.indexOf(recommendedBtu);
  const nextBtu  = (recIndex >= 0 && recIndex < STANDARD_BTU_SIZES.length - 1)
    ? STANDARD_BTU_SIZES[recIndex + 1]
    : null;

  // อัปเดตผลลัพธ์บนหน้าจอ
  document.getElementById('areaResult').textContent    = area.toFixed(1).replace(/\.0$/, '');
  document.getElementById('rawBtuResult').textContent  = rawBtu.toLocaleString();
  document.getElementById('btuResult').textContent     = recommendedBtu.toLocaleString() + ' BTU';

  const sysLabel = (acSystem === 'inverter') ? 'Inverter' : 'Fixed Speed';
  if (rawBtu > 36000) {
    document.getElementById('btuRangeSuggest').textContent = 'พื้นที่ขนาดใหญ่ แนะนำติดตั้งแอร์ 2 เครื่องรวม ' + rawBtu.toLocaleString() + ' BTU ขึ้นไป';
  } else if (nextBtu && rawBtu > recommendedBtu * 0.92) {
    document.getElementById('btuRangeSuggest').textContent = `แนะนำรุ่น ${recommendedBtu.toLocaleString()} - ${nextBtu.toLocaleString()} BTU (${sysLabel})`;
  } else {
    document.getElementById('btuRangeSuggest').textContent = `แนะนำรุ่นมาตรฐานขนาด ${recommendedBtu.toLocaleString()} BTU (${sysLabel})`;
  }

  // สรุปที่มาของสูตรคำนวณ
  const details = [`ฐาน ${Math.round(baseBtu).toLocaleString()} BTU`];
  if (h > 3.0) details.push(`เพดานสูง ${h} ม. (×${heightFactor.toFixed(2)})`);
  if (sunFactor > 1.0) details.push(`รับแดด +${Math.round((sunFactor - 1) * 100)}%`);
  if (extraPeople > 0) details.push(`คนเพิ่ม ${extraPeople} คน (+${extraPeopleBtu.toLocaleString()} BTU)`);
  document.getElementById('btuFormulaDetail').textContent = details.join(' • ');

  // อัปเดตลิงก์ปุ่มค้นหาสินค้าให้ตรงกับตัวกรองของ product.php
  const btnFind = document.getElementById('btnFindByBtu');
  const filterBtuValue = (recommendedBtu >= 30000) ? '30000' : recommendedBtu;
  btnFind.href = `product.php?btu=${filterBtuValue}&stock_filter=instock`;
  btnFind.innerHTML = `<i class="bi bi-search me-1"></i> ค้นหาแอร์ขนาด ${recommendedBtu.toLocaleString()} BTU ที่พร้อมส่ง`;
}

['roomWidth', 'roomLength', 'roomHeight', 'peopleCount'].forEach(id => {
  document.getElementById(id).addEventListener('input', calculateAirBTU);
});
['roomType', 'sunExposure', 'acSystem'].forEach(id => {
  document.getElementById(id).addEventListener('change', calculateAirBTU);
});

document.getElementById('btnResetBtu').addEventListener('click', function () {
  document.getElementById('roomWidth').value   = 4;
  document.getElementById('roomLength').value  = 5;
  document.getElementById('roomHeight').value  = 2.8;
  document.getElementById('roomType').value    = '750';
  document.getElementById('sunExposure').value = '1.00';
  document.getElementById('peopleCount').value = 2;
  document.getElementById('acSystem').value    = 'inverter';
  calculateAirBTU();
});

calculateAirBTU();
</script>
</body>
</html>