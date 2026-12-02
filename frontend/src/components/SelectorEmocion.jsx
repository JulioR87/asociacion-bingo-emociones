import { useState } from 'react';
import { comprobarDisponibilidad } from '../lib/api';

const OPCIONES_EMOCION = [
  { value: 'calma', label: 'Calma (válida)' },
  { value: 'alegria', label: 'Alegría (válida)' },
  { value: 'nostalgia', label: 'Nostalgia (válida)' },
  { value: 'energia', label: 'Energía (válida)' },
  { value: 'euforia_inexistente', label: 'Desconocida (prueba 422)' },
  { value: '', label: 'Sin emoción (prueba 422)' },
];

export default function SelectorEmocion() {
  const [emotion, setEmotion] = useState('calma');
  const [themesInput, setThemesInput] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [resultado, setResultado] = useState(null);
  const [error, setError] = useState('');

  async function handleSubmit(evento) {
    evento.preventDefault();
    setEnviando(true);
    setError('');
    setResultado(null);

    const themes = themesInput
      .split(',')
      .map((t) => t.trim())
      .filter(Boolean);

    try {
      const data = await comprobarDisponibilidad({ emotion, themes });
      setResultado(data);
    } catch (err) {
      setError(err.message || 'Error al validar disponibilidad');
    } finally {
      setEnviando(false);
    }
  }

  return (
    <section
      style={{
        marginBottom: '24px',
        padding: '16px',
        border: '1px solid #444',
        borderRadius: '8px',
        maxWidth: '720px',
      }}
    >
      <h2 style={{ marginTop: 0, fontSize: '1.1rem' }}>Selector de emoción</h2>

      <form onSubmit={handleSubmit} style={{ display: 'flex', gap: '12px', flexWrap: 'wrap', alignItems: 'center' }}>
        <label>
          Emoción:{' '}
          <select value={emotion} onChange={(e) => setEmotion(e.target.value)}>
            {OPCIONES_EMOCION.map((op) => (
              <option key={op.label} value={op.value}>
                {op.label}
              </option>
            ))}
          </select>
        </label>

        <label>
          Temas (separados por coma):{' '}
          <input
            type="text"
            value={themesInput}
            onChange={(e) => setThemesInput(e.target.value)}
            placeholder="ej. tarde, noche"
          />
        </label>

        <button type="submit" disabled={enviando}>
          {enviando ? 'Comprobando...' : 'Comprobar disponibilidad'}
        </button>
      </form>

      {error && (
        <p role="alert" style={{ color: '#ff6b6b', marginTop: '12px', marginBottom: 0 }}>
          Error: {error}
        </p>
      )}

      {resultado && (
        <p style={{ color: '#69db7c', marginTop: '12px', marginBottom: 0 }}>
          Disponible para emoción <strong>{resultado.emotion}</strong>
          {resultado.themes.length > 0 ? ` · Temas: ${resultado.themes.join(', ')}` : ' · Sin filtro de temas'}
        </p>
      )}
    </section>
  );
}