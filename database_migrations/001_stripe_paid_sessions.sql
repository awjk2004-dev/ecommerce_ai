CREATE TABLE IF NOT EXISTS stripe_paid_sessions (
    stripe_session_id VARCHAR(255) PRIMARY KEY,
    order_id INT NOT NULL UNIQUE,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
