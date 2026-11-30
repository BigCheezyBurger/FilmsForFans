<?php

require_once "config_database.php";
require_once "config_session.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Check CSRF token.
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

    $username = trim($_POST["username"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    // Validate username.
    if (
        strlen($username) < 3 ||
        strlen($username) > 50
    ) {
        $error = "Username must be 3 to 50 characters.";
    }

    // Validate email.
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    }

    // Validate password.
    elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    }

    // Check password confirmation.
    elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    }

    else {

        try {

            // Hash the password.
            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Insert new user.
            $stmt = $pdo->prepare("
                INSERT INTO users
                (username, email, password, role)
                VALUES (?, ?, ?, 'user')
            ");

            $stmt->execute([
                $username,
                $email,
                $hashed_password
            ]);

            $success = "Account created successfully! You can now log in.";

        } catch (PDOException $e) {

            if ($e->getCode() == "23000") {
                $error = "Username or email already exists.";
            } else {
                error_log($e->getMessage());
                $error = "Registration failed. Please try again.";
            }
        }
    }
}

$csrf_token = $_SESSION["csrf_token"];

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register - FilmsForFans</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body class="auth-body">

<div class="auth-container">

    <h1 class="logo">FilmsForFans</h1>

    <h2>Create Your Account</h2>

    <p>Join FilmsForFans and discover great movies.</p>

    <?php if ($error): ?>
        <div class="error-message">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="success-message">
            <?= htmlspecialchars($success) ?>

            <p>
                <a href="login.php">Go to Login</a>
            </p>
        </div>
    <?php else: ?>

    <form method="POST" action="register.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($csrf_token) ?>"
        >

        <label>Username</label>

        <input
            type="text"
            name="username"
            placeholder="Enter username"
            maxlength="50"
            required
        >

        <label>Email Address</label>

        <input
            type="email"
            name="email"
            placeholder="Enter email"
            maxlength="100"
            required
        >

        <label>Password</label>

        <input
            type="password"
            name="password"
            placeholder="Create password"
            minlength="8"
            required
        >

        <label>Confirm Password</label>

        <input
            type="password"
            name="confirm_password"
            placeholder="Confirm password"
            minlength="8"
            required
        >

        <button type="submit">
            Create Account
        </button>

    </form>

    <?php endif; ?>

    <p>
        Already have an account?
        <a href="login.php">Login here</a>
    </p>

</div>

</body>
</html>