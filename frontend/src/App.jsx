import { useEffect, useMemo, useRef, useState } from 'react';
import {
  cerrarSesion,
  comprobarDisponibilidad,
  crearPartida,
  generarRequestId,
  iniciarSesion,
  leerPartidaApi,
  listarPartidasApi,
  marcarCasillaApi,
  obtenerSesion,
  registrarUsuario,
  sortearCancionApi,
} from './lib/api';
import './App.css';

const EMOCIONES_DISPONIBLES = ['calma', 'alegria', 'nostalgia', 'energia', 'melancolia', 'euforia'];

const ESTILOS_EMOCION = {
  calma: { bg: '#10242a', accent: '#4dabf7', badge: 'Calma' },
  alegria: { bg: '#27210e', accent: '#ffd43b', badge: 'Alegría' },
  nostalgia: { bg: '#1e162b', accent: '#da77f2', badge: 'Nostalgia' },
  energia: { bg: '#291214', accent: '#ff6b6b', badge: 'Energía' },
  melancolia: { bg: '#141c2c', accent: '#748ffc', badge: 'Melancolía' },
  euforia: { bg: '#26131d', accent: '#f783ac', badge: 'Euforia' },
};

function normalizarCarton(carton) {
  if (!Array.isArray(carton)) return [];
  return [...carton].sort((a, b) => Number(a.posicion) - Number(b.posicion));
}

export default function App() {
  const [cargandoSesion, setCargandoSesion] = useState(true);
  const [usuario, setUsuario] = useState(null);

  // Formularios de auth controlados
  const [modoAuth, setModoAuth] = useState('login');
  const [nombre, setNombre] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [authError, setAuthError] = useState('');
  const [authEnviando, setAuthEnviando] = useState(false);

  // Configuración de partida (normal | mix)
  const [modoJuego, setModoJuego] = useState('normal');
  const [emocionA, setEmocionA] = useState('calma');
  const [emocionB, setEmocionB] = useState('alegria');
  const [temaInput, setTemaInput] = useState('');
  const [disponibilidadMsg, setDisponibilidadMsg] = useState('');
  const [disponibilidadError, setDisponibilidadError] = useState('');
  const [comprobandoDisp, setComprobandoDisp] = useState(false);

  // Estado de partida sincronizado con PHP
  const [partida, setPartida] = useState(null);
  const [cancionActual, setCancionActual] = useState(null);
  const [ronda, setRonda] = useState(0);
  const [version, setVersion] = useState(null);
  const [lineaCantada, setLineaCantada] = useState(false);
  const [bingoCantado, setBingoCantado] = useState(false);
  const [finalizada, setFinalizada] = useState(false);
  const [carton, setCarton] = useState([]);

  // Idempotencia de creación y historial
  const requestIdPendienteRef = useRef(null);
  const [historial, setHistorial] = useState([]);
  const [cargandoHistorial, setCargandoHistorial] = useState(false);

  // Estado de UI, avisos accesibles y audio
  const [ocupado, setOcupado] = useState(false);
  const [avisoEstado, setAvisoEstado] = useState('');
  const [errorMsg, setErrorMsg] = useState('');
  const [reproduciendoAudio, setReproduciendoAudio] = useState(false);
  const audioRef = useRef(null);

  const audioSrcActual = cancionActual
    ? cancionActual.audio_path || (cancionActual.id ? `/audio/cancion_${cancionActual.id}.wav` : '')
    : '';

  const temaVisual = useMemo(() => {
    const baseA = ESTILOS_EMOCION[emocionA] || { bg: '#121316', accent: '#d4af37', badge: emocionA || 'General' };
    if (modoJuego === 'mix' && emocionB) {
      const baseB = ESTILOS_EMOCION[emocionB] || { bg: '#121316', accent: '#cc0000', badge: emocionB };
      return {
        '--bg-emocion': `linear-gradient(135deg, ${baseA.bg} 0%, ${baseB.bg} 100%)`,
        '--accent-emocion': baseA.accent,
        '--accent-secundario': baseB.accent,
      };
    }
    return {
      '--bg-emocion': baseA.bg,
      '--accent-emocion': baseA.accent,
      '--accent-secundario': baseA.accent,
    };
  }, [modoJuego, emocionA, emocionB]);

  async function refrescarHistorial() {
    setCargandoHistorial(true);
    try {
      const data = await listarPartidasApi();
      setHistorial(Array.isArray(data?.partidas) ? data.partidas : []);
    } catch {
      setHistorial([]);
    } finally {
      setCargandoHistorial(false);
    }
  }

  function aplicarEstadoPartida(data) {
    if (!data) return;
    setPartida(data);
    if (typeof data.version === 'number') setVersion(data.version);
    if (typeof data.ronda === 'number') setRonda(data.ronda);
    if (typeof data.linea_cantada === 'boolean') setLineaCantada(data.linea_cantada);
    if (typeof data.bingo === 'boolean') setBingoCantado(data.bingo);
    if (typeof data.bingo_cantado === 'boolean') setBingoCantado(data.bingo_cantado);
    if (typeof data.finalizada === 'boolean') setFinalizada(data.finalizada);
    if (Array.isArray(data.carton)) {
      setCarton(normalizarCarton(data.carton));
    }
  }

  useEffect(() => {
    let activo = true;
    async function iniciar() {
      setCargandoSesion(true);
      try {
        const sesion = await obtenerSesion();
        if (!activo) return;
        const usuarioActivo = sesion?.usuario || sesion?.user || null;
        if (sesion?.authenticated && usuarioActivo) {
          setUsuario(usuarioActivo);
          await refrescarHistorial();
        } else {
          setUsuario(null);
        }
      } catch {
        if (activo) setUsuario(null);
      } finally {
        if (activo) setCargandoSesion(false);
      }
    }
    iniciar();
    return () => {
      activo = false;
    };
  }, []);

  function pausarAudioSiSuena() {
    if (audioRef.current) {
      audioRef.current.pause();
    }
    setReproduciendoAudio(false);
  }

  async function handleAuthSubmit(e) {
    e.preventDefault();
    setAuthError('');
    setAuthEnviando(true);
    try {
      const data =
        modoAuth === 'register'
          ? await registrarUsuario({ nombre, email, password })
          : await iniciarSesion({ email, password });

      const usuarioAutenticado = data?.usuario || data?.user || null;
      setUsuario(usuarioAutenticado);
      setPassword('');
      requestIdPendienteRef.current = null;
      setAvisoEstado(
        `Sesión iniciada como ${usuarioAutenticado?.nombre || usuarioAutenticado?.email || 'jugador'}.`
      );
      await refrescarHistorial();
    } catch (err) {
      setAuthError(err.message || 'Error de autenticación');
    } finally {
      setAuthEnviando(false);
    }
  }

  async function handleLogout() {
    pausarAudioSiSuena();
    setOcupado(true);
    setErrorMsg('');
    try {
      await cerrarSesion();
      setUsuario(null);
      setPartida(null);
      setCarton([]);
      setCancionActual(null);
      setHistorial([]);
      requestIdPendienteRef.current = null;
      setAvisoEstado('Sesión cerrada correctamente.');
    } catch (err) {
      setErrorMsg(err.message || 'No se pudo cerrar sesión');
    } finally {
      setOcupado(false);
    }
  }

  async function handleComprobarDisponibilidad(e) {
    e.preventDefault();
    setDisponibilidadError('');
    setDisponibilidadMsg('');
    setComprobandoDisp(true);
    const themes = temaInput
      .split(',')
      .map((t) => t.trim())
      .filter(Boolean);
    try {
      const data = await comprobarDisponibilidad({ emotion: emocionA, themes });
      setDisponibilidadMsg(
        `Disponible para emoción ${data.emotion}${
          data.themes?.length ? ` · Temas: ${data.themes.join(', ')}` : ' · Sin filtro de temas'
        }`
      );
    } catch (err) {
      setDisponibilidadError(err.message || 'No se pudo comprobar disponibilidad');
    } finally {
      setComprobandoDisp(false);
    }
  }

  async function handleCrearPartida() {
    pausarAudioSiSuena();
    setErrorMsg('');
    setOcupado(true);

    if (!requestIdPendienteRef.current) {
      requestIdPendienteRef.current = generarRequestId();
    }

    const temaPrincipal =
      temaInput
        .split(',')
        .map((t) => t.trim())
        .filter(Boolean)[0] || null;

    try {
      const data = await crearPartida({
        modo: modoJuego,
        emocionA,
        emocionB: modoJuego === 'mix' ? emocionB : null,
        tema: temaPrincipal,
        requestId: requestIdPendienteRef.current,
      });

      requestIdPendienteRef.current = null;
      setCancionActual(null);
      aplicarEstadoPartida({
        ...data,
        id: data.partida_id ?? data.id,
      });
      setAvisoEstado(
        `Partida #${data.partida_id} lista en modo ${data.modo} (versión ${data.version ?? 1}).`
      );
      await refrescarHistorial();
    } catch (err) {
      setErrorMsg(err.message || 'No se pudo crear la partida');
    } finally {
      setOcupado(false);
    }
  }

  async function sincronizarTrasConflicto409(idPartida) {
    const targetId = idPartida || partida?.partida_id || partida?.id;
    if (!targetId) {
      setErrorMsg('Conflicto de versión (409). Vuelve a cargar o crear la partida.');
      return;
    }
    const actualizada = await leerPartidaApi(targetId);
    aplicarEstadoPartida(actualizada);
    setAvisoEstado(
      `Conflicto de versión (409) resuelto: estado sincronizado en versión ${actualizada.version}.`
    );
  }

  async function handleSortear() {
    if (!partida || ocupado || finalizada) return;
    pausarAudioSiSuena();
    setErrorMsg('');
    setOcupado(true);
    try {
      const data = await sortearCancionApi({ version });
      setCancionActual(data.cancion_actual || null);
      if (typeof data.ronda === 'number') setRonda(data.ronda);
      if (typeof data.version === 'number') setVersion(data.version);
      if (typeof data.finalizada === 'boolean') setFinalizada(data.finalizada);

      const idSorteada = data.cancion_actual?.id;
      if (idSorteada !== undefined && idSorteada !== null) {
        setCarton((prev) =>
          prev.map((casilla) =>
            String(casilla.cancion?.id) === String(idSorteada)
              ? { ...casilla, sorteada: true }
              : casilla
          )
        );
      }
      setAvisoEstado(
        `Ronda ${data.ronda}: canción "${data.cancion_actual?.titulo || 'sin título'}" sorteada.`
      );
    } catch (err) {
      if (err.status === 409) {
        await sincronizarTrasConflicto409(partida.partida_id || partida.id);
      } else {
        setErrorMsg(err.message || 'Error al sortear canción');
      }
    } finally {
      setOcupado(false);
    }
  }

  async function handleMarcarCasilla(posicion) {
    if (!partida || ocupado || finalizada) return;
    setErrorMsg('');
    setOcupado(true);
    try {
      const data = await marcarCasillaApi({ posicion, version });
      if (typeof data.version === 'number') setVersion(data.version);
      if (typeof data.linea === 'boolean') setLineaCantada(data.linea);
      if (typeof data.bingo === 'boolean') setBingoCantado(data.bingo);
      if (typeof data.finalizada === 'boolean') setFinalizada(data.finalizada);
      if (Array.isArray(data.carton)) {
        setCarton(normalizarCarton(data.carton));
      }

      const badges = [];
      if (data.linea) badges.push('LÍNEA');
      if (data.bingo) badges.push('BINGO');
      if (data.finalizada) badges.push('FINALIZADA');

      setAvisoEstado(
        `Casilla ${posicion + 1} marcada.${badges.length ? ` Estado: ${badges.join(', ')}.` : ''}`
      );
      if (data.bingo || data.finalizada) {
        await refrescarHistorial();
      }
    } catch (err) {
      if (err.status === 409) {
        await sincronizarTrasConflicto409(partida.partida_id || partida.id);
      } else {
        setErrorMsg(err.message || 'No se pudo marcar la casilla');
      }
    } finally {
      setOcupado(false);
    }
  }

  async function handleCargarDesdeHistorial(idPartida) {
    pausarAudioSiSuena();
    setErrorMsg('');
    setOcupado(true);
    try {
      const data = await leerPartidaApi(idPartida);
      setCancionActual(null);
      aplicarEstadoPartida(data);
      if (data.emocionA) setEmocionA(data.emocionA);
      if (data.emocionB) setEmocionB(data.emocionB);
      if (data.modo === 'mix' || data.modo === 'normal') setModoJuego(data.modo);
      setAvisoEstado(`Partida #${data.bd_id || idPartida} cargada (versión ${data.version}).`);
    } catch (err) {
      setErrorMsg(err.message || 'No se pudo cargar la partida seleccionada');
    } finally {
      setOcupado(false);
    }
  }

  async function handleToggleAudio() {
    if (!audioSrcActual) {
      setAvisoEstado('Esta canción no tiene archivo de audio configurado.');
      return;
    }
    const el = audioRef.current;
    if (!el) return;

    if (reproduciendoAudio) {
      el.pause();
      setReproduciendoAudio(false);
      setAvisoEstado('Audio pausado.');
      return;
    }

    try {
      await el.play();
      setReproduciendoAudio(true);
      setAvisoEstado(`Reproduciendo "${cancionActual.titulo}".`);
    } catch {
      setReproduciendoAudio(false);
      setErrorMsg('No se pudo reproducir el audio.');
    }
  }

  if (cargandoSesion) {
    return (
      <main className="app-shell" style={temaVisual}>
        <p role="status" aria-live="polite">Verificando sesión...</p>
      </main>
    );
  }

  if (!usuario) {
    return (
      <main className="app-shell" style={temaVisual}>
        <header className="app-header">
          <h1>Bingo Musical</h1>
          <p className="subtitulo">Inicia sesión o regístrate para jugar y guardar tus partidas.</p>
        </header>

        <section className="panel auth-panel" aria-label="Autenticación">
          <div className="tabs-auth" role="tablist">
            <button
              type="button"
              role="tab"
              aria-selected={modoAuth === 'login'}
              className={modoAuth === 'login' ? 'activo' : ''}
              onClick={() => {
                setModoAuth('login');
                setAuthError('');
              }}
            >
              Iniciar sesión
            </button>
            <button
              type="button"
              role="tab"
              aria-selected={modoAuth === 'register'}
              className={modoAuth === 'register' ? 'activo' : ''}
              onClick={() => {
                setModoAuth('register');
                setAuthError('');
              }}
            >
              Crear cuenta
            </button>
          </div>

          <form onSubmit={handleAuthSubmit} className="form-stack">
            {modoAuth === 'register' && (
              <label>
                Nombre
                <input
                  type="text"
                  value={nombre}
                  onChange={(e) => setNombre(e.target.value)}
                  required
                />
              </label>
            )}

            <label>
              Correo electrónico
              <input
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                required
              />
            </label>

            <label>
              Contraseña
              <input
                type="password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                required
              />
            </label>

            <button type="submit" disabled={authEnviando} className="btn-primario">
              {authEnviando
                ? 'Procesando...'
                : modoAuth === 'register'
                ? 'Registrarse'
                : 'Entrar'}
            </button>
          </form>

          {authError && (
            <p role="alert" className="msg-error">
              {authError}
            </p>
          )}
        </section>
      </main>
    );
  }

  return (
    <main className="app-shell" style={temaVisual}>
      <header className="app-header">
        <div>
          <h1>Bingo Musical</h1>
          <p className="subtitulo">
            Jugador: <strong>{usuario.nombre || usuario.email}</strong>
          </p>
        </div>
        <button type="button" onClick={handleLogout} disabled={ocupado} className="btn-secundario">
          Cerrar sesión
        </button>
      </header>

      <div className="estado-vivo" role="status" aria-live="polite">
        {avisoEstado || 'Listo para jugar.'}
      </div>

      {errorMsg && (
        <div role="alert" className="msg-error">
          {errorMsg}
        </div>
      )}

      <section className="panel" aria-label="Configuración de emoción, tema y partida">
        <h2>Configuración de partida</h2>

        <div className="grid-config">
          <label>
            Modo de juego
            <select
              value={modoJuego}
              onChange={(e) => setModoJuego(e.target.value)}
              disabled={ocupado}
            >
              <option value="normal">Normal (una emoción)</option>
              <option value="mix">Mix (dos emociones)</option>
            </select>
          </label>

          <label>
            Emoción principal (A)
            <select
              value={emocionA}
              onChange={(e) => setEmocionA(e.target.value)}
              disabled={ocupado}
            >
              {EMOCIONES_DISPONIBLES.map((emo) => (
                <option key={emo} value={emo}>
                  {ESTILOS_EMOCION[emo]?.badge || emo}
                </option>
              ))}
            </select>
          </label>

          {modoJuego === 'mix' && (
            <label>
              Emoción secundaria (B)
              <select
                value={emocionB}
                onChange={(e) => setEmocionB(e.target.value)}
                disabled={ocupado}
              >
                {EMOCIONES_DISPONIBLES.map((emo) => (
                  <option key={emo} value={emo}>
                    {ESTILOS_EMOCION[emo]?.badge || emo}
                  </option>
                ))}
              </select>
            </label>
          )}

          <label>
            Temas (separados por coma)
            <input
              type="text"
              value={temaInput}
              onChange={(e) => setTemaInput(e.target.value)}
              placeholder="ej. tarde, noche"
              disabled={ocupado}
            />
          </label>
        </div>

        <div className="emociones-activas">
          <span className="etiqueta-texto">
            Modo: <strong>{modoJuego.toUpperCase()}</strong>
          </span>
          <span className="etiqueta-texto">
            Emoción A: <strong>{ESTILOS_EMOCION[emocionA]?.badge || emocionA}</strong>
          </span>
          {modoJuego === 'mix' && (
            <span className="etiqueta-texto">
              Emoción B: <strong>{ESTILOS_EMOCION[emocionB]?.badge || emocionB}</strong>
            </span>
          )}
        </div>

        <div className="acciones-fila">
          <button
            type="button"
            onClick={handleComprobarDisponibilidad}
            disabled={comprobandoDisp || ocupado}
            className="btn-secundario"
          >
            {comprobandoDisp ? 'Comprobando...' : 'Comprobar disponibilidad'}
          </button>

          <button
            type="button"
            onClick={handleCrearPartida}
            disabled={ocupado}
            className="btn-primario"
          >
            {ocupado ? 'Guardando...' : 'Nueva partida'}
          </button>
        </div>

        {disponibilidadMsg && <p className="msg-ok">{disponibilidadMsg}</p>}
        {disponibilidadError && (
          <p role="alert" className="msg-error">
            {disponibilidadError}
          </p>
        )}
      </section>

      {partida && (
        <section className="panel" aria-label="Partida activa">
          <div className="cabecera-partida">
            <div>
              <h2>Partida #{partida.partida_id || partida.id}</h2>
              <p className="meta-partida">
                Ronda: <strong>{ronda}</strong> · Versión: <strong>{version ?? 1}</strong> · Modo:{' '}
                <strong>{modoJuego}</strong>
              </p>
            </div>

            <div className="estados-texto">
              <span className={`badge-estado ${lineaCantada ? 'activo-ok' : ''}`}>
                Línea: {lineaCantada ? 'SÍ' : 'NO'}
              </span>
              <span className={`badge-estado ${bingoCantado ? 'activo-ok' : ''}`}>
                Bingo: {bingoCantado ? 'SÍ' : 'NO'}
              </span>
              <span className={`badge-estado ${finalizada ? 'activo-fin' : ''}`}>
                Estado: {finalizada ? 'FINALIZADA' : 'ACTIVA'}
              </span>
            </div>
          </div>

          <div className="acciones-fila">
            <button
              type="button"
              onClick={handleSortear}
              disabled={ocupado || finalizada}
              className="btn-primario"
            >
              Sortear canción
            </button>

            <button
              type="button"
              onClick={handleToggleAudio}
              disabled={!audioSrcActual}
              className="btn-secundario"
            >
              {reproduciendoAudio ? 'Pausar audio' : 'Reproducir audio'}
            </button>
          </div>

          <audio
            ref={audioRef}
            src={audioSrcActual || undefined}
            onEnded={() => setReproduciendoAudio(false)}
            preload="none"
          />

          {cancionActual && (
            <div className="cancion-actual">
              <p>
                <strong>Canción sorteada:</strong> {cancionActual.titulo} — {cancionActual.artista}
              </p>
              <p className="meta-partida">
                Emoción: <strong>{cancionActual.emocion || '—'}</strong> · Tema:{' '}
                <strong>{cancionActual.tema || '—'}</strong> · Audio:{' '}
                <strong>{audioSrcActual ? 'Disponible' : 'Sin pista'}</strong>
              </p>
            </div>
          )}

          <div className="carton-grid" role="grid" aria-label="Cartón de bingo">
            {carton.map((casilla) => {
              const pos = Number(casilla.posicion);
              const cancion = casilla.cancion || {};
              const estaMarcada = Boolean(casilla.marcada);
              const estaSorteada = Boolean(casilla.sorteada);

              return (
                <button
                  key={pos}
                  type="button"
                  role="gridcell"
                  aria-pressed={estaMarcada}
                  onClick={() => handleMarcarCasilla(pos)}
                  disabled={ocupado || finalizada || estaMarcada}
                  className={`casilla-bingo ${estaMarcada ? 'marcada' : ''} ${
                    estaSorteada ? 'sorteada' : ''
                  }`}
                >
                  <span className="casilla-pos">Casilla {pos + 1}</span>
                  <strong className="casilla-titulo">{cancion.titulo || 'Sin título'}</strong>
                  <span className="casilla-artista">{cancion.artista || 'Artista'}</span>
                  <span className="casilla-tags">
                    {cancion.emocion || '—'} · {cancion.tema || '—'}
                  </span>
                  <span className="casilla-estado-texto">
                    {estaMarcada
                      ? 'ESTADO: MARCADA'
                      : estaSorteada
                      ? 'ESTADO: SORTEADA'
                      : 'ESTADO: PENDIENTE'}
                  </span>
                </button>
              );
            })}
          </div>
        </section>
      )}

      <section className="panel" aria-label="Historial de partidas">
        <div className="cabecera-seccion">
          <h2>Mis partidas guardadas</h2>
          <button
            type="button"
            onClick={refrescarHistorial}
            disabled={cargandoHistorial || ocupado}
            className="btn-secundario"
          >
            {cargandoHistorial ? 'Actualizando...' : 'Actualizar historial'}
          </button>
        </div>

        {historial.length === 0 ? (
          <p className="meta-partida">Aún no tienes partidas registradas.</p>
        ) : (
          <ul className="lista-historial">
            {historial.map((item) => (
              <li key={item.id} className="item-historial">
                <div>
                  <strong>Partida #{item.id}</strong> · Modo: {item.modo} · Ronda: {item.ronda} ·
                  Versión: {item.version}
                  <div className="meta-partida">
                    Línea: {item.linea_cantada ? 'Sí' : 'No'} · Bingo:{' '}
                    {item.bingo_cantado ? 'Sí' : 'No'} · Estado: {item.estado}
                  </div>
                </div>
                <button
                  type="button"
                  onClick={() => handleCargarDesdeHistorial(item.id)}
                  disabled={ocupado}
                  className="btn-secundario"
                >
                  Abrir partida
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>
    </main>
  );
}