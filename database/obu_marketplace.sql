-- ====================================================================
-- OBU STUDENT MARKETPLACE - COMPLETE DATABASE SCRIPT
-- Database Name: `obu-marketplace`
-- Project Name: OBU Student Marketplace (Oda Bultum University)
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- ====================================================================

-- 1. CREATE DATABASE
CREATE DATABASE IF NOT EXISTS `obu_marketplace` 
CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `obu_marketplace`;

-- --------------------------------------------------------------------
-- 2. USERS TABLE (Roles: student, moderator, admin)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(150) NOT NULL,
  `student_id` VARCHAR(50) NOT NULL,
  `university` VARCHAR(150) NOT NULL DEFAULT 'Oda Bultum University',
  `department` VARCHAR(150) NOT NULL,
  `year_of_study` VARCHAR(30) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `phone` VARCHAR(30) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `profile_image` MEDIUMTEXT DEFAULT NULL,
  `role` ENUM('student', 'moderator', 'admin') NOT NULL DEFAULT 'student',
  `status` ENUM('active', 'pending', 'suspended') NOT NULL DEFAULT 'active',
  `preferred_language` VARCHAR(10) NOT NULL DEFAULT 'en',
  `theme_preference` ENUM('light', 'bright', 'dark') NOT NULL DEFAULT 'bright',
  `email_verified_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_users_role` (`role`),
  INDEX `idx_users_status` (`status`),
  INDEX `idx_users_student_id` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 3. CATEGORIES TABLE (Multilingual: English, Amharic, Afaan Oromoo)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name_en` VARCHAR(100) NOT NULL,
  `name_am` VARCHAR(100) NOT NULL,
  `name_om` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(100) NOT NULL UNIQUE,
  `description` TEXT DEFAULT NULL,
  `icon` VARCHAR(50) DEFAULT 'bi-tag',
  `image` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 4. PRODUCTS TABLE (Item Listings)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `category_id` INT NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT NOT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `condition` ENUM('Brand New', 'Like New', 'Good', 'Used', 'Needs Repair') NOT NULL,
  `university` VARCHAR(150) NOT NULL DEFAULT 'Oda Bultum University',
  `location` VARCHAR(150) NOT NULL,
  `contact_preference` VARCHAR(50) NOT NULL DEFAULT 'internal_message',
  `status` ENUM('pending', 'active', 'rejected', 'sold', 'hidden') NOT NULL DEFAULT 'active',
  `views_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_products_user` (`user_id`),
  INDEX `idx_products_category` (`category_id`),
  INDEX `idx_products_status` (`status`),
  INDEX `idx_products_price` (`price`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 5. PRODUCT IMAGES TABLE
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_images` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `image_path` MEDIUMTEXT NOT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_product_images_pid` (`product_id`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 6. FAVORITES TABLE (Unique Saved Items)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `favorites` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_user_product_favorite` (`user_id`, `product_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 7. CONVERSATIONS TABLE (Chat Threads)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `conversations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `buyer_id` INT NOT NULL,
  `seller_id` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_conversation` (`product_id`, `buyer_id`, `seller_id`),
  INDEX `idx_conv_buyer` (`buyer_id`),
  INDEX `idx_conv_seller` (`seller_id`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`buyer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`seller_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 8. MESSAGES TABLE (Chat Content)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `messages` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `conversation_id` INT NOT NULL,
  `sender_id` INT NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_messages_conv` (`conversation_id`),
  INDEX `idx_messages_sender` (`sender_id`),
  FOREIGN KEY (`conversation_id`) REFERENCES `conversations`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 9. PURCHASE REQUESTS TABLE (Offer Workflow)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `purchase_requests` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `buyer_id` INT NOT NULL,
  `seller_id` INT NOT NULL,
  `message` TEXT DEFAULT NULL,
  `status` ENUM('pending', 'accepted', 'rejected', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_req_buyer` (`buyer_id`),
  INDEX `idx_req_seller` (`seller_id`),
  INDEX `idx_req_product` (`product_id`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`buyer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`seller_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 10. NOTIFICATIONS TABLE (Alerts Center)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `message` TEXT NOT NULL,
  `type` VARCHAR(50) NOT NULL,
  `related_id` INT DEFAULT NULL,
  `link_url` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_notif_user` (`user_id`),
  INDEX `idx_notif_read` (`is_read`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 11. REPORTS TABLE (Complaints & Moderation Queue)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reports` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reporter_id` INT NOT NULL,
  `reported_user_id` INT DEFAULT NULL,
  `product_id` INT DEFAULT NULL,
  `reason` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL,
  `status` ENUM('pending', 'resolved', 'rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` INT DEFAULT NULL,
  `admin_notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_reports_status` (`status`),
  FOREIGN KEY (`reporter_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`reported_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 12. ANNOUNCEMENTS TABLE (Campus Broadcasts)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title_en` VARCHAR(255) NOT NULL,
  `title_am` VARCHAR(255) NOT NULL,
  `title_om` VARCHAR(255) NOT NULL,
  `content_en` TEXT NOT NULL,
  `content_am` TEXT NOT NULL,
  `content_om` TEXT NOT NULL,
  `created_by` INT NOT NULL,
  `status` ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'published',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 13. ACTIVITY LOGS TABLE (Security Audit Trail)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_activity_user` (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 14. PASSWORD RESETS TABLE (Single-use Expiring Tokens)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `token_hash` VARCHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_reset_token` (`token_hash`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 15. LOGIN ATTEMPTS TABLE (Rate Limiting)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `email` VARCHAR(150) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_login_ip` (`ip_address`),
  INDEX `idx_login_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------
-- 16. SETTINGS TABLE (Platform Configurations)
-- --------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(100) NOT NULL UNIQUE,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- SEED DATA INSERTION
-- ====================================================================

-- 1. System Settings
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('site_name', 'OBU Student Marketplace'),
('university_name', 'Oda Bultum University'),
('default_currency', 'ETB'),
('contact_email', 'sesuba21@gmail.com'),
('contact_phone', '+251903974728'),
('campuses_list', 'Main Campus (Chiro), Agricultural Campus, Health Science Campus, Asbe Teferi Campus'),
('max_upload_size_mb', '5'),
('allowed_extensions', 'jpg,jpeg,png,webp'),
('enable_registration', '1'),
('items_per_page', '12'),
('theme_mode_default', 'bright')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

-- 2. Initial Multilingual Categories
INSERT INTO `categories` (`id`, `name_en`, `name_am`, `name_om`, `slug`, `icon`, `description`) VALUES
(1, 'Books & Educational Materials', 'መጽሐፍት እና የትምህርት ቁሳቁሶች', 'Kitaabota fi Meeshaalee Barnootaa', 'books-education', 'bi-book', 'Textbooks, reference manuals, notebooks, study guides, and past exams.'),
(2, 'Electronics & Gadgets', 'ኤሌክትሮኒክስ እና መሣሪያዎች', 'Elektirooniksii fi Meeshaalee', 'electronics', 'bi-plug', 'Chargers, headphones, power banks, desk lamps, flash drives, and small gadgets.'),
(3, 'Computers & Accessories', 'ኮምፒውተሮች እና ተጨማሪ ዕቃዎች', 'Kompiwutaroota fi Meeshaalee Isaanii', 'computers-accessories', 'bi-laptop', 'Laptops, keyboards, mice, monitors, bags, and RAM modules.'),
(4, 'Mobile Phones & Tablets', 'ተንቀሳቃሽ ስልኮች እና ታብሌቶች', 'Bilbila Harkaa fi Taabileettii', 'phones-tablets', 'bi-phone', 'Smartphones, tablets, phone cases, and screen protectors.'),
(5, 'Clothes & Fashion', 'አልባሳት እና ፋሽን', 'Uffata fi Faashinii', 'clothes-fashion', 'bi-handbag', 'Jackets, sweaters, shirts, traditional Ethiopian clothes, and casual wear.'),
(6, 'Shoes & Footwear', 'ጫማዎች', 'Kophee fi Meeshaalee Miilaa', 'shoes', 'bi-smartwatch', 'Sneakers, formal shoes, boots, and slippers for campus life.'),
(7, 'Dorm & Furniture', 'የዶርም ዕቃዎች እና የቤት እቃዎች', 'Meeshaalee Doormii fi Manatti Barbaachisan', 'furniture-dorm', 'bi-lamp', 'Study desks, chairs, bed sheets, hangers, mattress covers, and storage boxes.'),
(8, 'Sports & Fitness Equipment', 'የስፖርት ዕቃዎች', 'Meeshaalee Ispoortii', 'sports-fitness', 'bi-trophy', 'Footballs, basketballs, gym gear, sports shoes, and tracksuits.'),
(9, 'Kitchen & Cooking Items', 'የወጥ ቤት እና የምግብ ማብሰያ ዕቃዎች', 'Meeshaalee Kushiinaa', 'kitchen-items', 'bi-cup-hot', 'Electric stoves, kettles, thermos flasks, plates, cups, and cooking utensils.'),
(10, 'Stationery & Drawing Tools', 'የጽሕፈት መሣሪያዎች እና የስዕል ዕቃዎች', 'Meeshaalee Barreessaa fi Saxaxaa', 'stationery', 'bi-pencil-square', 'Scientific calculators, drafting boards, pens, binders, and art supplies.'),
(11, 'Other Permitted Items', 'ሌሎች የተፈቀዱ ዕቃዎች', 'Meeshaalee Biroo Hayyamaman', 'other-items', 'bi-box-seam', 'Musical instruments, umbrellas, lab coats, and other student gear.')
ON DUPLICATE KEY UPDATE `name_en` = VALUES(`name_en`);

-- 3. Initial Users (Simplified to 2 Main Roles: Admin & Student)
-- Password for all seed users is 'Password123!'
-- Hashed using password_hash('Password123!', PASSWORD_BCRYPT):
-- $2y$10$pPTRZNsKPRwWFVNJGjDYT.MhteCj/gLO6ks/QoW/11oacHa6sAbtq
INSERT INTO `users` (`id`, `full_name`, `student_id`, `university`, `department`, `year_of_study`, `email`, `phone`, `password`, `role`, `status`, `preferred_language`, `theme_preference`) VALUES
(1, 'Admin', 'ADMIN-001', 'Oda Bultum University', 'ICT Directorate', 'Staff', 'sesuba21@gmail.com', '+251903974728', '$2y$10$pPTRZNsKPRwWFVNJGjDYT.MhteCj/gLO6ks/QoW/11oacHa6sAbtq', 'admin', 'active', 'en', 'bright'),
(2, 'Chala Gemechu', 'OBU/0101/14', 'Oda Bultum University', 'Economics', '3rd Year', 'chala@obu.edu.et', '+251 92 234 5678', '$2y$10$pPTRZNsKPRwWFVNJGjDYT.MhteCj/gLO6ks/QoW/11oacHa6sAbtq', 'student', 'active', 'om', 'light'),
(3, 'Tolosa Bekele', 'OBU/0452/14', 'Oda Bultum University', 'Computer Science', '3rd Year', 'student@obu.edu.et', '+251 93 345 6789', '$2y$10$pPTRZNsKPRwWFVNJGjDYT.MhteCj/gLO6ks/QoW/11oacHa6sAbtq', 'student', 'active', 'en', 'bright'),
(4, 'Hanan Mohammed', 'OBU/0889/15', 'Oda Bultum University', 'Software Engineering', '2nd Year', 'student2@obu.edu.et', '+251 94 456 7890', '$2y$10$pPTRZNsKPRwWFVNJGjDYT.MhteCj/gLO6ks/QoW/11oacHa6sAbtq', 'student', 'active', 'am', 'light'),
(5, 'Yonas Abera', 'OBU/1123/13', 'Oda Bultum University', 'Electrical Engineering', '4th Year', 'student3@obu.edu.et', '+251 95 567 8901', '$2y$10$pPTRZNsKPRwWFVNJGjDYT.MhteCj/gLO6ks/QoW/11oacHa6sAbtq', 'student', 'active', 'en', 'dark')
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

-- 4. Sample Broadcast Announcements (Multilingual)
INSERT INTO `announcements` (`id`, `title_en`, `title_am`, `title_om`, `content_en`, `content_am`, `content_om`, `created_by`, `status`) VALUES
(1, 
'Welcome to OBU Student Marketplace!', 
'እንኳን ወደ ኦዳ ቡልቱም ዩኒቨርሲቲ ተማሪዎች ገበያ በደህና መጡ!', 
'Baga gara Gabaa Barattoota Yuunivarsiitii Oda Bultum nagaan dhuftan!', 
'Official centralized marketplace for Oda Bultum University students. Buy and sell textbooks, electronics, dorm essentials safely inside our campus.', 
'ይህ ለኦዳ ቡልቱም ዩኒቨርሲቲ ተማሪዎች የተዘጋጀ ይፋዊ የግብይት መድረክ ነው። መጽሐፍትን፣ ኤሌክትሮኒክስን እና ሌሎች ቁሳቁሶችን በካምፓሳችን ውስጥ በደህና ይገበያዩ።', 
'Kun gabaa seera qabeessa barattoota Yuunivarsiitii Oda Bultumti. Kitaabota, elektirooniksii fi meeshaalee doormii nagaan keessa kaampaasitti bitaa gurguraa.', 
1, 'published')
ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);

-- 5. Sample Security Activity Log
INSERT INTO `activity_logs` (`user_id`, `action`, `description`, `ip_address`) VALUES
(1, 'SYSTEM_INIT', 'System database initialized with default OBU categories and settings', '127.0.0.1');
