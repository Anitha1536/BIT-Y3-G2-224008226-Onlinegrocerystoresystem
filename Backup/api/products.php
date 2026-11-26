<?php

require_once '../config/database.php';

$keyword = $_GET['keyword'] ?? '';

$sql =
"SELECT * FROM products
 WHERE name LIKE ?";

$stmt =
$pdo->prepare($sql);

$stmt->execute([
"%$keyword%"
]);

echo json_encode(
$stmt->fetchAll(
PDO::FETCH_ASSOC
)
);