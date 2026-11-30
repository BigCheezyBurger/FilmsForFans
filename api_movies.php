<?php

header("Content-Type: application/json");

require_once "config_database.php";

$method = $_SERVER["REQUEST_METHOD"];

try {

    // READ ALL MOVIES
    if ($method === "GET") {

        $stmt = $pdo->query("
            SELECT
                m.*,
                GROUP_CONCAT(g.genre_name) AS genres
            FROM movies m
            LEFT JOIN movie_genres mg
                ON m.movie_id = mg.movie_id
            LEFT JOIN genres g
                ON mg.genre_id = g.genre_id
            GROUP BY m.movie_id
            ORDER BY m.created_at DESC
        ");

        echo json_encode($stmt->fetchAll());
    }

    // CREATE MOVIE
    elseif ($method === "POST") {

        $data = json_decode(
            file_get_contents("php://input"),
            true
        );

        if (
            !is_array($data) ||
            empty(trim($data["title"] ?? ""))
        ) {
            http_response_code(400);
            echo json_encode([
                "error" => "Movie title is required."
            ]);
            exit;
        }

        $stmt = $pdo->prepare("
            INSERT INTO movies
            (title, description, release_year,
             duration, director, poster_url)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            trim($data["title"]),
            $data["description"] ?? null,
            $data["release_year"] ?: null,
            $data["duration"] ?: null,
            $data["director"] ?? null,
            $data["poster_url"] ?? null
        ]);

        http_response_code(201);

        echo json_encode([
            "message" => "Movie added successfully.",
            "movie_id" => $pdo->lastInsertId()
        ]);
    }

    // UPDATE MOVIE
    elseif ($method === "PUT") {

        $id = filter_var(
            $_GET["id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $data = json_decode(
            file_get_contents("php://input"),
            true
        );

        if (!$id || !is_array($data) ||
            empty(trim($data["title"] ?? ""))) {

            http_response_code(400);

            echo json_encode([
                "error" => "Valid movie ID and title are required."
            ]);

            exit;
        }

        $stmt = $pdo->prepare("
            UPDATE movies SET
                title = ?,
                description = ?,
                release_year = ?,
                duration = ?,
                director = ?,
                poster_url = ?
            WHERE movie_id = ?
        ");

        $stmt->execute([
            trim($data["title"]),
            $data["description"] ?? null,
            $data["release_year"] ?: null,
            $data["duration"] ?: null,
            $data["director"] ?? null,
            $data["poster_url"] ?? null,
            $id
        ]);

        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare(
                "SELECT movie_id FROM movies WHERE movie_id = ?"
            );

            $check->execute([$id]);

            if (!$check->fetch()) {
                http_response_code(404);
                echo json_encode([
                    "error" => "Movie not found."
                ]);
                exit;
            }
        }

        echo json_encode([
            "message" => "Movie updated successfully."
        ]);
    }

    // DELETE MOVIE
    elseif ($method === "DELETE") {

        $id = filter_var(
            $_GET["id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$id) {
            http_response_code(400);

            echo json_encode([
                "error" => "Valid movie ID is required."
            ]);

            exit;
        }

        $stmt = $pdo->prepare(
            "DELETE FROM movies WHERE movie_id = ?"
        );

        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);

            echo json_encode([
                "error" => "Movie not found."
            ]);

            exit;
        }

        echo json_encode([
            "message" => "Movie deleted successfully."
        ]);
    }

    else {

        header("Allow: GET, POST, PUT, DELETE");

        http_response_code(405);

        echo json_encode([
            "error" => "Method not allowed."
        ]);
    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        "error" => "A database operation failed."
    ]);
}