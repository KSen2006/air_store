<?php
session_start();

// ล้างตะกร้า
unset($_SESSION['cart']);

// กลับไปที่ตะกร้าสินค้า
header("Location: cart.php");
exit;
?>
