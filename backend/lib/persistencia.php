<?php
declare(strict_types=1);

function obtener_usuario_por_defecto(PDO $db): int
{
    $stmt = $db->query('SELECT id FROM usuarios ORDER BY id ASC LIMIT 1');
    $id = $stmt->fetchColumn();

    if ($id !== false && $id !== null) {
        return (int) $id;
    }

    $emailDefecto = 'jugador.local@bingo.local';
    $stmtEmail = $db->prepare('SELECT id FROM usuarios WHERE email = :email LIMIT 1');
    $stmtEmail->execute([':email' => $emailDefecto]);
    $idExistente = $stmtEmail->fetchColumn();

    if ($idExistente !== false && $idExistente !== null) {
        return (int) $idExistente;
    }

    $ins = $db->prepare(
        'INSERT INTO usuarios (nombre, email, password_hash)
         VALUES (:nombre, :email, :password_hash)'
    );
    $ins->execute([
        ':nombre' => 'Jugador Local',
        ':email' => $emailDefecto,
        ':password_hash' => password_hash('bingo_local_2026', PASSWORD_DEFAULT),
    ]);

    return (int) $db->lastInsertId();
}

function guardar_partida_nueva(PDO $db, array $partida, string $requestId, ?int $usuarioId = null): int
{
    $duenoId = ($usuarioId !== null && $usuarioId > 0)
        ? $usuarioId
        : obtener_usuario_por_defecto($db);
    $modoBd = (($partida['modo'] ?? 'normal') === 'mix') ? 'mix' : 'simple';

    $emociones = [];
    if (!empty($partida['emocionA'])) {
        $emociones[] = (string) $partida['emocionA'];
    }
    if (!empty($partida['emocionB']) && $partida['emocionB'] !== ($partida['emocionA'] ?? null)) {
        $emociones[] = (string) $partida['emocionB'];
    }

    $temas = [];
    if (!empty($partida['tema'])) {
        $temas[] = (string) $partida['tema'];
    }

    $db->beginTransaction();

    try {
        $stmtPartida = $db->prepare(
            'INSERT INTO partidas (
                usuario_id, modo, emociones_json, temas_json, estado, ronda, version, request_id, linea_cantada, bingo_cantado
            ) VALUES (
                :usuario_id, :modo, :emociones_json, :temas_json, :estado, :ronda, :version, :request_id, :linea_cantada, :bingo_cantado
            )'
        );

        $stmtPartida->execute([
            ':usuario_id' => $duenoId,
            ':modo' => $modoBd,
            ':emociones_json' => json_encode($emociones, JSON_UNESCAPED_UNICODE),
            ':temas_json' => json_encode($temas, JSON_UNESCAPED_UNICODE),
            ':estado' => !empty($partida['finalizada']) ? 'finished' : 'active',
            ':ronda' => (int) ($partida['ronda'] ?? 0),
            ':version' => 1,
            ':request_id' => $requestId,
            ':linea_cantada' => !empty($partida['linea_cantada']) ? 1 : 0,
            ':bingo_cantado' => !empty($partida['bingo']) ? 1 : 0,
        ]);

        $partidaId = (int) $db->lastInsertId();

        $stmtCasilla = $db->prepare(
            'INSERT INTO partida_canciones (
                partida_id, posicion, cancion_externa_id, titulo, artista, audio_path, theme_slug, emotion_slug, sorteada, marcada
            ) VALUES (
                :partida_id, :posicion, :cancion_externa_id, :titulo, :artista, :audio_path, :theme_slug, :emotion_slug, :sorteada, :marcada
            )'
        );

        foreach (($partida['carton'] ?? []) as $casilla) {
            $cancion = $casilla['cancion'] ?? [];
            $stmtCasilla->execute([
                ':partida_id' => $partidaId,
                ':posicion' => (int) ($casilla['posicion'] ?? 0),
                ':cancion_externa_id' => (string) ($cancion['id'] ?? ''),
                ':titulo' => (string) ($cancion['titulo'] ?? ''),
                ':artista' => (string) ($cancion['artista'] ?? ''),
                ':audio_path' => (string) ($cancion['audio_path'] ?? ''),
                ':theme_slug' => (string) ($cancion['tema'] ?? ($cancion['theme_slug'] ?? '')),
                ':emotion_slug' => (string) ($cancion['emocion'] ?? ($cancion['emotion_slug'] ?? '')),
                ':sorteada' => 0,
                ':marcada' => !empty($casilla['marcada']) ? 1 : 0,
            ]);
        }

        $db->commit();
        return $partidaId;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function registrar_sorteo_bd(PDO $db, int $partidaId, int $ronda, string $cancionExternaId): void
{
    $db->beginTransaction();

    try {
        $stmtCancion = $db->prepare(
            'UPDATE partida_canciones
             SET sorteada = 1
             WHERE partida_id = :partida_id AND cancion_externa_id = :cancion_id'
        );
        $stmtCancion->execute([
            ':partida_id' => $partidaId,
            ':cancion_id' => $cancionExternaId,
        ]);

        $stmtPartida = $db->prepare(
            'UPDATE partidas
             SET ronda = :ronda, version = version + 1
             WHERE id = :id'
        );
        $stmtPartida->execute([
            ':ronda' => $ronda,
            ':id' => $partidaId,
        ]);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function registrar_marca_bd(
    PDO $db,
    int $partidaId,
    int $posicion,
    bool $linea,
    bool $bingo,
    bool $finalizada
): void {
    $db->beginTransaction();

    try {
        $stmtCasilla = $db->prepare(
            'UPDATE partida_canciones
             SET marcada = 1
             WHERE partida_id = :partida_id AND posicion = :posicion'
        );
        $stmtCasilla->execute([
            ':partida_id' => $partidaId,
            ':posicion' => $posicion,
        ]);

        $stmtPartida = $db->prepare(
            'UPDATE partidas
             SET linea_cantada = :linea,
                 bingo_cantado = :bingo,
                 estado = :estado,
                 version = version + 1
             WHERE id = :id'
        );
        $stmtPartida->execute([
            ':linea' => $linea ? 1 : 0,
            ':bingo' => $bingo ? 1 : 0,
            ':estado' => $finalizada ? 'finished' : 'active',
            ':id' => $partidaId,
        ]);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function cargar_partida_desde_bd(PDO $db, int $partidaId): ?array
{
    $stmt = $db->prepare(
        'SELECT id, usuario_id, modo, emociones_json, temas_json, estado, ronda, version, request_id, linea_cantada, bingo_cantado, creado_en, actualizado_en
         FROM partidas
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $partidaId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $stmtCasillas = $db->prepare(
        'SELECT posicion, cancion_externa_id, titulo, artista, audio_path, theme_slug, emotion_slug, sorteada, marcada
         FROM partida_canciones
         WHERE partida_id = :partida_id
         ORDER BY posicion ASC'
    );
    $stmtCasillas->execute([':partida_id' => $partidaId]);
    $casillasRows = $stmtCasillas->fetchAll();

    $carton = [];
    $marcadas = [];
    $sorteadasIds = [];

    foreach ($casillasRows as $c) {
        $pos = (int) $c['posicion'];
        $estaMarcada = ((int) $c['marcada']) === 1;
        $estaSorteada = ((int) $c['sorteada']) === 1;

        if ($estaMarcada) {
            $marcadas[] = $pos;
        }
        if ($estaSorteada) {
            $sorteadasIds[] = (string) $c['cancion_externa_id'];
        }

        $carton[] = [
            'posicion' => $pos,
            'marcada' => $estaMarcada,
            'sorteada' => $estaSorteada,
            'cancion' => [
                'id' => (string) $c['cancion_externa_id'],
                'titulo' => (string) $c['titulo'],
                'artista' => (string) $c['artista'],
                'audio_path' => (string) $c['audio_path'],
                'tema' => (string) $c['theme_slug'],
                'emocion' => (string) $c['emotion_slug'],
            ],
        ];
    }

    $emociones = json_decode((string) $row['emociones_json'], true);
    $temas = json_decode((string) $row['temas_json'], true);
    $finalizada = ((string) $row['estado']) === 'finished';

    return [
        'bd_id' => (int) $row['id'],
        'usuario_id' => (int) $row['usuario_id'],
        'modo' => ((string) $row['modo']) === 'mix' ? 'mix' : 'normal',
        'emociones' => is_array($emociones) ? $emociones : [],
        'temas' => is_array($temas) ? $temas : [],
        'estado' => (string) $row['estado'],
        'ronda' => (int) $row['ronda'],
        'version' => (int) $row['version'],
        'request_id' => (string) $row['request_id'],
        'linea_cantada' => ((int) $row['linea_cantada']) === 1,
        'bingo' => ((int) $row['bingo_cantado']) === 1,
        'finalizada' => $finalizada,
        'marcadas' => $marcadas,
        'sorteadas_ids' => $sorteadasIds,
        'carton' => $carton,
        'creado_en' => (string) $row['creado_en'],
        'actualizado_en' => (string) $row['actualizado_en'],
    ];
}

function buscar_partida_por_request_id(PDO $db, string $requestId, int $usuarioId): ?array
{
    $stmt = $db->prepare(
        'SELECT id, usuario_id
         FROM partidas
         WHERE request_id = :request_id
         LIMIT 1'
    );
    $stmt->execute([':request_id' => $requestId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    if ((int) $row['usuario_id'] !== $usuarioId) {
        return ['__forbidden__' => true];
    }

    return cargar_partida_desde_bd($db, (int) $row['id']);
}

function listar_partidas_usuario(PDO $db, int $usuarioId): array
{
    $stmt = $db->prepare(
        'SELECT id, modo, emociones_json, temas_json, estado, ronda, version, linea_cantada, bingo_cantado, creado_en, actualizado_en
         FROM partidas
         WHERE usuario_id = :usuario_id
         ORDER BY id DESC'
    );
    $stmt->execute([':usuario_id' => $usuarioId]);
    $rows = $stmt->fetchAll();

    $lista = [];
    foreach ($rows as $r) {
        $emociones = json_decode((string) $r['emociones_json'], true);
        $temas = json_decode((string) $r['temas_json'], true);
        $lista[] = [
            'id' => (int) $r['id'],
            'modo' => ((string) $r['modo']) === 'mix' ? 'mix' : 'normal',
            'emociones' => is_array($emociones) ? $emociones : [],
            'temas' => is_array($temas) ? $temas : [],
            'estado' => (string) $r['estado'],
            'ronda' => (int) $r['ronda'],
            'version' => (int) $r['version'],
            'linea_cantada' => ((int) $r['linea_cantada']) === 1,
            'bingo_cantado' => ((int) $r['bingo_cantado']) === 1,
            'creado_en' => (string) $r['creado_en'],
            'actualizado_en' => (string) $r['actualizado_en'],
        ];
    }

    return $lista;
}