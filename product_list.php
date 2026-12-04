<?php
include 'includes/db.php'; // เชื่อมต่อฐานข้อมูล
include 'navbar.php';

$sql = "SELECT * FROM products";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    // แสดงสินค้าทีละรายการ
    while ($row = $result->fetch_assoc()) {
        echo "<div>";
        echo "<h3>" . $row['name'] . "</h3>";
        echo "<p>" . $row['description'] . "</p>";
        echo "<p>BTU: " . $row['btu'] . "</p>";
        echo "<p>แบรนด์: " . $row['brand'] . "</p>";
        echo "<p>ราคา: " . number_format($row['price'], 2) . " บาท</p>";
        echo "<img src='" . $row['image'] . "' width='200'>";
        echo "</div><hr>";
    }
} else {
    echo "ไม่พบสินค้า";
}

$conn->close();
?>
