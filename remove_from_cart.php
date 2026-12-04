<?php
session_start(); // เริ่มต้น session

// ตรวจสอบว่ามีการส่งค่า 'id' (หมายเลขสินค้า) มาจาก URL หรือไม่
if (isset($_GET['id'])) {
    $product_id = $_GET['id']; // รับหมายเลขสินค้าที่จะลบจากตะกร้า

    // ตรวจสอบว่ามีสินค้านี้อยู่ในตะกร้า (ถ้ามี)
    if (isset($_SESSION['cart'][$product_id])) {
        // ลบสินค้าจากตะกร้า
        unset($_SESSION['cart'][$product_id]);
    }
}

// หลังจากลบแล้วให้กลับไปที่หน้าตะกร้าสินค้า
header("Location: cart.php");
exit(); // หยุดการทำงานของสคริปต์
?>
