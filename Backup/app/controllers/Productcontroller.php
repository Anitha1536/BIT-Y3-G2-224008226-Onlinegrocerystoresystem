<?php

require_once __DIR__ . '/models/Product.php';

class ProductController
{
    private $product;

    public function __construct($db)
    {
        $this->product = new Product($db);
    }

    public function index()
    {
        return $this->product->getAll();
    }

    public function store($name, $category, $price, $stock, $unit)
    {
        return $this->product->create(
            $name,
            $category,
            $price,
            $stock,
            $unit
        );
    }
}
