<?php

class OrderItem
{
    private $conn;

    public function __construct($db)
    {
        $this->conn = $db;
    }

    public function addItem(
        $order_id,
        $product_id,
        $quantity,
        $unit_price
    ){

        $sql =
        "INSERT INTO order_items
        (
        order_id,
        product_id,
        quantity,
        unit_price
        )

        VALUES(?,?,?,?)";

        $stmt =
        $this->conn->prepare($sql);

        return $stmt->execute([
            $order_id,
            $product_id,
            $quantity,
            $unit_price
        ]);
    }
}