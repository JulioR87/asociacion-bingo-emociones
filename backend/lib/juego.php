<?php
declare(strict_types=1);

/**
 * Filtra canciones activas y, opcionalmente, por emoción y/o tema, evitando duplicados.
 * Si no viene la clave 'activa', se considera activa por defecto (compatible con canciones_prueba.php).
 */
function filtrar_canciones(array $canciones, ?string $emocion = null, ?string $tema = null): array
{
    $filtradas = [];
    $idsVistos = [];

    foreach ($canciones as $cancion) {
        if (!is_array($cancion)) {
            continue;
        }

        if (array_key_exists('activa', $cancion) && !$cancion['activa']) {
            continue;
        }

        $id = $cancion['id'] ?? null;
        if ($id === null || isset($idsVistos[$id])) {
            continue;
        }

        if ($emocion !== null && $emocion !== '' && (($cancion['emocion'] ?? '') !== $emocion)) {
            continue;
        }

        if ($tema !== null && $tema !== '' && (($cancion['tema'] ?? '') !== $tema)) {
            continue;
        }

        $idsVistos[$id] = true;
        $filtradas[] = $cancion;
    }

    return $filtradas;
}

/**
 * Selecciona hasta $cantidad canciones de una emoción evitando duplicados,
 * priorizando las que coincidan con $tema y rellenando con el resto de la emoción si falta stock.
 */
function seleccionar_con_tema_prioritario(
    array $canciones,
    string $emocion,
    ?string $tema,
    ?int $cantidad = null
): array {
    $prioritarias = ($tema !== null && $tema !== '')
        ? filtrar_canciones($canciones, $emocion, $tema)
        : [];
    shuffle($prioritarias);

    $respaldo = filtrar_canciones($canciones, $emocion, null);
    shuffle($respaldo);

    $candidatas = array_merge($prioritarias, $respaldo);
    $seleccion = [];
    $idsUsados = [];

    foreach ($candidatas as $cancion) {
        if ($cantidad !== null && count($seleccion) >= $cantidad) {
            break;
        }

        $id = $cancion['id'] ?? null;
        if ($id === null || isset($idsUsados[$id])) {
            continue;
        }

        $idsUsados[$id] = true;
        $seleccion[] = $cancion;
    }

    return $seleccion;
}

/**
 * Construye un cartón de 9 casillas (índices 0..8).
 * - Modo 'normal': 9 canciones válidas distintas.
 * - Modo 'mix': 5 de $emocionA y 4 de $emocionB.
 */
function crear_carton(
    array $canciones,
    string $modo = 'normal',
    ?string $emocionA = null,
    ?string $emocionB = null,
    ?string $tema = null
): array {
    if ($modo === 'mix') {
        if (!$emocionA || !$emocionB || $emocionA === $emocionB) {
            throw new InvalidArgumentException('El modo mix requiere dos emociones distintas.');
        }

        $parteA = seleccionar_con_tema_prioritario($canciones, $emocionA, $tema, 5);
        $parteB = seleccionar_con_tema_prioritario($canciones, $emocionB, $tema, 4);

        if (count($parteA) < 5 || count($parteB) < 4) {
            throw new RuntimeException('No hay suficientes canciones para el modo mix (se necesitan 5 y 4).');
        }

        $seleccion = array_merge($parteA, $parteB);
        shuffle($seleccion);
    } else {
        if (!$emocionA) {
            throw new InvalidArgumentException('El modo normal requiere una emoción.');
        }

        $seleccion = seleccionar_con_tema_prioritario($canciones, $emocionA, $tema, 9);

        if (count($seleccion) < 9) {
            throw new RuntimeException('No hay suficientes canciones válidas (se necesitan 9).');
        }
    }

    $carton = [];
    foreach (array_values($seleccion) as $indice => $cancion) {
        $carton[] = [
            'posicion' => $indice,
            'cancion' => $cancion,
            'marcada' => false,
        ];
    }

    return $carton;
}

/**
 * Crea el estado inicial de una partida en memoria.
 */
function iniciar_partida_memoria(
    array $cancionesCatalogo,
    string $modo = 'normal',
    ?string $emocionA = null,
    ?string $emocionB = null,
    ?string $tema = null
): array {
    $carton = crear_carton($cancionesCatalogo, $modo, $emocionA, $emocionB, $tema);

    if ($modo === 'mix') {
        $bolsa = array_merge(
            seleccionar_con_tema_prioritario($cancionesCatalogo, $emocionA, $tema),
            seleccionar_con_tema_prioritario($cancionesCatalogo, $emocionB, $tema)
        );
        $bolsa = filtrar_canciones($bolsa);
    } else {
        $bolsa = seleccionar_con_tema_prioritario($cancionesCatalogo, $emocionA, $tema);
    }

    return [
        'modo' => $modo,
        'ronda' => 0,
        'finalizada' => false,
        'linea_cantada' => false,
        'bingo' => false,
        'cancion_actual' => null,
        'sorteadas_ids' => [],
        'bolsa' => $bolsa,
        'carton' => $carton,
    ];
}

/**
 * Sortea la siguiente canción elegible sin repetir y avanza la ronda.
 */
function sortear_cancion(array &$estado): array
{
    if (!empty($estado['finalizada'])) {
        throw new RuntimeException('La partida ya ha finalizado.');
    }

    $yaSalieron = array_flip($estado['sorteadas_ids']);
    $pendientes = [];

    foreach ($estado['bolsa'] as $cancion) {
        if (!isset($yaSalieron[$cancion['id']])) {
            $pendientes[] = $cancion;
        }
    }

    if (empty($pendientes)) {
        throw new RuntimeException('No quedan más canciones por sortear.');
    }

    $elegida = $pendientes[array_rand($pendientes)];
    $estado['ronda']++;
    $estado['cancion_actual'] = $elegida;
    $estado['sorteadas_ids'][] = $elegida['id'];

    return $elegida;
}

/**
 * Marca una casilla (0..8) si ya hubo sorteo, la casilla es válida, no está marcada y su canción ya salió.
 * Devuelve el estado evaluado (línea y bingo).
 */
function marcar_casilla(array &$estado, int $posicion): array
{
    if (!empty($estado['finalizada'])) {
        throw new RuntimeException('La partida ya ha finalizado.');
    }

    if ($estado['ronda'] < 1 || empty($estado['sorteadas_ids'])) {
        throw new RuntimeException('No se puede marcar antes del primer sorteo.');
    }

    if ($posicion < 0 || $posicion > 8 || !isset($estado['carton'][$posicion])) {
        throw new InvalidArgumentException('Posición de casilla no válida (debe ser 0..8).');
    }

    if (!empty($estado['carton'][$posicion]['marcada'])) {
        throw new RuntimeException('Esa casilla ya está marcada.');
    }

    $idCancionCasilla = $estado['carton'][$posicion]['cancion']['id'];
    if (!in_array($idCancionCasilla, $estado['sorteadas_ids'], true)) {
        throw new RuntimeException('La canción de esta casilla aún no ha salido en el sorteo.');
    }

    $estado['carton'][$posicion]['marcada'] = true;

    return evaluar_estado_carton($estado);
}

/**
 * Evalúa si hay alguna línea horizontal completada ([0,1,2], [3,4,5], [6,7,8])
 * y si todas las casillas (0..8) están marcadas (bingo).
 */
function evaluar_estado_carton(array &$estado): array
{
    $lineasHorizontales = [
        [0, 1, 2],
        [3, 4, 5],
        [6, 7, 8],
    ];

    $hayLinea = false;
    foreach ($lineasHorizontales as $linea) {
        if (
            !empty($estado['carton'][$linea[0]]['marcada']) &&
            !empty($estado['carton'][$linea[1]]['marcada']) &&
            !empty($estado['carton'][$linea[2]]['marcada'])
        ) {
            $hayLinea = true;
            break;
        }
    }

    if ($hayLinea && empty($estado['linea_cantada'])) {
        $estado['linea_cantada'] = true;
    }

    $marcadasTotal = 0;
    foreach ($estado['carton'] as $casilla) {
        if (!empty($casilla['marcada'])) {
            $marcadasTotal++;
        }
    }

    $hayBingo = ($marcadasTotal === 9);
    if ($hayBingo) {
        $estado['bingo'] = true;
        $estado['finalizada'] = true;
    }

    return [
        'linea' => $estado['linea_cantada'],
        'bingo' => $estado['bingo'],
        'finalizada' => $estado['finalizada'],
        'marcadas' => $marcadasTotal,
    ];
}