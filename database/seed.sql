INSERT INTO users
(username,email,password_hash,role)

VALUES
(
'Admin',
'admin@gmail.com',
'$2y$10$examplehash',
'admin'
);

INSERT INTO products
(name,category,price,stock,unit)

VALUES
('Rice','Food',1500,100,'Kg'),
('Sugar','Food',1200,150,'Kg'),
('Milk','Drinks',800,50,'Litre'),
('Bread','Bakery',700,80,'Piece'),
('Cooking Oil','Food',3500,40,'Litre');