<?php
session_start();
include 'includes/db.php';

// ดึงชื่อร้านจาก store_settings
$store_name = 'AirStore';
$res_store = @$conn->query("SELECT store_name FROM store_settings WHERE id = 1");
if ($res_store && $res_store->num_rows > 0) {
    $row_st = $res_store->fetch_assoc();
    if (!empty($row_st['store_name'])) {
        $store_name = $row_st['store_name'];
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <title>โซนคลายร้อน 8 Mini Games - <?= htmlspecialchars($store_name) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    :root {
      --cool-primary: #0284c7;
      --cool-accent: #06b6d4;
      --cool-surface: #ffffff;
      --cool-hud: #f8fafc;
      --cool-border: #e2e8f0;
    }

    body {
      display: flex;
      flex-direction: column;
      min-height: 100vh;
    }
    main {
      flex: 1;
    }

    /* แบนเนอร์หัวข้อโซนเกม */
    .game-hero-header {
      background: linear-gradient(125deg, #071324 0%, #0f294a 45%, #0369a1 82%, #0891b2 100%);
      border-radius: 22px;
      color: #ffffff;
      position: relative;
      overflow: hidden;
      border: 1px solid rgba(125, 211, 252, 0.25);
      box-shadow: 0 14px 32px rgba(2, 132, 199, 0.18);
    }
    .game-hero-header::after {
      content: "❄️";
      position: absolute;
      right: 18px;
      bottom: -24px;
      font-size: 7.5rem;
      opacity: 0.11;
      pointer-events: none;
    }

    .main-game-shell {
      border-radius: 22px;
      border: 1px solid var(--cool-border);
      background: var(--cool-surface);
      box-shadow: 0 10px 28px rgba(15, 23, 42, 0.05);
    }

    /* แถบปุ่มเลือก 8 เกม */
    .game-selector-btn {
      font-weight: 600;
      border-radius: 15px !important;
      padding: 0.78rem 0.65rem;
      transition: all 0.22s ease;
      border: 1.5px solid #e2e8f0;
      background: #f8fafc;
      color: #334155;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 5px;
      font-size: 0.88rem;
    }
    .game-selector-btn:hover {
      transform: translateY(-2px);
      border-color: #38bdf8;
      background: #f0f9ff;
      color: #0369a1;
    }
    .game-selector-btn.active {
      background: linear-gradient(135deg, #0284c7 0%, #0891b2 100%) !important;
      color: #ffffff !important;
      border-color: transparent !important;
      box-shadow: 0 8px 20px rgba(2, 132, 199, 0.3);
    }
    .game-selector-btn .game-icon {
      font-size: 1.45rem;
      line-height: 1;
    }

    /* กล่องแถบสถานะคะแนนและเวลา */
    .hud-box {
      background: var(--cool-hud);
      border: 1px solid var(--cool-border);
      border-radius: 16px;
    }

    /* เอฟเฟกต์ตัวเลขคะแนนลอยเวลาคลิกโดน */
    .floating-pop {
      position: absolute;
      font-weight: 800;
      font-size: 1.05rem;
      pointer-events: none;
      animation: floatScoreUp 0.65s ease-out forwards;
      z-index: 25;
      text-shadow: 0 2px 6px rgba(255, 255, 255, 0.9);
    }
    @keyframes floatScoreUp {
      0% { opacity: 1; transform: translateY(0) scale(0.92); }
      100% { opacity: 0; transform: translateY(-38px) scale(1.15); }
    }

    /* ---- เกมที่ 1: ไอเย็นตก ---- */
    #dropGameArea {
      width: 100%;
      height: 400px;
      background: linear-gradient(180deg, #e0f2fe 0%, #bae6fd 65%, #7dd3fc 100%);
      position: relative;
      border-radius: 18px;
      overflow: hidden;
      border: 2px solid #7dd3fc;
      cursor: crosshair;
      box-shadow: inset 0 4px 16px rgba(2, 132, 199, 0.12);
    }
    .falling-item {
      position: absolute;
      font-size: 2.3rem;
      user-select: none;
      cursor: pointer;
      filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.15));
      transition: transform 0.1s;
    }
    .falling-item:active {
      transform: scale(0.8);
    }

    /* ---- เกมที่ 2: จับคู่ความเย็น ---- */
    #memoryBoard {
      display: grid;
      grid-template-columns: repeat(4, minmax(64px, 84px));
      gap: 12px;
      justify-content: center;
      margin: 0 auto;
    }
    .memory-card {
      width: 100%;
      height: 92px;
      background: #ffffff;
      border: 2px solid #bae6fd;
      border-radius: 14px;
      display: flex;
      justify-content: center;
      align-items: center;
      font-size: 2.2rem;
      cursor: pointer;
      user-select: none;
      transition: transform 0.22s ease, background 0.22s ease, box-shadow 0.22s ease;
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.08);
    }
    .memory-card:hover:not(.matched) {
      transform: translateY(-3px);
      box-shadow: 0 8px 16px rgba(2, 132, 199, 0.18);
    }
    .memory-card.hidden-card {
      color: transparent;
      border-color: transparent;
      background: linear-gradient(135deg, #0f294a 0%, #0284c7 100%);
    }
    .memory-card.hidden-card::after {
      content: "❄️";
      color: rgba(255, 255, 255, 0.92);
      font-size: 1.65rem;
    }
    .memory-card.matched {
      background: #ecfdf5 !important;
      border: 2px solid #10b981 !important;
      cursor: default;
      transform: scale(0.96);
    }
    .memory-card.matched::after {
      content: "";
    }
    @media (max-width: 450px) {
      .memory-card {
        height: 76px;
        font-size: 1.8rem;
      }
    }

    /* ---- เกมที่ 3: ตีตัวร้อน (Whack-a-Heat) ---- */
    #whackBoard {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 14px;
      max-width: 440px;
      margin: 0 auto;
    }
    .whack-hole {
      height: 110px;
      background: radial-gradient(circle at bottom, #cbd5e1 0%, #f1f5f9 75%);
      border: 2px solid #cbd5e1;
      border-radius: 18px;
      display: flex;
      justify-content: center;
      align-items: center;
      font-size: 2.9rem;
      cursor: pointer;
      user-select: none;
      position: relative;
      overflow: hidden;
      box-shadow: inset 0 6px 12px rgba(15, 23, 42, 0.12);
      transition: transform 0.12s, border-color 0.15s;
    }
    .whack-hole:hover {
      border-color: #38bdf8;
    }
    .whack-hole:active {
      transform: scale(0.95);
    }
    .whack-target {
      animation: popUp 0.18s cubic-bezier(0.34, 1.56, 0.64, 1);
    }
    @keyframes popUp {
      0% { transform: translateY(45px) scale(0.5); opacity: 0; }
      100% { transform: translateY(0) scale(1); opacity: 1; }
    }

    /* ---- เกมที่ 4: จูนแอร์ 25°C (Cool Thermostat - อัปเกรดลูกเล่น) ---- */
    .thermo-display {
      font-size: 3.6rem;
      font-weight: 800;
      letter-spacing: 1px;
      font-family: 'Courier New', monospace;
    }
    .thermo-track {
      position: relative;
      height: 52px;
      border-radius: 26px;
      background: linear-gradient(90deg, #0ea5e9 0%, #10b981 42%, #10b981 58%, #f59e0b 76%, #ef4444 100%);
      box-shadow: inset 0 3px 8px rgba(0, 0, 0, 0.25);
      overflow: hidden;
      border: 3px solid #e2e8f0;
    }
    .thermo-sweetspot {
      position: absolute;
      top: 0;
      bottom: 0;
      left: 44%;
      width: 12%;
      background: rgba(255, 255, 255, 0.34);
      border-left: 2px dashed #ffffff;
      border-right: 2px dashed #ffffff;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 0.78rem;
      font-weight: 800;
      color: #ffffff;
      text-shadow: 0 1px 3px rgba(0, 0, 0, 0.75);
      transition: left 0.25s ease, width 0.25s ease;
    }
    .thermo-cursor {
      position: absolute;
      top: -2px;
      bottom: -2px;
      width: 13px;
      background-color: #0f172a;
      border: 2px solid #ffffff;
      border-radius: 7px;
      left: 50%;
      transform: translateX(-50%);
      box-shadow: 0 0 12px rgba(0, 0, 0, 0.65);
    }
    .thermo-round-pills {
      display: flex;
      justify-content: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    .thermo-pill {
      padding: 4px 12px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 700;
      background: #e2e8f0;
      color: #475569;
    }
    .thermo-pill.done {
      background: #dbeafe;
      color: #1d4ed8;
    }
    .thermo-pill.perfect {
      background: #dcfce7;
      color: #15803d;
    }

    /* ---- เกมที่ 5: เรียงท่อแอร์ (Pipe Connect - อัปเกรดเส้นทางซับซ้อน + บล็อกความร้อน + ไหลจริง) ---- */
    .pipe-wrapper {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      flex-wrap: nowrap;
      overflow-x: auto;
      padding: 8px 4px;
    }
    .pipe-endpoint {
      min-width: 86px;
      padding: 12px 8px;
      border-radius: 14px;
      font-weight: 700;
      font-size: 0.78rem;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 4px;
      border: 2px solid #cbd5e1;
      background: #ffffff;
      color: #475569;
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.06);
      transition: all 0.25s ease;
    }
    .pipe-endpoint.source-active {
      background: linear-gradient(135deg, #f97316, #ea580c);
      border-color: #fdba74;
      color: #ffffff;
      box-shadow: 0 0 16px rgba(249, 115, 22, 0.45);
    }
    .pipe-endpoint.target-cooled {
      background: linear-gradient(135deg, #0284c7, #10b981);
      border-color: #6ee7b7;
      color: #ffffff;
      transform: scale(1.06);
      box-shadow: 0 0 22px rgba(16, 185, 129, 0.7);
    }
    #pipeBoard {
      display: grid;
      gap: 8px;
    }
    .pipe-tile {
      width: 68px;
      height: 68px;
      border-radius: 14px;
      background: #ffffff;
      border: 2px solid #cbd5e1;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      user-select: none;
      transition: border-color 0.2s, background-color 0.2s, box-shadow 0.2s;
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.06);
    }
    .pipe-tile:hover:not(.blocked) {
      border-color: #38bdf8;
    }
    .pipe-tile.blocked {
      background: #fef2f2;
      border-color: #fca5a5;
      cursor: not-allowed;
      font-size: 1.55rem;
    }
    .pipe-tile svg {
      width: 54px;
      height: 54px;
      transition: transform 0.22s cubic-bezier(0.34, 1.56, 0.64, 1);
    }
    .pipe-tile .pipe-stroke {
      stroke: #94a3b8;
      stroke-width: 11;
      stroke-linecap: round;
      fill: none;
      transition: stroke 0.2s;
    }
    .pipe-tile.powered {
      background: #f0f9ff;
      border-color: #0284c7;
      box-shadow: 0 0 12px rgba(2, 132, 199, 0.28);
    }
    .pipe-tile.powered .pipe-stroke {
      stroke: #0284c7;
      stroke-dasharray: 24 8;
      animation: flowDash 0.65s linear infinite;
    }
    .pipe-tile.solved {
      background: #ecfdf5 !important;
      border-color: #10b981 !important;
    }
    .pipe-tile.solved .pipe-stroke {
      stroke: #10b981 !important;
      stroke-dasharray: none;
      animation: none;
    }
    @keyframes flowDash {
      from { stroke-dashoffset: 32; }
      to { stroke-dashoffset: 0; }
    }
    @media (max-width: 576px) {
      .pipe-tile { width: 54px; height: 54px; }
      .pipe-tile.blocked { font-size: 1.25rem; }
      .pipe-tile svg { width: 42px; height: 42px; }
      .pipe-endpoint { min-width: 64px; font-size: 0.7rem; padding: 8px 4px; }
    }

    /* ---- เกมที่ 6: จำรหัสรีโมทแอร์ (Simon Remote) ---- */
    #simonBoard {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 14px;
      max-width: 340px;
      margin: 0 auto;
    }
    .simon-pad {
      height: 108px;
      border-radius: 18px;
      border: 2px solid rgba(255, 255, 255, 0.4);
      color: #ffffff;
      font-weight: 700;
      font-size: 1.1rem;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 4px;
      cursor: pointer;
      user-select: none;
      opacity: 0.74;
      transition: transform 0.14s, opacity 0.14s, box-shadow 0.14s;
    }
    .simon-pad.lit, .simon-pad:active {
      opacity: 1;
      transform: scale(1.05);
      box-shadow: 0 0 24px rgba(56, 189, 248, 0.85);
    }

    /* ---- เกมที่ 7: รับไอเย็นลงเครื่อง (Catch Breeze) ---- */
    #catchGameArea {
      width: 100%;
      height: 380px;
      background: linear-gradient(180deg, #e0f2fe 0%, #bae6fd 65%, #7dd3fc 100%);
      position: relative;
      border-radius: 18px;
      overflow: hidden;
      border: 2px solid #7dd3fc;
      user-select: none;
      touch-action: none;
    }
    .catch-paddle {
      position: absolute;
      bottom: 16px;
      width: 104px;
      height: 38px;
      border-radius: 99px;
      background: linear-gradient(135deg, #0284c7 0%, #0891b2 100%);
      border: 2px solid #ffffff;
      color: #ffffff;
      font-weight: 700;
      font-size: 0.9rem;
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 6px 16px rgba(2, 132, 199, 0.45);
      transform: translateX(-50%);
      pointer-events: none;
    }

    /* ---- รองรับ Dark Mode ---- */
    [data-theme="dark"] .main-game-shell {
      background: #1e293b;
      border-color: #334155;
      color: #f1f5f9;
    }
    [data-theme="dark"] .game-selector-btn {
      background: rgba(15, 23, 42, 0.75);
      border-color: #334155;
      color: #cbd5e1;
    }
    [data-theme="dark"] .game-selector-btn:hover {
      border-color: #38bdf8;
      background: rgba(2, 132, 199, 0.16);
      color: #38bdf8;
    }
    [data-theme="dark"] .hud-box {
      background: rgba(15, 23, 42, 0.75);
      border-color: #334155;
    }
    [data-theme="dark"] .floating-pop {
      text-shadow: 0 2px 6px rgba(0, 0, 0, 0.85);
    }
    [data-theme="dark"] #dropGameArea,
    [data-theme="dark"] #catchGameArea {
      background: linear-gradient(180deg, #0c2340 0%, #0f3460 65%, #164e63 100%);
      border-color: #0284c7;
    }
    [data-theme="dark"] #dropStartOverlay h4,
    [data-theme="dark"] #catchStartOverlay h4,
    [data-theme="dark"] #ecoStartBox h5,
    [data-theme="dark"] #ecoPlayBox h4 {
      color: #f8fafc !important;
    }
    [data-theme="dark"] #dropEndOverlay,
    [data-theme="dark"] #catchEndOverlay {
      background: rgba(15, 23, 42, 0.88) !important;
    }
    [data-theme="dark"] .whack-hole {
      background: radial-gradient(circle at bottom, #0f172a 0%, #1e293b 75%);
      border-color: #475569;
    }
    [data-theme="dark"] .memory-card.matched {
      background: rgba(16, 185, 129, 0.18) !important;
    }
    [data-theme="dark"] .thermo-track {
      border-color: #475569;
    }
    [data-theme="dark"] .thermo-pill {
      background: #334155;
      color: #cbd5e1;
    }
    [data-theme="dark"] .pipe-endpoint {
      background: #1e293b;
      border-color: #475569;
      color: #cbd5e1;
    }
    [data-theme="dark"] .pipe-tile {
      background: #1e293b;
      border-color: #475569;
    }
    [data-theme="dark"] .pipe-tile.blocked {
      background: rgba(239, 68, 68, 0.18);
      border-color: #f87171;
    }
    [data-theme="dark"] .pipe-tile .pipe-stroke {
      stroke: #64748b;
    }
    [data-theme="dark"] .pipe-tile.powered {
      background: rgba(2, 132, 199, 0.22);
      border-color: #38bdf8;
    }
    [data-theme="dark"] .pipe-tile.powered .pipe-stroke {
      stroke: #38bdf8;
    }
    [data-theme="dark"] .pipe-tile.solved {
      background: rgba(16, 185, 129, 0.22) !important;
      border-color: #10b981 !important;
    }
    [data-theme="dark"] .pipe-tile.solved .pipe-stroke {
      stroke: #34d399 !important;
    }
  </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<main class="container py-4 py-md-5">
  <div class="row justify-content-center">
    <div class="col-lg-10">

      <!-- ส่วนหัวแบนเนอร์โซนคลายร้อน -->
      <div class="game-hero-header p-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
          <span class="badge bg-info text-dark fw-bold px-3 py-1 rounded-pill mb-2">❄️ <?= htmlspecialchars($store_name) ?> COOL ARCADE</span>
          <h2 class="fw-bold mb-1">🎮 โซนคลายร้อน 8 Mini Games</h2>
          <p class="small text-light opacity-75 mb-0">พักเบรกคลายร้อนกับ 8 มินิเกมธีมความเย็นและประหยัดไฟ พร้อมสถิติแยกตามระดับความยาก</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-outline-light btn-sm px-3 py-2 fw-semibold" id="btnToggleSound">
            🔊 เสียง: เปิด
          </button>
          <a href="index.php" class="btn btn-light btn-sm px-3 py-2 fw-bold text-dark">⬅️ กลับหน้าร้านค้า</a>
        </div>
      </div>

      <!-- การ์ดหลักรวม 8 มินิเกม -->
      <div class="main-game-shell p-3 p-md-4">

        <!-- แถบปุ่มสลับ 8 เกม -->
        <div class="row g-2 mb-4" id="gameTabs" role="tablist">
          <div class="col-6 col-md-3">
            <button class="game-selector-btn active w-100" onclick="switchGameTab('game1', this)" type="button">
              <span class="game-icon">🧊</span>
              <span>1. ไอเย็นตก</span>
            </button>
          </div>
          <div class="col-6 col-md-3">
            <button class="game-selector-btn w-100" onclick="switchGameTab('game2', this)" type="button">
              <span class="game-icon">🃏</span>
              <span>2. จับคู่ความเย็น</span>
            </button>
          </div>
          <div class="col-6 col-md-3">
            <button class="game-selector-btn w-100" onclick="switchGameTab('game3', this)" type="button">
              <span class="game-icon">🔨</span>
              <span>3. ตีตัวร้อน</span>
            </button>
          </div>
          <div class="col-6 col-md-3">
            <button class="game-selector-btn w-100" onclick="switchGameTab('game4', this)" type="button">
              <span class="game-icon">🌡️</span>
              <span>4. จูนแอร์ 25°C</span>
            </button>
          </div>
          <div class="col-6 col-md-3">
            <button class="game-selector-btn w-100" onclick="switchGameTab('game5', this)" type="button">
              <span class="game-icon">🔧</span>
              <span>5. เรียงท่อแอร์</span>
            </button>
          </div>
          <div class="col-6 col-md-3">
            <button class="game-selector-btn w-100" onclick="switchGameTab('game6', this)" type="button">
              <span class="game-icon">📡</span>
              <span>6. จำรหัสรีโมท</span>
            </button>
          </div>
          <div class="col-6 col-md-3">
            <button class="game-selector-btn w-100" onclick="switchGameTab('game7', this)" type="button">
              <span class="game-icon">🛸</span>
              <span>7. รับไอเย็น</span>
            </button>
          </div>
          <div class="col-6 col-md-3">
            <button class="game-selector-btn w-100" onclick="switchGameTab('game8', this)" type="button">
              <span class="game-icon">⚡</span>
              <span>8. แยกเบอร์ 5</span>
            </button>
          </div>
        </div>

        <div class="tab-content" id="gameTabsContent">

          <!-- ==================== เกมที่ 1: ไอเย็นตก ==================== -->
          <div class="tab-pane fade show active" id="game1" role="tabpanel">
            <div class="row g-2 align-items-center mb-3 p-3 hud-box text-center">
              <div class="col-6 col-md-3">
                <label class="form-label mb-1 fw-bold small text-secondary d-block">เลือกเวลาเล่น</label>
                <select id="dropTimeSelect" class="form-select form-select-sm mx-auto" style="max-width: 145px;">
                  <option value="15">15 วินาที (เร็ว)</option>
                  <option value="30" selected>30 วินาที (ปกติ)</option>
                  <option value="45">45 วินาที (จุใจ)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">คะแนนความเย็น</span>
                <span class="fs-4 fw-bold text-primary"><span id="dropScore">0</span> BTU</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">เวลาที่เหลือ</span>
                <span class="fs-4 fw-bold text-danger"><span id="dropTimer">30</span> วิ</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">🏆 สถิติสูงสุด</span>
                <span class="fs-5 fw-bold text-warning"><span id="dropBestScore">0</span> BTU</span>
              </div>
            </div>

            <div id="dropGameArea">
              <div id="dropStartOverlay" class="d-flex flex-column justify-content-center align-items-center h-100 p-3">
                <div class="display-4 mb-2">🧊❄️🍦</div>
                <h4 class="fw-bold text-dark mb-2">กติกาเกมไอเย็นตก</h4>
                <p class="text-muted small mb-4 text-center" style="max-width: 420px;">
                  คลิกจับไอเทมความเย็น ❄️ 🧊 🍦 🍨 ⛄ ที่ตกลงมาให้ทันก่อนแตะพื้น!
                  (คลิกละ <strong>+1,000 BTU</strong>)
                </p>
                <button class="btn btn-primary btn-lg px-5 fw-bold shadow" id="btnStartDrop">🚀 เริ่มเล่นเลย!</button>
              </div>

              <div id="dropEndOverlay" class="d-none flex-column justify-content-center align-items-center h-100 bg-white bg-opacity-75 p-3">
                <h3 class="fw-bold text-success mb-2">🎉 หมดเวลา!</h3>
                <h4 class="fw-bold text-primary mb-1">คะแนนของคุณ: <span id="dropFinalScore">0</span> BTU</h4>
                <div id="dropNewRecordBadge" class="badge bg-warning text-dark mb-3 d-none">🏆 ทำลายสถิติสูงสุดใหม่!</div>
                <button class="btn btn-primary px-4 fw-bold mt-2" id="btnRestartDrop">🔄 เล่นอีกรอบ</button>
              </div>
            </div>
          </div>

          <!-- ==================== เกมที่ 2: จับคู่ความเย็น ==================== -->
          <div class="tab-pane fade" id="game2" role="tabpanel">
            <div class="row g-2 align-items-center mb-3 p-3 hud-box text-center">
              <div class="col-6 col-md-3">
                <label class="form-label mb-1 fw-bold small text-secondary d-block">เลือกระดับความยาก</label>
                <select id="matchLevelSelect" class="form-select form-select-sm mx-auto" style="max-width: 150px;">
                  <option value="easy">ง่าย (8 ใบ)</option>
                  <option value="normal" selected>ปานกลาง (12 ใบ)</option>
                  <option value="hard">ท้าทาย (16 ใบ)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">จับคู่สำเร็จ</span>
                <span class="fs-4 fw-bold text-success"><span id="matchFound">0</span> / <span id="matchTotal">6</span> คู่</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">เวลา / จำนวนครั้ง</span>
                <span class="fs-5 fw-bold"><span id="matchSeconds">0</span> วิ (<span id="matchMoves">0</span> ครั้ง)</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">🏆 สถิติไวสุด (ระดับนี้)</span>
                <span class="fs-5 fw-bold text-warning" id="matchBestTime">--</span>
              </div>
            </div>

            <div class="text-center mb-3">
              <button class="btn btn-success fw-bold px-4 shadow-sm" id="btnRestartMatch">🔄 สับไพ่เริ่มใหม่</button>
            </div>

            <div id="memoryBoardContainer" class="p-4 hud-box text-center">
              <div id="memoryBoard"></div>
            </div>

            <div id="matchVictoryAlert" class="alert alert-success text-center mt-3 mb-0 d-none rounded-4">
              <h5 class="fw-bold mb-1">🏆 ยินดีด้วย! คุณจับคู่ความเย็นครบทั้งหมดแล้ว</h5>
              <p class="small mb-0" id="matchVictoryDesc"></p>
            </div>
          </div>

          <!-- ==================== เกมที่ 3: ตีตัวร้อน (Whack-a-Heat) ==================== -->
          <div class="tab-pane fade" id="game3" role="tabpanel">
            <div class="row g-2 align-items-center mb-3 p-3 hud-box text-center">
              <div class="col-6 col-md-3">
                <label class="form-label mb-1 fw-bold small text-secondary d-block">ระดับความเร็ว</label>
                <select id="whackSpeedSelect" class="form-select form-select-sm mx-auto" style="max-width: 145px;">
                  <option value="900">ช้า (ชิลๆ)</option>
                  <option value="700" selected>ปกติ</option>
                  <option value="500">ด่วนจี๋ (ท้าทาย)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">คะแนนปราบความร้อน</span>
                <span class="fs-4 fw-bold text-danger"><span id="whackScore">0</span> แต้ม</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">เวลาที่เหลือ</span>
                <span class="fs-4 fw-bold"><span id="whackTimer">25</span> วิ</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">🏆 สถิติสูงสุด</span>
                <span class="fs-5 fw-bold text-warning"><span id="whackBestScore">0</span> แต้ม</span>
              </div>
            </div>

            <div class="text-center mb-3">
              <p class="small text-muted mb-2">
                💡 <strong>กติกา:</strong> คลิกตีตัวความร้อน <span class="badge bg-danger">🔥 ☀️ 🥵 (+10 แต้ม)</span> | ห้ามตีโดนไอเย็น <span class="badge bg-info text-dark">❄️ 🧊 (-5 แต้ม)</span>
              </p>
              <button class="btn btn-danger fw-bold px-4 shadow-sm" id="btnStartWhack">🔨 เริ่มปราบความร้อน!</button>
            </div>

            <div class="p-4 hud-box text-center">
              <div id="whackBoard">
                <?php for ($i = 0; $i < 9; $i++): ?>
                  <div class="whack-hole" data-index="<?= $i ?>"></div>
                <?php endfor; ?>
              </div>
            </div>

            <div id="whackResultAlert" class="alert alert-info text-center mt-3 mb-0 d-none rounded-4">
              <h5 class="fw-bold mb-1">🔔 จบเกมปราบความร้อน!</h5>
              <p class="small mb-0" id="whackResultDesc"></p>
            </div>
          </div>

          <!-- ==================== เกมที่ 4: จูนแอร์ 25°C (Cool Thermostat - อัปเกรดใหม่) ==================== -->
          <div class="tab-pane fade" id="game4" role="tabpanel">
            <div class="row g-2 align-items-center mb-3 p-3 hud-box text-center">
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">รอบที่เล่น</span>
                <span class="fs-4 fw-bold"><span id="thermoRound">0</span> / 5</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">เงื่อนไขรอบนี้</span>
                <span class="fs-6 fw-bold text-primary" id="thermoModeLabel">ปกติ • โซนกว้าง</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">คะแนนสะสม</span>
                <span class="fs-4 fw-bold text-success"><span id="thermoScore">0</span> แต้ม</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">🏆 สถิติสูงสุด</span>
                <span class="fs-5 fw-bold text-warning"><span id="thermoBestScore">0</span> / 500</span>
              </div>
            </div>

            <div class="p-4 hud-box text-center">
              <div class="thermo-round-pills mb-3" id="thermoRoundPills">
                <span class="thermo-pill" data-r="1">รอบ 1: --</span>
                <span class="thermo-pill" data-r="2">รอบ 2: --</span>
                <span class="thermo-pill" data-r="3">รอบ 3: --</span>
                <span class="thermo-pill" data-r="4">รอบ 4: --</span>
                <span class="thermo-pill" data-r="5">รอบ 5: --</span>
              </div>

              <h5 class="fw-bold mb-1">🌡️ ล็อกอุณหภูมิให้ตรงเป้า <span class="text-success" id="thermoTargetText">25.0°C</span></h5>
              <p class="text-muted small mb-3">รอบหลังๆ จะมีทั้ง <strong>โซนแคบลง</strong>, <strong>เป้าขยับ</strong> หรือ <strong>ลมแอร์ปะทะเข็ม</strong>! (กดปุ่ม หรือ <strong>Spacebar</strong>)</p>

              <div class="thermo-display text-primary my-3" id="thermoTempDisplay">25.0°C</div>

              <div class="mx-auto mb-2" style="max-width: 580px;">
                <div class="d-flex justify-content-between small fw-bold text-muted px-1 mb-1">
                  <span class="text-info">16°C (หนาวจัด)</span>
                  <span class="text-success" id="thermoZoneHint">🎯 เป้า 25.0°C (เบอร์ 5)</span>
                  <span class="text-danger">34°C (ร้อนจัด)</span>
                </div>
                <div class="thermo-track">
                  <div class="thermo-sweetspot" id="thermoSweetspot">25°C</div>
                  <div class="thermo-cursor" id="thermoCursor"></div>
                </div>
              </div>

              <div id="thermoFeedback" class="fw-bold my-3 text-secondary" style="min-height: 28px;">
                กดปุ่ม "ล็อกอุณหภูมิ!" หรือกด Spacebar เพื่อหยุดเข็ม
              </div>

              <div class="d-flex justify-content-center gap-2 mt-3">
                <button class="btn btn-primary btn-lg px-5 fw-bold shadow" id="btnActionThermo">❄️ ล็อกอุณหภูมิ!</button>
                <button class="btn btn-outline-secondary btn-lg px-4 d-none" id="btnResetThermo">🔄 เล่นใหม่</button>
              </div>
            </div>
          </div>

          <!-- ==================== เกมที่ 5: เรียงท่อแอร์ (Pipe Connect - อัปเกรดใหม่) ==================== -->
          <div class="tab-pane fade" id="game5" role="tabpanel">
            <div class="row g-2 align-items-center mb-3 p-3 hud-box text-center">
              <div class="col-6 col-md-3">
                <label class="form-label mb-1 fw-bold small text-secondary d-block">ระดับความยาก</label>
                <select id="pipeLevelSelect" class="form-select form-select-sm mx-auto" style="max-width: 165px;">
                  <option value="easy">ง่าย (3x4 • 45 วิ)</option>
                  <option value="normal" selected>ปานกลาง (4x4 • 40 วิ)</option>
                  <option value="hard">ท้าทาย (4x5 • 35 วิ)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">ด่าน / คะแนน</span>
                <span class="fs-4 fw-bold text-success">ด่าน <span id="pipeStage">1</span> (<span id="pipeScore">0</span>)</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">เวลาที่เหลือ</span>
                <span class="fs-4 fw-bold text-danger"><span id="pipeTimer">40</span> วิ</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">🏆 สถิติสูงสุด (ระดับนี้)</span>
                <span class="fs-5 fw-bold text-warning"><span id="pipeBestScore">0</span> แต้ม</span>
              </div>
            </div>

            <div class="text-center mb-3">
              <p class="small text-muted mb-2" id="pipeRuleText">
                💡 <strong>กติกา:</strong> คลิกหมุนท่อน้ำยา R32 เชื่อมจาก <strong>☀️ คอยล์ร้อน</strong> ไปยัง <strong>❄️ คอยล์เย็น</strong> หลีกเลี่ยงจุดความร้อน 🔥 • หมุนแล้ว <strong id="pipeRotCount">0</strong> ครั้ง
              </p>
              <button class="btn btn-primary fw-bold px-4 shadow-sm" id="btnStartPipe">🔧 เริ่มเดินท่อแอร์!</button>
            </div>

            <div class="p-3 p-md-4 hud-box text-center position-relative" id="pipeArenaBox">
              <div class="pipe-wrapper">
                <div class="pipe-endpoint source-active" id="pipeSourceNode">
                  <span class="fs-3">☀️</span>
                  <span>คอยล์ร้อน</span>
                  <span class="badge bg-light text-dark" style="font-size: 0.65rem;">R32 OUT ➔</span>
                </div>
                <div id="pipeBoard"></div>
                <div class="pipe-endpoint" id="pipeTargetNode">
                  <span class="fs-3">❄️</span>
                  <span>คอยล์เย็น</span>
                  <span class="badge bg-info text-dark" style="font-size: 0.65rem;">➔ COOL IN</span>
                </div>
              </div>
            </div>

            <div id="pipeResultAlert" class="alert alert-success text-center mt-3 mb-0 d-none rounded-4">
              <h5 class="fw-bold mb-1">🎉 หมดเวลา! สรุปผลการเดินท่อแอร์</h5>
              <p class="small mb-0" id="pipeResultDesc"></p>
            </div>
          </div>

          <!-- ==================== เกมที่ 6: จำรหัสรีโมทแอร์ (Simon Remote) ==================== -->
          <div class="tab-pane fade" id="game6" role="tabpanel">
            <div class="row g-2 align-items-center mb-3 p-3 hud-box text-center">
              <div class="col-6 col-md-3">
                <label class="form-label mb-1 fw-bold small text-secondary d-block">ระดับความเร็วไฟ</label>
                <select id="simonLevelSelect" class="form-select form-select-sm mx-auto" style="max-width: 155px;">
                  <option value="easy">ง่าย (ช้า)</option>
                  <option value="normal" selected>ปานกลาง (ปกติ)</option>
                  <option value="hard">ท้าทาย (เร็วมาก)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">เลเวล / คะแนน</span>
                <span class="fs-4 fw-bold text-success">Lv.<span id="simonLevel">1</span> (<span id="simonScore">0</span>)</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">สถานะรีโมท</span>
                <span class="fs-6 fw-bold text-info" id="simonStatusTxt">พร้อมเริ่มเกม</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">🏆 สถิติสูงสุด (ระดับนี้)</span>
                <span class="fs-5 fw-bold text-warning"><span id="simonBestScore">0</span> แต้ม</span>
              </div>
            </div>

            <div class="text-center mb-3">
              <p class="small text-muted mb-2">
                💡 <strong>กติกา:</strong> จำลำดับไฟปุ่มโหมดรีโมทแอร์ที่กระพริบ แล้วกดตามลำดับให้ถูกต้อง (ยิ่งยากคะแนนต่อรอบยิ่งสูง!)
              </p>
              <button class="btn btn-primary fw-bold px-4 shadow-sm" id="btnStartSimon">📡 เริ่มรับสัญญาณรีโมท!</button>
            </div>

            <div class="p-4 hud-box text-center">
              <div id="simonBoard">
                <div class="simon-pad" data-pad="0" style="background: linear-gradient(135deg, #0284c7, #0369a1);">
                  <span class="fs-2">❄️</span><span>COOL</span>
                </div>
                <div class="simon-pad" data-pad="1" style="background: linear-gradient(135deg, #2563eb, #1d4ed8);">
                  <span class="fs-2">🚀</span><span>TURBO</span>
                </div>
                <div class="simon-pad" data-pad="2" style="background: linear-gradient(135deg, #16a34a, #15803d);">
                  <span class="fs-2">🌱</span><span>ECO</span>
                </div>
                <div class="simon-pad" data-pad="3" style="background: linear-gradient(135deg, #0891b2, #0e7490);">
                  <span class="fs-2">🌬️</span><span>SWING</span>
                </div>
              </div>
            </div>
          </div>

          <!-- ==================== เกมที่ 7: รับไอเย็นลงเครื่อง (Catch Breeze) ==================== -->
          <div class="tab-pane fade" id="game7" role="tabpanel">
            <div class="row g-2 align-items-center mb-3 p-3 hud-box text-center">
              <div class="col-6 col-md-3">
                <label class="form-label mb-1 fw-bold small text-secondary d-block">ระดับความเร็ว</label>
                <select id="catchLevelSelect" class="form-select form-select-sm mx-auto" style="max-width: 155px;">
                  <option value="easy">ง่าย (ช้า + ไอเย็นเยอะ)</option>
                  <option value="normal" selected>ปานกลาง (ปกติ)</option>
                  <option value="hard">ท้าทาย (เร็ว + ลูกไฟเยอะ)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">คะแนนความเย็น</span>
                <span class="fs-4 fw-bold text-primary"><span id="catchScore">0</span> BTU</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">เวลาที่เหลือ</span>
                <span class="fs-4 fw-bold text-danger"><span id="catchTimer">30</span> วิ</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">🏆 สถิติสูงสุด (ระดับนี้)</span>
                <span class="fs-5 fw-bold text-warning"><span id="catchBestScore">0</span> BTU</span>
              </div>
            </div>

            <div id="catchGameArea">
              <div id="catchStartOverlay" class="d-flex flex-column justify-content-center align-items-center h-100 p-3">
                <div class="display-4 mb-2">🛸❄️🔥</div>
                <h4 class="fw-bold text-dark mb-2">กติกาเกมรับไอเย็นลงเครื่อง</h4>
                <p class="text-muted small mb-4 text-center" style="max-width: 440px;">
                  เลื่อนเมาส์ (หรือแตะลากซ้าย-ขวา) เก็บไอเย็น ❄️ 🧊 (<strong>+1,000 BTU</strong>) และหลบลูกไฟความร้อน 🔥 (<strong>-1,500 BTU</strong>)
                </p>
                <button class="btn btn-primary btn-lg px-5 fw-bold shadow" id="btnStartCatch">🚀 เริ่มรับไอเย็น!</button>
              </div>

              <div id="catchEndOverlay" class="d-none flex-column justify-content-center align-items-center h-100 bg-white bg-opacity-75 p-3">
                <h3 class="fw-bold text-success mb-2">🎉 หมดเวลา!</h3>
                <h4 class="fw-bold text-primary mb-1">คะแนนของคุณ: <span id="catchFinalScore">0</span> BTU</h4>
                <div id="catchNewRecordBadge" class="badge bg-warning text-dark mb-3 d-none">🏆 ทำลายสถิติสูงสุดใหม่!</div>
                <button class="btn btn-primary px-4 fw-bold mt-2" id="btnRestartCatch">🔄 เล่นอีกรอบ</button>
              </div>

              <div class="catch-paddle d-none" id="catchPaddle" style="left: 50%;">❄️ AIR</div>
            </div>
          </div>

          <!-- ==================== เกมที่ 8: แยกพลังงานเบอร์ 5 (Eco Sort) ==================== -->
          <div class="tab-pane fade" id="game8" role="tabpanel">
            <div class="row g-2 align-items-center mb-3 p-3 hud-box text-center">
              <div class="col-6 col-md-3">
                <label class="form-label mb-1 fw-bold small text-secondary d-block">ระดับความยาก</label>
                <select id="ecoLevelSelect" class="form-select form-select-sm mx-auto" style="max-width: 155px;">
                  <option value="easy">ง่าย (30 วิ ไม่หักคะแนน)</option>
                  <option value="normal" selected>ปานกลาง (25 วิ ปกติ)</option>
                  <option value="hard">ท้าทาย (20 วิ หักแรง)</option>
                </select>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">คะแนน (คอมโบ <span id="ecoStreak">0</span>x)</span>
                <span class="fs-4 fw-bold text-success"><span id="ecoScore">0</span> แต้ม</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">เวลาที่เหลือ</span>
                <span class="fs-4 fw-bold text-danger"><span id="ecoTimer">25</span> วิ</span>
              </div>
              <div class="col-6 col-md-3">
                <span class="text-secondary small fw-bold d-block">🏆 สถิติสูงสุด (ระดับนี้)</span>
                <span class="fs-5 fw-bold text-warning"><span id="ecoBestScore">0</span> แต้ม</span>
              </div>
            </div>

            <div class="p-4 hud-box text-center">
              <div id="ecoStartBox">
                <div class="display-4 mb-2">⚡🌱5️⃣</div>
                <h5 class="fw-bold mb-1">กติกาเกมคัดแยกพลังงานเบอร์ 5</h5>
                <p class="text-muted small mb-4">กดแยกปุ่มให้ไวที่สุด! (ใช้ปุ่ม <strong>←</strong> และ <strong>→</strong> บนคีย์บอร์ดก็ได้)</p>
                <button class="btn btn-success btn-lg px-5 fw-bold shadow" id="btnStartEco">⚡ เริ่มคัดแยกพลังงาน!</button>
              </div>

              <div id="ecoPlayBox" class="d-none">
                <div class="display-2 my-2" id="ecoCardIcon">❄️</div>
                <h4 class="fw-bold mb-2" id="ecoCardText">ระบบ Inverter ประหยัดไฟ</h4>
                <div class="small fw-semibold mb-4" id="ecoLastStatus" style="min-height: 22px;"></div>
                <div class="d-flex flex-wrap justify-content-center gap-3 mx-auto" style="max-width: 500px;">
                  <button type="button" class="btn btn-success btn-lg flex-fill fw-bold py-3 shadow-sm" id="btnEcoTrue">
                    ✅ ประหยัดไฟเบอร์ 5 (←)
                  </button>
                  <button type="button" class="btn btn-danger btn-lg flex-fill fw-bold py-3 shadow-sm" id="btnEcoFalse">
                    ❌ กินไฟสูง (→)
                  </button>
                </div>
              </div>

              <div id="ecoResultAlert" class="alert alert-success text-center mt-3 mb-0 d-none rounded-4">
                <h5 class="fw-bold mb-1">🎉 หมดเวลา! สรุปคะแนนประหยัดไฟ</h5>
                <p class="small mb-2" id="ecoResultDesc"></p>
                <button class="btn btn-success btn-sm px-4 fw-bold" id="btnRestartEco">🔄 เล่นอีกรอบ</button>
              </div>
            </div>
          </div>

        </div>

      </div>

    </div>
  </div>
</main>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // ========================================================
  // เอฟเฟกต์เสียงสังเคราะห์เบาๆ (เปิด/ปิดได้)
  // ========================================================
  let soundEnabled = localStorage.getItem('air_sound_on') !== '0';
  let audioCtx = null;
  const btnToggleSound = document.getElementById('btnToggleSound');

  function syncSoundButton() {
    btnToggleSound.textContent = soundEnabled ? '🔊 เสียง: เปิด' : '🔇 เสียง: ปิด';
  }
  syncSoundButton();

  btnToggleSound.addEventListener('click', () => {
    soundEnabled = !soundEnabled;
    localStorage.setItem('air_sound_on', soundEnabled ? '1' : '0');
    syncSoundButton();
    if (soundEnabled) playTone(660, 0.08, 'sine', 0.05);
  });

  function playTone(freq = 580, duration = 0.08, type = 'sine', gainVal = 0.06) {
    if (!soundEnabled) return;
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      if (!audioCtx) audioCtx = new Ctx();
      if (audioCtx.state === 'suspended') audioCtx.resume();

      const osc = audioCtx.createOscillator();
      const gain = audioCtx.createGain();
      osc.type = type;
      osc.frequency.setValueAtTime(freq, audioCtx.currentTime);
      gain.gain.setValueAtTime(gainVal, audioCtx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + duration);

      osc.connect(gain);
      gain.connect(audioCtx.destination);
      osc.start();
      osc.stop(audioCtx.currentTime + duration);
    } catch (_) {}
  }

  // ========================================================
  // ตัวช่วยแสดงตัวเลขคะแนนลอย & โหลดสถิติสูงสุด (High Scores)
  // ========================================================
  function showFloatingScore(container, x, y, text, colorClass = 'text-primary') {
    const pop = document.createElement('div');
    pop.className = `floating-pop ${colorClass}`;
    pop.style.left = x + 'px';
    pop.style.top = y + 'px';
    pop.textContent = text;
    container.appendChild(pop);
    setTimeout(() => pop.remove(), 650);
  }

  function loadAllHighScores() {
    document.getElementById('dropBestScore').textContent =
      (parseInt(localStorage.getItem('air_best_drop')) || 0).toLocaleString();
    document.getElementById('whackBestScore').textContent =
      (parseInt(localStorage.getItem('air_best_whack')) || 0).toLocaleString();
    document.getElementById('thermoBestScore').textContent =
      (parseInt(localStorage.getItem('air_best_thermo')) || 0);
    updateMatchBestDisplay();
    updatePipeBestDisplay();
    updateSimonBestDisplay();
    updateCatchBestDisplay();
    updateEcoBestDisplay();
  }

  function updateMatchBestDisplay() {
    const lvl = document.getElementById('matchLevelSelect').value;
    const best = localStorage.getItem('air_best_match_' + lvl);
    document.getElementById('matchBestTime').textContent = best ? (best + ' วิ') : '--';
  }

  function updatePipeBestDisplay() {
    const lvl = document.getElementById('pipeLevelSelect').value;
    document.getElementById('pipeBestScore').textContent =
      (parseInt(localStorage.getItem('air_best_pipe_' + lvl)) || 0).toLocaleString();
  }

  function updateSimonBestDisplay() {
    const lvl = document.getElementById('simonLevelSelect').value;
    document.getElementById('simonBestScore').textContent =
      (parseInt(localStorage.getItem('air_best_simon_' + lvl)) || 0).toLocaleString();
  }

  function updateCatchBestDisplay() {
    const lvl = document.getElementById('catchLevelSelect').value;
    document.getElementById('catchBestScore').textContent =
      (parseInt(localStorage.getItem('air_best_catch_' + lvl)) || 0).toLocaleString();
  }

  function updateEcoBestDisplay() {
    const lvl = document.getElementById('ecoLevelSelect').value;
    document.getElementById('ecoBestScore').textContent =
      (parseInt(localStorage.getItem('air_best_eco_' + lvl)) || 0).toLocaleString();
  }

  // ========================================================
  // ระบบสลับแท็บทั้ง 8 เกม + หยุดเกมที่ไม่ได้เปิดอยู่
  // ========================================================
  let currentActiveTab = 'game1';

  function switchGameTab(targetId, btnElement) {
    currentActiveTab = targetId;
    playTone(520, 0.06, 'triangle', 0.04);

    document.querySelectorAll('#gameTabs .game-selector-btn').forEach(btn => btn.classList.remove('active'));
    btnElement.classList.add('active');

    document.querySelectorAll('#gameTabsContent .tab-pane').forEach(pane => {
      pane.classList.remove('show', 'active');
    });
    const targetPane = document.getElementById(targetId);
    if (targetPane) {
      targetPane.classList.add('show', 'active');
    }

    stopDropGameClean();
    stopWhackGameClean();
    stopThermoLoop();
    stopPipeGameClean();
    stopSimonGameClean();
    stopCatchGameClean();
    stopEcoGameClean();

    if (targetId === 'game2' && memoryBoard.children.length === 0) {
      initMatchGame();
    } else if (targetId === 'game4') {
      initThermoGame();
    }
  }

  // ========================================================
  // เกมที่ 1: ไอเย็นตก (Drop Game)
  // ========================================================
  const dropArea = document.getElementById('dropGameArea');
  const dropTimeSelect = document.getElementById('dropTimeSelect');
  const dropScoreTxt = document.getElementById('dropScore');
  const dropTimerTxt = document.getElementById('dropTimer');
  const dropStartOverlay = document.getElementById('dropStartOverlay');
  const dropEndOverlay = document.getElementById('dropEndOverlay');
  const dropFinalScore = document.getElementById('dropFinalScore');
  const dropNewRecordBadge = document.getElementById('dropNewRecordBadge');
  const btnStartDrop = document.getElementById('btnStartDrop');
  const btnRestartDrop = document.getElementById('btnRestartDrop');

  let dropScore = 0;
  let dropTimeLeft = 30;
  let dropTimerId = null;
  let dropSpawnId = null;

  dropTimeSelect.addEventListener('change', () => {
    dropTimeLeft = parseInt(dropTimeSelect.value);
    dropTimerTxt.textContent = dropTimeLeft;
  });

  function startDropGame() {
    dropScore = 0;
    dropTimeLeft = parseInt(dropTimeSelect.value);
    dropScoreTxt.textContent = dropScore;
    dropTimerTxt.textContent = dropTimeLeft;
    dropNewRecordBadge.classList.add('d-none');

    dropStartOverlay.classList.replace('d-flex', 'd-none');
    dropEndOverlay.classList.replace('d-flex', 'd-none');
    clearDropItems();

    dropTimeSelect.disabled = true;
    playTone(620, 0.1, 'sine', 0.06);

    dropTimerId = setInterval(() => {
      dropTimeLeft--;
      dropTimerTxt.textContent = dropTimeLeft;
      if (dropTimeLeft <= 0) {
        endDropGame();
      }
    }, 1000);

    dropSpawnId = setInterval(spawnDropItem, 480);
  }

  function spawnDropItem() {
    const item = document.createElement('div');
    item.classList.add('falling-item');

    const icons = ['❄️', '🧊', '🍦', '🍨', '⛄', '🍧', '🎐'];
    item.textContent = icons[Math.floor(Math.random() * icons.length)];

    const maxX = Math.max(50, dropArea.clientWidth - 55);
    const startX = Math.random() * maxX;
    item.style.left = startX + 'px';
    item.style.top = '0px';

    dropArea.appendChild(item);

    let posY = 0;
    const fallSpeed = 3.5 + Math.random() * 3.5;
    const fallInterval = setInterval(() => {
      posY += fallSpeed;
      item.style.top = posY + 'px';

      if (posY > dropArea.clientHeight - 45) {
        clearInterval(fallInterval);
        item.remove();
      }
    }, 30);

    item.addEventListener('mousedown', (e) => {
      e.stopPropagation();
      dropScore += 1000;
      dropScoreTxt.textContent = dropScore.toLocaleString();
      playTone(840, 0.07, 'sine', 0.05);

      showFloatingScore(dropArea, parseFloat(item.style.left), posY, '+1,000', 'text-primary');

      clearInterval(fallInterval);
      item.textContent = '✨';
      item.style.transform = 'scale(1.4)';
      setTimeout(() => item.remove(), 140);
    });
  }

  function clearDropItems() {
    dropArea.querySelectorAll('.falling-item').forEach(el => el.remove());
  }

  function endDropGame() {
    clearInterval(dropTimerId);
    clearInterval(dropSpawnId);
    clearDropItems();
    playTone(440, 0.18, 'triangle', 0.06);

    dropTimeSelect.disabled = false;
    dropFinalScore.textContent = dropScore.toLocaleString();

    const prevBest = parseInt(localStorage.getItem('air_best_drop')) || 0;
    if (dropScore > prevBest) {
      localStorage.setItem('air_best_drop', dropScore);
      document.getElementById('dropBestScore').textContent = dropScore.toLocaleString();
      dropNewRecordBadge.classList.remove('d-none');
    }

    dropEndOverlay.classList.replace('d-none', 'd-flex');
  }

  function stopDropGameClean() {
    clearInterval(dropTimerId);
    clearInterval(dropSpawnId);
    clearDropItems();
    dropStartOverlay.classList.replace('d-none', 'd-flex');
    dropEndOverlay.classList.replace('d-flex', 'd-none');
    dropTimeSelect.disabled = false;
  }

  btnStartDrop.addEventListener('click', startDropGame);
  btnRestartDrop.addEventListener('click', startDropGame);

  // ========================================================
  // เกมที่ 2: จับคู่การ์ด (Memory Match Game)
  // ========================================================
  const matchLevelSelect = document.getElementById('matchLevelSelect');
  const memoryBoard = document.getElementById('memoryBoard');
  const matchFoundTxt = document.getElementById('matchFound');
  const matchTotalTxt = document.getElementById('matchTotal');
  const matchSecondsTxt = document.getElementById('matchSeconds');
  const matchMovesTxt = document.getElementById('matchMoves');
  const btnRestartMatch = document.getElementById('btnRestartMatch');
  const matchVictoryAlert = document.getElementById('matchVictoryAlert');
  const matchVictoryDesc = document.getElementById('matchVictoryDesc');

  const ALL_ICONS = ['❄️', '🧊', '⛄', '🌬️', '🍦', '🍧', '🎐', '🏖️'];
  let firstCard = null;
  let secondCard = null;
  let lockBoard = false;
  let matchedPairs = 0;
  let totalPairs = 6;
  let moves = 0;
  let timerSeconds = 0;
  let matchTimerInterval = null;

  function initMatchGame() {
    clearInterval(matchTimerInterval);
    timerSeconds = 0;
    moves = 0;
    matchedPairs = 0;
    firstCard = null;
    secondCard = null;
    lockBoard = false;

    matchSecondsTxt.textContent = 0;
    matchMovesTxt.textContent = 0;
    matchFoundTxt.textContent = 0;
    matchVictoryAlert.classList.add('d-none');
    updateMatchBestDisplay();

    const currentLevel = matchLevelSelect.value;
    totalPairs = currentLevel === 'easy' ? 4 : (currentLevel === 'hard' ? 8 : 6);

    matchTotalTxt.textContent = totalPairs;
    memoryBoard.innerHTML = '';

    const selectedIcons = ALL_ICONS.slice(0, totalPairs);
    const cardDeck = [...selectedIcons, ...selectedIcons].sort(() => Math.random() - 0.5);

    cardDeck.forEach(icon => {
      const card = document.createElement('div');
      card.classList.add('memory-card', 'hidden-card');
      card.dataset.icon = icon;
      card.textContent = icon;
      card.addEventListener('click', flipCard);
      memoryBoard.appendChild(card);
    });

    matchTimerInterval = setInterval(() => {
      timerSeconds++;
      matchSecondsTxt.textContent = timerSeconds;
    }, 1000);
  }

  function flipCard() {
    if (lockBoard || this === firstCard || this.classList.contains('matched')) return;

    this.classList.remove('hidden-card');
    playTone(540, 0.05, 'sine', 0.04);

    if (!firstCard) {
      firstCard = this;
      return;
    }

    secondCard = this;
    moves++;
    matchMovesTxt.textContent = moves;
    checkMatch();
  }

  function checkMatch() {
    if (firstCard.dataset.icon === secondCard.dataset.icon) {
      firstCard.classList.add('matched');
      secondCard.classList.add('matched');
      matchedPairs++;
      matchFoundTxt.textContent = matchedPairs;
      playTone(780, 0.1, 'triangle', 0.05);
      resetCards();

      if (matchedPairs === totalPairs) {
        clearInterval(matchTimerInterval);
        const lvl = matchLevelSelect.value;
        const prevBest = parseInt(localStorage.getItem('air_best_match_' + lvl)) || 99999;
        let recordText = '';
        if (timerSeconds < prevBest) {
          localStorage.setItem('air_best_match_' + lvl, timerSeconds);
          updateMatchBestDisplay();
          recordText = ' 🏆 (สถิติใหม่ไวที่สุด!)';
        }
        matchVictoryDesc.textContent = `ใช้เวลาไป ${timerSeconds} วินาที และเปิดไปทั้งหมด ${moves} ครั้ง!${recordText}`;
        matchVictoryAlert.classList.remove('d-none');
      }
    } else {
      lockBoard = true;
      playTone(280, 0.1, 'sawtooth', 0.03);
      setTimeout(() => {
        firstCard.classList.add('hidden-card');
        secondCard.classList.add('hidden-card');
        resetCards();
      }, 650);
    }
  }

  function resetCards() {
    firstCard = null;
    secondCard = null;
    lockBoard = false;
  }

  btnRestartMatch.addEventListener('click', initMatchGame);
  matchLevelSelect.addEventListener('change', initMatchGame);

  // ========================================================
  // เกมที่ 3: ตีตัวร้อน (Whack-a-Heat)
  // ========================================================
  const whackHoles = document.querySelectorAll('.whack-hole');
  const whackSpeedSelect = document.getElementById('whackSpeedSelect');
  const whackScoreTxt = document.getElementById('whackScore');
  const whackTimerTxt = document.getElementById('whackTimer');
  const btnStartWhack = document.getElementById('btnStartWhack');
  const whackResultAlert = document.getElementById('whackResultAlert');
  const whackResultDesc = document.getElementById('whackResultDesc');

  const HEAT_ICONS = ['🔥', '☀️', '🥵'];
  const COOL_ICONS = ['❄️', '🧊'];

  let whackScore = 0;
  let whackTimeLeft = 25;
  let whackTimerId = null;
  let whackMoleId = null;

  function startWhackGame() {
    stopWhackGameClean();
    whackScore = 0;
    whackTimeLeft = 25;
    whackScoreTxt.textContent = whackScore;
    whackTimerTxt.textContent = whackTimeLeft;
    whackResultAlert.classList.add('d-none');
    whackSpeedSelect.disabled = true;
    btnStartWhack.textContent = '🔄 เริ่มใหม่';
    playTone(620, 0.1, 'sine', 0.06);

    const speed = parseInt(whackSpeedSelect.value);

    popRandomTarget();
    whackMoleId = setInterval(popRandomTarget, speed);
    whackTimerId = setInterval(() => {
      whackTimeLeft--;
      whackTimerTxt.textContent = whackTimeLeft;
      if (whackTimeLeft <= 0) {
        endWhackGame();
      }
    }, 1000);
  }

  function popRandomTarget() {
    whackHoles.forEach(h => {
      h.innerHTML = '';
      h.dataset.type = '';
    });

    const idx = Math.floor(Math.random() * whackHoles.length);
    const hole = whackHoles[idx];

    const isHeat = Math.random() < 0.75;
    const icon = isHeat
      ? HEAT_ICONS[Math.floor(Math.random() * HEAT_ICONS.length)]
      : COOL_ICONS[Math.floor(Math.random() * COOL_ICONS.length)];

    hole.dataset.type = isHeat ? 'heat' : 'cool';
    hole.innerHTML = `<span class="whack-target">${icon}</span>`;
  }

  whackHoles.forEach(hole => {
    hole.addEventListener('mousedown', () => {
      if (!hole.dataset.type) return;

      if (hole.dataset.type === 'heat') {
        whackScore += 10;
        hole.innerHTML = '💥';
        playTone(760, 0.07, 'sine', 0.05);
        showFloatingScore(hole, 35, 15, '+10', 'text-success');
      } else if (hole.dataset.type === 'cool') {
        whackScore = Math.max(0, whackScore - 5);
        hole.innerHTML = '🥶';
        playTone(240, 0.12, 'sawtooth', 0.04);
        showFloatingScore(hole, 35, 15, '-5', 'text-danger');
      }

      hole.dataset.type = '';
      whackScoreTxt.textContent = whackScore;
    });
  });

  function endWhackGame() {
    stopWhackGameClean();
    btnStartWhack.textContent = '🔨 เล่นอีกรอบ!';

    const prevBest = parseInt(localStorage.getItem('air_best_whack')) || 0;
    let recordText = '';
    if (whackScore > prevBest) {
      localStorage.setItem('air_best_whack', whackScore);
      document.getElementById('whackBestScore').textContent = whackScore.toLocaleString();
      recordText = ' 🏆 (ทำลายสถิติสูงสุดใหม่!)';
    }

    whackResultDesc.textContent = `คุณปราบความร้อนทำคะแนนได้ทั้งหมด ${whackScore} แต้ม!${recordText}`;
    whackResultAlert.classList.remove('d-none');
  }

  function stopWhackGameClean() {
    clearInterval(whackTimerId);
    clearInterval(whackMoleId);
    whackHoles.forEach(h => {
      h.innerHTML = '';
      h.dataset.type = '';
    });
    whackSpeedSelect.disabled = false;
  }

  btnStartWhack.addEventListener('click', startWhackGame);

  // ========================================================
  // เกมที่ 4: จูนแอร์ 25°C (Cool Thermostat - อัปเกรดลูกเล่นรายรอบ)
  // ========================================================
  const thermoRoundTxt = document.getElementById('thermoRound');
  const thermoModeLabel = document.getElementById('thermoModeLabel');
  const thermoScoreTxt = document.getElementById('thermoScore');
  const thermoTempDisplay = document.getElementById('thermoTempDisplay');
  const thermoCursor = document.getElementById('thermoCursor');
  const thermoSweetspot = document.getElementById('thermoSweetspot');
  const thermoTargetText = document.getElementById('thermoTargetText');
  const thermoZoneHint = document.getElementById('thermoZoneHint');
  const thermoFeedback = document.getElementById('thermoFeedback');
  const thermoRoundPills = document.querySelectorAll('#thermoRoundPills .thermo-pill');
  const btnActionThermo = document.getElementById('btnActionThermo');
  const btnResetThermo = document.getElementById('btnResetThermo');

  const THERMO_ROUNDS = [
    { targetTemp: 25.0, widthPct: 14, speed: 1.35, wind: 0,    label: 'รอบ 1: โซนกว้าง • ลมนิ่ง' },
    { targetTemp: 25.0, widthPct: 10, speed: 1.75, wind: 0,    label: 'รอบ 2: โซนแคบลง!' },
    { targetTemp: 24.0, widthPct: 10, speed: 2.05, wind: 0,    label: 'รอบ 3: เป้าขยับ 24.0°C!' },
    { targetTemp: 25.0, widthPct: 9,  speed: 2.30, wind: 0.28, label: 'รอบ 4: มีลมแอร์ปะทะเข็ม!' },
    { targetTemp: 26.0, widthPct: 8,  speed: 2.65, wind: 0.36, label: 'รอบ 5: โซนจิ๋ว + ลมแรง!' }
  ];

  let thermoPos = 50;
  let thermoDir = 1;
  let thermoRound = 1;
  let thermoScore = 0;
  let thermoAnimId = null;
  let isThermoRunning = false;

  function posToTemp(pos) {
    return (16 + (pos / 100) * 18).toFixed(1);
  }

  function tempToPos(temp) {
    return ((temp - 16) / 18) * 100;
  }

  function applyThermoRoundConfig(rIdx) {
    const cfg = THERMO_ROUNDS[rIdx - 1] || THERMO_ROUNDS[0];
    const centerPct = tempToPos(cfg.targetTemp);
    const leftPct = Math.max(4, Math.min(96 - cfg.widthPct, centerPct - cfg.widthPct / 2));

    thermoSweetspot.style.left = leftPct + '%';
    thermoSweetspot.style.width = cfg.widthPct + '%';
    thermoSweetspot.textContent = cfg.targetTemp.toFixed(0) + '°C';
    thermoTargetText.textContent = cfg.targetTemp.toFixed(1) + '°C';
    thermoZoneHint.textContent = `🎯 เป้า ${cfg.targetTemp.toFixed(1)}°C`;
    thermoModeLabel.textContent = cfg.label;
  }

  function initThermoGame() {
    stopThermoLoop();
    thermoRound = 1;
    thermoScore = 0;
    thermoPos = 15;
    thermoDir = 1;

    thermoRoundTxt.textContent = thermoRound;
    thermoScoreTxt.textContent = thermoScore;
    thermoFeedback.className = 'fw-bold my-3 text-secondary';
    thermoFeedback.textContent = 'กดปุ่ม "ล็อกอุณหภูมิ!" หรือกด Spacebar เมื่อเข็มวิ่งเข้าโซนเป้าหมาย';
    btnActionThermo.classList.remove('d-none');
    btnActionThermo.disabled = false;
    btnResetThermo.classList.add('d-none');

    thermoRoundPills.forEach((pill, i) => {
      pill.className = 'thermo-pill';
      pill.textContent = `รอบ ${i + 1}: --`;
    });

    applyThermoRoundConfig(thermoRound);
    startThermoLoop();
  }

  function startThermoLoop() {
    isThermoRunning = true;
    const cfg = THERMO_ROUNDS[thermoRound - 1] || THERMO_ROUNDS[0];

    function step() {
      if (!isThermoRunning) return;
      const windPull = cfg.wind ? Math.sin(performance.now() * 0.0045) * cfg.wind : 0;
      thermoPos += (thermoDir * cfg.speed) + windPull;

      if (thermoPos >= 100) {
        thermoPos = 100;
        thermoDir = -1;
      } else if (thermoPos <= 0) {
        thermoPos = 0;
        thermoDir = 1;
      }
      thermoCursor.style.left = thermoPos + '%';
      thermoTempDisplay.textContent = posToTemp(thermoPos) + '°C';
      thermoAnimId = requestAnimationFrame(step);
    }
    thermoAnimId = requestAnimationFrame(step);
  }

  function stopThermoLoop() {
    isThermoRunning = false;
    if (thermoAnimId) cancelAnimationFrame(thermoAnimId);
  }

  function lockThermostat() {
    if (!isThermoRunning || btnActionThermo.disabled) return;
    stopThermoLoop();

    const cfg = THERMO_ROUNDS[thermoRound - 1] || THERMO_ROUNDS[0];
    const temp = parseFloat(posToTemp(thermoPos));
    const diff = Math.abs(temp - cfg.targetTemp);
    let points = 0;
    let msg = '';
    let pillClass = 'thermo-pill done';

    if (diff <= 0.35) {
      points = 100;
      pillClass = 'thermo-pill perfect';
      playTone(880, 0.14, 'sine', 0.06);
      msg = `🎯 เป๊ะมาก! (${temp}°C vs เป้า ${cfg.targetTemp.toFixed(1)}°C) (+100 แต้ม)`;
      thermoFeedback.className = 'fw-bold my-3 text-success';
    } else if (diff <= 1.2) {
      points = 65;
      playTone(680, 0.1, 'sine', 0.05);
      msg = `❄️ เยี่ยมเลย! (${temp}°C) ใกล้เป้ามาก (+65 แต้ม)`;
      thermoFeedback.className = 'fw-bold my-3 text-primary';
    } else if (diff <= 2.4) {
      points = 30;
      playTone(500, 0.08, 'triangle', 0.04);
      msg = `🌬️ พอใช้ได้ (${temp}°C) ห่างเป้าเล็กน้อย (+30 แต้ม)`;
      thermoFeedback.className = 'fw-bold my-3 text-warning';
    } else {
      points = 0;
      playTone(250, 0.12, 'sawtooth', 0.04);
      msg = `🔥 คลาดเป้าไปหน่อย (${temp}°C vs เป้า ${cfg.targetTemp.toFixed(1)}°C) (+0 แต้ม)`;
      thermoFeedback.className = 'fw-bold my-3 text-danger';
    }

    const activePill = thermoRoundPills[thermoRound - 1];
    if (activePill) {
      activePill.className = pillClass;
      activePill.textContent = `รอบ ${thermoRound}: +${points}`;
    }

    thermoScore += points;
    thermoScoreTxt.textContent = thermoScore;
    thermoFeedback.textContent = msg;

    if (thermoRound < 5) {
      btnActionThermo.disabled = true;
      setTimeout(() => {
        thermoRound++;
        thermoRoundTxt.textContent = thermoRound;
        applyThermoRoundConfig(thermoRound);
        btnActionThermo.disabled = false;
        startThermoLoop();
      }, 1150);
    } else {
      const prevBest = parseInt(localStorage.getItem('air_best_thermo')) || 0;
      let recordText = '';
      if (thermoScore > prevBest) {
        localStorage.setItem('air_best_thermo', thermoScore);
        document.getElementById('thermoBestScore').textContent = thermoScore;
        recordText = ' 🏆 (ทำลายสถิติสูงสุดใหม่!)';
      }
      thermoFeedback.textContent = `🏆 จบครบ 5 รอบ! คะแนนรวมของคุณคือ ${thermoScore} / 500 แต้ม${recordText}`;
      btnActionThermo.classList.add('d-none');
      btnResetThermo.classList.remove('d-none');
    }
  }

  btnActionThermo.addEventListener('click', lockThermostat);
  btnResetThermo.addEventListener('click', initThermoGame);

  document.addEventListener('keydown', (e) => {
    if (e.code === 'Space' && currentActiveTab === 'game4') {
      e.preventDefault();
      lockThermostat();
    } else if (e.code === 'ArrowLeft' && currentActiveTab === 'game8' && isEcoPlaying) {
      e.preventDefault();
      answerEco(true);
    } else if (e.code === 'ArrowRight' && currentActiveTab === 'game8' && isEcoPlaying) {
      e.preventDefault();
      answerEco(false);
    }
  });

  // ========================================================
  // เกมที่ 5: เรียงท่อแอร์ (Pipe Connect - เส้นทางซับซ้อนขึ้น + บล็อกความร้อน)
  // ========================================================
  const pipeLevelSelect = document.getElementById('pipeLevelSelect');
  const pipeArenaBox    = document.getElementById('pipeArenaBox');
  const pipeBoard       = document.getElementById('pipeBoard');
  const pipeTargetNode  = document.getElementById('pipeTargetNode');
  const pipeStageTxt    = document.getElementById('pipeStage');
  const pipeScoreTxt    = document.getElementById('pipeScore');
  const pipeTimerTxt    = document.getElementById('pipeTimer');
  const pipeRotCountTxt = document.getElementById('pipeRotCount');
  const btnStartPipe    = document.getElementById('btnStartPipe');
  const pipeResultAlert = document.getElementById('pipeResultAlert');
  const pipeResultDesc  = document.getElementById('pipeResultDesc');

  const PIPE_CONFIG = {
    easy:   { rows: 3, cols: 4, time: 45, points: 120, blocks: 1 },
    normal: { rows: 4, cols: 4, time: 40, points: 180, blocks: 2 },
    hard:   { rows: 4, cols: 5, time: 35, points: 250, blocks: 3 }
  };

  const PIPE_SHAPES = {
    straight: {
      dirs: [0, 1, 0, 1],
      svg: '<line class="pipe-stroke" x1="4" y1="30" x2="56" y2="30" />'
    },
    elbow: {
      dirs: [1, 1, 0, 0],
      svg: '<path class="pipe-stroke" d="M 30 4 L 30 30 L 56 30" />'
    },
    tee: {
      dirs: [1, 1, 1, 0],
      svg: '<path class="pipe-stroke" d="M 30 4 L 30 56 M 30 30 L 56 30" />'
    }
  };

  let pipeScore = 0;
  let pipeStage = 1;
  let pipeRotCount = 0;
  let pipeTimeLeft = 40;
  let pipeTimerId = null;
  let isPipePlaying = false;
  let isPipeTransitioning = false;
  let pipeGrid = [];
  let pipeStartRow = 0;

  pipeLevelSelect.addEventListener('change', () => {
    const cfg = PIPE_CONFIG[pipeLevelSelect.value];
    pipeTimerTxt.textContent = cfg.time;
    updatePipeBestDisplay();
  });

  function getRotatedDirs(type, rot) {
    const base = PIPE_SHAPES[type].dirs;
    const steps = ((rot % 4) + 4) % 4;
    return [
      base[(4 - steps) % 4],
      base[(5 - steps) % 4],
      base[(6 - steps) % 4],
      base[(7 - steps) % 4]
    ];
  }

  function startPipeGame() {
    stopPipeGameClean();
    const cfg = PIPE_CONFIG[pipeLevelSelect.value];
    pipeScore = 0;
    pipeStage = 1;
    pipeRotCount = 0;
    pipeTimeLeft = cfg.time;
    isPipePlaying = true;
    isPipeTransitioning = false;

    pipeScoreTxt.textContent = pipeScore;
    pipeStageTxt.textContent = pipeStage;
    pipeRotCountTxt.textContent = pipeRotCount;
    pipeTimerTxt.textContent = pipeTimeLeft;
    pipeResultAlert.classList.add('d-none');
    pipeLevelSelect.disabled = true;
    btnStartPipe.textContent = '🔄 เริ่มใหม่';

    buildPipeStage();
    pipeTimerId = setInterval(() => {
      pipeTimeLeft--;
      pipeTimerTxt.textContent = pipeTimeLeft;
      if (pipeTimeLeft <= 0) {
        endPipeGame();
      }
    }, 1000);
  }

  function buildPipeStage() {
    const cfg = PIPE_CONFIG[pipeLevelSelect.value];
    const { rows, cols } = cfg;
    isPipeTransitioning = false;
    pipeTargetNode.classList.remove('target-cooled');

    // สร้างเส้นทางหลักที่บังคับให้มีการเลี้ยวขึ้น-ลงหลายจุดตามด่าน
    let r = Math.floor(Math.random() * rows);
    let c = 0;
    pipeStartRow = r;
    const path = [{ r, c }];
    const visited = Array.from({ length: rows }, () => Array(cols).fill(false));
    visited[r][c] = true;

    let minTurns = Math.min(rows + 1, 2 + Math.floor(pipeStage / 2));
    let turnsMade = 0;
    let lastMove = 'right';

    while (c < cols - 1) {
      const options = [];
      const canUp = r > 0 && !visited[r - 1][c];
      const canDown = r < rows - 1 && !visited[r + 1][c];
      const canRight = c < cols - 1;

      if (turnsMade < minTurns && (canUp || canDown)) {
        if (canUp) options.push({ r: r - 1, c, move: 'up', w: 4 });
        if (canDown) options.push({ r: r + 1, c, move: 'down', w: 4 });
        if (canRight && turnsMade >= 1) options.push({ r, c: c + 1, move: 'right', w: 1 });
      } else {
        if (canRight) options.push({ r, c: c + 1, move: 'right', w: 3 });
        if (canUp) options.push({ r: r - 1, c, move: 'up', w: 2 });
        if (canDown) options.push({ r: r + 1, c, move: 'down', w: 2 });
      }

      const pool = [];
      options.forEach(op => {
        for (let k = 0; k < op.w; k++) pool.push(op);
      });
      const chosen = pool[Math.floor(Math.random() * pool.length)];
      if (chosen.move !== lastMove) turnsMade++;
      lastMove = chosen.move;

      r = chosen.r;
      c = chosen.c;
      visited[r][c] = true;
      path.push({ r, c });
    }

    pipeGrid = Array.from({ length: rows }, () => Array(cols).fill(null));
    for (let i = 0; i < path.length; i++) {
      const curr = path[i];
      const prev = i > 0 ? path[i - 1] : { r: curr.r, c: -1 };
      const next = i < path.length - 1 ? path[i + 1] : { r: curr.r, c: cols };

      const need = [0, 0, 0, 0];
      [prev, next].forEach(nb => {
        if (nb.r < curr.r) need[0] = 1;
        if (nb.c > curr.c) need[1] = 1;
        if (nb.r > curr.r) need[2] = 1;
        if (nb.c < curr.c) need[3] = 1;
      });

      const isStraight = (need[0] && need[2]) || (need[1] && need[3]);
      let type = isStraight ? 'straight' : 'elbow';
      if (Math.random() < 0.22) type = 'tee';

      const randRot = Math.floor(Math.random() * 4);
      pipeGrid[curr.r][curr.c] = {
        type,
        rot: randRot,
        visualDeg: randRot * 90,
        blocked: false
      };
    }

    // วางบล็อกความร้อน (🔥) นอกเส้นทางหลักเพื่อเพิ่มความท้าทาย
    const blockTarget = Math.min(cfg.blocks + Math.floor((pipeStage - 1) / 2), 4);
    let placedBlocks = 0;
    const candidates = [];
    for (let rr = 0; rr < rows; rr++) {
      for (let cc = 0; cc < cols; cc++) {
        if (!visited[rr][cc]) candidates.push({ rr, cc });
      }
    }
    candidates.sort(() => Math.random() - 0.5);
    for (const spot of candidates) {
      if (placedBlocks >= blockTarget) break;
      pipeGrid[spot.rr][spot.cc] = { blocked: true };
      placedBlocks++;
    }

    const randomTypes = ['straight', 'elbow', 'tee'];
    for (let rr = 0; rr < rows; rr++) {
      for (let cc = 0; cc < cols; cc++) {
        if (!pipeGrid[rr][cc]) {
          const t = randomTypes[Math.floor(Math.random() * randomTypes.length)];
          const rot = Math.floor(Math.random() * 4);
          pipeGrid[rr][cc] = { type: t, rot, visualDeg: rot * 90, blocked: false };
        }
      }
    }

    if (evaluatePipeFlow().solved && !pipeGrid[pipeStartRow][0].blocked) {
      pipeGrid[pipeStartRow][0].rot = (pipeGrid[pipeStartRow][0].rot + 1) % 4;
      pipeGrid[pipeStartRow][0].visualDeg += 90;
    }

    renderPipeBoard();
  }

  function evaluatePipeFlow() {
    const cfg = PIPE_CONFIG[pipeLevelSelect.value];
    const { rows, cols } = cfg;
    const powered = Array.from({ length: rows }, () => Array(cols).fill(false));
    const queue = [];

    for (let r = 0; r < rows; r++) {
      const cell = pipeGrid[r][0];
      if (!cell || cell.blocked) continue;
      const dirs = getRotatedDirs(cell.type, cell.rot);
      if (dirs[3] === 1) {
        powered[r][0] = true;
        queue.push({ r, c: 0 });
      }
    }

    const dr = [-1, 0, 1, 0];
    const dc = [0, 1, 0, -1];
    const opp = [2, 3, 0, 1];

    while (queue.length > 0) {
      const { r, c } = queue.shift();
      const dirs = getRotatedDirs(pipeGrid[r][c].type, pipeGrid[r][c].rot);

      for (let d = 0; d < 4; d++) {
        if (dirs[d] === 1) {
          const nr = r + dr[d];
          const nc = c + dc[d];
          if (nr >= 0 && nr < rows && nc >= 0 && nc < cols && !powered[nr][nc]) {
            const nb = pipeGrid[nr][nc];
            if (!nb || nb.blocked) continue;
            const nbDirs = getRotatedDirs(nb.type, nb.rot);
            if (nbDirs[opp[d]] === 1) {
              powered[nr][nc] = true;
              queue.push({ r: nr, c: nc });
            }
          }
        }
      }
    }

    let solved = false;
    for (let r = 0; r < rows; r++) {
      if (powered[r][cols - 1]) {
        const lastCell = pipeGrid[r][cols - 1];
        if (lastCell && !lastCell.blocked) {
          const dirs = getRotatedDirs(lastCell.type, lastCell.rot);
          if (dirs[1] === 1) {
            solved = true;
            break;
          }
        }
      }
    }

    return { powered, solved };
  }

  function renderPipeBoard() {
    const cfg = PIPE_CONFIG[pipeLevelSelect.value];
    const { rows, cols } = cfg;
    const { powered, solved } = evaluatePipeFlow();

    pipeBoard.style.gridTemplateColumns = `repeat(${cols}, 1fr)`;
    pipeBoard.innerHTML = '';

    for (let r = 0; r < rows; r++) {
      for (let c = 0; c < cols; c++) {
        const cell = pipeGrid[r][c];
        const tile = document.createElement('div');

        if (cell.blocked) {
          tile.className = 'pipe-tile blocked';
          tile.title = 'จุดความร้อนสูง หมุนท่อผ่านไม่ได้';
          tile.textContent = '🔥';
          pipeBoard.appendChild(tile);
          continue;
        }

        tile.className = 'pipe-tile' + (powered[r][c] ? ' powered' : '') + (solved ? ' solved' : '');
        tile.innerHTML = `<svg viewBox="0 0 60 60" style="transform: rotate(${cell.visualDeg}deg);">${PIPE_SHAPES[cell.type].svg}</svg>`;

        tile.addEventListener('click', () => {
          if (!isPipePlaying || isPipeTransitioning) return;
          cell.rot = (cell.rot + 1) % 4;
          cell.visualDeg += 90;
          pipeRotCount++;
          pipeRotCountTxt.textContent = pipeRotCount;
          playTone(460, 0.05, 'sine', 0.04);
          renderPipeBoard();
        });

        pipeBoard.appendChild(tile);
      }
    }

    if (solved && isPipePlaying && !isPipeTransitioning) {
      isPipeTransitioning = true;
      pipeTargetNode.classList.add('target-cooled');
      const bonus = Math.max(0, pipeTimeLeft * 5);
      const earned = cfg.points + bonus;
      pipeScore += earned;
      pipeStage++;
      pipeScoreTxt.textContent = pipeScore;
      pipeStageTxt.textContent = pipeStage;
      playTone(820, 0.14, 'triangle', 0.06);

      showFloatingScore(pipeArenaBox, pipeArenaBox.clientWidth / 2 - 42, 80, `+${earned} แต้ม!`, 'text-success');

      setTimeout(() => {
        if (isPipePlaying) buildPipeStage();
      }, 550);
    }
  }

  function endPipeGame() {
    stopPipeGameClean();
    btnStartPipe.textContent = '🔧 เล่นอีกรอบ!';

    const lvl = pipeLevelSelect.value;
    const prevBest = parseInt(localStorage.getItem('air_best_pipe_' + lvl)) || 0;
    let recordText = '';
    if (pipeScore > prevBest) {
      localStorage.setItem('air_best_pipe_' + lvl, pipeScore);
      updatePipeBestDisplay();
      recordText = ' 🏆 (ทำลายสถิติสูงสุดใหม่!)';
    }
    pipeResultDesc.textContent = `เดินท่อผ่านไป ${pipeStage - 1} ด่าน (หมุนรวม ${pipeRotCount} ครั้ง) ทำได้ ${pipeScore} แต้ม!${recordText}`;
    pipeResultAlert.classList.remove('d-none');
  }

  function stopPipeGameClean() {
    isPipePlaying = false;
    isPipeTransitioning = false;
    clearInterval(pipeTimerId);
    pipeLevelSelect.disabled = false;
  }

  btnStartPipe.addEventListener('click', startPipeGame);

  // ========================================================
  // เกมที่ 6: จำรหัสรีโมทแอร์ (Simon Remote)
  // ========================================================
  const simonLevelSelect = document.getElementById('simonLevelSelect');
  const simonPads = document.querySelectorAll('#simonBoard .simon-pad');
  const simonLevelTxt = document.getElementById('simonLevel');
  const simonScoreTxt = document.getElementById('simonScore');
  const simonStatusTxt = document.getElementById('simonStatusTxt');
  const btnStartSimon = document.getElementById('btnStartSimon');

  const SIMON_CONFIG = {
    easy:   { stepDelay: 680, litMs: 380, points: 50 },
    normal: { stepDelay: 500, litMs: 260, points: 75 },
    hard:   { stepDelay: 320, litMs: 170, points: 110 }
  };
  const SIMON_TONES = [523.25, 659.25, 783.99, 987.77];

  let simonSeq = [];
  let simonUserStep = 0;
  let simonScore = 0;
  let simonAccepting = false;
  let simonTimeouts = [];

  simonLevelSelect.addEventListener('change', updateSimonBestDisplay);

  function startSimonGame() {
    stopSimonGameClean();
    simonSeq = [];
    simonScore = 0;
    simonScoreTxt.textContent = 0;
    simonLevelTxt.textContent = 1;
    simonLevelSelect.disabled = true;
    btnStartSimon.textContent = '🔄 เริ่มใหม่';
    nextSimonRound();
  }

  function flashSimonPad(padIdx, customLitMs = null) {
    const cfg = SIMON_CONFIG[simonLevelSelect.value];
    const el = simonPads[padIdx];
    if (!el) return;
    el.classList.add('lit');
    playTone(SIMON_TONES[padIdx] || 600, 0.12, 'sine', 0.05);
    const t = setTimeout(() => el.classList.remove('lit'), customLitMs || cfg.litMs);
    simonTimeouts.push(t);
  }

  function nextSimonRound() {
    const cfg = SIMON_CONFIG[simonLevelSelect.value];
    simonAccepting = false;
    simonUserStep = 0;
    simonSeq.push(Math.floor(Math.random() * 4));
    simonLevelTxt.textContent = simonSeq.length;
    simonStatusTxt.textContent = '👀 จำสัญญาณไฟ...';

    simonSeq.forEach((padIdx, i) => {
      const t = setTimeout(() => {
        flashSimonPad(padIdx, cfg.litMs);
        if (i === simonSeq.length - 1) {
          const t2 = setTimeout(() => {
            simonAccepting = true;
            simonStatusTxt.textContent = '👆 ตาคุณกดตามลำดับ!';
          }, cfg.litMs + 80);
          simonTimeouts.push(t2);
        }
      }, (i + 1) * cfg.stepDelay);
      simonTimeouts.push(t);
    });
  }

  simonPads.forEach(pad => {
    pad.addEventListener('click', () => {
      if (!simonAccepting) return;
      const cfg = SIMON_CONFIG[simonLevelSelect.value];
      const idx = parseInt(pad.dataset.pad);
      flashSimonPad(idx, 200);

      if (idx === simonSeq[simonUserStep]) {
        simonUserStep++;
        if (simonUserStep === simonSeq.length) {
          simonAccepting = false;
          simonScore += cfg.points;
          simonScoreTxt.textContent = simonScore;
          simonStatusTxt.textContent = '✅ ถูกต้อง! เตรียมด่านถัดไป...';

          const lvl = simonLevelSelect.value;
          const prevBest = parseInt(localStorage.getItem('air_best_simon_' + lvl)) || 0;
          if (simonScore > prevBest) {
            localStorage.setItem('air_best_simon_' + lvl, simonScore);
            updateSimonBestDisplay();
          }

          const t = setTimeout(nextSimonRound, 600);
          simonTimeouts.push(t);
        }
      } else {
        simonAccepting = false;
        simonLevelSelect.disabled = false;
        playTone(210, 0.22, 'sawtooth', 0.05);
        simonStatusTxt.textContent = `❌ กดผิด! จบที่ ${simonScore} แต้ม`;
        btnStartSimon.textContent = '📡 เล่นอีกรอบ!';
      }
    });
  });

  function stopSimonGameClean() {
    simonAccepting = false;
    simonTimeouts.forEach(t => clearTimeout(t));
    simonTimeouts = [];
    simonPads.forEach(p => p.classList.remove('lit'));
    simonLevelSelect.disabled = false;
  }

  btnStartSimon.addEventListener('click', startSimonGame);

  // ========================================================
  // เกมที่ 7: รับไอเย็นลงเครื่อง (Catch Breeze)
  // ========================================================
  const catchLevelSelect = document.getElementById('catchLevelSelect');
  const catchArea = document.getElementById('catchGameArea');
  const catchStartOverlay = document.getElementById('catchStartOverlay');
  const catchEndOverlay = document.getElementById('catchEndOverlay');
  const catchPaddle = document.getElementById('catchPaddle');
  const catchScoreTxt = document.getElementById('catchScore');
  const catchTimerTxt = document.getElementById('catchTimer');
  const catchFinalScore = document.getElementById('catchFinalScore');
  const catchNewRecordBadge = document.getElementById('catchNewRecordBadge');
  const btnStartCatch = document.getElementById('btnStartCatch');
  const btnRestartCatch = document.getElementById('btnRestartCatch');

  const CATCH_CONFIG = {
    easy:   { spawnMs: 650, fallSpeed: 3.1, coldRatio: 0.82, paddleW: 120 },
    normal: { spawnMs: 500, fallSpeed: 4.4, coldRatio: 0.70, paddleW: 104 },
    hard:   { spawnMs: 350, fallSpeed: 6.2, coldRatio: 0.55, paddleW: 88 }
  };

  let catchScore = 0;
  let catchTimeLeft = 30;
  let catchPaddleX = 50;
  let catchTimerId = null;
  let catchSpawnId = null;
  let isCatchPlaying = false;

  catchLevelSelect.addEventListener('change', updateCatchBestDisplay);

  function moveCatchPaddle(clientX) {
    if (!isCatchPlaying) return;
    const rect = catchArea.getBoundingClientRect();
    let pct = ((clientX - rect.left) / rect.width) * 100;
    catchPaddleX = Math.max(8, Math.min(92, pct));
    catchPaddle.style.left = catchPaddleX + '%';
  }
  catchArea.addEventListener('mousemove', (e) => moveCatchPaddle(e.clientX));
  catchArea.addEventListener('touchmove', (e) => {
    if (e.touches[0]) moveCatchPaddle(e.touches[0].clientX);
  });

  function startCatchGame() {
    stopCatchGameClean();
    const cfg = CATCH_CONFIG[catchLevelSelect.value];
    catchScore = 0;
    catchTimeLeft = 30;
    catchPaddleX = 50;
    isCatchPlaying = true;

    catchScoreTxt.textContent = 0;
    catchTimerTxt.textContent = catchTimeLeft;
    catchNewRecordBadge.classList.add('d-none');
    catchStartOverlay.classList.replace('d-flex', 'd-none');
    catchEndOverlay.classList.replace('d-flex', 'd-none');
    catchPaddle.classList.remove('d-none');
    catchPaddle.style.width = cfg.paddleW + 'px';
    catchPaddle.style.left = '50%';
    catchLevelSelect.disabled = true;
    playTone(620, 0.1, 'sine', 0.06);

    catchTimerId = setInterval(() => {
      catchTimeLeft--;
      catchTimerTxt.textContent = catchTimeLeft;
      if (catchTimeLeft <= 0) {
        endCatchGame();
      }
    }, 1000);

    catchSpawnId = setInterval(spawnCatchItem, cfg.spawnMs);
  }

  function spawnCatchItem() {
    if (!isCatchPlaying) return;
    const cfg = CATCH_CONFIG[catchLevelSelect.value];
    const isCold = Math.random() < cfg.coldRatio;
    const item = document.createElement('div');
    item.classList.add('falling-item');
    item.style.pointerEvents = 'none';
    item.style.transform = 'translateX(-50%)';
    item.textContent = isCold ? (Math.random() > 0.5 ? '❄️' : '🧊') : '🔥';

    const itemPctX = 8 + Math.random() * 84;
    item.style.left = itemPctX + '%';
    item.style.top = '-25px';
    catchArea.appendChild(item);

    let posY = -25;
    const fall = setInterval(() => {
      if (!isCatchPlaying) {
        clearInterval(fall);
        item.remove();
        return;
      }
      posY += cfg.fallSpeed;
      item.style.top = posY + 'px';

      const areaRect = catchArea.getBoundingClientRect();
      const itemRect = item.getBoundingClientRect();
      const padRect  = catchPaddle.getBoundingClientRect();

      const itemCenterX = itemRect.left + (itemRect.width / 2);
      const itemBottom  = itemRect.bottom - 6;
      const itemTop     = itemRect.top + 6;

      const isHitX = itemCenterX >= (padRect.left + 4) && itemCenterX <= (padRect.right - 4);
      const isHitY = itemBottom >= (padRect.top + 4) && itemTop <= (padRect.bottom - 4);

      if (isHitX && isHitY) {
        const popX = (padRect.left - areaRect.left) + (padRect.width / 2) - 24;
        const popY = (padRect.top - areaRect.top) - 18;

        if (isCold) {
          catchScore += 1000;
          playTone(820, 0.07, 'sine', 0.05);
          showFloatingScore(catchArea, popX, popY, '+1,000', 'text-primary');
        } else {
          catchScore = Math.max(0, catchScore - 1500);
          playTone(220, 0.14, 'sawtooth', 0.05);
          showFloatingScore(catchArea, popX, popY, '-1,500', 'text-danger');
        }
        catchScoreTxt.textContent = catchScore.toLocaleString();
        clearInterval(fall);
        item.remove();
      } else if (posY > catchArea.clientHeight) {
        clearInterval(fall);
        item.remove();
      }
    }, 20);
  }

  function endCatchGame() {
    isCatchPlaying = false;
    clearInterval(catchTimerId);
    clearInterval(catchSpawnId);
    catchArea.querySelectorAll('.falling-item').forEach(el => el.remove());
    catchPaddle.classList.add('d-none');
    catchLevelSelect.disabled = false;

    catchFinalScore.textContent = catchScore.toLocaleString();
    const lvl = catchLevelSelect.value;
    const prevBest = parseInt(localStorage.getItem('air_best_catch_' + lvl)) || 0;
    if (catchScore > prevBest) {
      localStorage.setItem('air_best_catch_' + lvl, catchScore);
      updateCatchBestDisplay();
      catchNewRecordBadge.classList.remove('d-none');
    }
    catchEndOverlay.classList.replace('d-none', 'd-flex');
  }

  function stopCatchGameClean() {
    isCatchPlaying = false;
    clearInterval(catchTimerId);
    clearInterval(catchSpawnId);
    catchArea.querySelectorAll('.falling-item').forEach(el => el.remove());
    catchPaddle.classList.add('d-none');
    catchStartOverlay.classList.replace('d-none', 'd-flex');
    catchEndOverlay.classList.replace('d-flex', 'd-none');
    catchLevelSelect.disabled = false;
  }

  btnStartCatch.addEventListener('click', startCatchGame);
  btnRestartCatch.addEventListener('click', startCatchGame);

  // ========================================================
  // เกมที่ 8: แยกพลังงานเบอร์ 5 (Eco Sort)
  // ========================================================
  const ecoLevelSelect = document.getElementById('ecoLevelSelect');
  const ecoStartBox = document.getElementById('ecoStartBox');
  const ecoPlayBox = document.getElementById('ecoPlayBox');
  const ecoResultAlert = document.getElementById('ecoResultAlert');
  const ecoResultDesc = document.getElementById('ecoResultDesc');
  const ecoCardIcon = document.getElementById('ecoCardIcon');
  const ecoCardText = document.getElementById('ecoCardText');
  const ecoLastStatus = document.getElementById('ecoLastStatus');
  const ecoStreakTxt = document.getElementById('ecoStreak');
  const ecoScoreTxt = document.getElementById('ecoScore');
  const ecoTimerTxt = document.getElementById('ecoTimer');

  const ECO_CONFIG = {
    easy:   { time: 30, basePts: 10, comboMult: 2, penalty: 0 },
    normal: { time: 25, basePts: 12, comboMult: 3, penalty: 10 },
    hard:   { time: 20, basePts: 15, comboMult: 5, penalty: 20 }
  };

  const ECO_QUESTIONS = [
    { icon: '❄️', text: 'ระบบ Inverter ควบคุมรอบคอมเพรสเซอร์', isEco: true },
    { icon: '🌱', text: 'ใช้น้ำยาทำความเย็น R32 รักษ์สิ่งแวดล้อม', isEco: true },
    { icon: '5️⃣', text: 'ฉลากประหยัดไฟเบอร์ 5 ติดดาว', isEco: true },
    { icon: '🌡️', text: 'ตั้งอุณหภูมิ 25°C พร้อมเปิดพัดลมช่วย', isEco: true },
    { icon: '🧹', text: 'ล้างแผ่นกรองอากาศทุก 1 เดือน', isEco: true },
    { icon: '🔥', text: 'เปิดแอร์ทิ้งไว้โดยเปิดหน้าต่างทิ้งไว้', isEco: false },
    { icon: '🥵', text: 'ปล่อยฟิลเตอร์แอร์อุดตันไม่เคยล้าง', isEco: false },
    { icon: '⚡', text: 'เร่งความเย็นสุด 16°C ตลอดทั้งวัน', isEco: false },
    { icon: '☀️', text: 'ติดตั้งคอยล์ร้อนในที่อับอากาศระบายไม่ได้', isEco: false },
    { icon: '🚪', text: 'เปิดประตูห้องเข้าออกค้างไว้ขณะเปิดแอร์', isEco: false }
  ];

  let ecoScore = 0;
  let ecoStreak = 0;
  let ecoTimeLeft = 25;
  let ecoTimerId = null;
  let isEcoPlaying = false;
  let currentEcoQ = ECO_QUESTIONS[0];

  ecoLevelSelect.addEventListener('change', () => {
    const cfg = ECO_CONFIG[ecoLevelSelect.value];
    ecoTimerTxt.textContent = cfg.time;
    updateEcoBestDisplay();
  });

  function startEcoGame() {
    stopEcoGameClean();
    const cfg = ECO_CONFIG[ecoLevelSelect.value];
    ecoScore = 0;
    ecoStreak = 0;
    ecoTimeLeft = cfg.time;
    isEcoPlaying = true;

    ecoScoreTxt.textContent = 0;
    ecoStreakTxt.textContent = 0;
    ecoTimerTxt.textContent = ecoTimeLeft;
    ecoLastStatus.textContent = '';
    ecoLevelSelect.disabled = true;
    ecoStartBox.classList.add('d-none');
    ecoResultAlert.classList.add('d-none');
    ecoPlayBox.classList.remove('d-none');
    playTone(620, 0.1, 'sine', 0.06);

    nextEcoQuestion();
    ecoTimerId = setInterval(() => {
      ecoTimeLeft--;
      ecoTimerTxt.textContent = ecoTimeLeft;
      if (ecoTimeLeft <= 0) {
        endEcoGame();
      }
    }, 1000);
  }

  function nextEcoQuestion() {
    currentEcoQ = ECO_QUESTIONS[Math.floor(Math.random() * ECO_QUESTIONS.length)];
    ecoCardIcon.textContent = currentEcoQ.icon;
    ecoCardText.textContent = currentEcoQ.text;
  }

  function answerEco(userChoice) {
    if (!isEcoPlaying) return;
    const cfg = ECO_CONFIG[ecoLevelSelect.value];
    if (userChoice === currentEcoQ.isEco) {
      ecoStreak++;
      const gained = cfg.basePts + (ecoStreak * cfg.comboMult);
      ecoScore += gained;
      ecoLastStatus.className = 'small fw-bold text-success mb-4';
      ecoLastStatus.textContent = `✅ ถูกต้อง! +${gained} แต้ม (คอมโบ ${ecoStreak}x)`;
      playTone(760, 0.07, 'sine', 0.05);
    } else {
      ecoStreak = 0;
      ecoScore = Math.max(0, ecoScore - cfg.penalty);
      ecoLastStatus.className = 'small fw-bold text-danger mb-4';
      ecoLastStatus.textContent = cfg.penalty > 0 ? `❌ ผิดข้อ! -${cfg.penalty} แต้ม` : '❌ ผิดข้อ! (ระดับง่ายไม่หักแต้ม)';
      playTone(230, 0.12, 'sawtooth', 0.04);
    }
    ecoStreakTxt.textContent = ecoStreak;
    ecoScoreTxt.textContent = ecoScore;
    nextEcoQuestion();
  }

  function endEcoGame() {
    isEcoPlaying = false;
    clearInterval(ecoTimerId);
    ecoLevelSelect.disabled = false;
    ecoPlayBox.classList.add('d-none');

    const lvl = ecoLevelSelect.value;
    const prevBest = parseInt(localStorage.getItem('air_best_eco_' + lvl)) || 0;
    let recordText = '';
    if (ecoScore > prevBest) {
      localStorage.setItem('air_best_eco_' + lvl, ecoScore);
      updateEcoBestDisplay();
      recordText = ' 🏆 (ทำลายสถิติสูงสุดใหม่!)';
    }
    ecoResultDesc.textContent = `คะแนนประหยัดไฟของคุณคือ ${ecoScore} แต้ม!${recordText}`;
    ecoResultAlert.classList.remove('d-none');
  }

  function stopEcoGameClean() {
    isEcoPlaying = false;
    clearInterval(ecoTimerId);
    ecoLevelSelect.disabled = false;
    ecoPlayBox.classList.add('d-none');
    ecoResultAlert.classList.add('d-none');
    ecoStartBox.classList.remove('d-none');
  }

  document.getElementById('btnStartEco').addEventListener('click', startEcoGame);
  document.getElementById('btnRestartEco').addEventListener('click', startEcoGame);
  document.getElementById('btnEcoTrue').addEventListener('click', () => answerEco(true));
  document.getElementById('btnEcoFalse').addEventListener('click', () => answerEco(false));

  // โหลดสถิติทั้งหมดทันทีเมื่อเปิดหน้าเว็บ
  loadAllHighScores();
</script>
</body>
</html>