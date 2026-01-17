CREATE TABLE IF NOT EXISTS roles (
    id_role INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL,
    description VARCHAR(255)
);

INSERT INTO roles (name, description) VALUES 
('user', 'Regular user who can make investments'),
('admin', 'Administrator who manages the system');

CREATE TABLE IF NOT EXISTS users (
    id_user INT PRIMARY KEY AUTO_INCREMENT,
    id_role INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    balance DECIMAL(15,2) DEFAULT 10000.00,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_role) REFERENCES roles(id_role)
);

CREATE TABLE IF NOT EXISTS instruments (
    id_instr INT AUTO_INCREMENT PRIMARY KEY,
    symbol VARCHAR(10) NOT NULL,
    name VARCHAR(100) NOT NULL,
    type ENUM('stock', 'etf', 'crypto') NOT NULL,
    current_price DECIMAL(15,4) NOT NULL
);

CREATE TABLE IF NOT EXISTS price_history (
    id_price INT AUTO_INCREMENT PRIMARY KEY,
    id_instr INT NOT NULL,
    price DECIMAL(15,4) NOT NULL,
    recorded_at DATETIME NOT NULL,
    FOREIGN KEY (id_instr) REFERENCES instruments(id_instr)
);

CREATE TABLE IF NOT EXISTS portfolio (
    id_portfolio INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    id_instr INT NOT NULL,
    quantity DECIMAL(15,4) NOT NULL,
    avg_price DECIMAL(15,4) NOT NULL,
    FOREIGN KEY (id_user) REFERENCES users(id_user),
    FOREIGN KEY (id_instr) REFERENCES instruments(id_instr)
);

CREATE TABLE IF NOT EXISTS orders (
    id_order INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    id_instr INT NOT NULL,
    type ENUM('buy', 'sell') NOT NULL,
    quantity DECIMAL(15,4) NOT NULL,
    status ENUM('pending', 'completed', 'cancelled') NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (id_user) REFERENCES users(id_user),
    FOREIGN KEY (id_instr) REFERENCES instruments(id_instr)
);

CREATE TABLE IF NOT EXISTS transactions (
    id_trans INT AUTO_INCREMENT PRIMARY KEY,
    id_order INT NOT NULL,
    id_user INT NOT NULL,
    id_instr INT NOT NULL,
    type ENUM('buy', 'sell') NOT NULL,
    quantity DECIMAL(15,4) NOT NULL,
    price DECIMAL(15,4) NOT NULL,
    total_value DECIMAL(15,2) NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (id_order) REFERENCES orders(id_order),
    FOREIGN KEY (id_user) REFERENCES users(id_user),
    FOREIGN KEY (id_instr) REFERENCES instruments(id_instr)
);

CREATE TABLE IF NOT EXISTS reports (
    id_report INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    type ENUM('daily', 'monthly', 'yearly') NOT NULL,
    period_from DATE NOT NULL,
    period_to DATE NOT NULL,
    profit DECIMAL(15,2) NOT NULL,
    generated_at DATETIME NOT NULL,
    FOREIGN KEY (id_user) REFERENCES users(id_user)
);


INSERT INTO users (id_role, name, email, password_hash, balance, created_at) 
VALUES (
    (SELECT id_role FROM roles WHERE name = 'admin'),
    'Administrator',
    'admin@admin.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 
    0.00,
    NOW()
);