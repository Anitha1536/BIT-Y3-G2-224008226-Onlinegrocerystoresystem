<?php

require_once __DIR__ . '/../config/database.php';

$pdo->query('SELECT 1');

echo 'Database connection successful.';
