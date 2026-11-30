<?php

require_once __DIR__ . "config_session.php";

// Check whether the user is logged in.
function isLoggedIn() {
    return isset($_SESSION["user_id"]);
}

// Protect pages that require login.
function requireLogin() {

    if (!isLoggedIn()) {
        header("Location: /filmsforfans/login.php");
        exit;
    }
}

// Protect administrator pages.
function requireAdmin() {

    requireLogin();

    if ($_SESSION["role"] !== "admin") {
        http_response_code(403);
        exit("Access denied. Administrators only.");
    }
}

// Escape text before displaying it in HTML.
function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}