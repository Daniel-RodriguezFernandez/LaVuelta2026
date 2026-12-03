
<?php
//Declarar el uso estricto de tipos
declare(strict_types=1);
//Cargar controladorClasificaciones.php
require_once 'controladorAdmin.php';
//Crear instancia de la clase ControladorClasificaciones
$controlador = new ControladorAdmin();
//Invocar al metodo para obtener el contenido completo que se incorpora a <main> de Clasificaciones
$contenidoMain = $controlador->obtenerContenidoMain();
?>

<!DOCTYPE HTML>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>LaVuelta2026: Administración</title>

    <!-- AÑADIR 
          metadatos author y description del proyecto 
    <meta name="author" content="AÑADIR REALES">
    <meta name="description" content="AÑADIR METADATOS REALES"> -->
    
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- COMPROBAR 
          ENLACES -->
    <link rel="icon" href="../multimedia/favicon.ico">
    <link rel="stylesheet" type="text/css" href="../estilo/estilo.css">
    <link rel="stylesheet" type="text/css" href="../estilo/layout.css">

    <script src="../js/buscador.js" defer></script>
    <script src="../js/menu.js" defer></script>
</head>

<body>

<header>
    
     <!-- COPIAR EL HEADER DEL PROYECTO 

      ACTUALIZAR LOS ENLACES TENIENDO EN CUENTA LA UBICACIÓN DE admin.php
        href="../index.html" -- Inicio 
        href="../ciclista.html" -- Ciclista
        href="../equipo.html"  -- Equipo
        href="../etapa.html" -- Etapa
        href="../meteorologia.html" -- Meteorología
        href="../clasificaciones.php" -- Clasificaciones
        href="../juegos.html" -- Juegos
        href="../ayuda.html" -- Ayuda
      
      -->
    
</header>

<nav aria-label="migas">
    <!-- COPIAR LAS MIGAS DEL PROYECTO 
     
    ACTUALIZAR EL ENLACE A LA PÁGINA PRINCIPAL 
        href="../index.html" 
    AÑADIR "Admin"         
    -->
    

</nav>
<div>
    <!--AÑADIR el contenedor anónimo Herramientas
    que contiene Buscador y Admin 
    
    AJUSTAR la ruta de los enlaces  
    INCORPORAR aria-current="page" en el enlace Admin-->

</div>

<main>
    <!--Muestra el resultado obtenido de la invocación del método obtenerContenidoMain() de la Clase ControladorClasificaciones-->
    
</main>

<footer>
    <!-- COPIAR EL FOOTER DEL PROYECTO 
    
    -->   
</footer>

</body>
</html>
