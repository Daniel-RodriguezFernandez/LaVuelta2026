# xml2kml.py
# -*- coding: utf-8 -*-
"""
Genera el archivo etapa.kml (planimetría de la etapa) a partir de etapaEsquema.xml

- Lee el árbol DOM con xml.etree.ElementTree
- Obtiene los datos mediante expresiones XPath
- Marca en rojo salida y meta, en verde los puertos de montaña,
  en azul los sprints intermedios y en amarillo los puntos anónimos

@author: Daniel Rodríguez Fernández. Universidad de Oviedo
"""

import xml.etree.ElementTree as ET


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

    def coordenadas(self, elemento):
        """
        Coordenadas KML (longitud,latitud,altitud) del <coordenadas> hijo del elemento
        """
        return ','.join(self.texto('uo:coordenadas/uo:' + eje, elemento)
                        for eje in ('longitud', 'latitud', 'altitud'))

    def puntos(self):
        """
        Lista de puntos (nombre, tipo, coordenadas, km) en el orden del recorrido
        """
        salida = ('Salida: ' + self.texto('uo:lugar_salida'), 'salida',
                  self.coordenadas(self.raiz.find('uo:salida', self.NS)), '0')
        meta = ('Meta: ' + self.texto('uo:lugar_meta'), 'meta',
                self.coordenadas(self.raiz.find('uo:meta', self.NS)),
                self.texto('uo:longitud'))
        hitos = [(hito.get('nombre'), hito.get('tipo'), self.coordenadas(hito),
                  self.texto('uo:distancia_salida', hito))
                 for hito in self.raiz.findall('uo:hitos/uo:hito', self.NS)]
        return [salida] + hitos + [meta]


class Kml(object):
    """
    Genera archivos KML con estilos, puntos y líneas
    """

    def __init__(self, nombre):
        """
        Crea el elemento raíz, el espacio de nombres y el documento
        """
        self.raiz = ET.Element('kml', xmlns='http://www.opengis.net/kml/2.2')
        self.doc = ET.SubElement(self.raiz, 'Document')
        ET.SubElement(self.doc, 'name').text = nombre

    def addEstilo(self, idEstilo, tipo, color, tamano):
        """
        Añade un estilo reutilizable: tipo 'IconStyle' (tamaño = escala)
        o 'LineStyle' (tamaño = ancho). Color en formato aabbggrr
        """
        estilo = ET.SubElement(ET.SubElement(self.doc, 'Style', id=idEstilo), tipo)
        ET.SubElement(estilo, 'color').text = color
        ET.SubElement(estilo, 'scale' if tipo == 'IconStyle' else 'width').text = str(tamano)

    def addPlacemark(self, nombre, descripcion, coordenadas, idEstilo):
        """
        Añade un <Placemark> con un punto; sin nombre se muestra sin etiqueta
        """
        pm = ET.SubElement(self.doc, 'Placemark')
        if nombre:
            ET.SubElement(pm, 'name').text = nombre
        ET.SubElement(pm, 'description').text = descripcion
        ET.SubElement(pm, 'styleUrl').text = '#' + idEstilo
        punto = ET.SubElement(pm, 'Point')
        ET.SubElement(punto, 'coordinates').text = coordenadas
        ET.SubElement(punto, 'altitudeMode').text = 'clampToGround'

    def addLineString(self, nombre, listaCoordenadas, idEstilo):
        """
        Añade un <Placemark> con una línea <LineString>
        """
        pm = ET.SubElement(self.doc, 'Placemark')
        ET.SubElement(pm, 'name').text = nombre
        ET.SubElement(pm, 'styleUrl').text = '#' + idEstilo
        ls = ET.SubElement(pm, 'LineString')
        ET.SubElement(ls, 'tessellate').text = '1'
        ET.SubElement(ls, 'coordinates').text = '\n'.join(listaCoordenadas)
        ET.SubElement(ls, 'altitudeMode').text = 'clampToGround'

    def escribir(self, nombreArchivoKML):
        """
        Escribe el archivo KML con declaración, codificación e indentación
        """
        arbol = ET.ElementTree(self.raiz)
        ET.indent(arbol)
        arbol.write(nombreArchivoKML, encoding='utf-8', xml_declaration=True)


class Planimetria(object):
    """
    Construye la planimetría KML de una etapa a partir de sus datos
    """
    # Estilos de icono: id -> (color aabbggrr, escala)
    ESTILOS = {
        'estiloSalidaMeta': ('ff0000ff', 1.4),  # rojo
        'estiloPuerto':     ('ff00ff00', 1.2),  # verde
        'estiloSprint':     ('ffff0000', 1.2),  # azul
        'estiloAnonimo':    ('ff00ffff', 0.5),  # amarillo
    }

    def __init__(self, lector):
        self.lector = lector

    @staticmethod
    def estiloDe(tipo):
        """
        Identificador del estilo según el tipo de punto
        """
        if tipo in ('salida', 'meta'):
            return 'estiloSalidaMeta'
        if tipo.startswith('puerto'):
            return 'estiloPuerto'
        if tipo == 'sprint_intermedio':
            return 'estiloSprint'
        return 'estiloAnonimo'

    def generar(self, nombreArchivoKML):
        """
        Genera y escribe el archivo KML: estilos, recorrido y un marcador por punto
        """
        kml = Kml(self.lector.texto('uo:nombre'))
        for idEstilo, (color, escala) in self.ESTILOS.items():
            kml.addEstilo(idEstilo, 'IconStyle', color, escala)
        kml.addEstilo('estiloRuta', 'LineStyle', 'ff0000ff', 4)  # línea roja

        puntos = self.lector.puntos()
        kml.addLineString('Recorrido', [p[2] for p in puntos], 'estiloRuta')
        for nombre, tipo, coords, km in puntos:
            descripcion = 'Km {} - Altitud {} m'.format(km, coords.split(',')[2])
            kml.addPlacemark(nombre, descripcion, coords, self.estiloDe(tipo))

        kml.escribir(nombreArchivoKML)


if __name__ == '__main__':
    print(__doc__)
    Planimetria(LectorEtapa('etapaEsquema.xml')).generar('etapa.kml')
    print('Creado el archivo: etapa.kml')
