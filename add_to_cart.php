<?php
session_start();
include 'includes/db.php';

// ตรวจสอบการล็อกอินก่อนใช้งานตะกร้า
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: product.php");
    exit();
}

$product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
$quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;

if ($quantity <= 0) {
    $quantity = 1;
}

if ($product_id <= 0) {
    header("Location: product.php");
    exit();
}

// 1. ดึงข้อมูลสต็อกปัจจุบันจากฐานข้อมูล
$stmt = $conn->prepare("SELECT id, name, stock FROM products WHERE id = ?");
$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    header("Location: product.php");
    exit();
}

$product = $result->fetch_assoc();
$stmt->close();

// 2. คำนวณจำนวนที่มีอยู่ในตะกร้าเดิม + จำนวนที่ต้องการเพิ่มใหม่
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$current_in_cart = isset($_SESSION['cart'][$product_id]) ? (int)$_SESSION['cart'][$product_id]['quantity'] : 0;
$new_total_quantity = $current_in_cart + $quantity;

// ตรวจสอบว่าจำนวนรวมเกินสต็อกที่มีหรือไม่
if ($new_total_quantity > (int)$product['stock']) {
    // ส่งกลับหน้าเดิมพร้อมแจ้งเตือนว่าสินค้าในคลังไม่พอ
    header("Location: product_detail.php?id=" . $product_id . "&err=out_of_stock");
    exit();
}

// 3. บันทึกจำนวนลงใน Session ตะกร้าสินค้า
$_SESSION['cart'][$product_id] = [
    'quantity' => $new_total_quantity
];

// ส่งกลับหน้า product_detail.php พร้อมแจ้งเตือนว่าเพิ่มลงตะกร้าสำเร็จ
header("Location: product_detail.php?id=" . $product_id . "&msg=added");
exit();
?>