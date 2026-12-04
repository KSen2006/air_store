<?php
session_start();
include 'includes/db.php';

// 1. ตรวจสอบการเข้าสู่ระบบ
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$order_id = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;

if ($order_id <= 0) {
    header("Location: my_orders.php");
    exit();
}

// 2. ตรวจสอบว่าคำสั่งซื้อนี้เป็นของ User คนนี้จริง และสถานะยังไม่ใช่ 'ยกเลิก', 'ชำระเงินแล้ว' หรือ 'จัดส่งแล้ว'
$chk_stmt = $conn->prepare("SELECT status, payment_proof FROM orders WHERE id = ? AND user_id = ?");
$chk_stmt->bind_param("ii", $order_id, $user_id);
$chk_stmt->execute();
$order = $chk_stmt->get_result()->fetch_assoc();
$chk_stmt->close();

if (!$order) {
    header("Location: my_orders.php");
    exit();
}

// ถ้าสถานะเป็น 'ยกเลิก' อยู่แล้ว ไม่ต้องทำซ้ำ
if ($order['status'] === 'ยกเลิก') {
    header("Location: my_orders.php");
    exit();
}

// อนุญาตให้ยกเลิกเฉพาะคำสั่งซื้อที่ยังไม่ได้ชำระเงิน / ยังไม่จัดส่ง
$not_allowed = ['ชำระเงินแล้ว', 'จัดส่งแล้ว'];
if (in_array($order['status'], $not_allowed)) {
    echo "<script>alert('ไม่สามารถยกเลิกคำสั่งซื้อนี้ได้ เนื่องจากชำระเงินหรือจัดส่งแล้ว'); window.location.href='my_orders.php';</script>";
    exit();
}

// 3. เริ่ม Transaction เพื่อคืนสต็อกและอัปเดตสถานะพร้อมกัน
$conn->begin_transaction();

try {
    // 3.1 ดึงรายการสินค้าทั้งหมดในออเดอร์นี้
    $items_stmt = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
    $items_stmt->bind_param("i", $order_id);
    $items_stmt->execute();
    $items_res = $items_stmt->get_result();

    // 3.2 บวกจำนวนสต็อกสินค้ากลับคืนเข้าตาราง products
    $update_stock = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
    while ($item = $items_res->fetch_assoc()) {
        $update_stock->bind_param("ii", $item['quantity'], $item['product_id']);
        $update_stock->execute();
    }
    $update_stock->close();
    $items_stmt->close();

    // 3.3 เปลี่ยนสถานะคำสั่งซื้อเป็น 'ยกเลิก'
    $cancel_stmt = $conn->prepare("UPDATE orders SET status = 'ยกเลิก' WHERE id = ? AND user_id = ?");
    $cancel_stmt->bind_param("ii", $order_id, $user_id);
    $cancel_stmt->execute();
    $cancel_stmt->close();

    // ยืนยันการทำงานทั้งหมด
    $conn->commit();

    header("Location: my_orders.php?msg=cancelled");
    exit();

} catch (Exception $e) {
    // หากเกิดข้อผิดพลาด ให้ยกเลิกการเปลี่ยนแปลง
    $conn->rollback();
    echo "เกิดข้อผิดพลาดในการยกเลิกคำสั่งซื้อ: " . $e->getMessage();
    exit();
}
?>