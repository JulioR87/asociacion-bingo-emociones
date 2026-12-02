<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Bingo Musical</title>
  <style>
    body {
      font-family: system-ui, -apple-system, sans-serif;
      background: #0d0f12;
      color: #f3f4f6;
      margin: 0;
      padding: 24px;
    }
    .contenedor {
      max-width: 780px;
      margin: 0 auto;
    }
    .controles {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-bottom: 18px;
    }
    button, select {
      padding: 10px 14px;
      border-radius: 8px;
      border: 1px solid #2e3440;
      background: #181c22;
      color: #f3f4f6;
      font-size: 0.95rem;
      cursor: pointer;
    }
    button:hover:not(:disabled) {
      background: #232933;
    }
    button:disabled {
      opacity: 0.45;
      cursor: not-allowed;
    }
    .estado {
      background: #14181e;
      border: 1px solid #262c36;
      border-radius: 10px;
      padding: 14px;
      margin-bottom: 18px;
    }
    .carton {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 12px;
    }
    .casilla {
      border: 1px solid #2d333d;
      border-radius: 10px;
      padding: 14px;
      background: #171b21;
      text-align: left;
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .casilla.marcada {
      background: #183527;
      border-color: #2ea063;
    }
    .meta {
      font-size: 0.85rem;
      color: #9ca3af;
    }
    .mensaje {
      margin-top: 14px;
      min-height: 22px;
      color: #fbbf24;
    }
  </style>
</head>
<body>
  <div class="contenedor">
    <h1>Bingo Musical</h1>

    <div class="controles">
      <select id="modoSelect">
        <option value="normal">Modo normal</option>
        <option value="mix">Modo mix (5 + 4)</option>
      </select>
      <select id="emocionASelect">
        <option value="">Todas las emociones</option>
        <option value="calma">calma</option>
        <option value="alegria">alegria</option>
        <option value="nostalgia">nostalgia</option>
        <option value="energia">energia</option>
      </select>
      <select id="emocionBSelect">
        <option value="">Segunda emoción (solo mix)</option>
        <option value="calma">calma</option>
        <option value="alegria">alegria</option>
        <option value="nostalgia">nostalgia</option>
        <option value="energia">energia</option>
      </select>
      <button id="btnNuevaPartida" type="button">Nueva partida</button>
      <button id="btnSortear" type="button" disabled>Sortear canción</button>
    </div>

    <div class="estado" id="panelEstado">
      <div><strong>Ronda:</strong> <span id="rondaTexto">0</span> | <strong>Marcadas:</strong> <span id="marcadasTexto">0</span>/9</div>
      <div><strong>Línea:</strong> <span id="lineaTexto">NO</span> | <strong>Bingo:</strong> <span id="bingoTexto">NO</span></div>
      <div style="margin-top: 8px;"><strong>Canción actual:</strong> <span id="cancionActualTexto">Ninguna todavía</span></div>
      <div class="mensaje" id="mensajeTexto"></div>
    </div>

    <div class="carton" id="cartonGrid"></div>
  </div>

  <script>
    const estadoUI = {
      carton: [],
      ronda: 0,
      finalizada: false,
    };

    const el = {
      modo: document.getElementById('modoSelect'),
      emocionA: document.getElementById('emocionASelect'),
      emocionB: document.getElementById('emocionBSelect'),
      btnNueva: document.getElementById('btnNuevaPartida'),
      btnSortear: document.getElementById('btnSortear'),
      ronda: document.getElementById('rondaTexto'),
      marcadas: document.getElementById('marcadasTexto'),
      linea: document.getElementById('lineaTexto'),
      bingo: document.getElementById('bingoTexto'),
      cancionActual: document.getElementById('cancionActualTexto'),
      mensaje: document.getElementById('mensajeTexto'),
      carton: document.getElementById('cartonGrid'),
    };

    async function llamarApi(url, payload = {}) {
      const resp = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const data = await resp.json();
      if (!resp.ok || !data.ok) {
        throw new Error(data?.error?.message || 'Error en la petición');
      }
      return data.data;
    }

    function contarMarcadas() {
      return estadoUI.carton.filter((c) => Boolean(c.marcada)).length;
    }

    function actualizarResumen({ linea = false, bingo = false, cancion = null, mensaje = '' } = {}) {
      el.ronda.textContent = String(estadoUI.ronda);
      el.marcadas.textContent = String(contarMarcadas());
      el.linea.textContent = linea ? 'SÍ' : 'NO';
      el.bingo.textContent = bingo ? 'SÍ' : 'NO';
      if (cancion) {
        el.cancionActual.textContent = `${cancion.titulo} — ${cancion.artista} (${cancion.emocion})`;
      }
      el.mensaje.textContent = mensaje;
      el.btnSortear.disabled = estadoUI.carton.length === 0 || estadoUI.finalizada;
    }

    function renderizarCarton() {
      el.carton.innerHTML = '';
      estadoUI.carton.forEach((casilla) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'casilla' + (casilla.marcada ? ' marcada' : '');
        btn.disabled = Boolean(casilla.marcada) || estadoUI.finalizada;

        const titulo = document.createElement('strong');
        titulo.textContent = casilla.cancion?.titulo ?? '';

        const meta = document.createElement('span');
        meta.className = 'meta';
        meta.textContent = `${casilla.cancion?.artista ?? ''} · ${casilla.cancion?.emocion ?? ''}`;

        const estadoMarca = document.createElement('span');
        estadoMarca.className = 'meta';
        estadoMarca.textContent = casilla.marcada ? 'Marcada' : `Casilla ${casilla.posicion}`;

        btn.append(titulo, meta, estadoMarca);
        btn.addEventListener('click', () => manejarMarcar(casilla.posicion));
        el.carton.appendChild(btn);
      });
    }

    async function manejarNuevaPartida() {
      el.mensaje.textContent = '';
      try {
        const payload = {
          modo: el.modo.value,
          emocionA: el.emocionA.value || null,
          emocionB: el.emocionB.value || null,
        };
        const data = await llamarApi('/api/partida_nueva.php', payload);
        estadoUI.carton = data.carton || [];
        estadoUI.ronda = data.ronda ?? 0;
        estadoUI.finalizada = Boolean(data.finalizada);
        el.cancionActual.textContent = 'Ninguna todavía';
        renderizarCarton();
        actualizarResumen({
          linea: Boolean(data.linea_cantada),
          bingo: Boolean(data.bingo),
          mensaje: 'Partida creada. Pulsa "Sortear canción" para empezar.',
        });
      } catch (err) {
        el.mensaje.textContent = err.message;
      }
    }

    async function manejarSortear() {
      el.mensaje.textContent = '';
      try {
        const data = await llamarApi('/api/sortear.php', {});
        estadoUI.ronda = data.ronda;
        estadoUI.finalizada = Boolean(data.finalizada);
        actualizarResumen({
          cancion: data.cancion_actual,
          mensaje: `Ronda ${data.ronda}: canción sorteada.`,
        });
      } catch (err) {
        el.mensaje.textContent = err.message;
      }
    }

    async function manejarMarcar(posicion) {
      el.mensaje.textContent = '';
      try {
        const data = await llamarApi('/api/marcar.php', { posicion });
        if (Array.isArray(data.carton)) {
          estadoUI.carton = data.carton;
        } else if (estadoUI.carton[posicion]) {
          estadoUI.carton[posicion].marcada = true;
        }
        estadoUI.finalizada = Boolean(data.finalizada);
        renderizarCarton();

        let aviso = `Casilla ${posicion} marcada.`;
        if (data.bingo) {
          aviso = '¡BINGO! Has completado el cartón.';
        } else if (data.linea) {
          aviso = '¡LÍNEA completada!';
        }

        actualizarResumen({
          linea: Boolean(data.linea),
          bingo: Boolean(data.bingo),
          mensaje: aviso,
        });
      } catch (err) {
        el.mensaje.textContent = err.message;
      }
    }

    el.btnNueva.addEventListener('click', manejarNuevaPartida);
    el.btnSortear.addEventListener('click', manejarSortear);
  </script>
</body>
</html>