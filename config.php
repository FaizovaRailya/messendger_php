<?php
// config.php
$host = 'localhost';
$dbname = 'chat'; // имя вашей базы
$user = 'root';            // ваш пользователь MySQL
$pass = '';                // ваш пароль (в XAMPP обычно пустой)

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    die("Ошибка подключения к БД: " . $e->getMessage());
}
