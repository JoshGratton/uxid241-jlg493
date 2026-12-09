<?php
declare(strict_types=1);
require_once '../require_login.php';
require_once '../config.php';

// AI: Claude helped with the CSRF check and the delete-then-reinsert pattern
// (Week 9). Dec 2026: Claude corrected the column names and added a
// transaction after I found errors while testing.

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php');
    exit;
}

// Load recipe so we can show its title in the confirmation
$recipe = mysqli_fetch_assoc(
    mysqli_execute_query($conn, 'SELECT id, title FROM recipes WHERE id = ?', [$id])
);
if ($recipe === null) {
    header('Location: index.php');
    exit;
}

// ── Handle confirmed deletion ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check: the session must have a token AND the form must send the same one
    $session_token = $_SESSION['csrf_token'] ?? '';
    $posted_token  = (string) ($_POST['csrf_token'] ?? '');
    if ($session_token === '' || !hash_equals($session_token, $posted_token)) {
        http_response_code(403);
        die('Bad CSRF token');
    }

    // Delete related rows first (ingredients, steps, tips), then the recipe.
    // Transaction: either everything is deleted or nothing is.
    mysqli_begin_transaction($conn);
    try {
        mysqli_execute_query($conn, 'DELETE FROM ingredients WHERE recipe_id = ?', [$id]);
        mysqli_execute_query($conn, 'DELETE FROM steps WHERE recipe_id = ?', [$id]);
        mysqli_execute_query($conn, 'DELETE FROM tips WHERE recipe_id = ?', [$id]);
        mysqli_execute_query($conn, 'DELETE FROM recipes WHERE id = ?', [$id]);
        mysqli_commit($conn);
    } catch (mysqli_sql_exception $e) {
        mysqli_rollback($conn);
        http_response_code(500);
        die('Could not delete the recipe. No changes were made.');
    }

    header('Location: index.php?deleted=1');
    exit;
}

// Generate CSRF token if needed
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Recipe — Admin</title>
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

<div class="container" style="padding-top:3rem; max-width:480px;">
    <h2>Delete Recipe</h2>
    <p>Are you sure you want to permanently delete
       <strong><?= htmlspecialchars($recipe['title']) ?></strong>?
       This cannot be undone.</p>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        <div style="display:flex; gap:1rem; margin-top:1.5rem;">
            <button type="submit" class="btn"
                    style="background:#c03030; border-color:#c03030;">
                Yes, delete
            </button>
            <a href="index.php" class="btn">Cancel</a>
        </div>
    </form>
</div>

</body>
</html>