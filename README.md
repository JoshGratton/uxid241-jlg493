# My Cookbook

A web app built with PHP and MySQL for UXID241 at Drexel University. By the end of the term it will let users browse recipes, search by ingredient or category, and view full recipe pages with steps, images, and tools needed.

## How to run locally

1. Make sure MAMP is installed and running
2. Place this project folder inside your MAMP `htdocs` directory
3. Open phpMyAdmin (http://localhost:8888/phpMyAdmin) and create a database called `cookbook`
4. Import `schema.sql` into that database to create the tables and seed data
5. Copy `config.example.php` to `config.php` and fill in your database credentials
6. Visit http://localhost:8888/uxid241-jlg493/ in your browser

## AI Use
< Week1: "Used Claude for help finding and setting up the htdocs folder.">
< Week2: "Used Claude for code to put results in a list format when searched.">
< Week3: "Used Claude for help setting up and the code for schema.sql page.">
< Week4: "Used Claude so not all titles and ingredients showed up when I search for something">
< Week5: "Used Claude for help putting all of the recipe information into my schema">
< Week6: "Used Claude for help creating the category selector as well as the banners for each recipe ad recipe page">
< Week7: "Used Clade to help hash password and set image paths for website">
< Week8: "Used Claude to help put all images into recipe page + ensuring the edit recipe page is functional">

## Admin login

After running `schema.sql`, an admin account is seeded automatically:

- **Email:** admin@cookbook.local
- **Password:** joshisgreat

Visit `/login.php` to sign in. Change the password after first login.

## Features

- **Recipe listing** — home page shows all recipes with title, category, and image
- **Recipe detail** — full ingredients, step-by-step instructions with photos, and tips
- **Search & filter** — search by title keyword and filter by category (both use prepared statements)
- **Admin CRUD** — authenticated admin can add, edit, and delete recipes
- **Image upload** — recipe images validated by real MIME type (not filename), stored safely
- **REST API** — `GET /api/recipes.php` returns all recipes as JSON; `POST` requires login
