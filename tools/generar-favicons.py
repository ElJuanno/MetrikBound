#!/usr/bin/env python3
"""
Genera los PNG de la marca a partir de la misma geometria del SVG.

Por que un script y no una exportacion: el entorno no tiene ImageMagick ni
GD, y pasar el base64 a mano desde el navegador es fragil (un caracter mal
copiado y el chunk IDAT queda con el CRC roto, que es exactamente lo que
paso). Aqui la geometria es la fuente y los PNG se pueden regenerar en
cualquier momento y en cualquier tamano.

    python tools/generar-favicons.py

Las coordenadas son las de public/images/logo-metrikbound.svg, en su lienzo
de 128x128. Si el SVG cambia, hay que actualizarlas aqui.
"""

import struct
import zlib

LIENZO = 128.0

BLANCO = (255, 255, 255)
GRIS = (203, 213, 225)      # #cbd5e1
ACENTO = (47, 111, 235)     # #2f6feb

# (x, y, ancho, alto, radio, relleno, color_borde, grosor_borde)
FIGURAS = [
    (18, 14, 48, 30, 10, GRIS, None, 0),
    (76, 14, 34, 52, 10, GRIS, None, 0),
    (30, 62, 56, 40, 10, ACENTO, None, 0),
    (22, 54, 72, 56, 10, None, ACENTO, 4),
    (17, 49, 10, 10, 2.5, BLANCO, ACENTO, 4),
    (89, 49, 10, 10, 2.5, BLANCO, ACENTO, 4),
    (17, 105, 10, 10, 2.5, BLANCO, ACENTO, 4),
    (89, 105, 10, 10, 2.5, BLANCO, ACENTO, 4),
]


def distancia_rect_redondeado(px, py, x, y, w, h, r):
    """Distancia con signo al borde: negativa dentro, positiva fuera."""
    cx, cy = x + w / 2.0, y + h / 2.0
    dx = abs(px - cx) - (w / 2.0 - r)
    dy = abs(py - cy) - (h / 2.0 - r)
    fuera = ((max(dx, 0.0) ** 2 + max(dy, 0.0) ** 2) ** 0.5)

    return fuera + min(max(dx, dy), 0.0) - r


def mezclar(fondo, frente, alfa):
    return tuple(int(round(f * (1 - alfa) + c * alfa)) for f, c in zip(fondo, frente))


def render(lado, margen_recorte=0.0, fondo=BLANCO, supermuestreo=4):
    """Dibuja la marca. margen_recorte acerca el encuadre en unidades del SVG."""
    visible = LIENZO - margen_recorte * 2
    escala = visible / (lado * supermuestreo)
    grande = lado * supermuestreo

    # Acumulador a resolucion alta, luego se promedia: asi hay antialias sin
    # depender de ninguna libreria de dibujo.
    filas = []

    for gy in range(grande):
        fila = []
        for gx in range(grande):
            px = margen_recorte + (gx + 0.5) * escala
            py = margen_recorte + (gy + 0.5) * escala
            color = fondo

            for x, y, w, h, r, relleno, borde, grosor in FIGURAS:
                d = distancia_rect_redondeado(px, py, x, y, w, h, r)

                if relleno is not None and d < 0:
                    color = relleno

                if borde is not None and abs(d) < grosor / 2.0:
                    color = borde

            fila.append(color)
        filas.append(fila)

    # Promedio de cada bloque de supermuestreo x supermuestreo
    salida = []
    for y in range(lado):
        fila = []
        for x in range(lado):
            r = g = b = 0
            for sy in range(supermuestreo):
                for sx in range(supermuestreo):
                    c = filas[y * supermuestreo + sy][x * supermuestreo + sx]
                    r += c[0]
                    g += c[1]
                    b += c[2]
            n = supermuestreo * supermuestreo
            fila.append((r // n, g // n, b // n))
        salida.append(fila)

    return salida


def escribir_png(ruta, pixeles):
    lado = len(pixeles)
    crudo = b''

    for fila in pixeles:
        crudo += b'\x00'  # filtro None por scanline
        for r, g, b in fila:
            crudo += bytes((r, g, b))

    def chunk(tipo, datos):
        return (struct.pack('>I', len(datos)) + tipo + datos
                + struct.pack('>I', zlib.crc32(tipo + datos) & 0xffffffff))

    png = b'\x89PNG\r\n\x1a\n'
    png += chunk(b'IHDR', struct.pack('>IIBBBBB', lado, lado, 8, 2, 0, 0, 0))
    png += chunk(b'IDAT', zlib.compress(crudo, 9))
    png += chunk(b'IEND', b'')

    with open(ruta, 'wb') as f:
        f.write(png)

    return len(png)


if __name__ == '__main__':
    salidas = [
        ('public/images/favicon-16.png', 16, 13.0),
        ('public/images/favicon-32.png', 32, 13.0),
        # El de iOS lleva aire alrededor: el sistema le pone esquinas redondeadas
        ('public/images/apple-touch-icon.png', 180, -14.0),
    ]

    for ruta, lado, recorte in salidas:
        n = escribir_png(ruta, render(lado, recorte))
        print('%-40s %dx%d  %d bytes' % (ruta, lado, lado, n))
