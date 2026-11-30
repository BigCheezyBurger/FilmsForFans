<?php
require_once __DIR__ . "/config_session.php";
require_once __DIR__ . "/config_database.php";

function ffEscape($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$isLoggedIn = isset($_SESSION["user_id"]);
$userId = $isLoggedIn ? (int)$_SESSION["user_id"] : 0;
$username = $_SESSION["username"] ?? "";
$csrfToken = $_SESSION["csrf_token"] ?? "";
$message = "";
$error = "";

// Handle movie creation, ratings, and watchlist actions.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!$isLoggedIn) {
        header("Location: login.php");
        exit;
    }

    if (!isset($_POST["csrf_token"]) ||
        !hash_equals($csrfToken, (string)$_POST["csrf_token"])) {
        http_response_code(403);
        exit("Invalid form request.");
    }

    $action = $_POST["action"] ?? "";

    try {
        if ($action === "add_movie") {
            $title = trim($_POST["title"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $releaseYear = trim($_POST["release_year"] ?? "");
            $duration = trim($_POST["duration"] ?? "");
            $director = trim($_POST["director"] ?? "");
            $posterUrl = trim($_POST["poster_url"] ?? "");
            $selectedGenres = $_POST["genres"] ?? [];
            if (!is_array($selectedGenres)) {
                $selectedGenres = [];
            }
            $selectedGenres = array_values(array_unique(array_filter(
                array_map("intval", $selectedGenres),
                static fn($id) => $id > 0
            )));

            if ($title === "") {
                throw new RuntimeException("A movie title is required.");
            }
            if ($releaseYear !== "" &&
                (!ctype_digit($releaseYear) || (int)$releaseYear < 1888 || (int)$releaseYear > ((int)date("Y") + 5))) {
                throw new RuntimeException("Enter a valid release year.");
            }
            if ($duration !== "" && (!ctype_digit($duration) || (int)$duration < 1)) {
                throw new RuntimeException("Duration must be a positive number of minutes.");
            }
            if ($posterUrl !== "" &&
                (!filter_var($posterUrl, FILTER_VALIDATE_URL) ||
                 !in_array(strtolower((string)parse_url($posterUrl, PHP_URL_SCHEME)), ["http", "https"], true))) {
                throw new RuntimeException("Poster URL must be a valid HTTP or HTTPS link.");
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO movies
                    (title, description, release_year, duration, director, poster_url)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $title,
                $description !== "" ? $description : null,
                $releaseYear !== "" ? (int)$releaseYear : null,
                $duration !== "" ? (int)$duration : null,
                $director !== "" ? $director : null,
                $posterUrl !== "" ? $posterUrl : null
            ]);
            $newMovieId = (int)$pdo->lastInsertId();

            // Link the selected existing genres through the movie_genres table.
            if ($selectedGenres) {
                $genreCheck = $pdo->prepare("SELECT genre_id FROM genres WHERE genre_id = ?");
                $genreInsert = $pdo->prepare(
                    "INSERT INTO movie_genres (movie_id, genre_id) VALUES (?, ?)"
                );
                foreach ($selectedGenres as $genreId) {
                    $genreCheck->execute([$genreId]);
                    if ($genreCheck->fetchColumn()) {
                        $genreInsert->execute([$newMovieId, $genreId]);
                    }
                }
            }

            // Add the new movie to the creator's watchlist automatically.
            $stmt = $pdo->prepare("
                INSERT IGNORE INTO watchlist (user_id, movie_id) VALUES (?, ?)
            ");
            $stmt->execute([$userId, $newMovieId]);

            $pdo->commit();

            header("Location: index.php?status=movie_added");
            exit;
        }

        if ($action === "rate_movie") {
            $movieId = filter_var($_POST["movie_id"] ?? null, FILTER_VALIDATE_INT);
            $rating = filter_var($_POST["rating"] ?? null, FILTER_VALIDATE_INT);

            if (!$movieId || !$rating || $rating < 1 || $rating > 5) {
                throw new RuntimeException("Choose a rating from 1 to 5 stars.");
            }

            $check = $pdo->prepare("SELECT movie_id FROM movies WHERE movie_id = ?");
            $check->execute([$movieId]);
            if (!$check->fetch()) {
                throw new RuntimeException("That movie could not be found.");
            }

            $stmt = $pdo->prepare("
                INSERT INTO ratings (user_id, movie_id, rating)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE rating = VALUES(rating), updated_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([$userId, $movieId, $rating]);

            header("Location: index.php?status=rating_saved#movie-" . $movieId);
            exit;
        }

        if ($action === "add_watchlist") {
            $movieId = filter_var($_POST["movie_id"] ?? null, FILTER_VALIDATE_INT);
            if (!$movieId) {
                throw new RuntimeException("Invalid movie.");
            }

            $check = $pdo->prepare("SELECT movie_id FROM movies WHERE movie_id = ?");
            $check->execute([$movieId]);
            if (!$check->fetch()) {
                throw new RuntimeException("That movie could not be found.");
            }

            $stmt = $pdo->prepare("INSERT IGNORE INTO watchlist (user_id, movie_id) VALUES (?, ?)");
            $stmt->execute([$userId, $movieId]);

            header("Location: index.php?status=watchlist_added#movie-" . $movieId);
            exit;
        }

        if ($action === "remove_watchlist") {
            $movieId = filter_var($_POST["movie_id"] ?? null, FILTER_VALIDATE_INT);
            if (!$movieId) {
                throw new RuntimeException("Invalid movie.");
            }
            $stmt = $pdo->prepare("DELETE FROM watchlist WHERE user_id = ? AND movie_id = ?");
            $stmt->execute([$userId, $movieId]);

            header("Location: index.php?status=watchlist_removed#movie-" . $movieId);
            exit;
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("FilmsForFans action failed: " . $e->getMessage());
        $error = "The request could not be completed. Check that you have run database_updates.sql.";
    }
}

$statusMessages = [
    "movie_added" => "Movie added successfully. It has also been added to your watchlist.",
    "rating_saved" => "Your rating has been saved.",
    "watchlist_added" => "Movie added to your watchlist.",
    "watchlist_removed" => "Movie removed from your watchlist."
];
$status = $_GET["status"] ?? "";
if (isset($statusMessages[$status])) {
    $message = $statusMessages[$status];
}

$movies = [];
$genres = [];
$databaseError = false;
try {
    $genreStmt = $pdo->query("SELECT genre_id, genre_name FROM genres ORDER BY genre_name");
    $genres = $genreStmt->fetchAll(PDO::FETCH_ASSOC);

    $sql = "
        SELECT
            m.movie_id, m.title, m.description, m.release_year,
            m.duration, m.director, m.poster_url,
            COALESCE(AVG(r.rating), 0) AS average_rating,
            COUNT(DISTINCT r.rating_id) AS rating_count,
            GROUP_CONCAT(DISTINCT g.genre_name ORDER BY g.genre_name SEPARATOR ', ') AS genres
    ";
    if ($isLoggedIn) {
        $sql .= ",
            (SELECT ur.rating FROM ratings ur
             WHERE ur.movie_id = m.movie_id AND ur.user_id = ?) AS user_rating,
            EXISTS(SELECT 1 FROM watchlist w
                   WHERE w.movie_id = m.movie_id AND w.user_id = ?) AS in_watchlist
        ";
    } else {
        $sql .= ", NULL AS user_rating, 0 AS in_watchlist ";
    }
    $sql .= "
        FROM movies m
        LEFT JOIN ratings r ON r.movie_id = m.movie_id
        LEFT JOIN movie_genres mg ON mg.movie_id = m.movie_id
        LEFT JOIN genres g ON g.genre_id = mg.genre_id
        GROUP BY m.movie_id
        ORDER BY m.movie_id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($isLoggedIn ? [$userId, $userId] : []);
    $movies = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Homepage query failed: " . $e->getMessage());
    $databaseError = true;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FilmsForFans | Discover Movies</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <a class="site-brand" href="index.php">FilmsForFans</a>
    <nav class="site-nav" aria-label="Main navigation">
        <a class="current" href="index.php">Home</a>
        <a href="#movies">Movies</a>
        <?php if ($isLoggedIn): ?><a href="watchlist.php">My Watchlist</a><?php endif; ?>
    </nav>
    <div class="nav-actions">
        <?php if ($isLoggedIn): ?>
            <span class="nav-user">Hi, <?= ffEscape($username) ?></span>
            <form class="nav-logout" method="POST" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= ffEscape($csrfToken) ?>">
                <button class="nav-button secondary" type="submit">Log out</button>
            </form>
        <?php else: ?>
            <a class="nav-button secondary" href="login.php">Log in</a>
            <a class="nav-button" href="register.php">Sign up</a>
        <?php endif; ?>
    </div>
</header>

<main class="home-main">
    <?php if ($message): ?><div class="notice success"><?= ffEscape($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="notice error"><?= ffEscape($error) ?></div><?php endif; ?>

    <section class="add-movie-panel" id="add-movie">
        <div>
            <h2>Add a Movie</h2>
            <p>Know a film that should be in the collection? Add it for everyone.</p>
        </div>
        <?php if ($isLoggedIn): ?>
            <form class="movie-form" method="POST" action="index.php#add-movie">
                <input type="hidden" name="csrf_token" value="<?= ffEscape($csrfToken) ?>">
                <input type="hidden" name="action" value="add_movie">
                <label>Movie title <input name="title" maxlength="255" required></label>
                <label>Director <input name="director" maxlength="150"></label>
                <label>Release year <input name="release_year" type="number" min="1888" max="<?= (int)date("Y") + 5 ?>"></label>
                <label>Duration (minutes) <input name="duration" type="number" min="1"></label>
                <label class="wide-field">Genres
                    <select name="genres[]" multiple size="5" aria-describedby="genre-help">
                        <?php foreach ($genres as $genre): ?>
                            <option value="<?= (int)$genre["genre_id"] ?>"><?= ffEscape($genre["genre_name"]) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small id="genre-help">Select one or more genres. Hold Ctrl (Windows) or Command (Mac) to select multiple.</small>
                </label>
                <label class="wide-field">Poster image URL <input name="poster_url" type="url" placeholder="https://..."></label>
                <label class="wide-field">Movie description <textarea name="description" rows="4" maxlength="5000" placeholder="Write a short synopsis of the movie..."></textarea></label>
                <button class="nav-button" type="submit">Add Movie</button>
            </form>
        <?php else: ?>
            <p class="login-prompt"><a href="login.php">Log in</a> or <a href="register.php">create an account</a> to add movies, rate films, and save your watchlist.</p>
        <?php endif; ?>
    </section>

    <section id="movies">
        <div class="section-heading">
            <div><h2>Browse Movies</h2><p>Community ratings and your personal movie tools.</p></div>
            <input class="movie-search" type="search" id="movieSearch" placeholder="Search title or director..." aria-label="Search movies">
        </div>

        <?php if ($databaseError): ?>
            <div class="home-error">We couldn't load movies. Check your database connection and run the database update script.</div>
        <?php elseif (!$movies): ?>
            <div class="home-empty">No movies have been added yet. Be the first to add one above.</div>
        <?php else: ?>
            <div class="home-movie-grid" id="movieGrid">
                <?php foreach ($movies as $movie):
                    $title = $movie["title"] ?? "Untitled movie";
                    $director = $movie["director"] ?? "";
                    $poster = trim((string)($movie["poster_url"] ?? ""));
                    $validPoster = $poster !== "" && filter_var($poster, FILTER_VALIDATE_URL) &&
                        in_array(strtolower((string)parse_url($poster, PHP_URL_SCHEME)), ["http", "https"], true);
                    $average = (float)$movie["average_rating"];
                    $ratingCount = (int)$movie["rating_count"];
                ?>
                    <article class="home-movie-card" id="movie-<?= (int)$movie["movie_id"] ?>"
                             data-search="<?= ffEscape(strtolower($title . " " . $director)) ?>">
                        <div class="home-poster">
                            <?php if ($validPoster): ?>
                                <img src="<?= ffEscape($poster) ?>" alt="<?= ffEscape($title) ?> poster" loading="lazy">
                            <?php else: ?>
                                <div class="poster-placeholder">No poster available</div>
                            <?php endif; ?>
                        </div>
                        <div class="home-movie-info">
                            <h3><?= ffEscape($title) ?></h3>
                            <div class="home-movie-meta">
                                <span><?= !empty($movie["release_year"]) ? ffEscape($movie["release_year"]) : "Year unknown" ?></span>
                            </div>
                                <?php if (!empty($movie["duration"])): ?><span><?= ffEscape($movie["duration"]) ?> min</span><?php endif; ?>
                            </div>
                            <?php if ($director): ?><div class="home-movie-director">Director: <?= ffEscape($director) ?></div><?php endif; ?>
                            <?php if (!empty($movie["genres"])): ?>
                                <div class="movie-genres"><strong>Genres:</strong> <?= ffEscape($movie["genres"]) ?></div>
                            <?php else: ?>
                                <div class="movie-genres"><strong>Genres:</strong> Not specified</div>
                            <?php endif; ?>
                            <?php if (!empty($movie["description"])): ?>
                                <p class="movie-description"><?= ffEscape($movie["description"]) ?></p>
                            <?php else: ?>
                                <p class="movie-description description-missing">No description has been added yet.</p>
                            <?php endif; ?>

                            <div class="rating-summary">
                                <span class="rating-stars"><?= $ratingCount ? str_repeat("★", (int)round($average)) . str_repeat("☆", 5 - (int)round($average)) : "☆☆☆☆☆" ?></span>
                                <strong><?= $ratingCount ? number_format($average, 1) . "/5" : "Not rated" ?></strong>
                                <small>(<?= $ratingCount ?> <?= $ratingCount === 1 ? "rating" : "ratings" ?>)</small>
                            </div>

                            <?php if ($isLoggedIn): ?>
                                <form class="rating-form" method="POST" action="index.php#movie-<?= (int)$movie["movie_id"] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= ffEscape($csrfToken) ?>">
                                    <input type="hidden" name="action" value="rate_movie">
                                    <input type="hidden" name="movie_id" value="<?= (int)$movie["movie_id"] ?>">
                                    <label for="rating-<?= (int)$movie["movie_id"] ?>">Your rating</label>
                                    <select id="rating-<?= (int)$movie["movie_id"] ?>" name="rating" required>
                                        <option value="">Choose stars</option>
                                        <?php for ($star = 5; $star >= 1; $star--): ?>
                                            <option value="<?= $star ?>" <?= (int)$movie["user_rating"] === $star ? "selected" : "" ?>>
                                                <?= $star ?> <?= $star === 1 ? "star" : "stars" ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                    <button class="small-action" type="submit"><?= $movie["user_rating"] ? "Update rating" : "Rate movie" ?></button>
                                </form>

                                <form class="watchlist-form" method="POST" action="index.php#movie-<?= (int)$movie["movie_id"] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= ffEscape($csrfToken) ?>">
                                    <input type="hidden" name="movie_id" value="<?= (int)$movie["movie_id"] ?>">
                                    <?php if ($movie["in_watchlist"]): ?>
                                        <input type="hidden" name="action" value="remove_watchlist">
                                        <button class="small-action secondary-action" type="submit">Remove from Watchlist</button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="add_watchlist">
                                        <button class="small-action" type="submit">+ Add to Watchlist</button>
                                    <?php endif; ?>
                                </form>
                            <?php else: ?>
                                <p class="card-login"><a href="login.php">Log in</a> to rate or save this movie.</p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="home-empty" id="noMoviesFound" hidden>No matching movies found. Try another search.</div>
        <?php endif; ?>
    </section>
</main>

<footer class="home-footer"><p>&copy; <?= date("Y") ?> FilmsForFans. A movie database for film fans.</p></footer>
<script>
const movieSearch = document.getElementById("movieSearch");
const movieCards = document.querySelectorAll(".home-movie-card");
const noMoviesFound = document.getElementById("noMoviesFound");
if (movieSearch) {
    movieSearch.addEventListener("input", function () {
        const term = this.value.trim().toLowerCase();
        let count = 0;
        movieCards.forEach(card => {
            const matches = (card.dataset.search || "").includes(term);
            card.hidden = !matches;
            if (matches) count++;
        });
        if (noMoviesFound) noMoviesFound.hidden = count !== 0;
    });
}
</script>
</body>
</html>
