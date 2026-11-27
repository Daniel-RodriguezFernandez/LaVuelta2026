"use strict";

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

    this.actualizarTitulo();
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
}

const etapa = new Etapa();
