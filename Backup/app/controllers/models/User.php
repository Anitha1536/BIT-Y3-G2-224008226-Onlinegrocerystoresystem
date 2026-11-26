<?php

class User
{
    private $conn;

    public function __construct($db)
    {
        $this->conn = $db;
    }

    public function create(
        $username,
        $email,
        $password,
        $role='customer'
    ){

        $hash =
        password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $sql =
        "INSERT INTO users
        (username,email,password_hash,role)
        VALUES(?,?,?,?)";

        $stmt =
        $this->conn->prepare($sql);

        return $stmt->execute([
            $username,
            $email,
            $hash,
            $role
        ]);
    }

    public function login(
        $email,
        $password
    ){

        $sql =
        "SELECT * FROM users
         WHERE email=?";

        $stmt =
        $this->conn->prepare($sql);

        $stmt->execute([$email]);

        $user =
        $stmt->fetch(PDO::FETCH_ASSOC);

        if(
            $user &&
            password_verify(
                $password,
                $user['password_hash']
            )
        ){
            return $user;
        }

        return false;
    }
}