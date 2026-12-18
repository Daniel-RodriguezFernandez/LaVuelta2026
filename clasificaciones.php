<?php
// Declarar el uso estricto de tipos
declare(strict_types=1);
// Cargar controladorClasificaciones.php
require_once 'php/controladorClasificaciones.php';
// Crear instancia de la clase ControladorClasificaciones
$controlador = new ControladorClasificaciones();
// Invocar al método para obtener el contenido que se incorpora a <main> de Clasificaciones
$contenidoMain = $controlador->obtenerContenidoMain();
?>
<!DOCTYPE html>

<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <title>LaVuelta2026: Clasificaciones</title>
    <meta name="author" content="Daniel Rodríguez Fernández" />
    <meta
      name="description"
      content="Documento clasificaciones del proyecto LaVuelta2026"
    />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <link rel="stylesheet" type="text/css" href="estilo/estilo.css" />
    <link rel="stylesheet" type="text/css" href="estilo/layout.css" />
    <link rel="icon" type="image/x-icon" href="multimedia/favicon.ico" />

    <script src="js/menu.js" defer></script>
    <script src="js/buscador.js" defer></script>
  </head>

  <body>
    <header>
      <h1>
        <a href="index.html" title="Página de inicio de LaVuelta2026"
          >LaVuelta2026</a
        >
      </h1>
      <button
        type="button"
        aria-label="Abrir menú de navegación"
        aria-expanded="false"
      >
        ☰
      </button>
      <nav>
        <a href="index.html" title="Página de inicio de LaVuelta2026">Inicio</a>
        <a
          href="ciclista.html"
          title="Información sobre un ciclista de LaVuelta2026"
          >Ciclista</a
        >
        <a
          href="equipo.html"
          title="Información sobre un equipo de LaVuelta2026"
          >Equipo</a
        >
        <a href="etapa.html" title="Información sobre una etapa de LaVuelta2026"
          >Etapa</a
        >
        <a
          href="meteorologia.html"
          title="Previsión meteorológica de LaVuelta2026"
          >Meteorología</a
        >
        <a
          href="clasificaciones.php"
          aria-current="page"
          title="Clasificaciones de LaVuelta2026"
          >Clasificaciones</a
        >
        <a href="juegos.html" title="Juegos sobre LaVuelta2026">Juegos</a>
        <a
          href="ayuda.html"
          title="Ayuda sobre el uso del sitio web LaVuelta2026"
          >Ayuda</a
        >
      </nav>
    </header>
    <nav aria-label="migas">
      <ol>
        <li>
          <a href="index.html" title="Página de inicio de LaVuelta2026"
            >Inicio</a
          >
        </li>
        <li>&gt;&gt;</li>
        <li>Clasificaciones</li>
      </ol>
    </nav>
    <!-- Herramientas -->
    <nav aria-label="Herramientas">
      <search aria-label="Buscador">
        <label for="busqueda"
          ><img src="multimedia/buscador.png" alt="icono lupa" width="16" height="16"
        /></label>
        <input
          type="search"
          id="busqueda"
          aria-label="Buscar"
          placeholder="Buscar..."
        />
      </search>
      <a href="php/admin.php" title="Ir a la página de administración"
        ><img src="multimedia/admin.png" alt="icono admin" width="16" height="16" />Admin</a
      >
    </nav>
    <main>
      <?= $contenidoMain ?>
    </main>

    <footer>
      <p>Daniel Rodríguez Fernández</p>
      <address>
        <a href="mailto:UO293655@uniovi.es">UO293655@uniovi.es</a>
      </address>
    </footer>
  </body>
</html>
