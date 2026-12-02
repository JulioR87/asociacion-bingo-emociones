<?php
declare(strict_types=1);

require_once '/var/www/lib/db.php';
require_once '/var/www/lib/auth.php';

iniciar_sesion_api();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_json(405, [
        'ok' => false,
        'error' => ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Solo se permite POST.'],
    ]);
}

$data = leer_json_cuerpo();
$nombre = trim((string) ($data['nombre'] ?? ''));
$email = strtolower(trim((string) ($data['email'] ?? '')));
$password = (string) ($data['password'] ?? '');

if ($nombre === '' || mb_strlen($nombre) > 100) {
    responder_json(422, [
        'ok' => false,
        'error' => ['code' => 'INVALID_NAME', 'message' => 'El nombre es obligatorio (máximo 100 caracteres).'],
    ]);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
    responder_json(422, [
        'ok' => false,
        'error' => ['code' => 'INVALID_EMAIL', 'message' => 'Introduce un correo electrónico válido.'],
    ]);
}

if (mb_strlen($password) < 6) {
    responder_json(422, [
        'ok' => false,
        'error' => ['code' => 'WEAK_PASSWORD', 'message' => 'La contraseña debe tener al menos 6 caracteres.'],
    ]);
}

try {
    $db = obtener_pdo();

    $stmtCheck = $db->prepare('SELECT id FROM usuarios WHERE email = :email LIMIT 1');
    $stmtCheck->execute([':email' => $email]);
    if ($stmtCheck->fetch()) {
        responder_json(409, [
            'ok' => false,
            'error' => ['code' => 'EMAIL_EXISTS', 'message' => 'Ese correo ya está registrado.'],
        ]);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmtInsert = $db->prepare(
        'INSERT INTO usuarios (nombre, email, password_hash) VALUES (:nombre, :email, :hash)'
    );
    $stmtInsert->execute([
        ':nombre' => $nombre,
        ':email' => $email,
        ':hash' => $hash,
    ]);

    $nuevoId = (int) $db->lastInsertId();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $nuevoId;
    $_SESSION['user_nombre'] = $nombre;
    $_SESSION['user_email'] = $email;

    responder_json(201, [
        'ok' => true,
        'data' => [
            'usuario' => [
                'id' => $nuevoId,
                'nombre' => $nombre,
                'email' => $email,
            ],
            'csrf_token' => obtener_csrf_token(),
        ],
    ]);
} catch (Throwable $e) {
    responder_json(500, [
        'ok' => false,
        'error' => ['code' => 'REGISTER_ERROR', 'message' => 'No se pudo completar el registro.'],
    ]);
}