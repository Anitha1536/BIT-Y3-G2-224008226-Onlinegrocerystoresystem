<?php

class Order
{
    private $conn;

    public function __construct($db)
    {
        $this->conn = $db;
    }

    public function getAll()
    {
        $stmt = $this->conn->query(
            "SELECT order_id, order_date, total, status
             FROM orders
             ORDER BY order_date DESC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getForCustomer($customerId)
    {
        $stmt = $this->conn->prepare(
            "SELECT order_id, order_date, total, status
             FROM orders
             WHERE customer_id = ?
             ORDER BY order_date DESC"
        );
        $stmt->execute([$customerId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(
        $customer_id,
        $total,
        $address
    ){

        $sql =
        "INSERT INTO orders
        (
        customer_id,
        total,
        delivery_address
        )

        VALUES(?,?,?)";

        $stmt =
        $this->conn->prepare($sql);

        $stmt->execute([
            $customer_id,
            $total,
            $address
        ]);

        return $this->conn->lastInsertId();
    }
}