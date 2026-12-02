export default function Cancion({ cancion }) {
  return (
    <article
      style={{
        border: '1px solid #444',
        borderRadius: '8px',
        padding: '12px',
        backgroundColor: '#1b1b1b',
        color: '#f5f5f5',
      }}
    >
      <h3 style={{ margin: '0 0 6px 0', fontSize: '1rem' }}>{cancion.titulo}</h3>
      <p style={{ margin: 0, fontSize: '0.85rem', color: '#bbb' }}>
        {cancion.artista} · {cancion.emocion}
      </p>
    </article>
  );
}