-- Event Ticketing System Database Schema
-- IMPORTANT (phpMyAdmin): if you see #1046 "No database selected", it means the database context isn't set.
-- This script defensively selects the database for you.

CREATE DATABASE IF NOT EXISTS event_ticketing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE event_ticketing;

-- Users table (admins and customers)
CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'customer') DEFAULT 'customer',
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    phone VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_role (role)
) ENGINE=InnoDB;

-- Sessions table
CREATE TABLE sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    user_id INT NOT NULL,
    login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Venues table
CREATE TABLE venues (
    venue_id INT AUTO_INCREMENT PRIMARY KEY,
    venue_name VARCHAR(100) NOT NULL,
    address VARCHAR(255),
    total_seats INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Events table
CREATE TABLE events (
    event_id INT AUTO_INCREMENT PRIMARY KEY,
    venue_id INT NOT NULL,
    event_name VARCHAR(150) NOT NULL,
    event_description TEXT,
    event_date DATE NOT NULL,
    event_time TIME NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (venue_id) REFERENCES venues(venue_id),
    FOREIGN KEY (created_by) REFERENCES users(user_id),
    INDEX idx_event_date (event_date)
) ENGINE=InnoDB;

-- Seats table
CREATE TABLE seats (
    seat_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    seat_number VARCHAR(10) NOT NULL,
    row_letter VARCHAR(5) NOT NULL,
    seat_type ENUM('regular', 'vip') DEFAULT 'regular',
    price DECIMAL(10, 2) NOT NULL,
    status ENUM('available', 'held', 'sold') DEFAULT 'available',
    FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    UNIQUE KEY unique_seat_per_event (event_id, row_letter, seat_number),
    INDEX idx_event_status (event_id, status)
) ENGINE=InnoDB;

-- Holds table (temporary reservations)
CREATE TABLE holds (
    hold_id INT AUTO_INCREMENT PRIMARY KEY,
    seat_id INT NOT NULL,
    customer_id INT NOT NULL,
    hold_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expiry_time TIMESTAMP NOT NULL,
    FOREIGN KEY (seat_id) REFERENCES seats(seat_id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_expiry (expiry_time),
    INDEX idx_customer (customer_id)
) ENGINE=InnoDB;

-- Orders table
CREATE TABLE orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    total_amount DECIMAL(10, 2) NOT NULL,
    payment_status ENUM('pending', 'completed', 'refunded') DEFAULT 'pending',
    FOREIGN KEY (customer_id) REFERENCES users(user_id),
    INDEX idx_customer_orders (customer_id),
    INDEX idx_order_date (order_date)
) ENGINE=InnoDB;

-- Order items table
CREATE TABLE order_items (
    order_item_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    seat_id INT NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (seat_id) REFERENCES seats(seat_id),
    INDEX idx_order (order_id)
) ENGINE=InnoDB;

-- VIEW: Event seating summary
CREATE VIEW event_seating_view AS
SELECT 
    e.event_id,
    e.event_name,
    e.event_date,
    e.event_time,
    v.venue_name,
    COUNT(s.seat_id) as total_seats,
    SUM(CASE WHEN s.status = 'available' THEN 1 ELSE 0 END) as available_seats,
    SUM(CASE WHEN s.status = 'held' THEN 1 ELSE 0 END) as held_seats,
    SUM(CASE WHEN s.status = 'sold' THEN 1 ELSE 0 END) as sold_seats
FROM events e
JOIN venues v ON e.venue_id = v.venue_id
LEFT JOIN seats s ON e.event_id = s.event_id
GROUP BY e.event_id, e.event_name, e.event_date, e.event_time, v.venue_name;

-- STORED PROCEDURE: Hold a seat with concurrency control
DELIMITER //
CREATE PROCEDURE hold_seat(
    IN p_seat_id INT,
    IN p_customer_id INT,
    IN p_hold_duration_minutes INT
)
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Failed to hold seat';
    END;
    
    START TRANSACTION;
    
    -- Lock and check seat status (row-level locking)
    SELECT status INTO v_status 
    FROM seats 
    WHERE seat_id = p_seat_id 
    FOR UPDATE;
    
    IF v_status = 'available' THEN
        -- Update seat to held
        UPDATE seats 
        SET status = 'held' 
        WHERE seat_id = p_seat_id;
        
        -- Create hold record with expiration
        INSERT INTO holds (seat_id, customer_id, expiry_time)
        VALUES (p_seat_id, p_customer_id, 
                DATE_ADD(NOW(), INTERVAL p_hold_duration_minutes MINUTE));
        
        COMMIT;
    ELSE
        ROLLBACK;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seat not available';
    END IF;
END//
DELIMITER ;

-- TRIGGER: After order completion, convert holds to sold
DELIMITER //
CREATE TRIGGER after_order_complete
AFTER UPDATE ON orders
FOR EACH ROW
BEGIN
    IF NEW.payment_status = 'completed' AND OLD.payment_status != 'completed' THEN
        -- Update seats in this order to sold
        UPDATE seats s
        JOIN order_items oi ON s.seat_id = oi.seat_id
        SET s.status = 'sold'
        WHERE oi.order_id = NEW.order_id;
        
        -- Remove corresponding holds
        DELETE h FROM holds h
        JOIN order_items oi ON h.seat_id = oi.seat_id
        WHERE oi.order_id = NEW.order_id;
    END IF;
END//
DELIMITER ;

-- Insert demo users
-- Password for all: admin123 (hashed with bcrypt)
INSERT INTO users (username, password_hash, role, full_name, email, phone) VALUES
('admin', '$2y$10$sBywl/d54HDH3nOgpidL7ueaiDiEvvdjGHkvcRaDCRO7/9JPSCzpy', 'admin', 'Admin User', 'admin@eventtickets.com', NULL),
('john_doe', '$2y$10$sBywl/d54HDH3nOgpidL7ueaiDiEvvdjGHkvcRaDCRO7/9JPSCzpy', 'customer', 'John Doe', 'john@example.com', '555-0100'),
('jane_smith', '$2y$10$sBywl/d54HDH3nOgpidL7ueaiDiEvvdjGHkvcRaDCRO7/9JPSCzpy', 'customer', 'Jane Smith', 'jane@example.com', '555-0101');
-- Insert sample venue
INSERT INTO venues (venue_name, address, total_seats) VALUES
('Grand Theater', '123 Main Street, Downtown', 100),
('City Arena', '456 Oak Avenue, Uptown', 150);

-- Insert sample event
INSERT INTO events (venue_id, event_name, event_description, event_date, event_time, created_by) VALUES
(1, 'Rock Concert 2026', 'Amazing rock band live performance', '2026-03-15', '19:00:00', 1),
(2, 'Comedy Night', 'Stand-up comedy special', '2026-03-20', '20:00:00', 1);

-- Generate seats for Event 1 (100 seats: 10 rows x 10 seats)
DELIMITER //
CREATE PROCEDURE generate_seats_event1()
BEGIN
    DECLARE row_num INT DEFAULT 1;
    DECLARE seat_num INT;
    DECLARE row_char CHAR(1);
    DECLARE seat_price DECIMAL(10,2);
    
    WHILE row_num <= 10 DO
        SET row_char = CHAR(64 + row_num); -- A, B, C, etc.
        SET seat_num = 1;
        
        WHILE seat_num <= 10 DO
            -- VIP seats are rows A-C, regular are D-J
            IF row_num <= 3 THEN
                SET seat_price = 150.00;
                INSERT INTO seats (event_id, seat_number, row_letter, seat_type, price, status)
                VALUES (1, seat_num, row_char, 'vip', seat_price, 'available');
            ELSE
                SET seat_price = 75.00;
                INSERT INTO seats (event_id, seat_number, row_letter, seat_type, price, status)
                VALUES (1, seat_num, row_char, 'regular', seat_price, 'available');
            END IF;
            
            SET seat_num = seat_num + 1;
        END WHILE;
        
        SET row_num = row_num + 1;
    END WHILE;
END//
DELIMITER ;

-- Execute and drop the procedure
CALL generate_seats_event1();
DROP PROCEDURE generate_seats_event1;

-- Generate seats for Event 2 (150 seats: 15 rows x 10 seats)
DELIMITER //
CREATE PROCEDURE generate_seats_event2()
BEGIN
    DECLARE row_num INT DEFAULT 1;
    DECLARE seat_num INT;
    DECLARE row_char CHAR(1);
    DECLARE seat_price DECIMAL(10,2);
    
    WHILE row_num <= 15 DO
        SET row_char = CHAR(64 + row_num);
        SET seat_num = 1;
        
        WHILE seat_num <= 10 DO
            IF row_num <= 5 THEN
                SET seat_price = 120.00;
                INSERT INTO seats (event_id, seat_number, row_letter, seat_type, price, status)
                VALUES (2, seat_num, row_char, 'vip', seat_price, 'available');
            ELSE
                SET seat_price = 60.00;
                INSERT INTO seats (event_id, seat_number, row_letter, seat_type, price, status)
                VALUES (2, seat_num, row_char, 'regular', seat_price, 'available');
            END IF;
            
            SET seat_num = seat_num + 1;
        END WHILE;
        
        SET row_num = row_num + 1;
    END WHILE;
END//
DELIMITER ;

CALL generate_seats_event2();
DROP PROCEDURE generate_seats_event2;