<?php
require_once __DIR__ . "/config_session.php";
require_once __DIR__ . "/config_database.php";

function watchEscape($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION["user_id"];
$csrfToken = $_SESSION["csrf_token"] ?? "";
$error = "";
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST["csrf_token"]) ||
        !hash_equals($csrfToken, (string)$_POST["csrf_token"])) {
        http_response_code(403);
        exit("Invalid form request.");
    }

    $movieId = filter_var($_POST["movie_id"] ?? null, FILTER_VALIDATE_INT);
    if ($movieId) {
        $stmt = $pdo->prepare("DELETE FROM watchlist WHERE user_id = ? AND movie_id = ?");
        $stmt->execute([$userId, $movieId]);
        header("Location: watchlist.php?removed=1");
        exit;
    }
    $error = "Invalid movie.";
}

if (isset($_GET["removed"])) {
    $message = "Movie removed from your watchlist.";
}

try {
    $stmt = $pdo->prepare("
        SELECT m.movie_id, m.title, m.description, m.release_year,
               m.duration, m.director, m.poster_url, w.added_at,
               COALESCE(AVG(r.rating), 0) AS average_rating,
               COUNT(DISTINCT r.rating_id) AS rating_count,
               GROUP_CONCAT(DISTINCT g.genre_name ORDER BY g.genre_name SEPARATOR ', ') AS genres
        FROM watchlist w
        INNER JOIN movies m ON m.movie_id = w.movie_id
        LEFT JOIN ratings r ON r.movie_id = m.movie_id
        LEFT JOIN movie_genres mg ON mg.movie_id = m.movie_id
        LEFT JOIN genres g ON g.genre_id = mg.genre_id
        WHERE w.user_id = ?
        GROUP BY m.movie_id, w.added_at
        ORDER BY w.added_at DESC
    ");
    $stmt->execute([$userId]);
    $movies = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Watchlist query failed: " . $e->getMessage());
    $movies = [];
    $error = "Could not load your watchlist. Make sure database_updates.sql has been run.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Watchlist | FilmsForFans</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <a class="site-brand" href="index.php">FilmsForFans</a>
    <nav class="site-nav"><a href="index.php">Home</a><a class="current" href="watchlist.php">My Watchlist</a></nav>
    <div class="nav-actions"><a class="nav-button secondary" href="index.php">Browse Movies</a></div>
</header>
<main class="home-main watchlist-main">
    <div class="section-heading">
        <div><h1>My Watchlist</h1><p>Movies you have saved to watch later.</p></div>
    </div>
    <?php if ($message): ?><div class="notice success"><?= watchEscape($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="notice error"><?= watchEscape($error) ?></div><?php endif; ?>

    <?php if (!$movies && !$error): ?>
        <div class="home-empty">Your watchlist is empty. <a href="index.php#movies">Browse movies</a> and add some films.</div>
    <?php elseif ($movies): ?>
        <div class="home-movie-grid">
            <?php foreach ($movies as $movie):
                $poster = trim((string)($movie["poster_url"] ?? ""));
                $validPoster = $poster !== "" && filter_var($poster, FILTER_VALIDATE_URL) &&
                    in_array(strtolower((string)parse_url($poster, PHP_URL_SCHEME)), ["http", "https"], true);
                $average = (float)$movie["average_rating"];
                $count = (int)$movie["rating_count"];
            ?>
                <article class="home-movie-card">
                    <div class="home-poster">
                        <?php if ($validPoster): ?><img src="<?= watchEscape($poster) ?>" alt="<?= watchEscape($movie["title"]) ?> poster" loading="lazy">
                        <?php else: ?><div class="poster-placeholder">No poster available</div><?php endif; ?>
                    </div>
                    <div class="home-movie-info">
                        <h3><?= watchEscape($movie["title"]) ?></h3>
                        <div class="home-movie-meta">
                            <span><?= $movie["release_year"] ? watchEscape($movie["release_year"]) : "Year unknown" ?></span>
                        </div>
                            <?php if ($movie["duration"]): ?><span><?= watchEscape($movie["duration"]) ?> min</span><?php endif; ?>
                        </div>
                        <?php if ($movie["director"]): ?><div class="home-movie-director">Director: <?= watchEscape($movie["director"]) ?></div><?php endif; ?>
                        <div class="movie-genres"><strong>Genres:</strong> <?= !empty($movie["genres"]) ? watchEscape($movie["genres"]) : "Not specified" ?></div>
                        <?php if (!empty($movie["description"])): ?>
                            <p class="movie-description"><?= watchEscape($movie["description"]) ?></p>
                        <?php else: ?>
                            <p class="movie-description description-missing">No description has been added yet.</p>
                        <?php endif; ?>
                        <div class="rating-summary">
                            <span class="rating-stars"><?= $count ? str_repeat("★", (int)round($average)) . str_repeat("☆", 5 - (int)round($average)) : "☆☆☆☆☆" ?></span>
                            <strong><?= $count ? number_format($average, 1) . "/5" : "Not rated" ?></strong>
                            <small>(<?= $count ?> <?= $count === 1 ? "rating" : "ratings" ?>)</small>
                        </div>
                        <form method="POST" action="watchlist.php">
                            <input type="hidden" name="csrf_token" value="<?= watchEscape($csrfToken) ?>">
                            <input type="hidden" name="movie_id" value="<?= (int)$movie["movie_id"] ?>">
                            <button class="small-action secondary-action" type="submit">Remove from Watchlist</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<footer class="home-footer"><p>&copy; <?= date("Y") ?> FilmsForFans.</p></footer>
</body>
</html>
