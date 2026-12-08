-- جدول المستخدمين
CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    user_type ENUM('customer', 'admin') DEFAULT 'customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- جدول المنتجات
CREATE TABLE IF NOT EXISTS products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(200) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    quantity INT DEFAULT 0,
    image VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- جدول الطلبات
CREATE TABLE IF NOT EXISTS orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    total_price DECIMAL(10,2),
    status ENUM('pending', 'processing', 'shipped', 'delivered') DEFAULT 'pending',
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS stripe_paid_sessions (
    stripe_session_id VARCHAR(255) PRIMARY KEY,
    order_id INT NOT NULL UNIQUE,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- جدول تفاصيل الطلب
CREATE TABLE IF NOT EXISTS order_details (
    order_detail_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT,
    product_id INT,
    quantity INT,
    price DECIMAL(10,2),
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);

-- جدول التقييمات
CREATE TABLE IF NOT EXISTS reviews (
    review_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    product_id INT,
    rating INT CHECK (rating BETWEEN 1 AND 5),
    comment TEXT,
    sentiment ENUM('positive', 'neutral', 'negative') DEFAULT 'neutral',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);

-- إضافة مستخدم عادي للتجربة
INSERT INTO users (name, email, password, user_type) VALUES 
('Ahmed Ali', 'ahmed@email.com', '$2y$10$sFm4yIMeTp6EUsnpDcjSzenspDD/2xVUL0ElF5EusUxYUVIJIbwoC', 'customer');

-- إضافة منتجات وهمية
INSERT INTO products (product_name, description, price, quantity, image) VALUES
('هاتف ذكي Galaxy S23', 'هاتف بشاشة 6.8 بوصة، كاميرا 200 ميجابكسل، معالج قوي، بطارية 5000 مللي', 2999.99, 15, 'galaxy.jpg'),
('آيفون 15 Pro', 'هاتف بشاشة 6.1 بوصة، كاميرا 48 ميجابكسل، شريحة A17 Pro، تصاميم جديدة', 4999.99, 10, 'iphone.jpg'),
('ساعة ذكية Apple Watch', 'ساعة بميزات صحية، تتبع النوم، GPS، مقاومة للماء', 1499.99, 20, 'watch.jpg'),
('سماعة لاسلكية Sony', 'سماعة بتقنية إلغاء الضوضاء، عمر بطارية 30 ساعة، صوت عالي الجودة', 899.99, 25, 'headphone.jpg'),
('لابتوب Dell XPS', 'لابتوب بشاشة 15 بوصة، معالج i7، رام 16 جيجا، تخزين 512 SSD', 5999.99, 8, 'laptop.jpg'),
('تابلت Samsung Tab', 'تابلت بشاشة 10.5 بوصة، قلم S-Pen، بطارية تدوم طويلاً', 1299.99, 12, 'tablet.jpg'),
('كاميرا Canon EOS', 'كاميرا احترافية بدقة 32 ميجابكسل، تصوير 4K، عدسة قابلة للتبديل', 3999.99, 5, 'camera.jpg'),
('سماعة أذن AirPods', 'سماعة لاسلكية، مقاومة للعرق، عمر بطارية 24 ساعة', 749.99, 30, 'airpods.jpg');

-- إضافة تقييمات وهمية
INSERT INTO reviews (user_id, product_id, rating, comment, sentiment) VALUES
(1, 1, 5, 'منتج ممتاز وسريع جداً، أنصح به بشدة', 'positive'),
(1, 1, 4, 'جيد لكن سعره مرتفع قليلاً', 'positive'),
(1, 2, 5, 'أفضل هاتف استخدمته حتى الآن', 'positive'),
(1, 3, 3, 'الساعة جيدة ولكن البطارية ضعيفة', 'neutral'),
(1, 4, 2, 'الصوت جيد ولكن العزل ليس ممتازاً', 'negative');