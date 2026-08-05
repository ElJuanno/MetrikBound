import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushAutosave, tieneCambiosSinGuardar } from '../main';

/**
 * Publicar no puede perder lo ultimo que se escribio.
 *
 * El autosave es debounced: entre la ultima tecla y el POST hay 650 ms. Quien
 * escribe una clave de correccion y pulsa Publicar dentro de esa ventana
 * publica el estado anterior, porque publish() rehace la proyeccion desde el
 * builder_state que hay en la base. No falla nada, no avisa nada, y el trabajo
 * no esta. Del lado de PHP el fallo es invisible — la peticion de autosave
 * sencillamente no llego — asi que la unica forma de verlo es esta.
 */

/** Orden real de los sucesos: es lo unico que demuestra el fallo. */
let orden = [];

function respuestaOk() {
  return {
    ok: true,
    json: async () => ({ saved_at: '12:00' }),
  };
}

/** Un servidor que no contesta en el mismo tick, como cualquier servidor. */
function servidorQueTarda(respuesta = respuestaOk) {
  return vi.fn(async () => {
    orden.push('peticion');
    await Promise.resolve();
    await Promise.resolve();
    orden.push('respuesta');

    return respuesta();
  });
}

beforeEach(() => {
  orden = [];
  vi.useFakeTimers();

  window.__AUTOSAVE_URL__ = '/builder/7/autosave';
  window.__CSRF__ = 'token-de-prueba';

  globalThis.fetch = servidorQueTarda();
});

afterEach(async () => {
  // El estado del autosave vive en el modulo y sobrevive al test: se vacia con
  // un servidor que responde bien para que el siguiente arranque limpio.
  globalThis.fetch = vi.fn(async () => respuestaOk());
  await flushAutosave();

  vi.useRealTimers();
});

describe('flushAutosave', () => {
  it('manda el POST y espera la respuesta antes de resolver', async () => {
    window.builderAutosave();

    // Todavia nada: el temporizador corre y esta es la ventana donde se pierde
    expect(globalThis.fetch).not.toHaveBeenCalled();

    await flushAutosave();
    orden.push('flush resuelto');

    expect(orden).toEqual(['peticion', 'respuesta', 'flush resuelto']);
  });

  it('deja el temporizador limpio', async () => {
    window.builderAutosave();
    expect(vi.getTimerCount()).toBe(1);

    await flushAutosave();

    expect(vi.getTimerCount()).toBe(0);
  });

  it('no deja un segundo POST rezagado detras de la publicacion', async () => {
    window.builderAutosave();
    await flushAutosave();

    // El temporizador original habria saltado aqui, ya publicada la encuesta
    vi.advanceTimersByTime(5000);
    await Promise.resolve();

    expect(globalThis.fetch).toHaveBeenCalledTimes(1);
  });

  it('manda el estado una sola vez si no se toco nada mas', async () => {
    window.builderAutosave();
    await flushAutosave();
    await flushAutosave();

    expect(globalThis.fetch).toHaveBeenCalledTimes(1);
  });

  it('publica el estado de ahora, no la foto del POST que ya viajaba', async () => {
    window.builderAutosave();
    vi.advanceTimersByTime(700); // salta el temporizador: se pide un guardado

    orden.push('segunda edicion');
    window.builderAutosave(); // y encima se escribe otra cosa

    await flushAutosave();

    // Lo que importa no es cuantos POST salen sino que el ultimo lleve lo
    // ultimo escrito. Las escrituras van encadenadas y la foto se saca al
    // arrancar cada una, asi que la peticion que sale despues de la segunda
    // edicion ya la incluye: con una alcanza.
    const ultimaPeticion = orden.lastIndexOf('peticion');
    const segundaEdicion = orden.indexOf('segunda edicion');

    expect(ultimaPeticion).toBeGreaterThan(segundaEdicion);
    expect(tieneCambiosSinGuardar()).toBe(false);
  });
});

describe('dos escrituras a la vez', () => {
  /**
   * La garantia que importa: lo escrito mientras viajaba un guardado no se
   * pierde.
   *
   * Antes habia un testigo unico y el .finally de cualquier peticion lo ponia
   * a null, asi que con la conexion lenta el primero en responder borraba la
   * constancia del segundo: tieneCambiosSinGuardar() decia que no quedaba
   * nada, flushAutosave() volvia de inmediato y publicar navegaba cancelando
   * ese POST. Ahora las escrituras van encadenadas — dos no pueden estar en
   * vuelo a la vez — y el testigo se compara antes de retirarlo.
   */
  it('no pierde lo que se escribe mientras viaja un guardado', async () => {
    window.builderAutosave();
    vi.advanceTimersByTime(700);

    // Se escribe con el guardado ya pedido
    orden.push('edicion durante el envio');
    window.builderAutosave();

    await flushAutosave();

    const ultimaPeticion = orden.lastIndexOf('peticion');
    const edicion = orden.indexOf('edicion durante el envio');

    expect(ultimaPeticion).toBeGreaterThan(edicion);
    expect(tieneCambiosSinGuardar()).toBe(false);
  });

  /** Encadenadas, nunca cruzadas: dos POST podian llegar en orden invertido. */
  it('no cruza dos escrituras', async () => {
    window.builderAutosave();
    vi.advanceTimersByTime(700);

    window.builderAutosave();
    vi.advanceTimersByTime(700);

    await flushAutosave();

    // Cada peticion termina antes de que empiece la siguiente
    const soloPeticiones = orden.filter((p) => p === 'peticion' || p === 'respuesta');

    for (let i = 0; i < soloPeticiones.length; i += 2) {
      expect(soloPeticiones[i]).toBe('peticion');
      expect(soloPeticiones[i + 1]).toBe('respuesta');
    }
  });
});

describe('cambios sin guardar', () => {
  it('quedan pendientes si el POST falla, para no publicar a ciegas', async () => {
    globalThis.fetch = vi.fn(async () => {
      throw new Error('sin red');
    });

    window.builderAutosave();
    await flushAutosave();

    expect(tieneCambiosSinGuardar()).toBe(true);
  });

  it('el aviso de salida aparece solo mientras queda algo por guardar', async () => {
    window.builderAutosave();

    const conPendientes = new window.Event('beforeunload', { cancelable: true });
    window.dispatchEvent(conPendientes);
    expect(conPendientes.defaultPrevented).toBe(true);

    await flushAutosave();

    const yaGuardado = new window.Event('beforeunload', { cancelable: true });
    window.dispatchEvent(yaGuardado);
    expect(yaGuardado.defaultPrevented).toBe(false);
  });
});
