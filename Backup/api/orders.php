<?php

require_once '../config/database.php';

$stmt =
$pdo->query(
"SELECT * FROM orders"
);

echo json_encode(
$stmt->fetchAll(
PDO::FETCH_ASSOC
)
);