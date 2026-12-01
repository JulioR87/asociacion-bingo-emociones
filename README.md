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