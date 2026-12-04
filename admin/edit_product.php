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

// ฟังก์ชันแปลงเส้นทางรูปภาพให้ถูกต้อง
function getEditProductImg($image_name) {
    if (empty($image_name)) {
        return 'https://placehold.co/300x200?text=No+Image';
    }
    $clean = basename($image_name);
    if (file_exists("../uploads/" . $clean)) {
        return "../uploads/" . htmlspecialchars($clean);
    } elseif (file_exists("../images/" . $clean)) {
        return "../images/" . htmlspecialchars($clean);
    } elseif (file_exists("../" . $image_name)) {
        return "../" . htmlspecialchars($image_name);
    }
    return 'https://placehold.co/300x200?text=AirStore';
}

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

$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($product_id <= 0) {
    header("Location: manage_products.php");
    exit();
}

$error_msg = '';

// ดึงข้อมูลสินค้าเดิมขึ้นมาก่อน
$stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    header("Location: manage_products.php");
    exit();
}
$product = $result->fetch_assoc();
$stmt->close();

// เมื่อมีการส่งแบบฟอร์มแก้ไข
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST['name'] ?? '');
    $brand = trim($_POST['brand'] ?? '');
    $btu = (int)($_POST['btu'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $cost = (float)($_POST['cost'] ?? 0);
    $stock = (int)($_POST['stock'] ?? 0);
    $description = trim($_POST['description'] ?? '');

    if (empty($name) || empty($brand) || $price <= 0) {
        $error_msg = "กรุณากรอกข้อมูลชื่อสินค้า แบรนด์ และราคาให้ถูกต้อง";
    } else {
        $image_name = $product['image'];
        $target_dir = '../uploads/';
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0755, true);
        }

        // 1. กรณีอัปโหลดรูปภาพใหม่จากเครื่อง
        if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $allowed_exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            $file_ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));

            if (in_array($file_ext, $allowed_exts)) {
                $new_image_name = 'uploads/' . time() . '_' . uniqid() . '.' . $file_ext;
                if (move_uploaded_file($_FILES['image']['tmp_name'], '../' . $new_image_name)) {
                    $image_name = $new_image_name;
                } else {
                    $error_msg = "เกิดข้อผิดพลาดในการอัปโหลดไฟล์รูปภาพ";
                }
            } else {
                $error_msg = "รองรับเฉพาะไฟล์รูปภาพนามสกุล JPG, JPEG, PNG, WEBP เท่านั้น";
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
                        $new_image_name = 'uploads/net_' . time() . '_' . uniqid() . '.' . $ext;
                        file_put_contents("../" . $new_image_name, $img_content);
                        $image_name = $new_image_name;
                    } else {
                        $error_msg = "รูปภาพที่เลือกจากเว็บมีรูปแบบไฟล์ที่ไม่รองรับ (แนะนำให้เลือกรูปอื่น หรือใช้วิธีที่ 3)";
                    }
                } else {
                    $error_msg = "เซิร์ฟเวอร์ปลายทางไม่อนุญาตให้ดึงรูปนี้โดยตรง (แนะนำให้คลิกรูปอื่น หรือใช้วิธีที่ 3 สร้างรูปอัตโนมัติ)";
                }
            } else {
                $image_name = $web_img;
            }
        }
        // 3. กรณีกดปุ่มสร้างรูปภาพอัตโนมัติ (Canvas Base64)
        elseif (!empty($_POST['generated_image_data'])) {
            $data = $_POST['generated_image_data'];
            if (preg_match('/^data:image\/(\w+);base64,/', $data)) {
                $data = substr($data, strpos($data, ',') + 1);
                $decoded = base64_decode($data);
                if ($decoded !== false) {
                    $new_image_name = 'uploads/auto_air_' . time() . '_' . uniqid() . '.png';
                    file_put_contents("../" . $new_image_name, $decoded);
                    $image_name = $new_image_name;
                }
            }
        }

        if (empty($error_msg)) {
            $stmt_up = $conn->prepare("UPDATE products SET name = ?, brand = ?, btu = ?, price = ?, cost = ?, stock = ?, description = ?, image = ? WHERE id = ?");
            $stmt_up->bind_param("ssiddissi", $name, $brand, $btu, $price, $cost, $stock, $description, $image_name, $product_id);
            
            if ($stmt_up->execute()) {
                $stmt_up->close();
                header("Location: manage_products.php?msg=updated");
                exit();
            } else {
                $error_msg = "ไม่สามารถบันทึกข้อมูลได้: " . $conn->error;
            }
            $stmt_up->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>แก้ไขสินค้า #<?= $product['id'] ?> - AirStore</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
    .img-thumb-pick {
      width: 76px;
      height: 60px;
      object-fit: contain;
      cursor: pointer;
      transition: transform 0.15s, border-color 0.15s;
    }
    .img-thumb-pick:hover {
      transform: scale(1.08);
      border-color: #0d6efd !important;
      box-shadow: 0 2px 6px rgba(13,110,253,0.25);
    }
  </style>
</head>
<body>

<?php include 'navbar_admin.php'; ?>

<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-lg-9">
      
      <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
          <h2 class="fw-bold mb-1 text-dark">✏️ แก้ไขข้อมูลสินค้า #<?= $product['id'] ?></h2>
          <p class="text-muted small mb-0">ปรับปรุงรายละเอียดเครื่องปรับอากาศ สต็อก และรูปภาพสินค้า</p>
        </div>
        <a href="manage_products.php" class="btn btn-outline-secondary btn-sm shadow-sm">⬅️ กลับไปหน้ารายการ</a>
      </div>

      <?php if (!empty($error_msg)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
          ❌ <?= htmlspecialchars($error_msg) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <div class="card card-custom p-4 p-md-5 bg-white">
        <form method="POST" enctype="multipart/form-data">
          
          <div class="row g-3 mb-3">
            <div class="col-md-8">
              <label class="form-label fw-bold small text-secondary">ชื่อสินค้า / รุ่น <span class="text-danger">*</span></label>
              <input type="text" name="name" id="inputName" class="form-control" value="<?= htmlspecialchars($product['name']) ?>" required>
            </div>

            <div class="col-md-4">
              <label class="form-label fw-bold small text-secondary">แบรนด์ <span class="text-danger">*</span></label>
              <input type="text" name="brand" id="inputBrand" class="form-control" value="<?= htmlspecialchars($product['brand']) ?>" required>
            </div>

            <div class="col-md-3">
              <label class="form-label fw-bold small text-secondary">ขนาด BTU <span class="text-danger">*</span></label>
              <input type="number" name="btu" id="inputBtu" class="form-control" value="<?= $product['btu'] ?>" min="1000" step="100" required>
            </div>

            <div class="col-md-3">
              <label class="form-label fw-bold small text-secondary">ราคาขาย (บาท) <span class="text-danger">*</span></label>
              <input type="number" name="price" class="form-control text-end" value="<?= $product['price'] ?>" step="0.01" min="0" required>
            </div>

            <div class="col-md-3">
              <label class="form-label fw-bold small text-secondary">ราคาทุน (บาท)</label>
              <input type="number" name="cost" class="form-control text-end" value="<?= $product['cost'] ?? 0 ?>" step="0.01" min="0">
            </div>

            <div class="col-md-3">
              <label class="form-label fw-bold small text-secondary">จำนวนสต็อก (เครื่อง) <span class="text-danger">*</span></label>
              <input type="number" name="stock" class="form-control text-center" value="<?= $product['stock'] ?>" min="0" required>
            </div>

            <div class="col-12">
              <label class="form-label fw-bold small text-secondary">รายละเอียดคุณสมบัติสินค้า</label>
              <textarea name="description" class="form-control" rows="3" placeholder="กรอกรายละเอียดสเปกเครื่อง หรือฟังก์ชันเสริม..."><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
            </div>
          </div>

          <!-- ==================== ระบบจัดการรูปภาพ 3 ขั้นตอน ==================== -->
          <div class="card border-primary-subtle shadow-sm mb-4 mt-2">
            <div class="card-header bg-primary-subtle text-primary fw-bold d-flex justify-content-between align-items-center">
              <span>🖼️ รูปภาพสินค้า (หากไม่ต้องการเปลี่ยนรูป ไม่ต้องเลือกใหม่)</span>
              <span class="badge bg-white text-secondary border fw-normal">ไฟล์เดิม: <?= htmlspecialchars($product['image'] ?? 'ไม่มี') ?></span>
            </div>
            <div class="card-body">

              <ul class="nav nav-pills nav-fill mb-3 gap-2" id="imgMethodTabs">
                <li class="nav-item">
                  <button type="button" class="nav-link active fw-semibold border" onclick="switchImgTab(1, this)">
                    1️⃣ อัปโหลดรูปใหม่เอง
                  </button>
                </li>
                <li class="nav-item">
                  <button type="button" class="nav-link fw-semibold border" onclick="switchImgTab(2, this)">
                    2️⃣ ให้เว็บค้นหารูปให้ / คลังในเว็บ
                  </button>
                </li>
                <li class="nav-item">
                  <button type="button" class="nav-link fw-semibold border" onclick="switchImgTab(3, this)">
                    3️⃣ สร้างรูปอัตโนมัติ (ปลอดภัย)
                  </button>
                </li>
              </ul>

              <div class="row g-3 align-items-center">
                <div class="col-md-7">
                  
                  <!-- ขั้นที่ 1: อัปโหลดไฟล์เอง -->
                  <div id="imgStep1" class="img-step-pane">
                    <label class="form-label fw-bold small text-secondary">เลือกไฟล์รูปภาพใหม่จากคอมพิวเตอร์ (.jpg, .png, .webp):</label>
                    <input type="file" name="image" id="imageFileInput" class="form-control" accept="image/*">
                    <div class="form-text">ปล่อยว่างไว้หากต้องการใช้รูปภาพเดิม หรือคลิกเลือกวิธีที่ 2 และ 3 ด้านบน</div>
                  </div>

                  <!-- ขั้นที่ 2: ให้เว็บค้นหารูปจากอินเทอร์เน็ตเอง + ค้นหาในคลังเว็บ -->
                  <div id="imgStep2" class="img-step-pane d-none">
                    <label class="form-label fw-bold small text-secondary">พิมพ์ชื่อรุ่น/แบรนด์ แล้วกดปุ่มให้เว็บค้นหารูปให้:</label>
                    <div class="input-group input-group-sm mb-2">
                      <input type="text" id="searchWebImgInput" class="form-control" placeholder="เช่น Daikin Inverter 9000 BTU...">
                      <button type="button" class="btn btn-primary fw-semibold" onclick="searchOnlineImages()">
                        🌐 ให้เว็บค้นหารูปจากเน็ต
                      </button>
                      <button type="button" class="btn btn-outline-secondary fw-semibold" onclick="filterLocalImages()">
                        📁 ค้นในคลังร้าน
                      </button>
                    </div>

                    <!-- แสดงผลลัพธ์รูปที่เว็บไปค้นหาจากอินเทอร์เน็ตมาให้ -->
                    <div id="onlineSearchSection" class="d-none mb-2">
                      <div class="small fw-bold text-primary mb-1" id="onlineSearchStatus">🌐 ผลการค้นหารูปจากอินเทอร์เน็ต (คลิกเลือกเพื่อใช้งาน):</div>
                      <div id="onlineImgGallery" class="d-flex flex-wrap gap-2 p-2 bg-primary-subtle bg-opacity-25 rounded border border-primary-subtle" style="max-height: 155px; overflow-y: auto;"></div>
                    </div>

                    <div class="small fw-bold text-secondary mb-1">📁 รูปที่มีอยู่แล้วในคลังของร้าน (คลิกเลือกได้ทันที):</div>
                    <div id="localImgGallery" class="d-flex flex-wrap gap-2 p-2 bg-light rounded border mb-2" style="max-height: 120px; overflow-y: auto;">
                      <?php foreach ($local_images as $img_item): ?>
                        <img src="../<?= htmlspecialchars($img_item) ?>" 
                             data-path="<?= htmlspecialchars($img_item) ?>"
                             class="img-thumb-pick local-img-thumb border rounded p-1 bg-white" 
                             title="คลิกเพื่อใช้รูป: <?= htmlspecialchars($img_item) ?>"
                             onclick="selectWebImage('<?= htmlspecialchars($img_item) ?>', '../<?= htmlspecialchars($img_item) ?>')">
                      <?php endforeach; ?>
                    </div>

                    <div class="input-group input-group-sm">
                      <input type="text" name="selected_web_image" id="selectedWebImage" class="form-control" placeholder="เส้นทางรูปที่เลือก หรือวางลิงก์ URL รูปภาพที่นี่...">
                      <button type="button" class="btn btn-outline-secondary" onclick="previewExternalUrl()">
                        🔗 ตรวจสอบลิงก์
                      </button>
                    </div>
                  </div>

                  <!-- ขั้นที่ 3: สร้างรูปอัตโนมัติ (มีปุ่มคลิกยืนยันเพื่อความปลอดภัย) -->
                  <div id="imgStep3" class="img-step-pane d-none">
                    <div class="alert alert-info py-2 small mb-2">
                      🛡️ <strong>ระบบสร้างภาพปลอดภัย:</strong> วาดภาพเครื่องปรับอากาศพร้อมชื่อแบรนด์ รุ่น และขนาด BTU จากข้อมูลด้านบนโดยตรง เหมาะสำหรับรุ่นที่หารูปไม่ได้
                    </div>
                    <button type="button" class="btn btn-warning fw-bold w-100 shadow-sm" onclick="generateSafeProductImage()">
                      ✨ คลิกเพื่อสร้างและยืนยันรูปภาพอัตโนมัติ
                    </button>
                    <input type="hidden" name="generated_image_data" id="generatedImageData">
                    <div id="genConfirmStatus" class="text-success small fw-bold mt-2 d-none">
                      ✅ ยืนยันการใช้รูปที่สร้างอัตโนมัติเรียบร้อยแล้ว! กดปุ่มบันทึกการแก้ไขด้านล่างได้เลย
                    </div>
                  </div>

                </div>

                <!-- กรอบแสดงตัวอย่างรูปภาพ (Preview) -->
                <div class="col-md-5 text-center">
                  <div class="p-3 bg-light border rounded-3">
                    <span class="small text-muted d-block mb-2 fw-semibold">รูปปัจจุบัน / พรีวิว:</span>
                    <img id="finalImagePreview" 
                         src="<?= getEditProductImg($product['image']) ?>" 
                         class="img-fluid rounded border bg-white p-1 shadow-sm" 
                         style="max-height: 150px; object-fit: contain;"
                         onerror="this.src='https://placehold.co/300x200/f8d7da/842029?text=Image+Not+Found';">
                    <canvas id="hiddenGeneratorCanvas" width="500" height="360" class="d-none"></canvas>
                  </div>
                </div>
              </div>

            </div>
          </div>

          <div class="d-flex justify-content-end gap-2 border-top pt-3">
            <a href="manage_products.php" class="btn btn-secondary px-4">ยกเลิก</a>
            <button type="submit" class="btn btn-warning px-4 fw-bold shadow-sm">💾 บันทึกการแก้ไข</button>
          </div>

        </form>
      </div>

    </div>
  </div>
</main>

<?php include '../includes/footer.php'; ?>

<script>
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
    const res = await fetch(`?id=<?= $product['id'] ?>&ajax_search_img=1&q=${encodeURIComponent(kw)}`);
    const data = await res.json();

    gallery.innerHTML = '';
    if (data.status && data.images && data.images.length > 0) {
      statusEl.textContent = `🌐 พบรูปจากอินเทอร์เน็ต ${data.images.length} รายการ (คลิกเลือกรูปที่ต้องการ):`;
      data.images.forEach((imgUrl, idx) => {
        const img = document.createElement('img');
        img.src = imgUrl;
        img.className = 'img-thumb-pick border rounded p-1 bg-white';
        img.title = 'คลิกเพื่อใช้รูปนี้';
        img.onerror = function() { this.remove(); };
        img.onclick = function() {
          selectWebImage(imgUrl, imgUrl);
        };
        gallery.appendChild(img);

        if (idx === 0) {
          selectWebImage(imgUrl, imgUrl);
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
      img.style.display = 'inline-block';
      if (!firstMatch && kw !== '') firstMatch = img;
    } else {
      img.style.display = 'none';
    }
  });
  if (firstMatch) {
    selectWebImage(firstMatch.dataset.path, firstMatch.src);
  }
}

function selectWebImage(dbPath, previewUrl) {
  document.getElementById('selectedWebImage').value = dbPath;
  document.getElementById('finalImagePreview').src = previewUrl;
  document.getElementById('imageFileInput').value = '';
  document.getElementById('generatedImageData').value = '';
  document.getElementById('genConfirmStatus').classList.add('d-none');
}

function previewExternalUrl() {
  const url = document.getElementById('selectedWebImage').value.trim();
  if (url !== '') {
    document.getElementById('finalImagePreview').src = url.startsWith('http') ? url : '../' + url;
    document.getElementById('imageFileInput').value = '';
    document.getElementById('generatedImageData').value = '';
    document.getElementById('genConfirmStatus').classList.add('d-none');
  }
}

// 3. ปุ่มคลิกสร้างรูปแอร์อัตโนมัติด้วย HTML5 Canvas
function generateSafeProductImage() {
  const nameVal = document.getElementById('inputName').value.trim() || 'Air Conditioner';
  const brandVal = document.getElementById('inputBrand').value.trim() || 'AirStore';
  const btuVal = document.getElementById('inputBtu').value.trim() || '12000';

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
}
</script>
</body>
</html>