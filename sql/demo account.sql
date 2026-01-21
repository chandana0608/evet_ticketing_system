-- Fix demo passwords (run if you already imported schema.sql before the hash was corrected)
-- Password for all demo users becomes: admin123

USE event_ticketing;

UPDATE users
SET password_hash = '$2y$10$sBywl/d54HDH3nOgpidL7ueaiDiEvvdjGHkvcRaDCRO7/9JPSCzpy'
WHERE username IN ('admin', 'john_doe', 'jane_smith');
