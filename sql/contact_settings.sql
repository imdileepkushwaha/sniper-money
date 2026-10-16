USE binarymlm_db;

CREATE TABLE IF NOT EXISTS contact_inquiries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    subject VARCHAR(200) NULL,
    message TEXT NOT NULL,
    status ENUM('new','read','replied','archived') DEFAULT 'new',
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO settings (setting_key, setting_value) VALUES
('contact_person', ''),
('contact_phone', ''),
('contact_whatsapp', ''),
('contact_email', ''),
('contact_alt_phone', ''),
('contact_address', ''),
('contact_city', ''),
('contact_state', ''),
('contact_country', ''),
('contact_pincode', ''),
('contact_map_url', ''),
('contact_facebook', ''),
('contact_instagram', ''),
('contact_twitter', ''),
('contact_youtube', ''),
('contact_telegram', ''),
('contact_form_enabled', '1'),
('contact_form_notify_email', '')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
