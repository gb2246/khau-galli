# Khau Galli · खाऊ गल्ली

Mumbai's street food, one trail at a time. Follow curated food trails, find who serves a dish, plan by budget, see what's near you, and collect a stamp in your **Food Passport** at every spot you visit.

## Features

- **Food trails**: short walking routes through a neighbourhood, opened as one walking route in Google Maps
- **Spot pages**: must-try dishes, timings with "open now", seasonal specials, directions, reviews with star ratings and photos
- **Find a dish**: search every menu, filter by pure veg or non-veg
- **Budget planner**: trails and spots that fit a per-person budget
- **Nearby**: spots sorted by distance from your location (or from a chosen area), computed in the browser
- **Food Passport**: stamps, ranks and badges for the spots and trails you finish
- **Favourites and profile**: saved spots and trails, your reviews, account settings
- **Admin panel**: manage trails, spots, seasonal specials, reviews and users

## Tech

PHP 8 · MySQL / MariaDB (mysqli, prepared statements) · plain CSS design system (`assets/khau.css`) · no frameworks.

Security basics: bcrypt password hashing, prepared statements everywhere, output escaping, CSRF tokens on account and admin forms, session ID regeneration on login, banned-user checks, and admin role re-checked on every request.

## Run it locally (XAMPP)

1. Put this folder in `htdocs` and start Apache and MySQL in XAMPP.
2. Create the database: `mysql -u root < database.sql`
3. The defaults in `db.php` match XAMPP. If yours differ, copy `config.local.example.php` to `config.local.php` and edit it.
4. Open `http://localhost/khau-galli/`, sign up, then make yourself admin:
   `UPDATE users SET role='admin' WHERE email='you@example.com';`

## Deployment

Hosted on InfinityFree (free PHP 8 + MySQL). Every push to `main` is uploaded by GitHub Actions (`.github/workflows/deploy.yml`).
Database credentials live in `config.local.php` on the server only, never in Git. Import `deploy/hosting.sql` for a fresh database,
and run new files in `migrations/` on existing ones.

## Credits

Khau Galli is my own rebuild and redesign of **Bite by Bite**, a team project I made with **Shreya Sakala** and **Palak Sanklecha**. This version has a new design, rewritten pages and new features; the original idea and first version were a team effort.

Built by Gayatri Bedekar.
