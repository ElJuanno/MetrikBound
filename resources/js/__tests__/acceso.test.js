import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('../bootstrap', () => ({}));

const { iniciarVerContrasena, iniciarEnvio } = await import('../app.js');

beforeEach(() => {
  document.body.innerHTML = '';
});

describe('mostrar u ocultar la contraseña', () => {
  const montar = () => {
    document.body.innerHTML = `
      <input id="password" type="password">
      <button type="button" data-ver-contrasena="password" aria-pressed="false" aria-label="Mostrar contraseña" hidden></button>`;
    return [document.getElementById('password'), document.querySelector('[data-ver-contrasena]')];
  };

  it('destapa el boton: sin JS no haria nada, asi que llega oculto', () => {
    const [, boton] = montar();
    iniciarVerContrasena(document);
    expect(boton.hidden).toBe(false);
  });

  it('alterna el tipo y lo anuncia', () => {
    const [campo, boton] = montar();
    iniciarVerContrasena(document);

    boton.click();
    expect(campo.type).toBe('text');
    expect(boton.getAttribute('aria-pressed')).toBe('true');
    expect(boton.getAttribute('aria-label')).toBe('Ocultar contraseña');

    boton.click();
    expect(campo.type).toBe('password');
    expect(boton.getAttribute('aria-label')).toBe('Mostrar contraseña');
  });
});

describe('enviar una sola vez', () => {
  const montar = () => {
    document.body.innerHTML = `
      <form data-envio><button type="submit" data-enviando="Creando…">Crear cuenta</button></form>`;
    return [document.querySelector('form'), document.querySelector('button')];
  };

  it('bloquea el boton y dice que esta pasando', () => {
    const [form, boton] = montar();
    iniciarEnvio(document, window);

    form.dispatchEvent(new Event('submit', { cancelable: true }));

    expect(boton.disabled).toBe(true);
    expect(boton.getAttribute('aria-busy')).toBe('true');
    expect(boton.textContent).toBe('Creando…');
  });

  it('al volver atras desde la cache el boton vuelve a su estado', () => {
    const [form, boton] = montar();
    iniciarEnvio(document, window);
    form.dispatchEvent(new Event('submit', { cancelable: true }));

    window.dispatchEvent(new Event('pageshow'));

    expect(boton.disabled).toBe(false);
    expect(boton.hasAttribute('aria-busy')).toBe(false);
    expect(boton.textContent).toBe('Crear cuenta');
  });
});
