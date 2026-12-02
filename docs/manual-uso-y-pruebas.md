# Manual de uso y pruebas — Bingo Musical

Esta guía describe cómo poner en marcha el entorno, crear partidas, probar los filtros de emoción y tema, gestionar el historial y añadir nuevas canciones con sus pistas de audio `.wav`.

---

## 1. Preparación del entorno

Antes de probar la aplicación, asegúrate de tener levantados los servicios del backend y el servidor de desarrollo del frontend:

1. Abre una terminal en la carpeta raíz del proyecto (`Proyecto_Bingo`).
2. Verifica que el contenedor `web` esté activo (`docker compose ps`) o levántalo si hace falta (`docker compose up -d`).
3. Comprueba que la aplicación web en React + Vite esté corriendo en `http://localhost:5174` (por ejemplo, desde `frontend/` con `npm run dev`).
4. Accede a `http://localhost:5174` en el navegador e inicia sesión con tu cuenta de jugador.

---

## 2. Cómo crear partidas y jugar

En la pantalla principal verás el bloque **Configuración de partida**:

1. **Modo de juego**:
   - **Normal (una emoción)**: crea un cartón de 9 casillas basado en **Emoción principal (A)**.
   - **Mix (dos emociones)**: crea un cartón de 9 casillas combinando **Emoción principal (A)** (5 canciones) y **Emoción secundaria (B)** (4 canciones). Asegúrate de elegir dos emociones distintas.
2. **Temas (separados por coma)** *(opcional)*:
   - Escribe el slug o nombre del tema que deseas priorizar (por ejemplo, `noche`).
3. **Comprobar disponibilidad** *(opcional)*:
   - Permite verificar si hay canciones suficientes antes de lanzar la partida.
4. **Nueva partida**:
   - Pulsa **Nueva partida** para generar el cartón de 9 casillas y la partida en el historial.
5. **Sorteo, audio y marcado de casillas**:
   - Pulsa **Sortear canción** para avanzar de ronda y obtener una canción pendiente sin repetir.
   - Pulsa **Reproducir audio** para escuchar la pista `.wav` asociada a la canción sorteada.
   - Haz clic sobre la casilla correspondiente de tu cartón cuando haya salido su canción en el sorteo para marcarla. El sistema evalúa automáticamente si completas **Línea** (fila de 3 casillas) o **Bingo** (las 9 casillas).

---

## 3. Cómo probar filtros de emoción y tema

Gracias a la selección prioritaria por tema (`seleccionar_con_tema_prioritario` en `backend/lib/juego.php`), el filtro de tema prioriza primero las canciones de la emoción elegida que coincidan con el tema indicado y, si no alcanzan el cupo necesario (`5` y `4` en Mix, o `9` en Normal), completa el resto con otras canciones activas de esa misma emoción sin bloquear la partida.

### Prueba A — Combinación con stock temático abundante (ej. Alegría + Nostalgia + `noche`)
1. Selecciona **Mix (dos emociones)**.
2. Elige **Emoción principal (A): Alegría** y **Emoción secundaria (B): Nostalgia**.
3. Escribe `noche` en **Temas (separados por coma)**.
4. Pulsa **Nueva partida**.
5. **Resultado esperado**: la partida se crea correctamente y el cartón prioriza canciones con `noche` en ambas emociones.

### Prueba B — Combinación con stock temático parcial o reducido (ej. Energía + Melancolía + `noche`)
1. Selecciona **Mix (dos emociones)** (o **Normal (una emoción)**).
2. Elige **Energía** y **Melancolía** (o solo **Energía** en modo Normal).
3. Escribe `noche` en **Temas (separados por coma)**.
4. Pulsa **Nueva partida**.
5. **Resultado esperado**: la partida se crea sin bloquearse por falta de stock temático exacto, tomando primero las pistas que coincidan con `noche` y rellenando el resto con canciones válidas de la emoción seleccionada.

### Prueba C — Sin filtro de tema
1. Deja vacío el campo **Temas (separados por coma)**.
2. Elige el modo y las emociones deseadas y pulsa **Nueva partida**.
3. **Resultado esperado**: se selecciona libremente entre las canciones activas de la emoción o emociones elegidas.

---

## 4. Historial de partidas (**Mis partidas guardadas**)

En la parte inferior de la pantalla aparece **Mis partidas guardadas**:

- Cada partida muestra su identificador (`Partida #...`), modo (`normal` o `mix`), ronda actual, versión, indicadores de **Línea** y **Bingo**, y estado (`active` o finalizada).
- **Abrir partida**: carga en pantalla la partida seleccionada para continuar jugando o revisarla.
- **Actualizar historial**: consulta de nuevo al backend y refresca la lista de partidas guardadas sin necesidad de recargar toda la página.

---

## 5. Cómo añadir canciones en Supabase y generar audios `.wav`

Si quieres ampliar el catálogo de canciones y asegurarte de que cada registro tenga su archivo de audio `.wav` correspondiente en el contenedor:

### Paso 1 — Insertar canciones en `public.canciones` (Supabase)
1. Abre tu proyecto en Supabase y entra en **SQL Editor**.
2. Ten en cuenta las reglas de la tabla `public.canciones`:
   - El orden de columnas es `id`, `Título`, `artista`, `audio_path`, `theme_slug`, `emotion_slug`, `activo`.
   - `audio_path` no admite `NULL`, por lo que conviene asignar directamente la ruta `/audio/cancion_<id>.wav`.
3. Ejecuta el `INSERT` con los nuevos registros y comprueba en **Resultados** que no haya errores.

### Paso 2 — Generar los archivos `.wav` faltantes en Docker
Abre PowerShell en la carpeta raíz `Proyecto_Bingo` y ejecuta el script PHP dentro del contenedor `web` para generar cualquier `cancion_<id>.wav` que aún no exista en `/var/www/html/audio/`:

```powershell
@'
<?php
require_once '/var/www/lib/supabase.php';
$dir = '/var/www/html/audio';$sampleRate = 22050;
$duracion = 2.5;
$numSamples = (int)($sampleRate * $duracion);

$canciones = obtener_canciones_supabase();
foreach ($canciones as$c) {
    $id = (int)($c['id'] ?? 0);
    if ($id <= 0) continue;

    $archivo = "$dir/cancion_{$id}.wav";
    if (!file_exists($archivo)) {
        $f1 = 220 + ($id * 12);
        $f2 =$f1 * 1.25;
        $f3 =$f1 * 1.5;
        $pcm = '';
        for ($i = 0; $i <$numSamples; $i++) {$t = $i / $sampleRate;
            $env = min(1.0, $t * 10) * max(0.0, 1.0 - ($t / $duracion));$val = (sin(2 * M_PI * $f1 * $t) + 0.6 * sin(2 * M_PI * $f2 * $t) + 0.4 * sin(2 * M_PI * $f3 * $t)) / 2.0;
            $pcm .= pack('v', (int)($val * $env * 16000) & 0xFFFF);
        }
        $dataSize = strlen($pcm);
        $header = 'RIFF' . pack('V', 36 + $dataSize) . 'WAVEfmt '
            . pack('VvvVVvv', 16, 1, 1, $sampleRate,$sampleRate * 2, 2, 16)
            . 'data' . pack('V', $dataSize);
        file_put_contents($archivo, $header .$pcm);
    }
}
echo "Total canciones: " . count($canciones) . " | Total wav: " . count(glob("$dir/*.wav")) . "\n";
'@ | docker compose exec -T web php