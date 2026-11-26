<?php

require_once __DIR__ . '/models/Order.php';

class OrderController
{
    private $order;

    public function __construct($db)
    {
        $this->order = new Order($db);
    }

    public function index()
    {
        return $this->order->getAll();
    }

    public function forCustomer($customerId)
    {
        return $this->order->getForCustomer($customerId);
    }

    public function create($customerId, $total, $address)
    {
        return $this->order->create($customerId, $total, $address);
    }
}
