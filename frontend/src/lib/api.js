let csrfTokenCache = null;

export function setCsrfToken(token) {
  csrfTokenCache = typeof token === 'string' && token.length > 0 ? token : null;
}

export function getCsrfToken() {
  return csrfTokenCache;
}

export function generarRequestId() {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return `req-${crypto.randomUUID()}`;
  }
  return `req-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

async function peticionApi(url, { method = 'GET', body = null, csrf = false } = {}) {
  const headers = {
    Accept: 'application/json',
  };

  if (body !== null) {
    headers['Content-Type'] = 'application/json';
  }

  if (csrf && csrfTokenCache) {
    headers['X-CSRF-Token'] = csrfTokenCache;
  }

  const response = await fetch(url, {
    method,
    credentials: 'include',
    headers,
    body: body !== null ? JSON.stringify(body) : undefined,
  });

  let payload = null;
  try {
    payload = await response.json();
  } catch {
    payload = null;
  }

  if (!response.ok || !payload || payload.ok === false) {
    const error = new Error(
      payload?.error?.message || `Error HTTP ${response.status}`
    );
    error.status = response.status;
    error.code = payload?.error?.code || 'HTTP_ERROR';
    error.payload = payload?.error || null;
    throw error;
  }

  return payload.data;
}

export async function obtenerCatalogo() {
  return peticionApi('/api/catalogo.php');
}

export async function comprobarDisponibilidad({ emotion, themes = [] }) {
  return peticionApi('/api/disponibilidad.php', {
    method: 'POST',
    body: { emotion, themes },
    csrf: false,
  });
}

export async function obtenerSesion() {
  const data = await peticionApi('/api/session.php');
  if (data?.csrf_token) {
    setCsrfToken(data.csrf_token);
  }
  return data;
}

export async function iniciarSesion({ email, password }) {
  const data = await peticionApi('/api/login.php', {
    method: 'POST',
    body: { email, password },
    csrf: false,
  });
  if (data?.csrf_token) {
    setCsrfToken(data.csrf_token);
  }
  return data;
}

export async function registrarUsuario({ nombre, email, password }) {
  const data = await peticionApi('/api/register.php', {
    method: 'POST',
    body: { nombre, email, password },
    csrf: false,
  });
  if (data?.csrf_token) {
    setCsrfToken(data.csrf_token);
  }
  return data;
}

export async function cerrarSesion() {
  const data = await peticionApi('/api/logout.php', {
    method: 'POST',
    body: {},
    csrf: true,
  });
  setCsrfToken(null);
  return data;
}

export async function crearPartida({ modo, emocionA, emocionB, tema, requestId }) {
  return peticionApi('/api/partida_nueva.php', {
    method: 'POST',
    body: {
      modo,
      emocionA: emocionA || null,
      emocionB: modo === 'mix' ? (emocionB || null) : null,
      tema: tema || null,
      request_id: requestId,
    },
    csrf: true,
  });
}

export async function sortearCancionApi({ version }) {
  return peticionApi('/api/sortear.php', {
    method: 'POST',
    body: { version },
    csrf: true,
  });
}

export async function marcarCasillaApi({ posicion, version }) {
  return peticionApi('/api/marcar.php', {
    method: 'POST',
    body: { posicion, version },
    csrf: true,
  });
}

export async function listarPartidasApi() {
  return peticionApi('/api/partidas/listar.php');
}

export async function leerPartidaApi(id) {
  return peticionApi(`/api/partidas/leer.php?id=${encodeURIComponent(id)}`);
}