"use strict";
class Ciudad {
  #ciudad;
  #pais;
  #gentilicio;
  #poblacion;
  #coordenadas;

  constructor(ciudad, pais, gentilicio) {
    this.#ciudad = ciudad;
    this.#pais = pais;
    this.#gentilicio = gentilicio;
  }

  rellenarAtributos() {
    this.#poblacion = 27_554;
    this.#coordenadas = { latitud: 36.733333, longitud: -3.683333 };
  }

  getCiudad() {
    return this.#ciudad;
  }

  getPais() {
    return this.#pais;
  }

  getInformacionSecundaria() {
    return (
      `<ul>` +
      `<li>Población: ${this.#poblacion} habitantes.</li>` +
      `<li>Gentilicio: ${this.#gentilicio}.</li>` +
      `</ul>`
    );
  }
  escribeCoordenadas() {
    const section = document.querySelector("section");
    const coordenadas = document.createElement("p");
    coordenadas.textContent = `Coordenadas: ${this.#coordenadas.latitud}, ${this.#coordenadas.longitud}.`;
    section.appendChild(coordenadas);
  }

  getMeteorologia() {
    const API_KEY = "2fb563fd024d40a1b4749314947660ea";
    const url =
      "https://api.openweathermap.org/data/2.5/weather" +
      `?lat=${this.#coordenadas.latitud}` +
      `&lon=${this.#coordenadas.longitud}` +
      "&mode=xml&units=metric&lang=es" +
      `&appid=${API_KEY}`;

    $.ajax({
      dataType: "xml",
      url: url,
      method: "GET",
      success: (datos) => {
        this.mostrarMeteorologia(this.procesarXML(datos));
      },
      error: () => {
        $("main").append(
          $("<p>").text(
            "No se ha podido obtener la información meteorológica de OpenWeatherMap.",
          ),
        );
      },
    });
  }

  procesarXML(datos) {
    const xml = $(datos);
    const horaLocal = (utc) =>
      new Date(`${utc}Z`).toLocaleTimeString("es-ES", {
        hour: "2-digit",
        minute: "2-digit",
        timeZone: "Europe/Madrid",
      });

    return {
      temperatura: xml.find("temperature").attr("value"),
      sensacionTermica: xml.find("feels_like").attr("value"),
      humedad: xml.find("humidity").attr("value"),
      presion: xml.find("pressure").attr("value"),
      velocidadViento: xml.find("wind > speed").attr("value"),
      direccionViento: xml.find("wind > direction").attr("value"),
      codigoDireccionViento: xml.find("wind > direction").attr("code"),
      salidaSol: horaLocal(xml.find("sun").attr("rise")),
      puestaSol: horaLocal(xml.find("sun").attr("set")),
      descripcion: xml.find("weather").attr("value"),
      icono: xml.find("weather").attr("icon"),
    };
  }

  mostrarMeteorologia(meteo) {
    const hoy = new Date();
    const fecha =
      `${String(hoy.getDate()).padStart(2, "0")}/` +
      `${String(hoy.getMonth() + 1).padStart(2, "0")}/` +
      `${hoy.getFullYear()}`;

    const seccion = $("<section>");
    seccion.append($("<h3>").text(`El tiempo meteorológico hoy (${fecha})`));
    seccion.append(
      $("<img>").attr({
        src: `https://openweathermap.org/img/wn/${meteo.icono}@2x.png`,
        alt: `Icono del tiempo actual: ${meteo.descripcion}`,
        width: 100,
        height: 100,
      }),
    );

    const lista = $("<ul>");
    [
      `Temperatura: ${meteo.temperatura} ºC`,
      `Sensación térmica: ${meteo.sensacionTermica} ºC`,
      `Humedad: ${meteo.humedad} %`,
      `Presión atmosférica: ${meteo.presion} hPa`,
      `Velocidad del viento: ${meteo.velocidadViento} m/s`,
      `Dirección del viento: ${meteo.direccionViento}º (${meteo.codigoDireccionViento})`,
      `Salida del sol: ${meteo.salidaSol}`,
      `Puesta del sol: ${meteo.puestaSol}`,
    ].forEach((texto) => lista.append($("<li>").text(texto)));
    seccion.append(lista);

    $("main").append(seccion);
  }
}

const ciudad = new Ciudad("Almuñécar", "España", "sexitano");
ciudad.rellenarAtributos();

const section = document.createElement("section");

const h3 = document.createElement("h3");
h3.textContent = `${ciudad.getCiudad()}, ${ciudad.getPais()}`;
section.appendChild(h3);

section.insertAdjacentHTML("beforeend", ciudad.getInformacionSecundaria());

const h2 = document.querySelector("main > h2");
h2.insertAdjacentElement("afterend", section);

ciudad.escribeCoordenadas();
ciudad.getMeteorologia();
