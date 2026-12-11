<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../includes/db.php';

// ==================== AJAX Endpoint: ให้เว็บออกไปค้นหารูปจากอินเทอร์เน็ตเอง ====================
if (isset($_GET['ajax_search_img'])) {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($_GET['q'] ?? '');
    if ($q === '') {
        echo json_encode(['status' => false, 'images' => []]);
        exit();
    }

    $found_urls = [];
    // ค้นหารูปเครื่องปรับอากาศตามชื่อรุ่นที่ระบุ
    $search_query = urlencode($q . " air conditioner");
    $search_url = "https://www.bing.com/images/search?q={$search_query}&first=1";

    $ctx = stream_context_create([
        "http" => [
            "header" => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36\r\n",
            "timeout" => 6
        ],
        "ssl" => [
            "verify_peer" => false,
            "verify_peer_name" => false
        ]
    ]);

    $html = @file_get_contents($search_url, false, $ctx);
    if ($html) {
        if (preg_match_all('/murl&quot;:&quot;(https?:\/\/[^&]+?\.(?:jpg|jpeg|png|webp))/i', $html, $matches)) {
            $found_urls = array_values(array_unique(array_slice($matches[1], 0, 12)));
        } elseif (preg_match_all('/<img[^>]+src=["\'](https:\/\/tse[0-9]\.mm\.bing\.net\/th\?id=[^"\']+)["\']/i', $html, $matches_thumb)) {
            $found_urls = array_values(array_unique(array_slice($matches_thumb[1], 0, 12)));
        }
    }

    // สำรอง: หากเครือข่ายบล็อก ให้ดึงจาก Wikimedia API
    if (empty($found_urls)) {
        $wiki_url = "https://commons.wikimedia.org/w/api.php?action=query&generator=search&gsrsearch=" . urlencode($q . " air conditioner") . "&gsrlimit=8&prop=imageinfo&iiprop=url&format=json";
        $wiki_json = @file_get_contents($wiki_url, false, $ctx);
        if ($wiki_json) {
            $wiki_data = json_decode($wiki_json, true);
            if (!empty($wiki_data['query']['pages'])) {
                foreach ($wiki_data['query']['pages'] as $p) {
                    if (!empty($p['imageinfo'][0]['url'])) {
                        $found_urls[] = $p['imageinfo'][0]['url'];
                    }
                }
            }
        }
    }

    echo json_encode(['status' => true, 'images' => $found_urls]);
    exit();
}

// ดึงรายชื่อแบรนด์ที่มีอยู่จริงในระบบเท่านั้น (ลบ/แก้ที่สินค้าแล้วรายการอัปเดตอัตโนมัติ)
$all_brands = [];
$res_b = @$conn->query("SELECT DISTINCT brand FROM products WHERE brand IS NOT NULL AND brand != '' ORDER BY brand ASC");
if ($res_b) {
    while ($r = $res_b->fetch_assoc()) {
        $all_brands[] = trim($r['brand']);
    }
}
$all_brands = array_values(array_unique($all_brands));
sort($all_brands, SORT_NATURAL | SORT_FLAG_CASE);

// ดึงขนาด BTU ที่มีอยู่จริงในระบบเท่านั้น (ลบ/แก้ที่สินค้าแล้วรายการอัปเดตอัตโนมัติ)
$all_btus = [];
$res_btu = @$conn->query("SELECT DISTINCT btu FROM products WHERE btu IS NOT NULL AND btu > 0 ORDER BY btu ASC");
if ($res_btu) {
    while ($r = $res_btu->fetch_assoc()) {
        $all_btus[] = (int)$r['btu'];
    }
}
$all_btus = array_values(array_unique($all_btus));
sort($all_btus, SORT_NUMERIC);

// สแกนหารูปภาพแอร์ที่มีอยู่แล้วในระบบ
$local_images = [];
foreach (['uploads', 'images'] as $folder) {
    $dir_path = "../" . $folder . "/";
    if (is_dir($dir_path)) {
        foreach (scandir($dir_path) as $file) {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif']) && $file !== 'qrcode.jpg') {
                $local_images[] = $folder . "/" . $file;
            }
        }
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $cost = (float)($_POST['cost'] ?? 0);
    $brand = trim($_POST['brand'] ?? '');
    $btu = (int)($_POST['btu'] ?? 0);
    $stock = (int)($_POST['stock'] ?? 0);
    $image = '';

    if (empty($name)) $errors[] = "กรุณากรอกชื่อสินค้า";
    if (empty($brand)) $errors[] = "กรุณาเลือกหรือกรอกแบรนด์สินค้า";
    if ($price <= 0) $errors[] = "กรุณาระบุราคาขายที่มากกว่า 0";
    if ($btu <= 0) $errors[] = "กรุณาเลือกหรือระบุขนาด BTU ให้ถูกต้อง";

    $target_dir = "../uploads/";
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    // 1. กรณีอัปโหลดไฟล์รูปเองจากเครื่อง
    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['image']['tmp_name'];
        $file_ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        if (in_array($file_ext, $allowed_exts)) {
            $filename = 'uploads/' . time() . '_' . uniqid() . '.' . $file_ext;
            if (move_uploaded_file($file_tmp, "../" . $filename)) {
                $image = $filename;
            } else {
                $errors[] = "เกิดข้อผิดพลาดในการอัปโหลดไฟล์รูปภาพ";
            }
        } else {
            $errors[] = "อนุญาตเฉพาะไฟล์รูปภาพประเภท JPG, JPEG, PNG, GIF และ WEBP เท่านั้น";
        }
    }
    // 2. กรณีเลือกรูปที่เว็บค้นหาให้จากอินเทอร์เน็ต หรือจากคลังในเว็บ
    elseif (!empty($_POST['selected_web_image'])) {
        $web_img = trim($_POST['selected_web_image']);
        if (filter_var($web_img, FILTER_VALIDATE_URL)) {
            $ctx = stream_context_create([
                "http" => ["header" => "User-Agent: Mozilla/5.0\r\n", "timeout" => 8],
                "ssl" => ["verify_peer" => false, "verify_peer_name" => false]
            ]);
            $img_content = @file_get_contents($web_img, false, $ctx);
            if ($img_content !== false) {
                $img_info = @getimagesizefromstring($img_content);
                $mime_map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
                if ($img_info && isset($mime_map[$img_info['mime']])) {
                    $ext = $mime_map[$img_info['mime']];
                    $filename = 'uploads/net_' . time() . '_' . uniqid() . '.' . $ext;
                    file_put_contents("../" . $filename, $img_content);
                    $image = $filename;
                } else {
                    $errors[] = "รูปภาพที่เลือกจากเว็บมีรูปแบบไฟล์ที่ไม่รองรับ (แนะนำให้เลือกรูปอื่น หรือใช้วิธีที่ 3)";
                }
            } else {
                $errors[] = "เซิร์ฟเวอร์ปลายทางไม่อนุญาตให้ดึงรูปนี้โดยตรง (แนะนำให้คลิกรูปอื่น หรือใช้วิธีที่ 3 สร้างรูปอัตโนมัติ)";
            }
        } else {
            $image = $web_img;
        }
    }
    // 3. กรณีกดปุ่มสร้างรูปภาพอัตโนมัติ (Canvas Base64)
    elseif (!empty($_POST['generated_image_data'])) {
        $data = $_POST['generated_image_data'];
        if (preg_match('/^data:image\/(\w+);base64,/', $data)) {
            $data = substr($data, strpos($data, ',') + 1);
            $decoded = base64_decode($data);
            if ($decoded !== false) {
                $filename = 'uploads/auto_air_' . time() . '_' . uniqid() . '.png';
                file_put_contents("../" . $filename, $decoded);
                $image = $filename;
            } else {
                $errors[] = "ข้อมูลรูปภาพที่สร้างอัตโนมัติไม่ถูกต้อง";
            }
        }
    } else {
        $errors[] = "กรุณาเลือกรูปภาพสินค้า (1.อัปโหลดเอง, 2.ค้นหาจากเว็บ หรือ 3.กดปุ่มสร้างรูปอัตโนมัติ)";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("INSERT INTO products (name, description, price, cost, brand, btu, stock, image) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssddsiis", $name, $description, $price, $cost, $brand, $btu, $stock, $image);
        
        if ($stmt->execute()) {
            $stmt->close();
            header("Location: manage_products.php?msg=added");
            exit();
        } else {
            $errors[] = "เกิดข้อผิดพลาดในการบันทึกฐานข้อมูล: " . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>เพิ่มสินค้าใหม่ - AirStore</title>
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

    /* ==================== Searchable Dropdown (ComboBox) ==================== */
    .combo-box-wrapper {
      position: relative;
    }
    .combo-input {
      padding-right: 2.4rem;
    }
    .combo-arrow {
      position: absolute;
      right: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: #64748b;
      pointer-events: none;
      font-size: 0.85rem;
    }
    .combo-dropdown {
      position: absolute;
      top: calc(100% + 4px);
      left: 0;
      right: 0;
      z-index: 1050;
      max-height: 230px;
      overflow-y: auto;
      background-color: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
      box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14);
      padding: 4px;
    }
    .combo-item {
      padding: 8px 12px;
      border-radius: 7px;
      cursor: pointer;
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 0.95rem;
      transition: background-color 0.12s ease;
    }
    .combo-item:hover,
    .combo-item.active {
      background-color: #eff6ff;
      color: #1d4ed8;
    }
    .combo-item-new {
      padding: 9px 12px;
      border-radius: 7px;
      cursor: pointer;
      background-color: #f0fdf4;
      color: #15803d;
      font-weight: 600;
      border: 1px dashed #86efac;
      margin-top: 2px;
    }
    .combo-item-new:hover {
      background-color: #dcfce7;
    }

    /* Dark Mode สำหรับ Searchable Dropdown */
    [data-theme="dark"] .combo-dropdown {
      background-color: #1e293b;
      border-color: #475569;
      color: #f1f5f9;
    }
    [data-theme="dark"] .combo-item:hover,
    [data-theme="dark"] .combo-item.active {
      background-color: #334155;
      color: #60a5fa;
    }
    [data-theme="dark"] .combo-item-new {
      background-color: rgba(20, 83, 45, 0.4);
      color: #4ade80;
      border-color: #166534;
    }

    /* ตารางแกลเลอรีรูปภาพขนาดใหญ่ขึ้น มองเห็นรายละเอียดชัดเจน */
    .img-gallery-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(125px, 1fr));
      gap: 12px;
      max-height: 310px;
      overflow-y: auto;
      padding: 12px;
      border-radius: 12px;
      background-color: #f8fafc;
      border: 1px solid #cbd5e1;
    }
    .img-thumb-pick {
      width: 100%;
      height: 105px;
      object-fit: contain;
      background-color: #ffffff;
      padding: 6px;
      border-radius: 10px;
      border: 2px solid #cbd5e1;
      cursor: pointer;
      transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .img-thumb-pick:hover {
      transform: scale(1.05);
      border-color: #0284c7 !important;
      box-shadow: 0 6px 16px rgba(2, 132, 199, 0.25);
      z-index: 3;
    }
    .img-thumb-pick.selected-thumb {
      border: 3px solid #0d6efd !important;
      box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.25);
    }

    /* กรอบแสดงตัวอย่างรูปที่จะบันทึกขนาดใหญ่เต็มตา */
    .preview-stage {
      background-color: #f8fafc;
      border: 2px dashed #cbd5e1;
      border-radius: 16px;
      padding: 1.25rem;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      height: 100%;
    }
    #finalImagePreview {
      width: 100%;
      max-width: 340px;
      height: 240px;
      object-fit: contain;
      background-color: #ffffff;
      padding: 10px;
      border-radius: 12px;
      border: 2px solid #93c5fd;
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08);
      cursor: zoom-in;
      transition: transform 0.2s ease;
    }
    #finalImagePreview:hover {
      transform: scale(1.02);
    }

    [data-theme="dark"] .img-gallery-grid,
    [data-theme="dark"] .preview-stage {
      background-color: rgba(15, 23, 42, 0.75);
      border-color: #334155;
    }
    [data-theme="dark"] #imgMethodTabs .nav-link:not(.active) {
      background-color: #1e293b;
      color: #cbd5e1;
      border-color: #475569 !important;
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-4 py-md-5">
  <div class="row justify-content-center">
    <div class="col-lg-11">

      <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
          <h2 class="fw-bold mb-1 text-dark"><i class="bi bi-plus-circle-fill text-primary me-2"></i>เพิ่มสินค้าใหม่</h2>
          <p class="text-muted small mb-0">กรอกรายละเอียดเครื่องปรับอากาศ สต็อก และเลือกรูปภาพได้ 3 รูปแบบ</p>
        </div>
        <a href="manage_products.php" class="btn btn-outline-secondary btn-sm px-3">
          <i class="bi bi-arrow-left me-1"></i> กลับหน้ารายการสินค้า
        </a>
      </div>

      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger shadow-sm alert-dismissible fade show mb-4" role="alert">
          <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
              <li><?= htmlspecialchars($err) ?></li>
            <?php endforeach; ?>
          </ul>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <div class="card card-custom p-4 p-md-5">
        <form method="POST" enctype="multipart/form-data">
          
          <div class="mb-3">
            <label class="form-label fw-bold">ชื่อสินค้า / รุ่นเครื่องปรับอากาศ <span class="text-danger">*</span></label>
            <input type="text" name="name" id="inputName" class="form-control" placeholder="เช่น แอร์ Daikin Inverter 9000 BTU" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
          </div>

          <div class="row g-3 mb-3">
            <!-- แบรนด์สินค้า (Searchable ComboBox: พิมพ์ค้นหาได้ + เลือกได้ + เพิ่มใหม่ได้ทันที) -->
            <div class="col-md-6">
              <label class="form-label fw-bold">แบรนด์สินค้า <span class="text-danger">*</span></label>
              <div class="combo-box-wrapper" id="brandComboWrap">
                <input type="text" 
                       name="brand" 
                       id="inputBrand" 
                       class="form-control combo-input" 
                       placeholder="พิมพ์ค้นหาแบรนด์ หรือกรอกชื่อแบรนด์ใหม่..." 
                       value="<?= htmlspecialchars($_POST['brand'] ?? '') ?>" 
                       autocomplete="off" 
                       required>
                <i class="bi bi-chevron-down combo-arrow"></i>
                <div class="combo-dropdown d-none" id="brandDropdownList"></div>
              </div>
            </div>

            <!-- ขนาดทำความเย็น BTU (Searchable ComboBox: พิมพ์ค้นหาตัวเลขได้ + เลือกได้ + เพิ่มใหม่ได้ทันที) -->
            <div class="col-md-6">
              <label class="form-label fw-bold">ขนาดทำความเย็น (BTU) <span class="text-danger">*</span></label>
              <div class="combo-box-wrapper" id="btuComboWrap">
                <input type="number" 
                       name="btu" 
                       id="inputBtu" 
                       class="form-control combo-input" 
                       placeholder="พิมพ์ค้นหาตัวเลข BTU หรือระบุขนาดใหม่..." 
                       min="1000" 
                       step="1"
                       value="<?= htmlspecialchars($_POST['btu'] ?? '') ?>" 
                       autocomplete="off" 
                       required>
                <i class="bi bi-chevron-down combo-arrow"></i>
                <div class="combo-dropdown d-none" id="btuDropdownList"></div>
              </div>
            </div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-4">
              <label class="form-label fw-bold">ราคาขาย (บาท) <span class="text-danger">*</span></label>
              <input type="number" name="price" class="form-control text-end" step="0.01" placeholder="0.00" value="<?= htmlspecialchars($_POST['price'] ?? '') ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-bold">ราคาทุน (บาท)</label>
              <input type="number" name="cost" class="form-control text-end" step="0.01" placeholder="0.00" value="<?= htmlspecialchars($_POST['cost'] ?? '') ?>">
              <small class="text-muted d-block mt-1">ใช้คำนวณกำไรในหน้ารายงาน</small>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-bold">จำนวนคงเหลือ (สต็อก) <span class="text-danger">*</span></label>
              <input type="number" name="stock" class="form-control text-center" min="0" placeholder="0" value="<?= htmlspecialchars($_POST['stock'] ?? '0') ?>" required>
            </div>
          </div>

          <div class="mb-4">
            <label class="form-label fw-bold">รายละเอียดสินค้า</label>
            <textarea name="description" class="form-control" rows="3" placeholder="กรอกคุณสมบัติเด่น ฟังก์ชันประหยัดไฟ หรือระบบฟอกอากาศ..."><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
          </div>

          <!-- ==================== ระบบจัดการรูปภาพ 3 ขั้นตอน ==================== -->
          <div class="card border shadow-sm mb-4">
            <div class="card-header fw-bold text-primary py-3">
              <i class="bi bi-images me-2"></i>รูปภาพสินค้า (เลือกวิธีใดวิธีหนึ่งจาก 3 ขั้นตอน) <span class="text-danger">*</span>
            </div>
            <div class="card-body p-4">

              <ul class="nav nav-pills nav-fill mb-4 gap-2" id="imgMethodTabs">
                <li class="nav-item">
                  <button type="button" class="nav-link active fw-semibold border" onclick="switchImgTab(1, this)">
                    <i class="bi bi-upload me-1"></i> 1. อัปโหลดรูปเอง
                  </button>
                </li>
                <li class="nav-item">
                  <button type="button" class="nav-link fw-semibold border" onclick="switchImgTab(2, this)">
                    <i class="bi bi-globe2 me-1"></i> 2. ให้เว็บค้นหารูปให้ / คลังในเว็บ
                  </button>
                </li>
                <li class="nav-item">
                  <button type="button" class="nav-link fw-semibold border" onclick="switchImgTab(3, this)">
                    <i class="bi bi-magic me-1"></i> 3. สร้างรูปอัตโนมัติ (ปลอดภัย)
                  </button>
                </li>
              </ul>

              <div class="row g-4 align-items-stretch">
                <!-- ฝั่งซ้าย: ส่วนเลือกหรือค้นหารูป -->
                <div class="col-lg-7">
                  
                  <!-- ขั้นที่ 1: อัปโหลดไฟล์เอง -->
                  <div id="imgStep1" class="img-step-pane">
                    <label class="form-label fw-bold small text-secondary">เลือกไฟล์รูปภาพจากคอมพิวเตอร์ (.jpg, .png, .webp):</label>
                    <input type="file" name="image" id="imageFileInput" class="form-control" accept="image/*">
                    <div class="form-text mt-2">หากไม่มีไฟล์รูปในเครื่อง สามารถสลับไปใช้วิธีที่ 2 (ให้เว็บค้นหาให้) หรือวิธีที่ 3 ได้เลย</div>
                  </div>

                  <!-- ขั้นที่ 2: ให้เว็บค้นหารูปจากอินเทอร์เน็ตเอง + ค้นหาในคลังเว็บ -->
                  <div id="imgStep2" class="img-step-pane d-none">
                    <label class="form-label fw-bold small text-secondary">พิมพ์ชื่อรุ่น/แบรนด์ แล้วกดปุ่มให้เว็บค้นหารูปให้:</label>
                    <div class="input-group mb-3">
                      <input type="text" id="searchWebImgInput" class="form-control" placeholder="เช่น Daikin Inverter 9000 BTU...">
                      <button type="button" class="btn btn-primary fw-semibold" onclick="searchOnlineImages()">
                        <i class="bi bi-search me-1"></i> ค้นหาจากเน็ต
                      </button>
                      <button type="button" class="btn btn-outline-secondary fw-semibold" onclick="filterLocalImages()">
                        <i class="bi bi-folder2-open me-1"></i> คลังร้าน
                      </button>
                    </div>

                    <!-- แสดงผลลัพธ์รูปที่เว็บไปค้นหาจากอินเทอร์เน็ตมาให้ -->
                    <div id="onlineSearchSection" class="d-none mb-3">
                      <div class="small fw-bold text-primary mb-2" id="onlineSearchStatus">🌐 ผลการค้นหารูปจากอินเทอร์เน็ต (คลิกเลือกเพื่อใช้งาน):</div>
                      <div id="onlineImgGallery" class="img-gallery-grid"></div>
                    </div>

                    <!-- แกลเลอรีรูปที่มีในคลังของร้าน -->
                    <div class="small fw-bold text-secondary mb-2"><i class="bi bi-folder-fill text-warning me-1"></i> รูปที่มีอยู่แล้วในคลังของร้าน (คลิกเลือกได้ทันที):</div>
                    <div id="localImgGallery" class="img-gallery-grid mb-3">
                      <?php foreach ($local_images as $img_item): ?>
                        <img src="../<?= htmlspecialchars($img_item) ?>" 
                             data-path="<?= htmlspecialchars($img_item) ?>"
                             class="img-thumb-pick local-img-thumb" 
                             title="คลิกเพื่อใช้รูป: <?= htmlspecialchars($img_item) ?>"
                             onclick="selectWebImage('<?= htmlspecialchars($img_item) ?>', '../<?= htmlspecialchars($img_item) ?>', this)">
                      <?php endforeach; ?>
                    </div>

                    <div class="input-group input-group-sm">
                      <input type="text" name="selected_web_image" id="selectedWebImage" class="form-control" placeholder="เส้นทางรูปที่เลือก หรือวางลิงก์ URL รูปภาพที่นี่...">
                      <button type="button" class="btn btn-outline-secondary" onclick="previewExternalUrl()">
                        <i class="bi bi-link-45deg"></i> ตรวจสอบลิงก์
                      </button>
                    </div>
                  </div>

                  <!-- ขั้นที่ 3: สร้างรูปอัตโนมัติ (มีปุ่มคลิกยืนยันเพื่อความปลอดภัย) -->
                  <div id="imgStep3" class="img-step-pane d-none">
                    <div class="alert alert-info py-2 small mb-3">
                      <i class="bi bi-shield-check me-1"></i> <strong>ระบบสร้างภาพปลอดภัย:</strong> หากอัปโหลดหรือค้นหารูปไม่เจอ ระบบจะวาดภาพเครื่องปรับอากาศพร้อมชื่อแบรนด์ รุ่น และขนาด BTU ให้โดยตรง
                    </div>
                    <button type="button" class="btn btn-warning fw-bold w-100 py-2 shadow-sm" onclick="generateSafeProductImage()">
                      <i class="bi bi-stars me-1"></i> คลิกเพื่อสร้างและยืนยันรูปภาพอัตโนมัติ
                    </button>
                    <input type="hidden" name="generated_image_data" id="generatedImageData">
                    <div id="genConfirmStatus" class="text-success small fw-bold mt-2 d-none">
                      ✅ ยืนยันการใช้รูปที่สร้างอัตโนมัติเรียบร้อยแล้ว! กดปุ่มบันทึกสินค้าด้านล่างได้เลย
                    </div>
                  </div>

                </div>

                <!-- ฝั่งขวา: กรอบแสดงตัวอย่างรูปภาพขนาดใหญ่ (Preview) -->
                <div class="col-lg-5">
                  <div class="preview-stage text-center">
                    <span class="small text-muted d-block mb-2 fw-semibold">ตัวอย่างรูปที่จะบันทึก:</span>
                    <img id="finalImagePreview" 
                         src="https://placehold.co/400x300/e9ecef/6c757d?text=No+Image+Selected" 
                         alt="Preview"
                         title="คลิกเพื่อขยายดูรูปใหญ่เต็มจอ"
                         onclick="openZoomModal()"
                         onerror="this.src='https://placehold.co/400x300/f8d7da/842029?text=Cannot+Load+Image';">
                    <button type="button" class="btn btn-sm btn-outline-primary mt-3 px-3" onclick="openZoomModal()">
                      <i class="bi bi-zoom-in me-1"></i> ขยายดูรูปใหญ่เต็มจอ
                    </button>
                    <canvas id="hiddenGeneratorCanvas" width="500" height="360" class="d-none"></canvas>
                  </div>
                </div>
              </div>

            </div>
          </div>

          <div class="d-flex gap-2 justify-content-end pt-3 border-top">
            <a href="manage_products.php" class="btn btn-outline-secondary px-4">ยกเลิก</a>
            <button type="submit" class="btn btn-success px-5 fw-bold shadow-sm">
              <i class="bi bi-save2 me-1"></i> บันทึกสินค้า
            </button>
          </div>

        </form>
      </div>

    </div>
  </div>
</main>

<!-- Modal ขยายดูรูปภาพสินค้าขนาดเต็มจอ -->
<div class="modal fade" id="zoomImageModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header py-2">
        <h6 class="modal-title fw-bold"><i class="bi bi-zoom-in text-primary me-1"></i> ตัวอย่างรูปภาพสินค้าขนาดเต็ม</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body text-center bg-white p-4 rounded-bottom">
        <img id="zoomedModalImg" src="" alt="Full Size Preview" style="max-width: 100%; max-height: 75vh; object-fit: contain;">
      </div>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ==================== Searchable ComboBox สำหรับแบรนด์และ BTU ====================
const existingBrands = <?= json_encode($all_brands, JSON_UNESCAPED_UNICODE) ?>;
const existingBtus   = <?= json_encode($all_btus) ?>;

function initSearchableCombo({ inputId, listId, wrapId, items, formatLabel, newLabelPrefix }) {
  const inputEl = document.getElementById(inputId);
  const listEl  = document.getElementById(listId);
  const wrapEl  = document.getElementById(wrapId);

  function renderOptions(filterText = '') {
    const kw = filterText.trim().toLowerCase();
    listEl.innerHTML = '';

    const matched = items.filter(item => String(item).toLowerCase().includes(kw));

    // แสดงรายการที่ตรงกับคำค้นหา
    matched.forEach(item => {
      const div = document.createElement('div');
      div.className = 'combo-item';
      const label = formatLabel ? formatLabel(item) : item;
      const isExact = String(item).toLowerCase() === kw;

      div.innerHTML = `
        <span>${label}</span>
        <span class="badge ${isExact ? 'bg-success' : 'bg-light text-secondary border'} rounded-pill" style="font-size: 0.72rem;">
          ${isExact ? '✓ มีในระบบแล้ว' : 'มีอยู่แล้ว'}
        </span>
      `;
      div.addEventListener('mousedown', (e) => {
        e.preventDefault(); // ป้องกัน input เสีย focus ก่อนคลิกติด
        inputEl.value = item;
        listEl.classList.add('d-none');
      });
      listEl.appendChild(div);
    });

    // ตรวจสอบว่าคำที่พิมพ์ตรงกับรายการที่มีอยู่แล้วเป๊ะๆ หรือไม่
    const hasExactMatch = items.some(item => String(item).toLowerCase() === kw);

    // ถ้าพิมพ์ค่าใหม่ที่ยังไม่มีในรายการ ให้แสดงปุ่ม "+ เพิ่มใหม่" ทันที
    if (kw !== '' && !hasExactMatch) {
      const newDiv = document.createElement('div');
      newDiv.className = 'combo-item-new';
      const displayVal = formatLabel ? formatLabel(filterText.trim()) : filterText.trim();
      newDiv.innerHTML = `<i class="bi bi-plus-circle-fill me-1"></i> ${newLabelPrefix} "${displayVal}"`;
      newDiv.addEventListener('mousedown', (e) => {
        e.preventDefault();
        inputEl.value = filterText.trim();
        listEl.classList.add('d-none');
      });
      listEl.appendChild(newDiv);
    }

    // ซ่อนกล่อง Dropdown หากยังไม่มีรายการในระบบเลยและยังไม่ได้พิมพ์อะไร
    if (listEl.children.length === 0) {
      listEl.classList.add('d-none');
    } else {
      listEl.classList.remove('d-none');
    }
  }

  // เปิดรายการเมื่อคลิกหรือโฟกัสที่ช่อง
  inputEl.addEventListener('focus', () => renderOptions(inputEl.value));
  inputEl.addEventListener('click', () => renderOptions(inputEl.value));

  // กรองรายการแบบเรียลไทม์ขณะพิมพ์
  inputEl.addEventListener('input', () => renderOptions(inputEl.value));

  // ปิดรายการเมื่อคลิกพื้นที่อื่นนอกช่อง
  document.addEventListener('click', (e) => {
    if (!wrapEl.contains(e.target)) {
      listEl.classList.add('d-none');
    }
  });
}

// เปิดใช้งาน Searchable Dropdown ทั้ง 2 ช่อง
initSearchableCombo({
  inputId: 'inputBrand',
  listId: 'brandDropdownList',
  wrapId: 'brandComboWrap',
  items: existingBrands,
  formatLabel: (val) => val,
  newLabelPrefix: 'เพิ่มแบรนด์ใหม่:'
});

initSearchableCombo({
  inputId: 'inputBtu',
  listId: 'btuDropdownList',
  wrapId: 'btuComboWrap',
  items: existingBtus,
  formatLabel: (val) => Number(val).toLocaleString() + ' BTU',
  newLabelPrefix: 'เพิ่มขนาด BTU ใหม่:'
});

// ขยายดูรูปใหญ่เต็มจอ
function openZoomModal() {
  const currentSrc = document.getElementById('finalImagePreview').src;
  if (currentSrc && !currentSrc.includes('No+Image+Selected')) {
    document.getElementById('zoomedModalImg').src = currentSrc;
    const modal = new bootstrap.Modal(document.getElementById('zoomImageModal'));
    modal.show();
  }
}

// สลับแท็บ 1 - 2 - 3
function switchImgTab(step, btn) {
  document.querySelectorAll('#imgMethodTabs .nav-link').forEach(el => el.classList.remove('active'));
  btn.classList.add('active');

  document.querySelectorAll('.img-step-pane').forEach(el => el.classList.add('d-none'));
  document.getElementById('imgStep' + step).classList.remove('d-none');

  if (step === 2) {
    const nameVal = document.getElementById('inputName').value.trim();
    const brandVal = document.getElementById('inputBrand').value.trim();
    const searchInput = document.getElementById('searchWebImgInput');
    if (searchInput.value.trim() === '') {
      searchInput.value = nameVal !== '' ? nameVal : brandVal;
    }
  }
}

// 1. เมื่อเลือกไฟล์จากเครื่อง
document.getElementById('imageFileInput').addEventListener('change', function(e) {
  const file = e.target.files[0];
  if (file) {
    const reader = new FileReader();
    reader.onload = function(ev) {
      document.getElementById('finalImagePreview').src = ev.target.result;
      document.getElementById('selectedWebImage').value = '';
      document.getElementById('generatedImageData').value = '';
      document.getElementById('genConfirmStatus').classList.add('d-none');
      document.querySelectorAll('.img-thumb-pick').forEach(el => el.classList.remove('selected-thumb'));
    };
    reader.readAsDataURL(file);
  }
});

// 2.1 ให้เว็บออกไปค้นหารูปภาพจากอินเทอร์เน็ตเอง
async function searchOnlineImages() {
  const searchInput = document.getElementById('searchWebImgInput');
  let kw = searchInput.value.trim();
  if (kw === '') {
    kw = document.getElementById('inputName').value.trim() || document.getElementById('inputBrand').value.trim() || 'Air Conditioner';
    searchInput.value = kw;
  }

  const section = document.getElementById('onlineSearchSection');
  const statusEl = document.getElementById('onlineSearchStatus');
  const gallery = document.getElementById('onlineImgGallery');

  section.classList.remove('d-none');
  statusEl.textContent = `⏳ กำลังค้นหารูป "${kw}" จากอินเทอร์เน็ต...`;
  gallery.innerHTML = '<div class="text-muted small py-2 px-3">กำลังดึงข้อมูลรูปภาพ...</div>';

  try {
    const res = await fetch(`?ajax_search_img=1&q=${encodeURIComponent(kw)}`);
    const data = await res.json();

    gallery.innerHTML = '';
    if (data.status && data.images && data.images.length > 0) {
      statusEl.textContent = `🌐 พบรูปจากอินเทอร์เน็ต ${data.images.length} รายการ (คลิกเลือกรูปที่ต้องการ):`;
      data.images.forEach((imgUrl, idx) => {
        const img = document.createElement('img');
        img.src = imgUrl;
        img.className = 'img-thumb-pick';
        img.title = 'คลิกเพื่อใช้รูปนี้';
        img.onerror = function() { this.remove(); };
        img.onclick = function() {
          selectWebImage(imgUrl, imgUrl, this);
        };
        gallery.appendChild(img);

        if (idx === 0) {
          selectWebImage(imgUrl, imgUrl, img);
        }
      });
    } else {
      statusEl.textContent = '⚠️ ไม่พบรูปจากเน็ตสำหรับคำค้นหานี้ (ลองเปลี่ยนคำค้น หรือกดใช้วิธีที่ 3 สร้างรูปอัตโนมัติ)';
      gallery.innerHTML = '<div class="text-danger small py-1">ไม่พบรูปภาพที่ตรงกัน</div>';
    }
  } catch (err) {
    statusEl.textContent = '⚠️ ไม่สามารถเชื่อมต่อเครือข่ายค้นหารูปได้ กรุณาเลือกจากคลังร้านหรือใช้วิธีที่ 3';
    gallery.innerHTML = '';
  }
}

// 2.2 ค้นหาและคลิกเลือกรูปที่มีอยู่ในคลังของร้าน
function filterLocalImages() {
  const kw = document.getElementById('searchWebImgInput').value.toLowerCase().trim();
  let firstMatch = null;
  document.querySelectorAll('.local-img-thumb').forEach(img => {
    const path = img.dataset.path.toLowerCase();
    if (kw === '' || path.includes(kw)) {
      img.style.display = 'block';
      if (!firstMatch && kw !== '') firstMatch = img;
    } else {
      img.style.display = 'none';
    }
  });
  if (firstMatch) {
    selectWebImage(firstMatch.dataset.path, firstMatch.src, firstMatch);
  }
}

function selectWebImage(dbPath, previewUrl, thumbEl = null) {
  document.querySelectorAll('.img-thumb-pick').forEach(el => el.classList.remove('selected-thumb'));
  if (thumbEl) thumbEl.classList.add('selected-thumb');

  document.getElementById('selectedWebImage').value = dbPath;
  document.getElementById('finalImagePreview').src = previewUrl;
  document.getElementById('imageFileInput').value = '';
  document.getElementById('generatedImageData').value = '';
  document.getElementById('genConfirmStatus').classList.add('d-none');
}

function previewExternalUrl() {
  const url = document.getElementById('selectedWebImage').value.trim();
  if (url !== '') {
    document.querySelectorAll('.img-thumb-pick').forEach(el => el.classList.remove('selected-thumb'));
    document.getElementById('finalImagePreview').src = url.startsWith('http') ? url : '../' + url;
    document.getElementById('imageFileInput').value = '';
    document.getElementById('generatedImageData').value = '';
    document.getElementById('genConfirmStatus').classList.add('d-none');
  }
}

// 3. ปุ่มคลิกสร้างรูปแอร์อัตโนมัติด้วย HTML5 Canvas
function generateSafeProductImage() {
  const nameVal  = document.getElementById('inputName').value.trim() || 'Air Conditioner';
  const brandVal = document.getElementById('inputBrand').value.trim() || 'AirStore';
  const btuVal   = document.getElementById('inputBtu').value.trim() || '12000';

  const canvas = document.getElementById('hiddenGeneratorCanvas');
  const ctx = canvas.getContext('2d');

  const grad = ctx.createLinearGradient(0, 0, 500, 360);
  grad.addColorStop(0, '#e3f2fd');
  grad.addColorStop(1, '#ffffff');
  ctx.fillStyle = grad;
  ctx.fillRect(0, 0, 500, 360);

  ctx.fillStyle = '#ffffff';
  ctx.strokeStyle = '#90caf9';
  ctx.lineWidth = 3;
  ctx.beginPath();
  ctx.roundRect(65, 55, 370, 120, 18);
  ctx.fill();
  ctx.stroke();

  ctx.fillStyle = '#bbdefb';
  ctx.fillRect(85, 145, 330, 14);
  ctx.fillStyle = '#0d6efd';
  ctx.font = 'bold 15px sans-serif';
  ctx.textAlign = 'right';
  ctx.fillText('25°C ❄️', 415, 90);

  ctx.fillStyle = '#0d6efd';
  ctx.font = 'bold 24px sans-serif';
  ctx.textAlign = 'center';
  ctx.fillText(brandVal.toUpperCase(), 250, 115);

  ctx.fillStyle = '#212529';
  ctx.font = 'bold 21px sans-serif';
  ctx.fillText(nameVal.substring(0, 34), 250, 235);

  ctx.fillStyle = '#198754';
  ctx.font = 'bold 20px sans-serif';
  ctx.fillText(Number(btuVal).toLocaleString() + ' BTU | INVERTER', 250, 275);

  ctx.fillStyle = '#6c757d';
  ctx.font = '14px sans-serif';
  ctx.fillText('❄️ AirStore Official Verified Product', 250, 325);

  const dataUrl = canvas.toDataURL('image/png');
  document.getElementById('finalImagePreview').src = dataUrl;
  document.getElementById('generatedImageData').value = dataUrl;
  document.getElementById('imageFileInput').value = '';
  document.getElementById('selectedWebImage').value = '';
  document.getElementById('genConfirmStatus').classList.remove('d-none');
  document.querySelectorAll('.img-thumb-pick').forEach(el => el.classList.remove('selected-thumb'));
}
</script>
</body>
</html>