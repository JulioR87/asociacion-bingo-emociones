# Bingo Musical por Temas y Emociones (RA4)

Aplicación web de bingo musical personalizable con registro e inicio de sesión, selección de temas y emociones (modo simple de 1 emoción o modo mix de 2 emociones en formato 5 + 4), sorteo de canciones, comprobación de línea y bingo en servidor y persistencia de partidas. Incluye una interfaz en PHP/HTML y otra en React conectadas a los mismos endpoints JSON.

## Estructura del proyecto

```text
Proyecto_Bingo/
├── compose.yaml          # Orquestación de servicios (Apache/PHP y MariaDB)
├── .env.example          # Plantilla de variables de entorno
├── .gitignore            # Exclusión de secretos, dependencias y logs
├── docker/
│   └── Dockerfile        # Imagen PHP 8.5 con Apache, pdo_mysql y curl
├── backend/
│   ├── public/           # Raíz web pública (index.php, api/, php/, audio/)
│   └── lib/              # Lógica del juego y conexiones privadas (no públicas)
├── sql/
│   ├── mariadb/          # Esquema y scripts de base de datos relacional
│   └── catalogo/         # Estructura/datos de referencia del catálogo
├── frontend/             # Aplicación cliente en Vite + React
└── docs/                 # Documentación de arquitectura, API y pruebas

## Arquitectura general

El proyecto separa la interfaz de usuario, la lógica de juego y la persistencia/catálogo:

- **Frontend (`frontend/`)**: aplicación web en **Vite + React** (`src/App.jsx`, `api.js`, etc.), conectada a los endpoints JSON del backend y servida en desarrollo (por ejemplo en `http://localhost:5174`).
- **Backend (`backend/`)**:
  - `public/`: raíz web pública (`index.php`, `api/`, `php/`, `audio/` con las pistas `.wav`).
  - `lib/`: lógica del juego y conexiones privadas (`auth.php`, `db.php`, `juego.php`, `persistencia.php`, `supabase.php`, `canciones_prueba.php`).
- **Infraestructura y datos (`compose.yaml`, `docker/`, `sql/`, `docs/`)**:
  - Contenedor web con **PHP 8.5 + Apache** (`pdo_mysql`, `curl`, etc.) y servicios de base de datos/entorno definidos en `compose.yaml`.
  - Catálogo de canciones en **Supabase** (`public.canciones`) y archivos de audio `.wav` en `/var/www/html/audio/`.

---

## Reglas de `backend/lib/juego.php`

La lógica de selección, sorteo y validación de cartones reside en `backend/lib/juego.php`:

1. **Filtrado base (`filtrar_canciones`)**:
   - Descarta entradas que no sean arrays o que tengan `'activa'` en falso (`!empty` / falsy cuando existe la clave).
   - Evita canciones duplicadas por `id`.
   - Filtra opcionalmente por emoción (`$emocion`) y por tema (`$tema`) cuando se indican.

2. **Selección prioritaria por tema (`seleccionar_con_tema_prioritario`)**:
   - Toma primero las canciones activas de la emoción indicada que coincidan con `$tema` (mezcladas con `shuffle`).
   - Si no alcanzan `$cantidad` (o si se pide la bolsa completa con `$cantidad = null`), rellena con otras canciones activas de esa misma emoción sin repetir `id`.
   - Permite que cualquier combinación de emociones y temas funcione sin bloquear la partida por escasez de stock temático exacto.

3. **Construcción del cartón (`crear_carton`)**:
   - **Modo `'normal'`**: requiere `$emocionA` y construye un cartón de **9 casillas** (índices `0..8`) con 9 canciones distintas.
   - **Modo `'mix'`**: exige dos emociones distintas (`$emocionA` y `$emocionB`), selecciona **5** de `$emocionA` y **4** de `$emocionB`, las une y mezcla el orden del cartón (`shuffle`).
   - Lanza `RuntimeException` si no hay suficientes canciones válidas en total para cubrir el cupo (`5` y `4` en `mix`, o `9` en `normal`).

4. **Inicio de partida, sorteo y evaluación (`iniciar_partida_memoria`, `sortear_cancion`, `marcar_casilla`, `evaluar_estado_carton`)**:
   - Construye la bolsa de sorteo aplicando la misma prioridad temática sobre las emociones elegidas.
   - `sortear_cancion()` elige al azar una canción pendiente sin repetir, incrementa `ronda` y registra el `id` en `sorteadas_ids`.
   - `marcar_casilla()` valida que la partida no esté finalizada, que ya haya habido sorteo, que la posición esté en `0..8`, que no esté marcada previamente y que su canción ya haya salido.
   - `evaluar_estado_carton()` comprueba líneas horizontales (`[0,1,2]`, `[3,4,5]`, `[6,7,8]`) y el **bingo** (las 9 casillas marcadas, marcando `bingo = true` y `finalizada = true`).

---

## Reglas y uso de `backend/lib/supabase.php`

`backend/lib/supabase.php` centraliza la obtención del catálogo de canciones desde **Supabase** (por ejemplo mediante `obtener_canciones_supabase()`):

- Lee la configuración de conexión/credenciales desde variables de entorno (`.env` / entorno del contenedor) y consulta la tabla `public.canciones`.
- Normaliza/mapea los campos de la base de datos (`id`, `Título`, `artista`, `audio_path`, `theme_slug`, `emotion_slug`, `activo`) al formato que consumen las funciones de `juego.php`.
- **Consideraciones operativas al añadir canciones y audios**:
  - Respetar el orden de columnas de `public.canciones` y evitar valores `NULL` en columnas con restricción `NOT NULL` como `audio_path` (asignando rutas como `/audio/cancion_<id>.wav`).
  - Mantener correspondencia entre el `id` de cada canción en Supabase y su archivo `/var/www/html/audio/cancion_<id>.wav` dentro del contenedor `web`.