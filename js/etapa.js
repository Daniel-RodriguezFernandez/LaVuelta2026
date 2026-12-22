"use strict";

class CargadorKML {
  #ruta_kml;
  #xml;
  #puntos_kml;
  #salida;

  constructor(ruta_kml) {
    this.#ruta_kml = ruta_kml;
    this.#puntos_kml = [];
    this.#salida = null;
  }

  leerArchivoKML() {
    fetch(this.#ruta_kml)
      .then((respuesta) => {
        if (!respuesta.ok) {
          throw new Error(`HTTP ${respuesta.status}`);
        }
        return respuesta.text();
      })
      .then((texto) => {
        this.#xml = texto;
        this.procesarArchivoKML();
        this.insertarCapaKML();
      })
      .catch((error) =>
        alert(
          `No se ha podido cargar el archivo ${this.#ruta_kml}: ${error.message}`,
        ),
      );
  }

  procesarArchivoKML() {
    const documento = $($.parseXML(this.#xml));

    // Coordenadas KML: "longitud,latitud,altitud" separadas por espacios
    const aLatLng = (texto) => {
      const [longitud, latitud] = texto.split(",").map(Number);
      return [latitud, longitud];
    };

    this.#puntos_kml = documento
      .find("LineString > coordinates")
      .text()
      .trim()
      .split(/\s+/)
      .map(aLatLng);

    const placemarkSalida = documento
      .find("Placemark")
      .filter((_, placemark) =>
        $(placemark).children("name").text().trim().startsWith("Salida"),
      );
    const coordenadasSalida = placemarkSalida
      .find("Point > coordinates")
      .text()
      .trim();

    this.#salida = coordenadasSalida
      ? aLatLng(coordenadasSalida)
      : this.#puntos_kml[0];
  }

  insertarCapaKML() {
    const seccion = $(document.createElement("section"));
    seccion.append($(document.createElement("h3")).text("Mapa dinámico"));
    const contenedor = $(document.createElement("div"));
    seccion.append(contenedor);
    $("main > section").last().after(seccion);

    const mapa = L.map(contenedor.get(0));
    L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
      maxZoom: 19,
      attribution:
        '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(mapa);

    const recorrido = L.polyline(this.#puntos_kml, {
      color: "#e8432e",
      weight: 4,
    }).addTo(mapa);

    L.marker(this.#salida, { title: "Salida", alt: "Salida de la etapa" })
      .addTo(mapa)
      .bindPopup("Salida de la etapa");

    // Centrar en la salida con un zoom que muestre todo el recorrido:
    // se amplían los límites con los puntos simétricos respecto a la salida.
    const [latSalida, lngSalida] = this.#salida;
    const limites = recorrido.getBounds();
    const noreste = limites.getNorthEast();
    const suroeste = limites.getSouthWest();
    limites.extend([
      [2 * latSalida - noreste.lat, 2 * lngSalida - noreste.lng],
      [2 * latSalida - suroeste.lat, 2 * lngSalida - suroeste.lng],
    ]);
    mapa.setView(this.#salida, mapa.getBoundsZoom(limites));
  }
}

class Etapa {
  #xml;
  #documento;

  constructor() {
    const input = document.querySelector("main input[type='file']");
    input.addEventListener("change", (evento) =>
      this.cargarArchivo(evento.target.files),
    );
  }

  cargarArchivo(files) {
    const archivo = files[0];
    if (!archivo) return;

    if (!/\.xml$/i.test(archivo.name)) {
      alert("El archivo seleccionado no es un archivo XML.");
      return;
    }

    const lector = new FileReader();
    lector.onload = () => {
      this.#xml = lector.result;
      this.procesarXML();
    };
    lector.onerror = () => alert("No se ha podido leer el archivo.");
    lector.readAsText(archivo);
  }

  procesarXML() {
    try {
      this.#documento = $($.parseXML(this.#xml));
    } catch {
      alert("El archivo seleccionado no contiene un XML válido.");
      return;
    }

    $("main > section").remove();
    this.actualizarTitulo();
    this.generarInformacionGeneral();
    this.generarClasificaciones();
    this.generarMultimedia();
    this.generarAltimetria();

    const cargadorKML = new CargadorKML("xml/etapa.kml");
    cargadorKML.leerArchivoKML();

    this.limpiarSelector();
  }

  actualizarTitulo() {
    const etapa = this.#documento.children("etapa");
    const numero = etapa.attr("numero");
    const salida = etapa.children("lugar_salida").text().trim();
    const meta = etapa.children("lugar_meta").text().trim();
    const [año, mes, dia] = etapa.children("fecha").text().trim().split("-");

    $("main > h2").text(
      `Etapa ${numero}: ${salida} a ${meta} (${dia}/${mes}/${año})`,
    );
  }

  generarInformacionGeneral() {
    const etapa = this.#documento.children("etapa");

    const longitud = etapa.children("longitud");
    const desnivel = etapa.children("desnivel");

    const seccion = $(document.createElement("section"));
    seccion.append($(document.createElement("h3")).text("Datos"));

    const datos = $(document.createElement("ul"));
    datos.append(
      this.#crearElementoLista(
        `Longitud: ${longitud.text().trim()} ${longitud.attr("unidad")}`,
      ),
      this.#crearElementoLista(
        `Desnivel: ${desnivel.text().trim()} ${desnivel.attr("unidad")}`,
      ),
      this.#crearElementoLista(
        `Coordenadas de la salida: ${this.#formatearCoordenadas(etapa.children("salida"))}`,
      ),
      this.#crearElementoLista(
        `Coordenadas de la meta: ${this.#formatearCoordenadas(etapa.children("meta"))}`,
      ),
      this.#crearElementoLista(
        `Tiempo del ganador: ${this.#formatearTiempo(etapa.children("tiempo_ganador").text().trim())}`,
      ),
    );
    seccion.append(datos);

    seccion.append($(document.createElement("h4")).text("Referencias"));

    const referencias = $(document.createElement("ul"));
    etapa
      .children("referencias")
      .children("referencia")
      .each((i, referencia) => {
        const url = $(referencia).text().trim();
        const sitio = new URL(url).hostname.replace(/^www\./, "");
        const enlace = $(document.createElement("a"))
          .attr({ href: url, target: "_blank", rel: "noopener", title: url })
          .text(`Referencia ${i + 1} (${sitio})`);
        referencias.append($(document.createElement("li")).append(enlace));
      });
    seccion.append(referencias);

    $("main > h2").after(seccion);
  }

  generarClasificaciones() {
    const etapa = this.#documento.children("etapa");

    const seccion = $(document.createElement("section"));
    seccion.append($(document.createElement("h3")).text("Clasificaciones"));

    const clasificaciones = [
      ["clasificacion_etapa", "Clasificación de la etapa"],
      ["clasificacion_general", "Clasificación general"],
      ["clasificacion_equipos", "Clasificación general por equipos"],
    ];

    for (const [elemento, titulo] of clasificaciones) {
      seccion.append($(document.createElement("h4")).text(titulo));

      const lista = $(document.createElement("ol"));
      etapa
        .children(elemento)
        .children("clasificado")
        .toArray()
        .sort((a, b) => $(a).attr("posicion") - $(b).attr("posicion"))
        .forEach((clasificado) => {
          const nombre = $(clasificado).children("nombre").text().trim();
          const diferencia = $(clasificado)
            .children("diferencia_tiempo")
            .text()
            .trim();
          const texto = diferencia
            ? `${nombre} (+${this.#formatearTiempo(diferencia)})`
            : nombre;
          lista.append($(document.createElement("li")).text(texto));
        });
      seccion.append(lista);
    }

    $("main > section").last().after(seccion);
  }

  generarMultimedia() {
    const etapa = this.#documento.children("etapa");
    const nombre = etapa.children("nombre").text().trim();

    const seccion = $(document.createElement("section"));
    seccion.append($(document.createElement("h3")).text("Multimedia"));

    etapa
      .children("fotografias")
      .children("fotografia")
      .each((indice, fotografia) => {
        seccion.append(
          $(document.createElement("img")).attr({
            src: $(fotografia).text().trim(),
            alt: `Fotografía ${indice + 1} de la etapa ${nombre}`,
            width: 640,
            height: 480,
          }),
        );
      });

    etapa
      .children("videos")
      .children("video")
      .each((_, video) => {
        seccion.append(
          this.#crearElementoMultimedia("video", $(video).text().trim()),
        );
      });

    etapa
      .children("podcasts")
      .children("podcast")
      .each((_, podcast) => {
        seccion.append(
          this.#crearElementoMultimedia("audio", $(podcast).text().trim()),
        );
      });

    $("main > section").last().after(seccion);
  }

  generarAltimetria() {
    const nombre = this.#documento
      .children("etapa")
      .children("nombre")
      .text()
      .trim();

    const seccion = $(document.createElement("section"));
    seccion.append($(document.createElement("h3")).text("Altimetría"));
    seccion.append(
      $(document.createElement("img")).attr({
        src: "xml/altimetria.svg",
        alt: `Gráfico de altimetría de la etapa ${nombre}`,
        width: 640,
        height: 362,
      }),
    );

    $("main > section").last().after(seccion);
  }

  limpiarSelector() {
    $("main > label[for='archivoXML'], main > input[type='file']").remove();
  }

  #crearElementoMultimedia(tipo, ruta) {
    const tiposMIME = {
      mp4: "video/mp4",
      webm: "video/webm",
      ogg: "video/ogg",
      mp3: "audio/mpeg",
      wav: "audio/wav",
    };
    const extension = ruta.split(".").pop().toLowerCase();

    const fuente = $(document.createElement("source")).attr("src", ruta);
    if (tiposMIME[extension]) fuente.attr("type", tiposMIME[extension]);

    return $(document.createElement(tipo))
      .attr("controls", "")
      .append(fuente);
  }

  #crearElementoLista(texto) {
    return $(document.createElement("li")).text(texto);
  }

  #formatearCoordenadas(punto) {
    const coordenadas = punto.children("coordenadas");
    const latitud = coordenadas.children("latitud").text().trim();
    const longitud = coordenadas.children("longitud").text().trim();
    const altitud = coordenadas.children("altitud");
    return `latitud ${latitud}º, longitud ${longitud}º, altitud ${altitud.text().trim()} ${altitud.attr("unidad")}`;
  }

  #formatearTiempo(duracion) {
    // Duración en formato ISO 8601 (p. ej. PT4H34M15S)
    const partes = /^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/.exec(duracion);
    if (!partes) return duracion;
    const [, horas, minutos, segundos] = partes;
    return [
      [horas, "h"],
      [minutos, "min"],
      [segundos, "s"],
    ]
      .filter(([valor]) => Number(valor) > 0)
      .map(([valor, unidad]) => `${Number(valor)} ${unidad}`)
      .join(" ");
  }
}

const etapa = new Etapa();
