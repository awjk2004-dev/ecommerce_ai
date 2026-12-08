CREATE TABLE IF NOT EXISTS product_specifications (
    specification_id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    specification_name VARCHAR(100) NOT NULL,
    specification_value TEXT NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_product_specification (product_id, specification_name),
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);

INSERT IGNORE INTO product_specifications (product_id, specification_name, specification_value, sort_order)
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

UPDATE products
SET description = CASE product_name
    WHEN 'هاتف ذكي Galaxy S23' THEN 'هاتف ذكي بتصميم أنيق وأداء قوي للاستخدام اليومي.'
    WHEN 'آيفون 15 Pro' THEN 'هاتف احترافي يجمع بين الأداء السريع والتصوير المتقدم.'
    WHEN 'ساعة ذكية Apple Watch' THEN 'ساعة ذكية لمتابعة النشاط اليومي والصحة.'
    WHEN 'سماعة لاسلكية Sony' THEN 'سماعة لاسلكية لعزل الضوضاء والاستمتاع بصوت واضح.'
    WHEN 'لابتوب Dell XPS' THEN 'لابتوب قوي للعمل والدراسة والمهام اليومية.'
    WHEN 'تابلت Samsung Tab' THEN 'تابلت عملي للترفيه والإنتاجية مع قلم S Pen.'
    WHEN 'كاميرا Canon EOS' THEN 'كاميرا احترافية لتصوير الصور والفيديو بدقة عالية.'
    WHEN 'سماعة أذن AirPods' THEN 'سماعة لاسلكية مريحة للاستخدام طوال اليوم.'
END
WHERE
    (product_name = 'هاتف ذكي Galaxy S23' AND description = 'هاتف بشاشة 6.8 بوصة، كاميرا 200 ميجابكسل، معالج قوي، بطارية 5000 مللي')
    OR (product_name = 'آيفون 15 Pro' AND description = 'هاتف بشاشة 6.1 بوصة، كاميرا 48 ميجابكسل، شريحة A17 Pro، تصاميم جديدة')
    OR (product_name = 'ساعة ذكية Apple Watch' AND description = 'ساعة بميزات صحية، تتبع النوم، GPS، مقاومة للماء')
    OR (product_name = 'سماعة لاسلكية Sony' AND description = 'سماعة بتقنية إلغاء الضوضاء، عمر بطارية 30 ساعة، صوت عالي الجودة')
    OR (product_name = 'لابتوب Dell XPS' AND description = 'لابتوب بشاشة 15 بوصة، معالج i7، رام 16 جيجا، تخزين 512 SSD')
    OR (product_name = 'تابلت Samsung Tab' AND description = 'تابلت بشاشة 10.5 بوصة، قلم S-Pen، بطارية تدوم طويلاً')
    OR (product_name = 'كاميرا Canon EOS' AND description = 'كاميرا احترافية بدقة 32 ميجابكسل، تصوير 4K، عدسة قابلة للتبديل')
    OR (product_name = 'سماعة أذن AirPods' AND description = 'سماعة لاسلكية، مقاومة للعرق، عمر بطارية 24 ساعة');
