-- Remove the sample customer account seeded by older database.sql versions
-- (its credential was committed to the repository and is publicly known).
-- Take a backup before running: this cascades to that account's orders and reviews.
DELETE FROM users WHERE email = 'ahmed@email.com';
