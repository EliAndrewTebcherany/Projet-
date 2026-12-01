<?php

// Main code server side (backend for chat application)


header("Content-Type: application/json; charset=utf-8");

// SQL Database connection details
$db_host = "sql213" . ".infinityfree.com";
$db_name = "if0_43584431_database";
$db_user = "if0_43584431";
$db_pass = "F49fEc5YrZ";

// Try to establish a connection to the database using PDO
/* PHP Data Objects (PDO) is a built-in PHP tool that lets your code securely 
connect to and talk with many different types of databases (like MySQL or PostgreSQL) using one universal set of commands. */
try {
    $pdo = new PDO(
        "mysql:host=" . $db_host . ";dbname=" . $db_name . ";charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
        ]
    );
} catch (PDOException $e) {
    echo json_encode(["success" => false, "error" => "Host was [" . $db_host . "]: " . $e->getMessage()]);
    exit;
}

// Auto-release usernames inactive for more than 10 minutes
$pdo->exec("DELETE FROM active_users WHERE last_seen < (NOW() - INTERVAL 10 MINUTE)");

// Parse incoming request
$method = $_SERVER["REQUEST_METHOD"];
$input  = json_decode(file_get_contents("php://input"), true) ?? [];
$action = $_GET["action"] ?? ($input["action"] ?? "");

// Allowed avatars whitelist
$allowedAvatars = ["img1.jpg", "img2.jpg"];

// --- ACTION: JOIN (Claim Username) ---
if ($method === "POST" && $action === "join") {
    $username = trim($input["username"] ?? "");
    $avatar   = in_array($input["avatar"] ?? "", $allowedAvatars) ? $input["avatar"] : "img1.jpg";

    if ($username === "" || mb_strlen($username) > 20) {
        echo json_encode(["success" => false, "error" => "Invalid username length."]);
        exit;
    }

    $stmt = $pdo->prepare("SELECT username FROM active_users WHERE username = ?");
    $stmt->execute([$username]);

    if ($stmt->fetch()) {
        echo json_encode(["success" => false, "error" => "Username is already taken."]);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO active_users (username, avatar) VALUES (?, ?)");
    $stmt->execute([$username, $avatar]);

    echo json_encode(["success" => true]);
    exit;
}

// --- ACTION: SEND MESSAGE ---
if ($method === "POST" && $action === "send") {
    $username = trim($input["username"] ?? "");
    $message  = trim($input["message"] ?? "");
    $avatar   = in_array($input["avatar"] ?? "", $allowedAvatars) ? $input["avatar"] : "img1.jpg";

    if ($username === "" || $message === "") {
        echo json_encode(["success" => false, "error" => "Empty message or user."]);
        exit;
    }

    $update = $pdo->prepare("UPDATE active_users SET last_seen = NOW() WHERE username = ?");
    $update->execute([$username]);

    $stmt = $pdo->prepare("INSERT INTO messages (username, avatar, message) VALUES (?, ?, ?)");
    $stmt->execute([$username, $avatar, $message]);

    echo json_encode(["success" => true]);
    exit;
}

// --- ACTION: FETCH NEW MESSAGES ---
if ($method === "GET" && $action === "fetch") {
    $lastId = (int)($_GET["last_id"] ?? 0);

    $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM messages")->fetchColumn();
    if ($maxId === 0 && $lastId > 0) {
        echo json_encode(["success" => true, "cleared" => true, "messages" => []]);
        exit;
    }

    if ($lastId === 0) {
        $stmt = $pdo->query("SELECT * FROM (SELECT id, username, avatar, message, TIME_FORMAT(created_at, '%H:%i') AS created_at FROM messages ORDER BY id DESC LIMIT 50) sub ORDER BY id ASC");
    } else {
        $stmt = $pdo->prepare("SELECT id, username, avatar, message, TIME_FORMAT(created_at, '%H:%i') AS created_at FROM messages WHERE id > ? ORDER BY id ASC");
        $stmt->execute([$lastId]);
    }

    echo json_encode(["success" => true, "cleared" => false, "messages" => $stmt->fetchAll()]);
    exit;
}

// --- ACTION: ADMIN CLEAR CHAT ---
if ($method === "POST" && $action === "clear") {
    $code = $input["admin_code"] ?? "";
    if ($code !== $ADMIN_CODE) {
        echo json_encode(["success" => false, "error" => "Incorrect admin code."]);
        exit;
    }

    $pdo->exec("DELETE FROM messages");
    echo json_encode(["success" => true]);
    exit;
}

// --- ACTION: LEAVE (Release Username) ---
if ($method === "POST" && $action === "leave") {
    $username = trim($input["username"] ?? "");
    if ($username !== "") {
        $stmt = $pdo->prepare("DELETE FROM active_users WHERE username = ?");
        $stmt->execute([$username]);
    }
    echo json_encode(["success" => true]);
    exit;
}

echo json_encode(["success" => false, "error" => "Invalid action."]);

// Most of the code here is just SQL queries and basic PHP logic to handle chat functionality. 
// It manages user sessions, message storage, and retrieval, 
// ensuring that usernames are unique and messages are stored in a database. 
// The code also includes security measures like input validation and prepared statements to prevent SQL injection.