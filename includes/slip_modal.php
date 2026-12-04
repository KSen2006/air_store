<!-- ==================== หน้าต่างดูรูปสลิปขนาดใหญ่ส่วนกลาง (ใช้ได้ทุกหน้า) ==================== -->
<div class="modal fade" id="globalSlipModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-dark text-white">
        <div>
          <h5 class="modal-title fw-bold mb-0" id="globalSlipTitle">🧾 หลักฐานการโอนเงิน</h5>
          <small class="text-light opacity-75" id="globalSlipSubtitle"></small>
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>

      <!-- พื้นที่แสดงรูปสลิป (เลื่อนดูได้เมื่อกดซูมขยาย) -->
      <div class="modal-body text-center p-3 bg-dark bg-opacity-10" style="max-height: 80vh; overflow: auto;">
        <img id="globalSlipImg"
             src=""
             alt="สลิปโอนเงิน"
             onclick="toggleGlobalSlipZoom()"
             title="คลิกที่รูปเพื่อซูมขยาย / ย่อกลับ"
             class="img-fluid rounded-3 border bg-white shadow"
             style="max-height: 75vh; width: auto; cursor: zoom-in; transition: all 0.2s ease;"
             onerror="this.src='https://placehold.co/400x600?text=ไม่พบรูปสลิป';">
      </div>

      <div class="modal-footer bg-white justify-content-between">
        <div class="d-flex gap-2">
          <button type="button" id="btnGlobalSlipZoom" onclick="toggleGlobalSlipZoom()" class="btn btn-primary btn-sm px-3">
            🔍 ซูมขยายรูป (100%)
          </button>
          <a id="globalSlipDownload" href="" download class="btn btn-outline-secondary btn-sm">
            ⬇️ บันทึกรูปสลิป
          </a>
        </div>
        <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
      </div>
    </div>
  </div>
</div>

<script>
let isGlobalSlipZoomed = false;

// ฟังก์ชันเปิดดูรูปสลิปขนาดใหญ่ (เรียกใช้ได้จากทุกปุ่มในทุกหน้า)
function openSlipViewer(slipUrl, title = '🧾 หลักฐานการโอนเงิน', subtitle = '') {
  const img = document.getElementById('globalSlipImg');
  const titleEl = document.getElementById('globalSlipTitle');
  const subEl = document.getElementById('globalSlipSubtitle');
  const dlBtn = document.getElementById('globalSlipDownload');

  // รีเซ็ตการซูมกลับเป็นขนาดปกติทุกครั้งที่เปิดรูปใหม่
  isGlobalSlipZoomed = true;
  toggleGlobalSlipZoom();

  titleEl.textContent = title;
  subEl.textContent = subtitle;
  img.src = slipUrl;
  dlBtn.href = slipUrl;

  const modalEl = document.getElementById('globalSlipModal');
  const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
  modalInstance.show();
}

// ฟังก์ชันสลับซูมขยาย / ย่อรูปสลิป
function toggleGlobalSlipZoom() {
  const img = document.getElementById('globalSlipImg');
  const btn = document.getElementById('btnGlobalSlipZoom');
  if (!img || !btn) return;

  if (!isGlobalSlipZoomed) {
    img.style.maxHeight = 'none';
    img.style.width = '100%';
    img.style.maxWidth = '1050px';
    img.style.cursor = 'zoom-out';
    btn.innerHTML = '🔎 ย่อขนาดปกติ';
    btn.classList.remove('btn-primary');
    btn.classList.add('btn-warning');
    isGlobalSlipZoomed = true;
  } else {
    img.style.maxHeight = '75vh';
    img.style.width = 'auto';
    img.style.maxWidth = '100%';
    img.style.cursor = 'zoom-in';
    btn.innerHTML = '🔍 ซูมขยายรูป (100%)';
    btn.classList.remove('btn-warning');
    btn.classList.add('btn-primary');
    isGlobalSlipZoomed = false;
  }
}
</script>