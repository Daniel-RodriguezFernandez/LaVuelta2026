<?php
/*
 * Clase GestorBaseDatos - Capa de Modelo y Persistencia (LaVuelta2026)
 * 
 * Gestiona la conexión con el servidor MySQL, la creación y mantenimiento de la
 * base de datos en Tercera Forma Normal (3FN), la importación de datos desde
 * ficheros heterogéneos (SQL, CSV, JSON y XML), la extracción web mediante scraping
 * y las consultas SQL necesarias para generar las clasificaciones oficiales de LaVuelta 2026.
 *
 * v1 - Jaime Solís Martínez 
 * v2 - B. Cristina Pelayo García-Bustelo
 */

declare(strict_types=1);
require_once 'scraper.php';

class GestorBaseDatos
{
    /* URL base que contiene las clasificaciones para usar en el scraper */
    private string $urlBaseEtapa = "https://www.lavuelta.es/es/clasificaciones/etapa-";

    /* Datos de conexión con el servidor de bases de datos */
    private string $server;
    private string $username;
    private string $password;
    private string $database;

    public function __construct()
    {
        $this->server   = "localhost";
        $this->username = "DBUSERSEW";
        $this->password = "DBPSWDSEW";
        $this->database = "lavuelta2026";
    }
    
    /* Establece una conexión con el servidor de bases de datos MySQL */
    private function conectarServidor(): mysqli
    {
        try {
            return new mysqli($this->server, $this->username, $this->password);
        } catch (mysqli_sql_exception $e) {
            throw new Exception("No se pudo conectar con el servidor de base de datos: " . $e->getMessage());
        }
    }   

    /* Establece una conexión con la base de datos */
    private function conectarBaseDatos(): mysqli
    {
        try {
            $conexion = new mysqli($this->server, $this->username, $this->password, $this->database);
            $conexion->set_charset("utf8mb4"); /* Codificación de caracteres para nombres con tildes */
            return $conexion;
        } catch (mysqli_sql_exception $e) {
            throw new Exception("No se pudo conectar con la base de datos '{$this->database}': " . $e->getMessage());
        }
    }

    /* Lee y valida el contenido de un archivo .sql ubicado en la carpeta scripts-SQL */
    private function leerScriptSQL(string $nombreScript): string
    {
        $ruta = __DIR__ . "/scripts-SQL/" . $nombreScript;

        if (!file_exists($ruta)) {
            throw new Exception("No se encuentra el archivo '$ruta'.");
        }

        $contenido = file_get_contents($ruta);
        if ($contenido === false) {
            throw new Exception("No se pudo leer el contenido de '$ruta'.");
        }

        return $contenido;
    }

    /* Crea la base de datos y todas sus tablas ejecutando el script SQL inicial */
    public function crearBaseDatos(): string
    {
        $conexion = null;
        try {
            $script = $this->leerScriptSQL("crearBD-Lavuelta2026.sql");
            $conexion = $this->conectarServidor();

            /* El script contiene varias sentencias: se envían juntas y se recorren todos los resultados */
            $conexion->multi_query($script);
            do {
                if ($resultado = $conexion->store_result()) {
                    $resultado->free();
                }
            } while ($conexion->more_results() && $conexion->next_result());

            return "Base de datos '{$this->database}' creada correctamente.";
        } catch (Exception $e) {
            return "Error al crear la base de datos: " . $e->getMessage();
        } finally {
            $conexion?->close();
        }
    }

    /* Elimina por completo la base de datos (estructura y datos) ejecutando el script SQL de borrado */
    public function borrarBaseDatos(): string
    {
        $conexion = null;
        try {
            $script = $this->leerScriptSQL("borrarBD-Lavuelta2026.sql");
            $conexion = $this->conectarServidor();

            $conexion->multi_query($script);
            do {
                if ($resultado = $conexion->store_result()) {
                    $resultado->free();
                }
            } while ($conexion->more_results() && $conexion->next_result());

            return "Base de datos '{$this->database}' borrada correctamente.";
        } catch (Exception $e) {
            return "Error al borrar la base de datos: " . $e->getMessage();
        } finally {
            $conexion?->close();
        }
    }

    /* Vacía el contenido de todas las tablas ejecutando el script SQL de reinicialización */
    public function inicializarBaseDatos(): string
    {
        $conexion = null;
        try {
            $script = $this->leerScriptSQL("reinicializarBD-Lavuelta2026.sql");
            $conexion = $this->conectarServidor();

            $conexion->multi_query($script);
            do {
                if ($resultado = $conexion->store_result()) {
                    $resultado->free();
                }
            } while ($conexion->more_results() && $conexion->next_result());

            return "Base de datos '{$this->database}' reinicializada correctamente (tablas vacías).";
        } catch (Exception $e) {
            return "Error al reinicializar la base de datos: " . $e->getMessage();
        } finally {
            if ($conexion !== null) {
                /* Se reactivan las claves foráneas aunque el script haya fallado a mitad de ejecución */
                try {
                    while ($conexion->more_results()) {
                        $conexion->next_result();
                    }
                    $conexion->query("SET FOREIGN_KEY_CHECKS = 1");
                } catch (Exception $e) {
                    /* La conexión se cierra a continuación: la variable de sesión deja de existir */
                }
                $conexion->close();
            }
        }
    }

    /* Carga la información de las 21 etapas de la carrera desde el archivo en formato CSV (etapas.csv) */
    public function cargarCSV(): string
    {
        $conexion = null;
        $sentencia = null;
        $fichero = null;
        try {
            $sql = $this->leerScriptSQL("insertarEtapa.sql");

            $ruta = __DIR__ . "/etapas.csv";
            if (!file_exists($ruta)) {
                throw new Exception("No se encuentra el archivo '$ruta'.");
            }
            $fichero = fopen($ruta, "r");
            if ($fichero === false) {
                throw new Exception("No se pudo abrir el archivo '$ruta'.");
            }

            $conexion = $this->conectarBaseDatos();
            $sentencia = $conexion->prepare($sql);
            $conexion->begin_transaction();

            /* La primera línea es la cabecera (num;fecha;salida;llegada;distancia;tipo) */
            fgetcsv($fichero, null, ";", "\"", "\\");

            $insertadas = 0;
            while (($fila = fgetcsv($fichero, null, ";", "\"", "\\")) !== false) {
                if (count($fila) < 5) {
                    continue; /* Líneas vacías o incompletas */
                }

                $numEtapa   = (int) trim($fila[0]);
                $fecha      = trim($fila[1]);
                $salida     = trim($fila[2]);
                $llegada    = trim($fila[3]);
                $kilometros = (float) str_replace(",", ".", trim(str_ireplace("km", "", $fila[4])));

                $sentencia->bind_param("isssd", $numEtapa, $fecha, $salida, $llegada, $kilometros);
                $sentencia->execute();
                $insertadas++;
            }

            $conexion->commit();
            return "Se han cargado $insertadas etapas desde etapas.csv.";
        } catch (Exception $e) {
            $conexion?->rollback();
            return "Error al cargar las etapas (CSV): " . $e->getMessage();
        } finally {
            if (is_resource($fichero)) {
                fclose($fichero);
            }
            $sentencia?->close();
            $conexion?->close();
        }
    }

    /* Carga los equipos y sus corredores desde el archivo en formato JSON (lavuelta.json) */
    public function cargarJSON(): string
    {
        $conexion = null;
        $sentenciaEquipo = null;
        $sentenciaCorredor = null;
        try {
            $sqlEquipo   = $this->leerScriptSQL("insertarEquipo.sql");
            $sqlCorredor = $this->leerScriptSQL("insertarCorredor.sql");

            $ruta = __DIR__ . "/../js/lavuelta.json";
            if (!file_exists($ruta)) {
                throw new Exception("No se encuentra el archivo '$ruta'.");
            }
            $contenido = file_get_contents($ruta);
            if ($contenido === false) {
                throw new Exception("No se pudo leer el archivo '$ruta'.");
            }

            $datos = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
            if (!isset($datos["equipos"]) || !is_array($datos["equipos"])) {
                throw new Exception("El archivo lavuelta.json no contiene la lista de equipos.");
            }

            $conexion = $this->conectarBaseDatos();
            $sentenciaEquipo   = $conexion->prepare($sqlEquipo);
            $sentenciaCorredor = $conexion->prepare($sqlCorredor);
            $conexion->begin_transaction();

            $numEquipos = 0;
            $numCorredores = 0;
            foreach ($datos["equipos"] as $indice => $equipo) {
                /* El JSON no incluye identificador de equipo: se asigna de forma correlativa */
                $idEquipo  = $indice + 1;
                $codigoUci = trim($equipo["codigo_uci"]);
                $nombre    = trim($equipo["nombre"]);

                $sentenciaEquipo->bind_param("iss", $idEquipo, $codigoUci, $nombre);
                $sentenciaEquipo->execute();
                $numEquipos++;

                foreach ($equipo["corredores"] ?? [] as $corredor) {
                    $dorsal       = (int) $corredor["dorsal"];
                    $nombreCompleto = trim($corredor["nombre"] . " " . $corredor["apellidos"]);
                    $nacionalidad = trim($corredor["nacionalidad_codigo"]);

                    $sentenciaCorredor->bind_param("issi", $dorsal, $nombreCompleto, $nacionalidad, $idEquipo);
                    $sentenciaCorredor->execute();
                    $numCorredores++;
                }
            }

            $conexion->commit();
            return "Se han cargado $numEquipos equipos y $numCorredores corredores desde lavuelta.json.";
        } catch (Exception $e) {
            $conexion?->rollback();
            return "Error al cargar los equipos y corredores (JSON): " . $e->getMessage();
        } finally {
            $sentenciaEquipo?->close();
            $sentenciaCorredor?->close();
            $conexion?->close();
        }
    }

    /* Carga los abandonos de la carrera desde el archivo en formato XML (abandonos.xml) */
    public function cargarXML(): string
    {
        $conexion = null;
        $sentencia = null;
        try {
            $sql = $this->leerScriptSQL("insertarAbandono.sql");

            $ruta = __DIR__ . "/abandonos.xml";
            if (!file_exists($ruta)) {
                throw new Exception("No se encuentra el archivo '$ruta'.");
            }
            $contenido = file_get_contents($ruta);
            if ($contenido === false) {
                throw new Exception("No se pudo leer el archivo '$ruta'.");
            }

            libxml_use_internal_errors(true);
            $xml = new SimpleXMLElement($contenido);

            $conexion = $this->conectarBaseDatos();
            $sentencia = $conexion->prepare($sql);
            $conexion->begin_transaction();

            $insertados = 0;
            foreach ($xml->etapa as $etapa) {
                $numEtapa = (int) $etapa["numero"];

                foreach ($etapa->abandono as $abandono) {
                    $dorsal = (int) $abandono["dorsal"];
                    $motivo = trim((string) $abandono);

                    $sentencia->bind_param("iis", $dorsal, $numEtapa, $motivo);
                    $sentencia->execute();
                    $insertados++;
                }
            }

            $conexion->commit();
            return "Se han cargado $insertados abandonos desde abandonos.xml.";
        } catch (Exception $e) {
            $conexion?->rollback();
            return "Error al cargar los abandonos (XML): " . $e->getMessage();
        } finally {
            libxml_clear_errors();
            $sentencia?->close();
            $conexion?->close();
        }
    }

    /* Llama al scraper para obtener los corredores clasificados en una etapa concreta */
    /* Para la etapa 21 los datos se leen de etapa21.csv */
    private function descargarDatosEtapa(int $numEtapa): array
    {
        if ($numEtapa === 21) {
            /* Lee la información de la etapa 21 desde el fichero etapa21.csv y la devuelve */
            $fichero = null;
            try {
                $ruta = __DIR__ . "/etapa21.csv";
                if (!file_exists($ruta)) {
                    throw new Exception("No se encuentra el archivo '$ruta'.");
                }
                $fichero = fopen($ruta, "r");
                if ($fichero === false) {
                    throw new Exception("No se pudo abrir el archivo '$ruta'.");
                }

                /* Cabecera: Puesto;Corredor;Dorsal;Equipo;Tiempo;Diferencia;Bonificacion;Penalizacion */
                fgetcsv($fichero, null, ";", "\"", "\\");

                $corredores = [];
                while (($fila = fgetcsv($fichero, null, ";", "\"", "\\")) !== false) {
                    if (count($fila) < 8) {
                        continue;
                    }
                    $campos = array_map("trim", array_slice($fila, 0, 8));
                    $corredores[] = new Corredor(...$campos);
                }
                return $corredores;
            } catch (Exception $e) {
                throw new Exception("Error al leer la etapa 21 (etapa21.csv): " . $e->getMessage());
            } finally {
                if (is_resource($fichero)) {
                    fclose($fichero);
                }
            }
        }

        /* Procesa la información de la etapa desde ScraperVuelta y la devuelve */
        $scraper = new ScraperVuelta($this->urlBaseEtapa . $numEtapa);
        return $scraper->procesar();
    }

    /* Vacía las clasificaciones previas y carga desde la etapa 1 hasta la etapa indicada utilizando el método descargarDatosEtapa */
    public function obtenerClasificacionEtapas(int $etapa): string
    {
        /* El scraping de varias etapas puede superar el tiempo máximo de ejecución por defecto de PHP */
        set_time_limit(600);

        $conexion = null;
        $sentencia = null;
        try {
            $sqlVaciar   = $this->leerScriptSQL("vaciarClasificacionEtapa.sql");
            $sqlInsertar = $this->leerScriptSQL("insertarClasificacionEtapa.sql");

            $conexion = $this->conectarBaseDatos();
            $conexion->query($sqlVaciar);

            $sentencia = $conexion->prepare($sqlInsertar);
            $conexion->begin_transaction();

            $insertados = 0;
            $omitidos = 0;
            $etapasSinDatos = [];

            for ($numEtapa = 1; $numEtapa <= $etapa; $numEtapa++) {
                $corredores = $this->descargarDatosEtapa($numEtapa);
                $tiempoGanador = 0;
                $insertadosEtapa = 0;

                foreach ($corredores as $corredor) {
                    $dorsal = (int) $corredor->dorsal;
                    if ($dorsal <= 0) {
                        continue; /* Registro "Sin datos" de una etapa sin clasificación publicada */
                    }

                    $posicion = (int) $corredor->puesto;
                    $tiempo   = $this->tiempoEnSegundos($corredor->tiempo);
                    /* Si no hay tiempo absoluto, se calcula a partir del ganador y la diferencia */
                    if ($tiempo === 0 && $tiempoGanador > 0) {
                        $tiempo = $tiempoGanador + $this->tiempoEnSegundos($corredor->diferencia);
                    }
                    if ($tiempoGanador === 0) {
                        $tiempoGanador = $tiempo;
                    }
                    $bonificacion = $this->tiempoEnSegundos($corredor->bonificacion);
                    $penalizacion = $this->tiempoEnSegundos($corredor->penalizacion);

                    $sentencia->bind_param("iiiiii", $numEtapa, $dorsal, $posicion, $tiempo, $bonificacion, $penalizacion);
                    try {
                        $sentencia->execute();
                        $insertados++;
                        $insertadosEtapa++;
                    } catch (mysqli_sql_exception $e) {
                        /* 1452: el dorsal no existe en corredores (clave foránea); se omite ese registro */
                        if ($e->getCode() !== 1452) {
                            throw $e;
                        }
                        $omitidos++;
                    }
                }

                if ($insertadosEtapa === 0) {
                    $etapasSinDatos[] = $numEtapa;
                }
            }

            $conexion->commit();

            $mensaje = "Clasificaciones cargadas de la etapa 1 a la $etapa: $insertados registros insertados.";
            if (!empty($etapasSinDatos)) {
                $mensaje .= " Etapas sin datos: " . implode(", ", $etapasSinDatos) . ".";
            }
            if ($omitidos > 0) {
                $mensaje .= " Registros omitidos por dorsal desconocido: $omitidos.";
            }
            return $mensaje;
        } catch (Exception $e) {
            $conexion?->rollback();
            return "Error al obtener las clasificaciones de las etapas: " . $e->getMessage();
        } finally {
            $sentencia?->close();
            $conexion?->close();
        }
    }
    
    /* Método que abre una única conexión, detecta cual es la última etapa y devuelve todos los datos de las clasificaciones */
    public function obtenerDatosClasificaciones(): array
    {
        $conexion = null;
        $resultado = null;
        try {
            $sqlUltimaEtapa = $this->leerScriptSQL("consultarUltimaEtapa.sql");

            $conexion = $this->conectarBaseDatos();
            $resultado = $conexion->query($sqlUltimaEtapa);
            $fila = $resultado->fetch_assoc();
            $etapaActual = (int) ($fila["ultima"] ?? 0);

            /* Base de datos sin clasificaciones cargadas */
            if ($etapaActual === 0) {
                return [
                    'etapaActual' => 0,
                    'infoEtapa'   => '',
                    'etapa'       => [],
                    'general'     => [],
                    'equipos'     => []
                ];
            }

            return [
                'etapaActual' => $etapaActual,
                'infoEtapa'   => $this->obtenerInfoEtapa($conexion, $etapaActual),
                'etapa'       => $this->obtenerClasificacionEtapaIndividual($conexion, $etapaActual),
                'general'     => $this->obtenerClasificacionGeneral($conexion, $etapaActual),
                'equipos'     => $this->obtenerClasificacionEquipos($conexion, $etapaActual)
            ];
        } catch (Exception $e) {
            /* Se propaga al controlador, que muestra el aviso en la vista */
            throw new Exception($e->getMessage(), 0, $e);
        } finally {
            if ($resultado instanceof mysqli_result) {
                $resultado->free();
            }
            $conexion?->close();
        }
    }

    /* Devuelve el texto ("Salida > Llegada - dd/mm/aaaa") de una etapa concreta */
    private function obtenerInfoEtapa(mysqli $conexion, int $etapa): string
    {
        $sentencia = $conexion->prepare($this->leerScriptSQL("consultarInfoEtapa.sql"));
        try {
            $sentencia->bind_param("i", $etapa);
            $sentencia->execute();
            $fila = $sentencia->get_result()->fetch_assoc();
        } finally {
            $sentencia->close();
        }

        if ($fila === null) {
            return "";
        }

        $fecha = DateTime::createFromFormat("Y-m-d", $fila["fecha"]);
        $fechaFormateada = $fecha !== false ? $fecha->format("d/m/Y") : $fila["fecha"];

        return "{$fila['salida']} > {$fila['llegada']} - $fechaFormateada";
    }

    /* Clasificación individual de una etapa concreta */
    private function obtenerClasificacionEtapaIndividual(mysqli $conexion, int $etapa): array
    {
        $sentencia = $conexion->prepare($this->leerScriptSQL("consultarClasificacionEtapa.sql"));
        try {
            $sentencia->bind_param("i", $etapa);
            $sentencia->execute();
            $resultado = $sentencia->get_result();

            $clasificacion = [];
            while ($fila = $resultado->fetch_assoc()) {
                $clasificacion[] = [
                    'posicion'     => (int) $fila["posicion"],
                    'dorsal'       => (int) $fila["dorsal"],
                    'ciclista'     => $fila["ciclista"],
                    'nacionalidad' => $fila["nacionalidad"],
                    'equipo'       => $fila["equipo"],
                    'tiempo'       => $fila["tiempo"]
                ];
            }
            return $clasificacion;
        } finally {
            $sentencia->close();
        }
    }

    /* Clasificación general individual acumulada hasta $hastaEtapa */
    private function obtenerClasificacionGeneral(mysqli $conexion, int $hastaEtapa): array
    {
        $sentencia = $conexion->prepare($this->leerScriptSQL("consultarClasificacionGeneral.sql"));
        try {
            /* El script usa la etapa dos veces: suma de tiempos y exclusión de abandonos */
            $sentencia->bind_param("ii", $hastaEtapa, $hastaEtapa);
            $sentencia->execute();
            $resultado = $sentencia->get_result();

            $clasificacion = [];
            $posicion = 1;
            while ($fila = $resultado->fetch_assoc()) {
                $clasificacion[] = [
                    'posicion'     => $posicion++,
                    'dorsal'       => (int) $fila["dorsal"],
                    'ciclista'     => $fila["ciclista"],
                    'nacionalidad' => $fila["nacionalidad"],
                    'equipo'       => $fila["equipo"],
                    'tiempo'       => $fila["tiempo_total"]
                ];
            }
            return $clasificacion;
        } finally {
            $sentencia->close();
        }
    }

    /* Clasificación general por equipos hasta $hastaEtapa (suma de los 3 mejores tiempos por etapa) */
    private function obtenerClasificacionEquipos(mysqli $conexion, int $hastaEtapa): array
    {
        $sentencia = $conexion->prepare($this->leerScriptSQL("consultarClasificacionEquipos.sql"));
        try {
            $sentencia->bind_param("i", $hastaEtapa);
            $sentencia->execute();
            $resultado = $sentencia->get_result();

            /* Agrupa los tiempos por equipo y etapa; la consulta ya viene ordenada por tiempo ascendente */
            $mejoresTiempos = [];   /* [id_equipo][etapa] => hasta 3 tiempos */
            $datosEquipos = [];     /* [id_equipo] => código UCI y nombre */
            $etapasDisputadas = [];
            while ($fila = $resultado->fetch_assoc()) {
                $idEquipo = (int) $fila["id_equipo"];
                $etapa    = (int) $fila["etapa"];

                $datosEquipos[$idEquipo] = ['codigo_uci' => $fila["codigo_uci"], 'equipo' => $fila["equipo"]];
                $etapasDisputadas[$etapa] = true;

                if (count($mejoresTiempos[$idEquipo][$etapa] ?? []) < 3) {
                    $mejoresTiempos[$idEquipo][$etapa][] = (int) $fila["tiempo_segundos"];
                }
            }
        } finally {
            $sentencia->close();
        }

        /* Suma por equipo de los 3 mejores tiempos de cada etapa.
           Se excluyen los equipos que en alguna etapa no tienen 3 corredores clasificados */
        $totales = [];
        foreach ($mejoresTiempos as $idEquipo => $tiemposPorEtapa) {
            if (count($tiemposPorEtapa) !== count($etapasDisputadas)) {
                continue;
            }
            $total = 0;
            foreach ($tiemposPorEtapa as $tiempos) {
                if (count($tiempos) < 3) {
                    continue 2;
                }
                $total += array_sum($tiempos);
            }
            $totales[$idEquipo] = $total;
        }
        asort($totales);

        $clasificacion = [];
        $posicion = 1;
        foreach ($totales as $idEquipo => $segundos) {
            $clasificacion[] = [
                'posicion'   => $posicion++,
                'codigo_uci' => $datosEquipos[$idEquipo]['codigo_uci'],
                'equipo'     => $datosEquipos[$idEquipo]['equipo'],
                'tiempo'     => sprintf("%02d:%02d:%02d", intdiv($segundos, 3600), intdiv($segundos % 3600, 60), $segundos % 60)
            ];
        }
        return $clasificacion;
    }


    /* Convierte cadenas de tiempo ("04h 58' 01''", "B : 10''") a segundos enteros */
    private function tiempoEnSegundos(string $tiempo): int
    {
        $limpio = trim(str_replace(['B :', 'P :', '+', 'h', "''", "'"], ' ', $tiempo));

        if ($limpio === '' || $limpio === '-') {
            return 0;
        }

        $partes = array_map('intval', preg_split('/\s+/', $limpio));

        if (count($partes) === 3) {
            return ($partes[0] * 3600) + ($partes[1] * 60) + $partes[2];
        }
        if (count($partes) === 2) {
            return ($partes[0] * 60) + $partes[1];
        }

        return $partes[0] ?? 0;
    }

} // Fin de la clase GestorBaseDatos
