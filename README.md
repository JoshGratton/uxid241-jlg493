# My Cookbook

A full-stack recipe website built with PHP and MySQL for UXID241 at Drexel University. It is for home cooks who want to browse, search, and filter a library of 40 recipes with step-by-step photos, and for an admin who manages the library through a login-protected panel with full add, edit, and delete.

- **Live site:** https://digmstudents.westphal.drexel.edu/~jlg493/
- **Case study:** https://uxid241-jlg493.vercel.app/

## How to run locally

1. Install and start MAMP.
2. Place this project folder inside your MAMP `htdocs` directory.
3. Open phpMyAdmin (http://localhost:8888/phpMyAdmin) and create a database called `cookbook`.
4. Import `schema.sql` into that database to create the tables and seed data
5. Import `step_images_fixed.sql`, then `fix_main_images.sql`, the same way, to attach the step photos and cover photos
6. Copy `config.example.php` to `config.php` and fill in your database credentials
7. Visit http://localhost:8888/uxid241-jlg493/ in your browser

`config.php` is git-ignored so credentials are never committed.

## Admin login

After importing `schema.sql`, a demo admin account is seeded:

- **Email:** admin@cookbook.local
- **Password:** admin123

Sign in at `/login.php`. The password is stored as a hash, and this demo account should be changed or removed on any real deployment.

## Features

- **Browse** - home page lists all recipes with image, category, and servings
- **Search and filter** - search by recipe title and filter by category, using prepared statements
- **Recipe detail** - ingredients, step-by-step instructions with photos, and chef's tips
- **Admin CRUD** - a logged-in admin can add, edit, and delete recipes
- **Access guard** - admin pages redirect logged-out visitors to the login page
- **Security** - prepared statements, `password_hash` / `password_verify`, escaped output, session ID regeneration at login, hardened session cookies, and CSRF tokens on admin forms
- **REST API** - `GET /api/recipes.php` returns all recipes as JSON; `POST` requires login

## AI use

Tool used: Claude (Anthropic).

- **Weeks 1-2:** helped me find and set up the htdocs folder and write the code that shows search results as a list.
- **Weeks 3-5:** helped write `schema.sql` and load the recipe data into it.
- **Weeks 6-8:** helped with the category selector, image paths, and getting the edit recipe page working.
- **Week 9:** helped implement session authentication and CSRF protection, plus a fallback for `mysqli_execute_query` on older PHP versions in `config.php`.
- **Final polish:** generated SQL scripts to restore step images and cover photos from a CSV export of my local database
- **Case study (`case-study.html`):** Claude wrote the CSS code and edited my notes into prose.
- **No AI used for:** the visual design, creating the page layouts, solving bugs within the code, importing images/content/schema to database, designing the order of the admin form to follow how a recipe is written, writing the case study content and structure
