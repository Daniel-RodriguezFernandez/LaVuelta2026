"use strict";

class Noticias {
  #busqueda;
  #url;
  #noticias = [];

  constructor(busqueda) {
    this.#busqueda = busqueda;
    this.#url = "https://api.thenewsapi.com/v1/news/all";
  }

  buscar() {
    const API_KEY = "qDnjTYhToAP2olzqPdQ9nUYarQPx3cxvbG0lXEfI";
    const parametros = new URLSearchParams({
      api_token: API_KEY,
      search: this.#busqueda,
      search_fields: "title,description,keywords",
      language: "es",
      sort: "relevance_score",
    });

    return fetch(`${this.#url}?${parametros}`).then((respuesta) => {
      if (!respuesta.ok) {
        throw new Error(`Error ${respuesta.status} al consultar TheNewsAPI`);
      }
      return respuesta.json();
    });
  }

  procesarInformacion(json) {
    this.#noticias = json.data.map((noticia) => ({
      titular: noticia.title,
      entradilla: noticia.description || noticia.snippet,
      enlace: noticia.url,
      fuente: noticia.source,
    }));
  }

  mostrarNoticias() {
    const seccion = $("<section>");
    seccion.append($("<h2>").text("Noticias"));

    if (this.#noticias.length === 0) {
      seccion.append($("<p>").text("No se han encontrado noticias."));
    }

    for (const noticia of this.#noticias) {
      seccion.append($("<h3>").text(noticia.titular));
      seccion.append($("<p>").text(noticia.entradilla));
      seccion.append(
        $("<a>")
          .attr({
            href: noticia.enlace,
            title: `Leer la noticia completa en ${noticia.fuente}`,
          })
          .text(`Leer en ${noticia.fuente}`),
      );
    }

    $("main").append(seccion);
  }

  mostrarError() {
    const seccion = $("<section>");
    seccion.append($("<h2>").text("Noticias"));
    seccion.append($("<p>").text("No se han podido obtener las noticias."));
    $("main").append(seccion);
  }
}

const noticias = new Noticias('"Vuelta a España" + 2026 + ciclismo');
noticias
  .buscar()
  .then((json) => {
    noticias.procesarInformacion(json);
    noticias.mostrarNoticias();
  })
  .catch(() => noticias.mostrarError());
