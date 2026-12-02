import { useEffect, useState } from 'react';
import { obtenerCatalogo } from '../lib/api';
import Cancion from "./canciones";

export default function Carton() {
  const [canciones, setCanciones] = useState([]);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let activo = true;

    async function cargar() {
      setCargando(true);
      setError('');
      try {
        const lista = await obtenerCatalogo();
        if (activo) {
          setCanciones(lista.slice(0, 9));
        }
      } catch (err) {
        if (activo) {
          setError(err.message || 'No se pudo cargar el catálogo');
        }
      } finally {
        if (activo) {
          setCargando(false);
        }
      }
    }

    cargar();

    return () => {
      activo = false;
    };
  }, []);

  if (cargando) {
    return <p>Cargando cartón desde PHP...</p>;
  }

  if (error) {
    return <p role="alert">Error: {error}</p>;
  }

  return (
    <section
      style={{
        display: 'grid',
        gridTemplateColumns: 'repeat(3, 1fr)',
        gap: '12px',
        maxWidth: '720px',
      }}
    >
      {canciones.map((cancion) => (
        <Cancion key={cancion.id} cancion={cancion} />
      ))}
    </section>
  );
}