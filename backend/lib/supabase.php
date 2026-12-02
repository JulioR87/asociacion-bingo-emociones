<?php
declare(strict_types=1);

function obtener_canciones_supabase(): array
{
    $urlBase = getenv('SUPABASE_URL') ?: ($_ENV['SUPABASE_URL'] ?? '');
    $apiKey = getenv('SUPABASE_PUBLISHABLE_KEY')
        ?: ($_ENV['SUPABASE_PUBLISHABLE_KEY']
        ?? (getenv('SUPABASE_ANON_KEY') ?: ($_ENV['SUPABASE_ANON_KEY'] ?? '')));

    if ($urlBase === '' || $apiKey === '') {
        throw new RuntimeException('Falta configurar SUPABASE_URL o SUPABASE_PUBLISHABLE_KEY en el servidor.');
    }

    $baseLimpia = preg_replace('#/rest/v1/?$#', '', rtrim($urlBase, '/'));
    $endpoint = $baseLimpia . '/rest/v1/canciones?select=*&order=id.asc';

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'apikey: ' . $apiKey,
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json',
        ],
    ]);

    $respuesta = curl_exec($ch);
    $errorCurl = curl_error($ch);
    $statusHttp = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($respuesta === false || $errorCurl !== '') {
        throw new RuntimeException('Error de red cURL: ' . $errorCurl);
    }

    if ($statusHttp < 200 || $statusHttp >= 300) {
        throw new RuntimeException('Supabase HTTP ' . $statusHttp . ': ' . $respuesta);
    }

    $datos = json_decode($respuesta, true);
    if (!is_array($datos)) {
        throw new RuntimeException('La respuesta de Supabase no es un JSON válido.');
    }

    return array_map(static function (array $fila): array {
        return [
            'id' => (int) ($fila['id'] ?? 0),
            'titulo' => (string) ($fila['Título'] ?? $fila['titulo'] ?? $fila['title'] ?? ''),
            'artista' => (string) ($fila['artista'] ?? $fila['artist'] ?? ''),
            'audio_path' => (string) (!empty($fila['audio_path'])
                ? $fila['audio_path']
                : '/audio/cancion_' . ((int) ($fila['id'] ?? 0)) . '.wav'),
            'tema' => (string) ($fila['theme_slug'] ?? $fila['tema'] ?? ''),
            'emocion' => (string) ($fila['emotion_slug'] ?? $fila['emocion'] ?? ''),
            'activa' => (bool) ($fila['active'] ?? $fila['activa'] ?? true),
        ];
    }, $datos);
}