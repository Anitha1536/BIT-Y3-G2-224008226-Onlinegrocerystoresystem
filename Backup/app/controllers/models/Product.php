<?php

class Product
{
    private $conn;

    public function __construct($db)
    {
        $this->conn = $db;
    }

    public function getAll()
    {
        $stmt = $this->conn->query("SELECT * FROM products");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create($name, $category, $price, $stock, $unit)
    {
        $sql = "INSERT INTO products (name, category, price, stock, unit) VALUES (?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);

        return $stmt->execute([
            $name,
            $category,
            $price,
            $stock,
            $unit
        ]);
    }
}
