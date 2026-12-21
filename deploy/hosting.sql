-- =============================================================
--  Khau Galli: database for the live server (InfinityFree etc.)
--  Same as database.sql, but without CREATE DATABASE / USE, because
--  your host creates the database for you.
--  Import it in phpMyAdmin: select your database, then Import.
-- =============================================================
-- =============================================================
--  Khau Galli: database setup
--  Creates the `bitebybite` database, all 9 tables and sample data.
--  Run once in phpMyAdmin (Import tab) or:  mysql -u root -p < database.sql
--
--  Sample data note: places are real Mumbai food spots, but timings,
--  prices and coordinates are approximate. Edit them in the admin panel.
-- =============================================================

SET NAMES utf8mb4;


SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS user_trail_spots, user_trails, spot_suggestions, seasonal_specials, trail_ratings, checkins, favourites, reviews, dishes, food_spots, trails, users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------- Users ----------
CREATE TABLE users (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL,
  username    VARCHAR(50)  NOT NULL UNIQUE,
  email       VARCHAR(150) NOT NULL UNIQUE,
  phone       VARCHAR(20),
  password    VARCHAR(255) NOT NULL,              -- bcrypt hash from password_hash()
  role        ENUM('user','admin') NOT NULL DEFAULT 'user',
  is_banned   TINYINT(1) NOT NULL DEFAULT 0,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Trails ----------
CREATE TABLE trails (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  slug        VARCHAR(120) NOT NULL UNIQUE,
  name        VARCHAR(120) NOT NULL,
  area        VARCHAR(120),
  description TEXT,
  cost        VARCHAR(50),                        -- e.g. "₹300-500"
  duration    VARCHAR(50),                        -- e.g. "2-3 hours"
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Food spots ----------
CREATE TABLE food_spots (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  slug        VARCHAR(160) NOT NULL UNIQUE,
  trail_id    INT NOT NULL,
  name        VARCHAR(120) NOT NULL,
  area        VARCHAR(120),
  description TEXT,
  type        ENUM('veg','nonveg','both') NOT NULL DEFAULT 'both',
  price_range VARCHAR(50),                        -- e.g. "₹100-250"
  image_url   VARCHAR(500),
  open_time   TIME,
  close_time  TIME,
  days_open   VARCHAR(100),
  map_src     VARCHAR(500),                       -- Google Maps embed URL
  latitude    DECIMAL(9,6),
  longitude   DECIMAL(9,6),
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trail_id) REFERENCES trails(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Dishes ----------
CREATE TABLE dishes (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  spot_id     INT NOT NULL,
  dish_name   VARCHAR(120) NOT NULL,
  FOREIGN KEY (spot_id) REFERENCES food_spots(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Reviews ----------
CREATE TABLE reviews (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  spot_id     INT NOT NULL,
  user_id     INT NOT NULL,
  rating      TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
  review_text TEXT,
  photo_url   MEDIUMTEXT,                         -- small photo stored as a data: URL
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (spot_id) REFERENCES food_spots(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Favourites (a spot OR a trail) ----------
CREATE TABLE favourites (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  spot_id     INT NULL,
  trail_id    INT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_fav_spot  (user_id, spot_id),
  UNIQUE KEY uniq_fav_trail (user_id, trail_id),
  FOREIGN KEY (user_id)  REFERENCES users(id)      ON DELETE CASCADE,
  FOREIGN KEY (spot_id)  REFERENCES food_spots(id) ON DELETE CASCADE,
  FOREIGN KEY (trail_id) REFERENCES trails(id)     ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Food Passport check-ins ----------
CREATE TABLE checkins (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  spot_id     INT NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_checkin (user_id, spot_id),
  FOREIGN KEY (user_id) REFERENCES users(id)      ON DELETE CASCADE,
  FOREIGN KEY (spot_id) REFERENCES food_spots(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Trail ratings (one per user per trail) ----------
CREATE TABLE trail_ratings (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  trail_id    INT NOT NULL,
  user_id     INT NOT NULL,
  rating      TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_trail_user (trail_id, user_id),
  FOREIGN KEY (trail_id) REFERENCES trails(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- Seasonal specials (months 1-12; may wrap past December) ----------
CREATE TABLE seasonal_specials (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  spot_id     INT NOT NULL,
  dish_name   VARCHAR(120) NOT NULL,
  season_name VARCHAR(60),
  start_month TINYINT NOT NULL CHECK (start_month BETWEEN 1 AND 12),
  end_month   TINYINT NOT NULL CHECK (end_month BETWEEN 1 AND 12),
  FOREIGN KEY (spot_id) REFERENCES food_spots(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  Sample data
-- =============================================================

INSERT INTO trails (id, slug, name, area, description, cost, duration) VALUES
(1, 'mohammed-ali-road', 'Mohammed Ali Road Night Trail', 'Mohammed Ali Road, Bhendi Bazaar',
 'Kebabs, nalli nihari and malpua in the lanes around Minara Masjid. Best after sunset, and legendary during Ramadan.',
 '₹400-700', '2-3 hours'),
(2, 'south-bombay-classics', 'South Bombay Classics', 'Dhobi Talao, Girgaon, Chowpatty',
 'Irani café bun maska, Maharashtrian snacks and bhel on the beach: a walk through old Bombay favourites.',
 '₹300-500', '3 hours'),
(3, 'matunga-south-indian', 'Matunga South Indian Trail', 'Matunga East',
 'Filter coffee, crisp dosas and fluffy idlis in Mumbai''s South Indian heartland.',
 '₹250-400', '2 hours'),
(4, 'dadar-vada-pav', 'Dadar Vada Pav & Maharashtrian Trail', 'Dadar West',
 'Mumbai''s most famous vada pav, misal and sabudana khichdi around Dadar.',
 '₹200-400', '2 hours');

INSERT INTO food_spots (id, slug, trail_id, name, area, description, type, price_range, image_url, open_time, close_time, days_open, map_src, latitude, longitude) VALUES
(1,  'noor-mohammadi-hotel', 1, 'Noor Mohammadi Hotel', 'Bhendi Bazaar',
 'Old-school eatery known for its rich nalli nihari and chicken dishes.', 'nonveg', '₹200-400', '',
 '12:00:00', '23:30:00', 'All days', 'https://maps.google.com/maps?q=18.9590,72.8320&z=16&output=embed', 18.959000, 72.832000),
(2,  'suleman-usman-mithaiwala', 1, 'Suleman Usman Mithaiwala', 'Minara Masjid',
 'Famous sweet shop for malpua, phirni and halwa, especially during Ramadan.', 'veg', '₹100-250', '',
 '10:00:00', '23:59:00', 'All days', 'https://maps.google.com/maps?q=18.9573,72.8335&z=16&output=embed', 18.957300, 72.833500),
(3,  'shalimar-bhendi-bazaar', 1, 'Shalimar Restaurant', 'Bhendi Bazaar',
 'Mughlai favourites: biryani, kebabs and gravies.', 'nonveg', '₹250-500', '',
 '12:00:00', '23:30:00', 'All days', 'https://maps.google.com/maps?q=18.9585,72.8327&z=16&output=embed', 18.958500, 72.832700),
(4,  'kyani-and-co', 2, 'Kyani & Co.', 'Dhobi Talao',
 'Classic Irani café: bun maska, kheema pav and Irani chai.', 'both', '₹100-250', '',
 '07:00:00', '21:00:00', 'Mon-Sat', 'https://maps.google.com/maps?q=18.9440,72.8280&z=16&output=embed', 18.944000, 72.828000),
(5,  'panshikar-girgaon', 2, 'Panshikar', 'Girgaon',
 'Maharashtrian snacks like sabudana vada, piyush and thalipeeth.', 'veg', '₹100-200', '',
 '08:00:00', '21:30:00', 'All days', 'https://maps.google.com/maps?q=18.9545,72.8195&z=16&output=embed', 18.954500, 72.819500),
(6,  'chowpatty-bhel-stalls', 2, 'Girgaon Chowpatty Stalls', 'Girgaon Chowpatty',
 'Beachside bhel puri, pani puri and kulfi with a sea view.', 'veg', '₹50-150', '',
 '16:00:00', '23:30:00', 'All days', 'https://maps.google.com/maps?q=18.9545,72.8145&z=16&output=embed', 18.954500, 72.814500),
(7,  'cafe-madras', 3, 'Café Madras', 'Matunga East',
 'Much-loved Udupi café for dosas, upma and filter coffee.', 'veg', '₹100-250', '',
 '07:00:00', '22:00:00', 'Tue-Sun', 'https://maps.google.com/maps?q=19.0275,72.8555&z=16&output=embed', 19.027500, 72.855500),
(8,  'ram-ashraya', 3, 'Ram Ashraya', 'Matunga East',
 'Early-morning favourite for idli, pongal and sweet sheera.', 'veg', '₹80-200', '',
 '05:00:00', '21:30:00', 'All days', 'https://maps.google.com/maps?q=19.0270,72.8565&z=16&output=embed', 19.027000, 72.856500),
(9,  'a-rama-nayak-udipi', 3, 'A Rama Nayak Udipi', 'Matunga East',
 'Unlimited South Indian thali served on a banana leaf.', 'veg', '₹150-300', '',
 '11:00:00', '22:00:00', 'All days', 'https://maps.google.com/maps?q=19.0268,72.8572&z=16&output=embed', 19.026800, 72.857200),
(10, 'ashok-vada-pav', 4, 'Ashok Vada Pav', 'Dadar West',
 'Near Kirti College: one of Mumbai''s most famous vada pavs, plus chura pav.', 'veg', '₹30-80', '',
 '11:00:00', '21:00:00', 'Mon-Sat', 'https://maps.google.com/maps?q=19.0170,72.8360&z=16&output=embed', 19.017000, 72.836000),
(11, 'aaswad-dadar', 4, 'Aaswad', 'Dadar West',
 'Maharashtrian classics: misal pav, sabudana khichdi and kokum sherbet.', 'veg', '₹100-250', '',
 '07:30:00', '22:30:00', 'All days', 'https://maps.google.com/maps?q=19.0225,72.8385&z=16&output=embed', 19.022500, 72.838500),
(12, 'prakash-shakahari-upahar', 4, 'Prakash Shakahari Upahar', 'Dadar West',
 'Simple, no-frills spot for batata vada, sabudana vada and misal.', 'veg', '₹80-200', '',
 '06:30:00', '21:30:00', 'All days', 'https://maps.google.com/maps?q=19.0230,72.8410&z=16&output=embed', 19.023000, 72.841000);

INSERT INTO dishes (spot_id, dish_name) VALUES
(1, 'Nalli Nihari'), (1, 'Chicken Sanju Baba'),
(2, 'Malpua'), (2, 'Phirni'),
(3, 'Mutton Biryani'), (3, 'Seekh Kebab'),
(4, 'Bun Maska'), (4, 'Kheema Pav'), (4, 'Irani Chai'),
(5, 'Sabudana Vada'), (5, 'Piyush'), (5, 'Thalipeeth'),
(6, 'Bhel Puri'), (6, 'Pani Puri'), (6, 'Kulfi'),
(7, 'Masala Dosa'), (7, 'Upma'), (7, 'Filter Coffee'),
(8, 'Idli'), (8, 'Pongal'), (8, 'Sheera'),
(9, 'South Indian Thali'), (9, 'Rasam'),
(10, 'Vada Pav'), (10, 'Chura Pav'),
(11, 'Misal Pav'), (11, 'Sabudana Khichdi'), (11, 'Kokum Sherbet'),
(12, 'Batata Vada'), (12, 'Misal'), (12, 'Sabudana Vada');

INSERT INTO seasonal_specials (spot_id, dish_name, season_name, start_month, end_month) VALUES
(2,  'Malpua',           'Ramadan',  2, 3),
(5,  'Aamras Puri',      'Mango season', 4, 6),
(11, 'Aamras',           'Mango season', 4, 6),
(4,  'Irani Chai & Bun Maska', 'Monsoon', 6, 9),
(6,  'Kulfi',            'Summer',   3, 6);

-- =============================================================
--  Admin account
--  No password is stored here. Register normally on the site, then run
--  (with your own email):
--    UPDATE users SET role = 'admin' WHERE email = 'you@example.com';
-- =============================================================

-- ---------- Community features (same as migrations/002_community.sql) ----------

-- Cities, Google Maps links and extra diet tags
ALTER TABLE trails     ADD COLUMN IF NOT EXISTS city VARCHAR(60) NOT NULL DEFAULT 'Mumbai' AFTER area;
ALTER TABLE food_spots ADD COLUMN IF NOT EXISTS maps_url  VARCHAR(500) NULL AFTER map_src;
ALTER TABLE food_spots ADD COLUMN IF NOT EXISTS diet_tags VARCHAR(100) NULL AFTER type;   -- comma list: jain,vegan,eggless
ALTER TABLE food_spots ADD COLUMN IF NOT EXISTS added_by  INT NULL;                       -- user who suggested it

-- Spots suggested by users, waiting for an admin
CREATE TABLE IF NOT EXISTS spot_suggestions (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  name        VARCHAR(120) NOT NULL,
  area        VARCHAR(120) NOT NULL,
  city        VARCHAR(60)  NOT NULL DEFAULT 'Mumbai',
  maps_url    VARCHAR(500) NOT NULL,
  latitude    DECIMAL(9,6) NULL,
  longitude   DECIMAL(9,6) NULL,
  type        ENUM('veg','nonveg','both') NOT NULL DEFAULT 'both',
  diet_tags   VARCHAR(100) NULL,
  price_range VARCHAR(50),
  dishes      VARCHAR(300),
  note        TEXT,
  status      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  admin_note  VARCHAR(255) NULL,
  spot_id     INT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  reviewed_at TIMESTAMP NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (spot_id) REFERENCES food_spots(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Trails that users build themselves from approved spots
CREATE TABLE IF NOT EXISTS user_trails (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  name        VARCHAR(120) NOT NULL,
  description VARCHAR(500),
  is_public   TINYINT(1) NOT NULL DEFAULT 1,
  featured    TINYINT(1) NOT NULL DEFAULT 0,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_trail_spots (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  user_trail_id INT NOT NULL,
  spot_id       INT NOT NULL,
  position      INT NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_trail_spot (user_trail_id, spot_id),
  FOREIGN KEY (user_trail_id) REFERENCES user_trails(id) ON DELETE CASCADE,
  FOREIGN KEY (spot_id)       REFERENCES food_spots(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
