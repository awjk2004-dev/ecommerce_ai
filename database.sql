SET NAMES utf8mb4;

-- Users
CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    user_type ENUM('customer', 'admin') DEFAULT 'customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Products
CREATE TABLE IF NOT EXISTS products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(200) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    quantity INT DEFAULT 0,
    image VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_specifications (
    specification_id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    specification_name VARCHAR(100) NOT NULL,
    specification_value TEXT NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_product_specification (product_id, specification_name),
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Orders
CREATE TABLE IF NOT EXISTS orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    total_price DECIMAL(10,2),
    status ENUM('pending', 'processing', 'shipped', 'delivered') DEFAULT 'pending',
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stripe_paid_sessions (
    stripe_session_id VARCHAR(255) PRIMARY KEY,
    order_id INT NOT NULL UNIQUE,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Order details
CREATE TABLE IF NOT EXISTS order_details (
    order_detail_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT,
    product_id INT,
    quantity INT,
    price DECIMAL(10,2),
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reviews
CREATE TABLE IF NOT EXISTS reviews (
    review_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    product_id INT,
    rating INT CHECK (rating BETWEEN 1 AND 5),
    comment TEXT,
    sentiment ENUM('positive', 'neutral', 'negative') DEFAULT 'neutral',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_product_review (user_id, product_id),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- No sample user account is seeded (create accounts through the registration page).

-- Add sample products.
INSERT INTO products (product_name, description, price, quantity, image) VALUES
('هاتف ذكي Galaxy S23', 'هاتف ذكي بتصميم أنيق وأداء قوي للاستخدام اليومي.', 2999.99, 15, 'galaxy.jpg'),
('آيفون 15 Pro', 'هاتف احترافي يجمع بين الأداء السريع والتصوير المتقدم.', 4999.99, 10, 'iphone.jpg'),
('ساعة ذكية Apple Watch', 'ساعة ذكية لمتابعة النشاط اليومي والصحة.', 1499.99, 20, 'watch.jpg'),
('سماعة لاسلكية Sony', 'سماعة لاسلكية لعزل الضوضاء والاستمتاع بصوت واضح.', 899.99, 25, 'headphone.jpg'),
('لابتوب Dell XPS', 'لابتوب قوي للعمل والدراسة والمهام اليومية.', 5999.99, 8, 'laptop.jpg'),
('تابلت Samsung Tab', 'تابلت عملي للترفيه والإنتاجية مع قلم S Pen.', 1299.99, 12, 'tablet.jpg'),
('كاميرا Canon EOS', 'كاميرا احترافية لتصوير الصور والفيديو بدقة عالية.', 3999.99, 5, 'camera.jpg'),
('سماعة أذن AirPods', 'سماعة لاسلكية مريحة للاستخدام طوال اليوم.', 749.99, 30, 'airpods.jpg');

INSERT INTO product_specifications (product_id, specification_name, specification_value, sort_order)
SELECT product_id, 'الشاشة', '6.8 بوصة', 1 FROM products WHERE product_name = 'هاتف ذكي Galaxy S23'
UNION ALL SELECT product_id, 'الكاميرا', '200 ميجابكسل', 2 FROM products WHERE product_name = 'هاتف ذكي Galaxy S23'
UNION ALL SELECT product_id, 'المعالج', 'معالج قوي', 3 FROM products WHERE product_name = 'هاتف ذكي Galaxy S23'
UNION ALL SELECT product_id, 'البطارية', '5000 مللي أمبير', 4 FROM products WHERE product_name = 'هاتف ذكي Galaxy S23'
UNION ALL SELECT product_id, 'الشاشة', '6.1 بوصة', 1 FROM products WHERE product_name = 'آيفون 15 Pro'
UNION ALL SELECT product_id, 'الكاميرا', '48 ميجابكسل', 2 FROM products WHERE product_name = 'آيفون 15 Pro'
UNION ALL SELECT product_id, 'المعالج', 'شريحة A17 Pro', 3 FROM products WHERE product_name = 'آيفون 15 Pro'
UNION ALL SELECT product_id, 'الميزات', 'تصاميم جديدة', 4 FROM products WHERE product_name = 'آيفون 15 Pro'
UNION ALL SELECT product_id, 'الصحة', 'ميزات صحية', 1 FROM products WHERE product_name = 'ساعة ذكية Apple Watch'
UNION ALL SELECT product_id, 'تتبع النوم', 'مدعوم', 2 FROM products WHERE product_name = 'ساعة ذكية Apple Watch'
UNION ALL SELECT product_id, 'الموقع', 'GPS', 3 FROM products WHERE product_name = 'ساعة ذكية Apple Watch'
UNION ALL SELECT product_id, 'مقاومة الماء', 'مدعومة', 4 FROM products WHERE product_name = 'ساعة ذكية Apple Watch'
UNION ALL SELECT product_id, 'إلغاء الضوضاء', 'مدعوم', 1 FROM products WHERE product_name = 'سماعة لاسلكية Sony'
UNION ALL SELECT product_id, 'عمر البطارية', '30 ساعة', 2 FROM products WHERE product_name = 'سماعة لاسلكية Sony'
UNION ALL SELECT product_id, 'جودة الصوت', 'عالية الجودة', 3 FROM products WHERE product_name = 'سماعة لاسلكية Sony'
UNION ALL SELECT product_id, 'الشاشة', '15 بوصة', 1 FROM products WHERE product_name = 'لابتوب Dell XPS'
UNION ALL SELECT product_id, 'المعالج', 'Intel Core i7', 2 FROM products WHERE product_name = 'لابتوب Dell XPS'
UNION ALL SELECT product_id, 'الذاكرة', '16 جيجابايت', 3 FROM products WHERE product_name = 'لابتوب Dell XPS'
UNION ALL SELECT product_id, 'التخزين', '512 جيجابايت SSD', 4 FROM products WHERE product_name = 'لابتوب Dell XPS'
UNION ALL SELECT product_id, 'الشاشة', '10.5 بوصة', 1 FROM products WHERE product_name = 'تابلت Samsung Tab'
UNION ALL SELECT product_id, 'القلم', 'S Pen', 2 FROM products WHERE product_name = 'تابلت Samsung Tab'
UNION ALL SELECT product_id, 'البطارية', 'تدوم طويلًا', 3 FROM products WHERE product_name = 'تابلت Samsung Tab'
UNION ALL SELECT product_id, 'دقة الصور', '32 ميجابكسل', 1 FROM products WHERE product_name = 'كاميرا Canon EOS'
UNION ALL SELECT product_id, 'تصوير الفيديو', '4K', 2 FROM products WHERE product_name = 'كاميرا Canon EOS'
UNION ALL SELECT product_id, 'العدسة', 'قابلة للتبديل', 3 FROM products WHERE product_name = 'كاميرا Canon EOS'
UNION ALL SELECT product_id, 'الاتصال', 'لاسلكي', 1 FROM products WHERE product_name = 'سماعة أذن AirPods'
UNION ALL SELECT product_id, 'مقاومة العرق', 'مدعومة', 2 FROM products WHERE product_name = 'سماعة أذن AirPods'
UNION ALL SELECT product_id, 'عمر البطارية', '24 ساعة', 3 FROM products WHERE product_name = 'سماعة أذن AirPods';

