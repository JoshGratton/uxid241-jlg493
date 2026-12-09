<?php
declare(strict_types=1);
require_once '../require_login.php';
require_once '../config.php';

// ── Allowed image types (allowlist by REAL content, not client claim) ──────
const ALLOWED_MIME = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];
const MAX_BYTES = 5 * 1024 * 1024; // 5 MB

$errors = [];
$success = false;

// Categories for the dropdown
$categories = mysqli_fetch_all(
    mysqli_query($conn, 'SELECT id, name FROM categories ORDER BY name'),
    MYSQLI_ASSOC
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ── 1. CSRF check ────────────────────────────────────────────────────────
    $session_token = $_SESSION['csrf_token'] ?? '';
    $posted_token  = (string) ($_POST['csrf_token'] ?? '');
    if ($session_token === '' || !hash_equals($session_token, $posted_token)) {
        http_response_code(403);
        die('Bad CSRF token');
    }

    // ── 2. Text fields ───────────────────────────────────────────────────────
    $title       = trim($_POST['title']       ?? '');
    $description = trim($_POST['description'] ?? '');
    $servings    = (int) ($_POST['servings']  ?? 0);
    $category_id = (int) ($_POST['category_id'] ?? 0);

    if ($title === '') {
        $errors[] = 'Title is required.';
    }
    if ($servings < 1) {
        $errors[] = 'Servings must be at least 1.';
    }

    // AI: Claude wrote the image upload validation (getimagesize, MIME allowlist,
// random filename, move_uploaded_file), Week 9. Dec 2026: Claude also fixed the
// column names, slug generation and transaction to match my schema.
    // ── 3. Image upload validation ─────
    $main_image_path = null; // web-relative path stored in DB

    $file = $_FILES['main_image'] ?? null;
    $has_upload = $file && $file['error'] !== UPLOAD_ERR_NO_FILE;

    if ($has_upload) {
        // 3a. Check for upload errors from PHP itself
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload error (code ' . $file['error'] . '). Max size is 5 MB.';
        } else {
            // 3b. Size check
            if ($file['size'] > MAX_BYTES) {
                $errors[] = 'Image must be under 5 MB.';
            }

            // 3c. Validate REAL type by reading the file bytes, not the browser claim
            //     getimagesize() inspects the file header — it cannot be faked by
            //     renaming a PHP script to .jpg.
            $info = getimagesize($file['tmp_name']);
            if ($info === false) {
                $errors[] = 'The uploaded file is not a valid image.';
            } elseif (!array_key_exists($info['mime'], ALLOWED_MIME)) {
                $errors[] = 'Only JPEG, PNG, WebP, and GIF images are allowed.';
            } else {
                // 3d. Build a safe, random filename — never use the user-supplied name.
                //     A user-supplied name like "../../config.php" or "shell.php.jpg"
                //     could overwrite files or be executed. A random hex name is safe.
                $ext      = ALLOWED_MIME[$info['mime']];
                $filename = bin2hex(random_bytes(16)) . '.' . $ext;

                // 3e. Store under images/ — served as static files, not executed by PHP.
                //     __DIR__ is the absolute path to admin/, so '../images/' is correct.
                $dest_dir = __DIR__ . '/../images/';
                if (!is_dir($dest_dir)) {
                    mkdir($dest_dir, 0755, true);
                }
                $dest = $dest_dir . $filename;

                // 3f. move_uploaded_file() is the ONLY safe way to move an upload.
                //     It verifies the file actually came through PHP's upload mechanism
                //     (not a crafted tmp_name pointing elsewhere on the filesystem).
                if (!move_uploaded_file($file['tmp_name'], $dest)) {
                    $errors[] = 'Failed to save the image. Please try again.';
                } else {
                    // Web-relative path stored in the DB
                    $main_image_path = 'images/' . $filename;
                }
            }
        }
    }

    // ── 4. Insert recipe if no errors ────────────────────────────────────────
    if (empty($errors)) {
        // Build a URL-friendly slug from the title, e.g. "Test Recipe" -> "test-recipe"
        $base_slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
        if ($base_slug === '') {
            $base_slug = 'recipe';
        }
        // Make the slug unique by adding -2, -3, ... if it already exists
        $slug = $base_slug;
        $suffix = 2;
        while (mysqli_fetch_assoc(
            mysqli_execute_query($conn, 'SELECT id FROM recipes WHERE slug = ?', [$slug])
        ) !== null) {
            $slug = $base_slug . '-' . $suffix;
            $suffix++;
        }

        // Transaction: either the whole recipe saves or nothing does
        mysqli_begin_transaction($conn);
        try {
            mysqli_execute_query(
                $conn,
                'INSERT INTO recipes
                   (slug, title, category_id, servings, description, main_image)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $slug,
                    $title,
                    $category_id > 0 ? $category_id : null,
                    $servings,
                    $description,
                    $main_image_path,
                ]
            );

            $new_id = mysqli_insert_id($conn);

            // ── 5. Ingredients ───────────────────────────────────────────────
            $ingredient_names = $_POST['ingredient_name']     ?? [];
            $ingredient_qtys  = $_POST['ingredient_quantity'] ?? [];
            $ingredient_units = $_POST['ingredient_unit']     ?? [];

            foreach ($ingredient_names as $i => $name) {
                $name = trim($name);
                if ($name === '') {
                    continue;
                }
                mysqli_execute_query(
                    $conn,
                    'INSERT INTO ingredients (recipe_id, name, quantity, unit)
                     VALUES (?, ?, ?, ?)',
                    [
                        $new_id,
                        $name,
                        trim($ingredient_qtys[$i] ?? ''),
                        trim($ingredient_units[$i] ?? ''),
                    ]
                );
            }

            // ── 6. Steps ─────────────────────────────────────────────────────
            $step_titles  = $_POST['step_title']       ?? [];
            $step_texts   = $_POST['step_instruction'] ?? [];

            $step_num = 1;
            foreach ($step_texts as $i => $text) {
                $text = trim($text);
                if ($text === '') {
                    continue;
                }
                mysqli_execute_query(
                    $conn,
                    'INSERT INTO steps (recipe_id, step_number, step_title, instructions)
                     VALUES (?, ?, ?, ?)',
                    [
                        $new_id,
                        $step_num,
                        trim($step_titles[$i] ?? ''),
                        $text,
                    ]
                );
                $step_num++;
            }

            mysqli_commit($conn);

            // POST → Redirect → GET  (prevents duplicate submit on reload)
            header('Location: index.php?added=' . $new_id);
            exit;
        } catch (mysqli_sql_exception $e) {
            mysqli_rollback($conn);
            $errors[] = 'Could not save the recipe. No changes were made.';
        }
    }
}

// Generate a fresh CSRF token if none exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Recipe — Admin</title>
    <link rel="stylesheet" href="../style.css">
</head>
<body>

<header>
    <div class="container">
        <h1><a href="../index.php">The Cookbook</a></h1>
        <nav>
            <a href="../index.php">View site</a>
            <a href="../logout.php">Log out</a>
        </nav>
    </div>
</header>

<div class="container" style="padding-top:2rem; padding-bottom:5rem; max-width:720px;">

    <div class="admin-header">
        <h2>Add Recipe</h2>
        <a href="index.php" class="btn" style="font-size:.85rem;">← Back</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <?php foreach ($errors as $e): ?>
                <p><?= htmlspecialchars($e) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- enctype MUST be multipart/form-data for file uploads -->
    <form method="POST" action="add-recipe.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <!-- ── Basic info ───────────────────────────────────────────────── -->
        <fieldset class="form-section">
            <legend>Basic Info</legend>

            <label for="title">Title <span class="required">*</span></label>
            <input type="text" id="title" name="title" required
                   value="<?= htmlspecialchars($_POST['title'] ?? '') ?>">

            <label for="description">Description</label>
            <textarea id="description" name="description"
                      rows="3"><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>

            <div class="form-row">
                <div>
                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id">
                        <option value="0">No category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"
                                <?= (int) ($_POST['category_id'] ?? 0) === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="servings">Servings <span class="required">*</span></label>
                    <input type="number" id="servings" name="servings" min="1"
                           value="<?= htmlspecialchars((string) ($_POST['servings'] ?? '')) ?>">
                </div>
            </div>
        </fieldset>

        <!-- ── Recipe image upload ──────────────────────────────────────── -->
        <fieldset class="form-section">
            <legend>Recipe Image</legend>

            <label for="main_image">
                Upload image
                <span class="field-hint">JPEG, PNG, WebP or GIF · max 5 MB</span>
            </label>
            <input type="file" id="main_image" name="main_image"
                   accept="image/jpeg,image/png,image/webp,image/gif">

            <p class="field-hint" style="margin-top:.5rem;">
                The image is validated by its real content — not just the file name.
                Only the allowed types above will be accepted.
            </p>
        </fieldset>

        <!-- ── Ingredients ──────────────────────────────────────────────── -->
        <fieldset class="form-section">
            <legend>Ingredients</legend>

            <div id="ingredients-list">
                <div class="ingredient-row">
                    <input type="text"   name="ingredient_quantity[]"
                           placeholder="Qty" style="width:70px;">
                    <input type="text"   name="ingredient_unit[]"
                           placeholder="Unit" style="width:80px;">
                    <input type="text"   name="ingredient_name[]"
                           placeholder="Ingredient name" style="flex:1;">
                    <button type="button" class="btn-remove-row"
                            onclick="removeRow(this)">✕</button>
                </div>
            </div>
            <button type="button" class="btn btn-sm"
                    onclick="addIngredient()">+ Add ingredient</button>
        </fieldset>

        <!-- ── Steps ────────────────────────────────────────────────────── -->
        <fieldset class="form-section">
            <legend>Steps</legend>

            <div id="steps-list">
                <div class="step-entry">
                    <label>Step 1</label>
                    <input type="text" name="step_title[]"
                           placeholder="Step title (optional)">
                    <textarea name="step_instruction[]" rows="2"
                              placeholder="What to do…"></textarea>
                    <button type="button" class="btn-remove-row"
                            onclick="removeRow(this)">✕</button>
                </div>
            </div>
            <button type="button" class="btn btn-sm"
                    onclick="addStep()">+ Add step</button>
        </fieldset>

        <button type="submit" class="btn" style="margin-top:1rem;">Save Recipe</button>
    </form>

</div>

<script>
function addIngredient() {
    const list = document.getElementById('ingredients-list');
    const row = document.createElement('div');
    row.className = 'ingredient-row';
    row.innerHTML = `
        <input type="text"   name="ingredient_quantity[]" placeholder="Qty" style="width:70px;">
        <input type="text"   name="ingredient_unit[]"     placeholder="Unit" style="width:80px;">
        <input type="text"   name="ingredient_name[]"     placeholder="Ingredient name" style="flex:1;">
        <button type="button" class="btn-remove-row" onclick="removeRow(this)">✕</button>`;
    list.appendChild(row);
}

function addStep() {
    const list  = document.getElementById('steps-list');
    const count = list.querySelectorAll('.step-entry').length + 1;
    const entry = document.createElement('div');
    entry.className = 'step-entry';
    entry.innerHTML = `
        <label>Step ${count}</label>
        <input type="text"  name="step_title[]"       placeholder="Step title (optional)">
        <textarea           name="step_instruction[]" rows="2" placeholder="What to do…"></textarea>
        <button type="button" class="btn-remove-row" onclick="removeRow(this)">✕</button>`;
    list.appendChild(entry);
}

function removeRow(btn) {
    btn.closest('.ingredient-row, .step-entry').remove();
}
</script>

</body>
</html>