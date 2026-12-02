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
$email = strtolower(trim((string) ($data['email'] ?? '')));
$password = (string) ($data['password'] ?? '');

if ($email === '' || $password === '') {
    responder_json(422, [
        'ok' => false,
        'error' => ['code' => 'MISSING_CREDENTIALS', 'message' => 'Debes indicar email y contraseña.'],
    ]);
}

try {
    $db = obtener_pdo();
    $stmt = $db->prepare('SELECT id, nombre, email, password_hash FROM usuarios WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($password, (string) $usuario['password_hash'])) {
        responder_json(401, [
            'ok' => false,
            'error' => ['code' => 'INVALID_CREDENTIALS', 'message' => 'Credenciales incorrectas.'],
        ]);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $usuario['id'];
    $_SESSION['user_nombre'] = (string) $usuario['nombre'];
    $_SESSION['user_email'] = (string) $usuario['email'];

    responder_json(200, [
        'ok' => true,
        'data' => [
            'usuario' => [
                'id' => (int) $usuario['id'],
                'nombre' => (string) $usuario['nombre'],
                'email' => (string) $usuario['email'],
            ],
            'csrf_token' => obtener_csrf_token(),
        ],
    ]);
} catch (Throwable $e) {
    responder_json(500, [
        'ok' => false,
        'error' => ['code' => 'LOGIN_ERROR', 'message' => 'Error al iniciar sesión.'],
    ]);
}