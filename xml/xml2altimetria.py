# xml2altimetria.py
# -*- coding: utf-8 -*-
"""
Genera el archivo altimetria.svg (perfil altimétrico de la etapa) a partir de etapaEsquema.xml

- Lee el árbol DOM con xml.etree.ElementTree
- Obtiene los datos mediante expresiones XPath
- Dibuja la altimetría a semejanza del libro de ruta de la Vuelta:
    * perfil como polilínea cerrada rellena de rojo
    * escala horizontal en km y escala vertical en metros
    * nombres en vertical de la salida, la meta y los hitos con nombre
    * iconos circulares con la letra de cada hito (S, M, puertos, SP, B)
    * desnivel positivo de la etapa al pie

@author: Daniel Rodríguez Fernández. Universidad de Oviedo
"""

import math
import xml.etree.ElementTree as ET


def formatoKm(valor):
    """
    Punto kilométrico con coma decimal y sin ',0' (155,4 · 136)
    """
    return '{:g}'.format(round(valor, 1)).replace('.', ',')


def formatoMetros(valor):
    """
    Altitud o desnivel con punto de millares (1.348)
    """
    return '{:,.0f}'.format(valor).replace(',', '.')


class LectorEtapa(object):
    """
    Lee el archivo XML de la etapa y extrae sus datos con expresiones XPath
    """
    NS = {'uo': 'http://www.uniovi.es'}

    def __init__(self, nombreArchivoXML):
        """
        Construye el árbol DOM en memoria a partir del archivo XML
        """
        try:
            self.raiz = ET.parse(nombreArchivoXML).getroot()
        except (IOError, ET.ParseError) as e:
            raise SystemExit('Error leyendo {}: {}'.format(nombreArchivoXML, e))

    def texto(self, expresion, elemento=None):
        """
        Contenido textual del nodo seleccionado por la expresión XPath
        """
        if elemento is None:
            elemento = self.raiz
        return elemento.findtext(expresion, namespaces=self.NS).strip()

    def titulo(self):
        return 'Etapa {}. {}'.format(self.raiz.get('numero'), self.texto('uo:nombre'))

    def desnivel(self):
        return float(self.texto('uo:desnivel'))

    def puntos(self):
        """
        Lista de puntos (km, altitud, nombre, iconos) ordenada por distancia.
        Los puntos anónimos no tienen nombre ni iconos; un hito bonificado
        lleva además el icono 'bonificacion'
        """
        puntos = [(0.0, float(self.texto('uo:salida/uo:coordenadas/uo:altitud')),
                   self.texto('uo:lugar_salida'), ['salida']),
                  (float(self.texto('uo:longitud')),
                   float(self.texto('uo:meta/uo:coordenadas/uo:altitud')),
                   self.texto('uo:lugar_meta'), ['meta'])]
        for hito in self.raiz.findall('uo:hitos/uo:hito', self.NS):
            iconos = [] if hito.get('tipo') == 'punto_anonimo' else [hito.get('tipo')]
            if hito.get('bonificado') == 'true':
                iconos.append('bonificacion')
            puntos.append((float(self.texto('uo:distancia_salida', hito)),
                           float(self.texto('uo:coordenadas/uo:altitud', hito)),
                           hito.get('nombre'), iconos))
        return sorted(puntos, key=lambda p: p[0])


class Svg(object):
    """
    Genera archivos SVG con rectángulos, líneas, polígonos, círculos y textos
    """
    FUENTE = "'Arial Narrow', 'Roboto Condensed', Arial, Helvetica, sans-serif"

    def __init__(self, ancho, alto, titulo):
        """
        Crea el elemento raíz con el espacio de nombres, el título y un fondo blanco
        """
        self.raiz = ET.Element('svg', xmlns='http://www.w3.org/2000/svg', version='1.1',
                               width=str(ancho), height=str(alto),
                               viewBox='0 0 {} {}'.format(ancho, alto))
        ET.SubElement(self.raiz, 'title').text = titulo
        ET.SubElement(self.raiz, 'rect', width=str(ancho), height=str(alto), fill='#ffffff')

    @staticmethod
    def num(valor):
        """
        Número con dos decimales como máximo
        """
        return '{:.2f}'.format(valor).rstrip('0').rstrip('.')

    def addPoligono(self, puntos, relleno):
        ET.SubElement(self.raiz, 'polygon', fill=relleno, points=' '.join(
            '{},{}'.format(self.num(x), self.num(y)) for x, y in puntos))

    def addLinea(self, x1, y1, x2, y2, ancho=1, opacidad=1):
        ET.SubElement(self.raiz, 'line', x1=self.num(x1), y1=self.num(y1),
                      x2=self.num(x2), y2=self.num(y2), stroke='#222222',
                      **{'stroke-width': str(ancho), 'stroke-opacity': str(opacidad)})

    def addCirculo(self, cx, cy, r, relleno):
        ET.SubElement(self.raiz, 'circle', cx=self.num(cx), cy=self.num(cy), r=str(r),
                      fill=relleno)

    def addTexto(self, x, y, texto, tamano, color='#1a1a1a', anclaje='start',
                 negrita=False, rotacion=0):
        """
        Añade un texto, opcionalmente en negrita y girado sobre su punto de anclaje
        """
        t = ET.SubElement(self.raiz, 'text', x=self.num(x), y=self.num(y), fill=color,
                          **{'font-family': self.FUENTE, 'font-size': str(tamano),
                             'text-anchor': anclaje})
        if negrita:
            t.set('font-weight', 'bold')
        if rotacion:
            t.set('transform', 'rotate({} {} {})'.format(rotacion, self.num(x), self.num(y)))
        t.text = texto

    def escribir(self, nombreArchivoSVG):
        """
        Escribe el archivo SVG con declaración, codificación e indentación
        """
        arbol = ET.ElementTree(self.raiz)
        ET.indent(arbol)
        arbol.write(nombreArchivoSVG, encoding='utf-8', xml_declaration=True)


class Altimetria(object):
    """
    Construye la altimetría SVG de una etapa a partir de sus datos
    """
    ANCHO, ALTO = 1450, 820
    X0, X1 = 175, 1355          # extremos horizontales del perfil (km 0 y meta)
    Y_ARRIBA, Y0 = 420, 655     # altitud máxima de la escala y eje de distancias
    Y_ICONO = 372               # centro del primer icono
    RADIO = 18
    PASO_ALTITUD = 200
    ROJO = '#e8432e'
    # Iconos: tipo -> (letra, color)
    ICONOS = {
        'salida':              ('S', '#5bc2e7'),
        'meta':                ('M', ROJO),
        'puerto_especial':     ('E', '#c27ab8'),
        'puerto_1a_categoria': ('1', '#c27ab8'),
        'puerto_2a_categoria': ('2', '#c27ab8'),
        'puerto_3a_categoria': ('3', '#c27ab8'),
        'sprint_intermedio':   ('SP', '#a6bc6a'),
        'bonificacion':        ('B', '#a6bc6a'),
    }

    def __init__(self, lector):
        """
        Lee los puntos y calcula la escala: la altitud máxima se redondea al paso
        """
        self.lector = lector
        self.puntos = lector.puntos()
        self.kmMax = self.puntos[-1][0]
        altitudMaxima = max(p[1] for p in self.puntos)
        self.altMax = max(self.PASO_ALTITUD,
                          math.ceil(altitudMaxima / self.PASO_ALTITUD) * self.PASO_ALTITUD)

    def x(self, km):
        return self.X0 + km * (self.X1 - self.X0) / self.kmMax

    def y(self, altitud):
        return self.Y0 - altitud * (self.Y0 - self.Y_ARRIBA) / self.altMax

    def generar(self, nombreArchivoSVG):
        """
        Genera y escribe el archivo SVG de la etapa
        """
        svg = Svg(self.ANCHO, self.ALTO, self.lector.titulo())
        self.addPerfil(svg)
        self.addEscalas(svg)
        for km, altitud, nombre, iconos in self.puntos:
            if nombre:
                self.addPuntoRotulado(svg, km, altitud, nombre, iconos)
        svg.addTexto(self.ANCHO / 2, 770, 'Desnivel positivo: {} m'.format(
            formatoMetros(self.lector.desnivel())), 26, anclaje='middle', negrita=True)
        svg.escribir(nombreArchivoSVG)

    def addPerfil(self, svg):
        """
        Polilínea cerrada rellena de rojo sólido bajo el perfil
        """
        contorno = [(self.x(km), self.y(alt)) for km, alt, _, _ in self.puntos]
        svg.addPoligono(contorno + [(self.X1, self.Y0), (self.X0, self.Y0)], self.ROJO)

    def addEscalas(self, svg):
        """
        Escala vertical en metros con líneas de referencia y eje de distancias
        """
        for altitud in range(0, self.altMax + 1, self.PASO_ALTITUD):
            y = self.y(altitud)
            svg.addLinea(self.X0 - 6, y, self.X1, y, 0.8, 0.22)
            svg.addTexto(self.X0 - 10, y + 4, str(altitud), 12, anclaje='end')
        svg.addLinea(self.X0, self.Y0, self.X0, self.Y_ARRIBA, 1.2)
        svg.addLinea(self.X0, self.Y0, self.X1, self.Y0, 1.5)
        svg.addTexto(self.X1 + 22, self.Y0 + 22, 'km', 14, negrita=True)

    def addPuntoRotulado(self, svg, km, altitud, nombre, iconos):
        """
        Guía hasta el eje, km, iconos apilados y nombre vertical con la altitud
        """
        x = self.x(km)
        svg.addLinea(x, self.Y_ICONO + self.RADIO + 6, x, self.Y0)
        svg.addLinea(x, self.Y0, x, self.Y0 + 6, 1.5)
        svg.addTexto(x, self.Y0 + 22, formatoKm(km), 14, anclaje='middle', negrita=True)

        cy = self.Y_ICONO
        for tipo in iconos:
            letra, color = self.ICONOS[tipo]
            svg.addCirculo(x, cy, self.RADIO, color)
            svg.addTexto(x, cy + 6, letra, 18 if len(letra) == 1 else 15, '#ffffff',
                         anclaje='middle', negrita=True)
            cy -= 2 * self.RADIO + 8

        altura = formatoMetros(altitud)
        if iconos and iconos[0] in ('salida', 'meta'):
            # nombre grande junto al perfil: salida a la izquierda, meta a la derecha
            svg.addTexto(x + (-58 if km == 0 else 42), self.Y0,
                         '{} / {} m'.format(nombre.upper(), altura), 26,
                         negrita=True, rotacion=-90)
        else:
            svg.addTexto(x - 4, cy + self.RADIO, '{} / {} m'.format(nombre, altura), 17,
                         negrita=True, rotacion=-90)
    


if __name__ == '__main__':
    print(__doc__)
    Altimetria(LectorEtapa('etapaEsquema.xml')).generar('altimetria.svg')
    print('Creado el archivo: altimetria.svg')
