<?php
declare(strict_types=1);

require_once '/var/www/lib/canciones_prueba.php';

function h(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$canciones = array_slice(obtener_canciones_prueba(), 0, 9);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Cartón 3x3 - Bingo Musical</title>
  <style>
    body { font-family: sans-serif; background: #111; color: #f5f5f5; padding: 24px; }
    .carton { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; max-width: 720px; }
    .casilla { border: 1px solid #444; border-radius: 8px; padding: 14px; background: #1b1b1b; }
    .meta { display: block; margin-top: 6px; font-size: 0.85rem; color: #bbb; }
  </style>
</head>
<body>
  <h1>Cartón 3 × 3</h1>
  <div class="carton">
    <?php foreach ($canciones as $cancion): ?>
      <div class="casilla">
        <strong><?= h((string) $cancion['titulo']) ?></strong>
        <span class="meta"><?= h((string) $cancion['artista']) ?> · <?= h((string) $cancion['emocion']) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</body>
</html>