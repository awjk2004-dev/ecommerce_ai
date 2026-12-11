-- Allow at most one review per user per product (existing duplicates are removed, keeping the latest).
DELETE r1 FROM reviews r1
JOIN reviews r2
  ON r1.user_id = r2.user_id
 AND r1.product_id = r2.product_id
 AND r1.review_id < r2.review_id;

ALTER TABLE reviews
  ADD UNIQUE KEY uq_user_product_review (user_id, product_id);
