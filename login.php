<?php

require_once "config_database.php";
require_once "config_session.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate CSRF token.
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"]
        )
    ) {
        http_response_code(403);
        exit("Invalid form request.");
    }

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        $password === ""
    ) {
        $error = "Invalid email or password.";
    } else {

        // Find user by email.
        $stmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);

        $user = $stmt->fetch();

        // Verify password.
        if (
            $user &&
            password_verify($password, $user["password"])
        ) {

            // Prevent session fixation.
            session_regenerate_id(true);

            // Save user information in session.
            $_SESSION["user_id"] = $user["user_id"];
            $_SESSION["username"] = $user["username"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["role"] = $user["role"];

            // Generate a fresh CSRF token.
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

            // Redirect based on role.
            if ($user["role"] === "admin") {
                header("Location: admin/dashboard.php");
            } else {
                header("Location: index.php");
            }

            exit;

        } else {

            $error = "Invalid email or password.";

        }
    }
}

$csrf_token = $_SESSION["csrf_token"];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login - FilmsForFans</title>

    <link rel="stylesheet" href="assets/css/style.css">

</head>

<body class="auth-body">

<div class="auth-container">

    <h1 class="logo">FilmsForFans</h1>

    <h2>Welcome Back</h2>

    <p>Log in to continue cataloging your favorite movies.</p>

    <?php if ($error): ?>

        <div class="error-message">
            <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>

    <form method="POST" action="login.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($csrf_token) ?>"
        >

        <label>Email Address</label>

        <input
            type="email"
            name="email"
            placeholder="Enter your email"
            required
        >

        <label>Password</label>

        <input
            type="password"
            name="password"
            placeholder="Enter your password"
            required
        >

        <button type="submit">
            Login
        </button>

    </form>

    <p>
        Don't have an account?
        <a href="register.php">Register here</a>
    </p>

</div>

</body>

</html>