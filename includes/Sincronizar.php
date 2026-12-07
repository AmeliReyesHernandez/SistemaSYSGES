<?php
// includes/Sincronizar.php - Módulo Emisor de Sincronización Automática hacia Plataforma

if (!defined('GESMUJER_TOKEN_PLATAFORMA')) {
    define('GESMUJER_TOKEN_PLATAFORMA', 'GESMUJER_SECRET_TOKEN_2026');
}

if (!defined('GESMUJER_URLS_PLATAFORMA')) {
    define('GESMUJER_URLS_PLATAFORMA', [
        'http://localhost:8080/api/sincronizar.php',
        'http://localhost/Plataforma/api/sincronizar.php',
    ]);
}

function normalizarRegionPlataforma($region): string
{
    $raw = trim((string)$region);
    $limpia = function_exists('mb_strtoupper')
        ? mb_strtoupper($raw, 'UTF-8')
        : strtoupper(strtr($raw, ['á' => 'Á', 'é' => 'É', 'í' => 'Í', 'ó' => 'Ó', 'ú' => 'Ú', 'ñ' => 'Ñ']));
    $limpia = preg_replace('/\s+/', ' ', $limpia);
    $limpia = str_replace(['Á', 'É', 'Í', 'Ó', 'Ú'], ['A', 'E', 'I', 'O', 'U'], $limpia);

    if ($limpia === '' || $limpia === '-' || $limpia === 'SIN DATOS') {
        return 'SIN REGION';
    }

    // 8 regiones oficiales de Oaxaca + correcciones/sinónimos habituales
    $mapa = [
        'VALLES CENTRALES'        => 'VALLES CENTRALES',
        'VALLES C ENTRALES'       => 'VALLES CENTRALES',
        'ISTMO'                   => 'ISTMO',
        'ITSMO'                   => 'ISTMO',
        'CAÑADA'                  => 'CAÑADA',
        'CANADA'                  => 'CAÑADA',
        'SIERRA DE FLORES MAGON'  => 'CAÑADA',
        'PAPALOAPAN'              => 'PAPALOAPAN',
        'CUENCA DEL PAPALOAPAN'   => 'PAPALOAPAN',
        'TUXTEPEC'                => 'PAPALOAPAN',
        'COSTA'                   => 'COSTA',
        'MIXTECA'                 => 'MIXTECA',
        'SIERRA SUR'              => 'SIERRA SUR',
        'SIERRA NORTE'            => 'SIERRA NORTE',
    ];

    return $mapa[$limpia] ?? $limpia;
}

/**
 * Extrae un año válido a partir de una fecha o devuelve el año actual.
 */
function normalizarAnioPlataforma($fechaOAnio): int
{
    if (is_numeric($fechaOAnio) && (int)$fechaOAnio >= 2000) {
        return (int)$fechaOAnio;
    }

    if (is_string($fechaOAnio) && preg_match('/^(\d{4})/', trim($fechaOAnio), $m)) {
        $anio = (int)$m[1];
        if ($anio >= 2000) {
            return $anio;
        }
    }

    return (int)date('Y');
}

/**
 * Determina subtotales de mujeres y hombres a partir del campo Sexo.
 *
 * @return array{0:int, 1:int} [valor_mujeres, valor_hombres]
 */
function calcularSexoPlataforma($sexo): array
{
    $s = strtoupper(trim((string)$sexo));
    if ($s === 'MASCULINO' || $s === 'HOMBRE' || $s === 'H') {
        return [0, 1];
    }
    return [1, 0];
}

/**
 * Envía un paquete de registros al endpoint REST de Plataforma.
 *
 * @param array<int, array<string, mixed>> $paquete
 * @return array<string, mixed>
 */
function enviarPaquetePlataforma(array $paquete): array
{
    if (empty($paquete)) {
        return [
            'status'    => 'success',
            'http_code' => 200,
            'mensaje'   => 'Sin registros nuevos para enviar.',
            'respuesta' => ['registros_procesados' => 0],
        ];
    }

    $payload = json_encode(array_values($paquete), JSON_UNESCAPED_UNICODE);
    $ultimoError = '';
    $ultimoHttpCode = 0;
    $ultimaRespuesta = null;

    foreach (GESMUJER_URLS_PLATAFORMA as $url) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json; charset=utf-8',
            'Authorization: Bearer ' . GESMUJER_TOKEN_PLATAFORMA,
        ]);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);

        $response  = curl_exec($ch);
        $httpCode  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            return [
                'status'    => 'success',
                'http_code' => 200,
                'url_usada' => $url,
                'respuesta' => json_decode($response, true),
            ];
        }

        if ($httpCode > 0) {
            $ultimoHttpCode = $httpCode;
            $json = json_decode((string)$response, true);
            $ultimaRespuesta = $json ?: $response;
            $ultimoError = is_array($json) && !empty($json['mensaje'])
                ? $json['mensaje']
                : "Plataforma respondió HTTP $httpCode";
            // Si es 404, probar la siguiente URL alternativa; otros códigos sí son del endpoint real
            if ($httpCode !== 404) {
                break;
            }
        }

        if ($curlError) {
            $ultimoError = $curlError;
        }
    }

    return [
        'status'    => 'error',
        'http_code' => $ultimoHttpCode,
        'mensaje'   => $ultimoError ?: 'Servidor de Plataforma no respondió',
        'respuesta' => $ultimaRespuesta,
    ];
}

/**
 * Envía datos procesados desde CISGES hacia el endpoint de la Plataforma.
 *
 * @param string $id_indicador Identificador del tema ('feminicidios', 'atendidas', 'psicologia', 'juicios', 'talleres', 'proyectos')
 * @param string|int $id_region Región de Oaxaca (ej. 'MIXTECA', 'COSTA', etc.)
 * @param int $anio Año del hecho o reporte (ej. 2026)
 * @param float|int $valor Conteo o valor numérico
 * @param float|int $valor_mujeres Subtotal mujeres (opcional)
 * @param float|int $valor_hombres Subtotal hombres (opcional)
 * @return array Resultado de la petición
 */
function sincronizarConPlataforma($id_indicador, $id_region, $anio, $valor = 1, $valor_mujeres = 1, $valor_hombres = 0)
{
    $paquete = [[
        'id_indicador'  => strtolower(trim((string)$id_indicador)),
        'id_region'     => normalizarRegionPlataforma($id_region),
        'anio'          => normalizarAnioPlataforma($anio),
        'valor'         => $valor,
        'valor_mujeres' => $valor_mujeres,
        'valor_hombres' => $valor_hombres,
    ]];

    return enviarPaquetePlataforma($paquete);
}

/**
 * Ruta del archivo temporal de control incremental (no altera archivos ni tablas existentes).
 */
function obtenerRutaEstadoSincronizacion(): string
{
    return rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'sysges_sync_plataforma_estado.json';
}

/**
 * Lee el estado de los últimos IDs sincronizados por tabla.
 *
 * @return array<string, int>
 */
function leerEstadoSincronizacion(): array
{
    $ruta = obtenerRutaEstadoSincronizacion();
    if (!is_file($ruta)) {
        return [];
    }
    $data = json_decode((string)file_get_contents($ruta), true);
    return is_array($data) ? $data : [];
}

/**
 * Guarda el estado de los últimos IDs sincronizados por tabla.
 *
 * @param array<string, int> $estado
 */
function guardarEstadoSincronizacion(array $estado): void
{
    file_put_contents(
        obtenerRutaEstadoSincronizacion(),
        json_encode($estado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );
}

/**
 * Obtiene el MAX(id) actual de una tabla para inicializar línea base sin duplicar históricos.
 */
function obtenerMaxIdTabla(PDO $conn, string $tabla, string $columnaId): int
{
    try {
        $val = $conn->query("SELECT COALESCE(MAX(`$columnaId`), 0) FROM `$tabla`")->fetchColumn();
        return (int)$val;
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Mapa de tablas origen y su columna llave primaria para sincronización incremental.
 *
 * @return array<string, string>
 */
function obtenerMapaFuentesSincronizacion(): array
{
    return [
        'usuario'            => 'id',
        'tutor'              => 'id',
        'hijos_usuario'      => 'ID_Hijo',
        'hijos_tutor'        => 'ID_Hijo',
        'hijos_adolecente'   => 'ID_Hijo',
        'detalles_atencion'  => 'ID_Detalle',
        'detalles_atenciona' => 'ID_Detalle',
        'feminicidios'       => 'ID',
        'talleres'           => 'ID_Taller',
        'diplomados'         => 'ID_Diplomado',
        'seminarios'         => 'ID_Seminario',
        'modulos'            => 'ID_Modulo',
        'proyectos'          => 'ID_Proyecto',
    ];
}

/**
 * Registra eventos y errores de sincronización en el directorio temporal sin alterar la salida HTTP.
 */
function registrarLogSincronizacion(string $mensaje): void
{
    $ruta = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'sysges_sync_plataforma.log';
    @file_put_contents($ruta, '[' . date('Y-m-d H:i:s') . '] ' . $mensaje . PHP_EOL, FILE_APPEND);
}

/**
 * Inicializa la línea base en el archivo de estado si aún no existe o le faltan tablas.
 * Llamar antes de un INSERT garantiza que el nuevo registro quede por encima de la línea base.
 *
 * @return array<string, int>
 */
function asegurarLineaBaseSincronizacion(PDO $conn, bool $reiniciarLineaBase = false): array
{
    $fuentes = obtenerMapaFuentesSincronizacion();
    $estado = $reiniciarLineaBase ? [] : leerEstadoSincronizacion();
    $modificado = $reiniciarLineaBase;

    foreach ($fuentes as $tabla => $colId) {
        if (!array_key_exists($tabla, $estado)) {
            $estado[$tabla] = obtenerMaxIdTabla($conn, $tabla, $colId);
            $modificado = true;
        }
    }

    if ($modificado) {
        guardarEstadoSincronizacion($estado);
    }

    return $estado;
}

/**
 * Clasifica una atención de detalles_atencion / detalles_atenciona hacia su indicador y subbarra.
 */
function clasificarIndicadorAtencion(string $tipoAtencion, string $demanda = ''): ?string
{
    $limpiar = static function (string $texto): string {
        $u = function_exists('mb_strtoupper')
            ? mb_strtoupper(trim($texto), 'UTF-8')
            : strtoupper(trim($texto));
        return str_replace(['Á', 'É', 'Í', 'Ó', 'Ú'], ['A', 'E', 'I', 'O', 'U'], $u);
    };

    $t = $limpiar($tipoAtencion);
    $d = $limpiar($demanda);
    $combinado = trim($t . ' ' . $d);

    if ($t === '') {
        return null;
    }

    // Psicología: cubre tanto el valor clásico (ASESORÍA/ATENCIÓN PSICOLÓGICA) como las 4 sub-barras
    if (
        strpos($combinado, 'TERAPIA') !== false ||
        strpos($combinado, 'CONTINUA') !== false
    ) {
        return 'psicologia_terapia';
    }
    if (
        strpos($combinado, 'CRISIS') !== false ||
        strpos($combinado, 'CONTENCION') !== false
    ) {
        return 'psicologia_crisis';
    }
    if (strpos($t, 'CANALIZACION CLINICA') !== false || (strpos($t, 'PSICOL') !== false && strpos($combinado, 'CANALIZ') !== false)) {
        return 'psicologia_canalizacion';
    }
    if (strpos($t, 'PSICOL') !== false || strpos($t, 'ASESORIA INICIAL') !== false) {
        return 'psicologia';
    }

    // Juicios y asesoría legal
    if (strpos($t, 'LEGAL') !== false || strpos($t, 'JUICIO') !== false || strpos($t, 'CITA') !== false || strpos($t, 'CANALIZ') !== false) {
        if (strpos($combinado, 'PENSION') !== false || strpos($combinado, 'ALIMENT') !== false) {
            return 'juicios_pension';
        }
        if (strpos($combinado, 'GUARDA') !== false || strpos($combinado, 'CUSTODIA') !== false || strpos($combinado, 'RECUPERACION DE MENORES') !== false) {
            return 'juicios_guarda';
        }
        if (strpos($combinado, 'DIVORCIO') !== false) {
            return 'juicios_divorcio';
        }
        if (strpos($combinado, 'ORDEN') !== false || strpos($combinado, 'PROTECCION') !== false || strpos($combinado, 'RESTRICCION') !== false) {
            return 'juicios_ordenes';
        }
        return 'juicios';
    }

    return null;
}

/**
 * Recopila registros nuevos de todas las tablas de SYSGES (sin reenviar datos históricos ya existentes)
 * y los sincroniza hacia Plataforma incrementando los totales actuales.
 *
 * @return array<string, mixed>
 */
function sincronizarPendientesDesdeBD(PDO $conn, bool $reiniciarLineaBase = false): array
{
    $fuentes = obtenerMapaFuentesSincronizacion();
    $estadoPrevio = $reiniciarLineaBase ? [] : leerEstadoSincronizacion();
    $inicializadas = [];

    foreach ($fuentes as $tabla => $colId) {
        if (!array_key_exists($tabla, $estadoPrevio)) {
            $inicializadas[] = $tabla;
        }
    }

    $estado = asegurarLineaBaseSincronizacion($conn, $reiniciarLineaBase);

    if (!empty($inicializadas) && ($reiniciarLineaBase || count($inicializadas) === count($fuentes))) {
        return [
            'status'        => 'initialized',
            'mensaje'       => 'Línea base inicializada con los registros existentes. Los nuevos registros a partir de ahora se sincronizarán sin duplicar históricos.',
            'linea_base'    => $estado,
            'enviados'      => 0,
        ];
    }

    $paquete = [];
    $nuevosMax = $estado;

    // 1. Atendidas: mujeres adultas / adolescentes en `usuario`
    $stmt = $conn->prepare("SELECT id, Region, FechaRegistro, Sexo FROM usuario WHERE id > ? ORDER BY id ASC");
    $stmt->execute([$estado['usuario']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        [$muj, $hom] = calcularSexoPlataforma($row['Sexo'] ?? '');
        $paquete[] = [
            'id_indicador'  => 'atendidas',
            'id_region'     => normalizarRegionPlataforma($row['Region'] ?? ''),
            'anio'          => normalizarAnioPlataforma($row['FechaRegistro'] ?? ''),
            'valor'         => 1,
            'valor_mujeres' => $muj,
            'valor_hombres' => $hom,
        ];
        $nuevosMax['usuario'] = max($nuevosMax['usuario'], (int)$row['id']);
    }

    // 2. Atendidas: madres tutoras y adolescentes en `tutor`
    $stmt = $conn->prepare("SELECT id, Region, FechaRegistro, Sexo, nombre2, Region2, FechaRegistro2, Sexo2 FROM tutor WHERE id > ? ORDER BY id ASC");
    $stmt->execute([$estado['tutor']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        [$muj, $hom] = calcularSexoPlataforma($row['Sexo'] ?? '');
        $paquete[] = [
            'id_indicador'  => 'atendidas_madres_tutoras',
            'id_region'     => normalizarRegionPlataforma($row['Region'] ?? ''),
            'anio'          => normalizarAnioPlataforma($row['FechaRegistro'] ?? ''),
            'valor'         => 1,
            'valor_mujeres' => $muj,
            'valor_hombres' => $hom,
        ];
        if (trim((string)($row['nombre2'] ?? '')) !== '') {
            [$muj2, $hom2] = calcularSexoPlataforma($row['Sexo2'] ?? 'FEMENINO');
            $paquete[] = [
                'id_indicador'  => 'atendidas_adolescentes',
                'id_region'     => normalizarRegionPlataforma(($row['Region2'] ?? '') ?: ($row['Region'] ?? '')),
                'anio'          => normalizarAnioPlataforma(($row['FechaRegistro2'] ?? '') ?: ($row['FechaRegistro'] ?? '')),
                'valor'         => 1,
                'valor_mujeres' => $muj2,
                'valor_hombres' => $hom2,
            ];
        }
        $nuevosMax['tutor'] = max($nuevosMax['tutor'], (int)$row['id']);
    }

    // 3. Atendidas: niñas y niños en `hijos_usuario`, `hijos_tutor`, `hijos_adolecente`
    $tablasHijos = [
        ['tabla' => 'hijos_usuario',    'fk' => 'ID_Usuario', 'padre' => 'usuario'],
        ['tabla' => 'hijos_tutor',      'fk' => 'ID_tutor',   'padre' => 'tutor'],
        ['tabla' => 'hijos_adolecente', 'fk' => 'ID_tutor',   'padre' => 'tutor'],
    ];
    foreach ($tablasHijos as $cfg) {
        $t = $cfg['tabla'];
        $fk = $cfg['fk'];
        $p = $cfg['padre'];
        $sql = "SELECT h.ID_Hijo, h.Sexo, p.Region, p.FechaRegistro
                FROM `$t` h
                LEFT JOIN `$p` p ON h.`$fk` = p.id
                WHERE h.ID_Hijo > ?
                ORDER BY h.ID_Hijo ASC";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$estado[$t]]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            [$muj, $hom] = calcularSexoPlataforma($row['Sexo'] ?? '');
            $paquete[] = [
                'id_indicador'  => 'atendidas_ninas_ninos',
                'id_region'     => normalizarRegionPlataforma($row['Region'] ?? ''),
                'anio'          => normalizarAnioPlataforma($row['FechaRegistro'] ?? ''),
                'valor'         => 1,
                'valor_mujeres' => $muj,
                'valor_hombres' => $hom,
            ];
            $nuevosMax[$t] = max($nuevosMax[$t], (int)$row['ID_Hijo']);
        }
    }

    // 4. Psicología y Juicios en `detalles_atencion` y `detalles_atenciona`
    $tablasAtencion = [
        ['tabla' => 'detalles_atencion',  'fk' => 'ID_Usuario', 'padre' => 'usuario'],
        ['tabla' => 'detalles_atenciona', 'fk' => 'ID_tutor',   'padre' => 'tutor'],
    ];
    foreach ($tablasAtencion as $cfg) {
        $t = $cfg['tabla'];
        $fk = $cfg['fk'];
        $p = $cfg['padre'];
        $sql = "SELECT d.ID_Detalle, d.TipoAtencion, d.Demanda, d.FechaRegistro, p.Region, p.Sexo
                FROM `$t` d
                LEFT JOIN `$p` p ON d.`$fk` = p.id
                WHERE d.ID_Detalle > ?
                ORDER BY d.ID_Detalle ASC";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$estado[$t]]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $indicador = clasificarIndicadorAtencion(
                (string)($row['TipoAtencion'] ?? ''),
                (string)($row['Demanda'] ?? '')
            );
            if ($indicador !== null) {
                [$muj, $hom] = calcularSexoPlataforma($row['Sexo'] ?? '');
                $paquete[] = [
                    'id_indicador'  => $indicador,
                    'id_region'     => normalizarRegionPlataforma($row['Region'] ?? ''),
                    'anio'          => normalizarAnioPlataforma($row['FechaRegistro'] ?? ''),
                    'valor'         => 1,
                    'valor_mujeres' => $muj,
                    'valor_hombres' => $hom,
                ];
            }
            $nuevosMax[$t] = max($nuevosMax[$t], (int)$row['ID_Detalle']);
        }
    }

    // 5. Feminicidios
    $stmt = $conn->prepare("SELECT ID, Region, FechaHecho FROM feminicidios WHERE ID > ? ORDER BY ID ASC");
    $stmt->execute([$estado['feminicidios']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $paquete[] = [
            'id_indicador'  => 'feminicidios',
            'id_region'     => normalizarRegionPlataforma($row['Region'] ?? ''),
            'anio'          => normalizarAnioPlataforma($row['FechaHecho'] ?? ''),
            'valor'         => 1,
            'valor_mujeres' => 1,
            'valor_hombres' => 0,
        ];
        $nuevosMax['feminicidios'] = max($nuevosMax['feminicidios'], (int)$row['ID']);
    }

    // 6. Talleres / Formación (talleres, diplomados, seminarios, modulos)
    $tablasFormacion = [
        ['tabla' => 'talleres',   'id' => 'ID_Taller',    'fecha' => 'Fecha',         'indicador' => 'talleres'],
        ['tabla' => 'diplomados', 'id' => 'ID_Diplomado', 'fecha' => 'FechaInicio',   'indicador' => 'talleres_diplomados'],
        ['tabla' => 'seminarios', 'id' => 'ID_Seminario', 'fecha' => 'Fecha',         'indicador' => 'talleres_seminarios'],
        ['tabla' => 'modulos',    'id' => 'ID_Modulo',    'fecha' => 'FechaCreacion', 'indicador' => 'talleres_modulos'],
    ];
    foreach ($tablasFormacion as $cfg) {
        $t = $cfg['tabla'];
        $idCol = $cfg['id'];
        $fechaCol = $cfg['fecha'];
        $stmt = $conn->prepare("SELECT `$idCol` AS id_reg, `$fechaCol` AS fecha_reg FROM `$t` WHERE `$idCol` > ? ORDER BY `$idCol` ASC");
        $stmt->execute([$estado[$t]]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $paquete[] = [
                'id_indicador'  => $cfg['indicador'],
                'id_region'     => 'VALLES CENTRALES',
                'anio'          => normalizarAnioPlataforma($row['fecha_reg'] ?? ''),
                'valor'         => 1,
                'valor_mujeres' => 1,
                'valor_hombres' => 0,
            ];
            $nuevosMax[$t] = max($nuevosMax[$t], (int)$row['id_reg']);
        }
    }

    // 7. Proyectos
    $stmt = $conn->prepare("SELECT ID_Proyecto, FechaInicio, FechaTermino FROM proyectos WHERE ID_Proyecto > ? ORDER BY ID_Proyecto ASC");
    $stmt->execute([$estado['proyectos']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $inicio = (string)($row['FechaInicio'] ?? '');
        $termino = (string)($row['FechaTermino'] ?? '');
        $indProyecto = clasificarIndicadorProyecto($inicio, $termino);
        $paquete[] = [
            'id_indicador'  => $indProyecto,
            'id_region'     => 'VALLES CENTRALES',
            'anio'          => normalizarAnioPlataforma($inicio),
            'valor'         => 1,
            'valor_mujeres' => 1,
            'valor_hombres' => 0,
        ];
        $nuevosMax['proyectos'] = max($nuevosMax['proyectos'], (int)$row['ID_Proyecto']);
    }

    if (empty($paquete)) {
        // Si hubo filas no clasificables, igual actualizamos punteros
        guardarEstadoSincronizacion($nuevosMax);
        return [
            'status'   => 'idle',
            'mensaje'  => 'No hay registros nuevos pendientes por sincronizar.',
            'enviados' => 0,
        ];
    }

    $resultado = enviarPaquetePlataforma($paquete);
    if (($resultado['status'] ?? '') === 'success') {
        guardarEstadoSincronizacion($nuevosMax);
    }

    return [
        'status'     => $resultado['status'],
        'http_code'  => $resultado['http_code'] ?? 0,
        'mensaje'    => $resultado['mensaje'] ?? ($resultado['respuesta']['mensaje'] ?? 'OK'),
        'enviados'   => count($paquete),
        'paquete'    => $paquete,
        'plataforma' => $resultado,
    ];
}

/**
 * Ejecuta la sincronización incremental de forma segura después de un registro en BD.
 * Nunca lanza excepciones ni produce salida HTTP para no interrumpir redirecciones.
 *
 * @return array<string, mixed>
 */
function sincronizarAutomaticamente(PDO $conn): array
{
    try {
        $res = sincronizarPendientesDesdeBD($conn);
        if (($res['status'] ?? '') === 'error') {
            registrarLogSincronizacion('ERROR (' . ($res['http_code'] ?? 0) . '): ' . ($res['mensaje'] ?? 'desconocido'));
        } elseif ((int)($res['enviados'] ?? 0) > 0) {
            registrarLogSincronizacion('OK enviados=' . (int)$res['enviados']);
        }
        return $res;
    } catch (Throwable $e) {
        registrarLogSincronizacion('EXCEPCION: ' . $e->getMessage());
        return [
            'status'   => 'error',
            'mensaje'  => $e->getMessage(),
            'enviados' => 0,
        ];
    }
}

/**
 * Construye un elemento de decremento (valor = -1) para descontar en Plataforma al eliminar un registro.
 *
 * @return array<string, mixed>
 */
function crearItemBajaPlataforma(string $indicador, string $region, $fecha, $sexo = 'FEMENINO'): array
{
    [$muj, $hom] = calcularSexoPlataforma($sexo);
    return [
        'id_indicador'  => $indicador,
        'id_region'     => normalizarRegionPlataforma($region),
        'anio'          => normalizarAnioPlataforma($fecha),
        'valor'         => -1,
        'valor_mujeres' => -$muj,
        'valor_hombres' => -$hom,
    ];
}

/**
 * Clasifica un proyecto como activo, concluido o en gestión.
 */
function clasificarIndicadorProyecto(string $fechaInicio, string $fechaTermino): string
{
    $hoy = date('Y-m-d');
    $inicio = trim($fechaInicio);
    $termino = trim($fechaTermino);
    if ($termino !== '' && $termino !== '0000-00-00' && $termino < $hoy) {
        return 'proyectos_concluidos';
    }
    if ($inicio !== '' && $inicio !== '0000-00-00' && $inicio > $hoy) {
        return 'proyectos_gestion';
    }
    return 'proyectos';
}

/**
 * Prepara el paquete de decremento (-1) ANTES de ejecutar DELETE en la base de datos.
 * Incluye registros hijos eliminados en cascada (hijos y detalles de atención).
 *
 * @return array<int, array<string, mixed>>
 */
function prepararBajaPlataforma(PDO $conn, string $tabla, int $id): array
{
    $paquete = [];
    if ($id <= 0) {
        return $paquete;
    }

    try {
        if ($tabla === 'usuario') {
            $stmt = $conn->prepare("SELECT Region, FechaRegistro, Sexo FROM usuario WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $region = (string)($row['Region'] ?? '');
                $fecha = $row['FechaRegistro'] ?? '';
                $paquete[] = crearItemBajaPlataforma('atendidas', $region, $fecha, $row['Sexo'] ?? '');

                $stH = $conn->prepare("SELECT Sexo FROM hijos_usuario WHERE ID_Usuario = ?");
                $stH->execute([$id]);
                foreach ($stH->fetchAll(PDO::FETCH_ASSOC) as $h) {
                    $paquete[] = crearItemBajaPlataforma('atendidas_ninas_ninos', $region, $fecha, $h['Sexo'] ?? '');
                }

                $stA = $conn->prepare("SELECT TipoAtencion, Demanda, FechaRegistro FROM detalles_atencion WHERE ID_Usuario = ?");
                $stA->execute([$id]);
                foreach ($stA->fetchAll(PDO::FETCH_ASSOC) as $a) {
                    $ind = clasificarIndicadorAtencion((string)($a['TipoAtencion'] ?? ''), (string)($a['Demanda'] ?? ''));
                    if ($ind !== null) {
                        $paquete[] = crearItemBajaPlataforma($ind, $region, $a['FechaRegistro'] ?? $fecha, $row['Sexo'] ?? '');
                    }
                }
            }
        } elseif ($tabla === 'tutor') {
            $stmt = $conn->prepare("SELECT Region, FechaRegistro, Sexo, nombre2, Region2, FechaRegistro2, Sexo2 FROM tutor WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $region = (string)($row['Region'] ?? '');
                $fecha = $row['FechaRegistro'] ?? '';
                $paquete[] = crearItemBajaPlataforma('atendidas_madres_tutoras', $region, $fecha, $row['Sexo'] ?? '');
                if (trim((string)($row['nombre2'] ?? '')) !== '') {
                    $paquete[] = crearItemBajaPlataforma(
                        'atendidas_adolescentes',
                        (string)(($row['Region2'] ?? '') ?: $region),
                        ($row['FechaRegistro2'] ?? '') ?: $fecha,
                        $row['Sexo2'] ?? 'FEMENINO'
                    );
                }

                foreach (['hijos_tutor', 'hijos_adolecente'] as $tHijo) {
                    $stH = $conn->prepare("SELECT Sexo FROM `$tHijo` WHERE ID_tutor = ?");
                    $stH->execute([$id]);
                    foreach ($stH->fetchAll(PDO::FETCH_ASSOC) as $h) {
                        $paquete[] = crearItemBajaPlataforma('atendidas_ninas_ninos', $region, $fecha, $h['Sexo'] ?? '');
                    }
                }
            }
        } elseif ($tabla === 'detalles_atencion' || $tabla === 'detalles_atenciona') {
            $fk = $tabla === 'detalles_atencion' ? 'ID_Usuario' : 'ID_tutor';
            $padre = $tabla === 'detalles_atencion' ? 'usuario' : 'tutor';
            $sql = "SELECT d.TipoAtencion, d.Demanda, d.FechaRegistro, p.Region, p.Sexo
                    FROM `$tabla` d LEFT JOIN `$padre` p ON d.`$fk` = p.id
                    WHERE d.ID_Detalle = ? LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $ind = clasificarIndicadorAtencion((string)($row['TipoAtencion'] ?? ''), (string)($row['Demanda'] ?? ''));
                if ($ind !== null) {
                    $paquete[] = crearItemBajaPlataforma($ind, (string)($row['Region'] ?? ''), $row['FechaRegistro'] ?? '', $row['Sexo'] ?? '');
                }
            }
        } elseif ($tabla === 'feminicidios') {
            $stmt = $conn->prepare("SELECT Region, FechaHecho FROM feminicidios WHERE ID = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $paquete[] = crearItemBajaPlataforma('feminicidios', (string)($row['Region'] ?? ''), $row['FechaHecho'] ?? '', 'FEMENINO');
            }
        } elseif ($tabla === 'talleres') {
            $stmt = $conn->prepare("SELECT Fecha FROM talleres WHERE ID_Taller = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $paquete[] = crearItemBajaPlataforma('talleres', 'VALLES CENTRALES', $row['Fecha'] ?? '', 'FEMENINO');
            }
        } elseif ($tabla === 'diplomados') {
            $stmt = $conn->prepare("SELECT FechaInicio FROM diplomados WHERE ID_Diplomado = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $paquete[] = crearItemBajaPlataforma('talleres_diplomados', 'VALLES CENTRALES', $row['FechaInicio'] ?? '', 'FEMENINO');
                $stM = $conn->prepare("SELECT FechaCreacion FROM modulos WHERE DiplomadoID = ?");
                $stM->execute([$id]);
                foreach ($stM->fetchAll(PDO::FETCH_ASSOC) as $m) {
                    $paquete[] = crearItemBajaPlataforma('talleres_modulos', 'VALLES CENTRALES', $m['FechaCreacion'] ?? '', 'FEMENINO');
                }
            }
        } elseif ($tabla === 'seminarios') {
            $stmt = $conn->prepare("SELECT Fecha FROM seminarios WHERE ID_Seminario = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $paquete[] = crearItemBajaPlataforma('talleres_seminarios', 'VALLES CENTRALES', $row['Fecha'] ?? '', 'FEMENINO');
            }
        } elseif ($tabla === 'proyectos') {
            $stmt = $conn->prepare("SELECT FechaInicio, FechaTermino FROM proyectos WHERE ID_Proyecto = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $ind = clasificarIndicadorProyecto((string)($row['FechaInicio'] ?? ''), (string)($row['FechaTermino'] ?? ''));
                $paquete[] = crearItemBajaPlataforma($ind, 'VALLES CENTRALES', $row['FechaInicio'] ?? '', 'FEMENINO');
            }
        }
    } catch (Throwable $e) {
        registrarLogSincronizacion('EXCEPCION prepararBajaPlataforma: ' . $e->getMessage());
    }

    return $paquete;
}

/**
 * Envía los decrementos (-1) a Plataforma después de confirmar el DELETE en BD.
 *
 * @param array<int, array<string, mixed>> $paquete
 * @return array<string, mixed>
 */
function enviarBajaPlataforma(array $paquete): array
{
    if (empty($paquete)) {
        return ['status' => 'idle', 'enviados' => 0];
    }

    try {
        $res = enviarPaquetePlataforma($paquete);
        if (($res['status'] ?? '') === 'error') {
            registrarLogSincronizacion('ERROR BAJA (' . ($res['http_code'] ?? 0) . '): ' . ($res['mensaje'] ?? 'desconocido'));
        } else {
            registrarLogSincronizacion('OK BAJA enviados=' . count($paquete));
        }
        return $res;
    } catch (Throwable $e) {
        registrarLogSincronizacion('EXCEPCION enviarBajaPlataforma: ' . $e->getMessage());
        return ['status' => 'error', 'mensaje' => $e->getMessage(), 'enviados' => 0];
    }
}

/**
 * Sincroniza un cambio de clasificación/región al editar un registro existente (-1 anterior, +1 nuevo).
 *
 * @param array<int, array<string, mixed>> $bajaAnterior
 * @param array<string, mixed>|null $altaNueva
 * @return array<string, mixed>
 */
function sincronizarCambioPlataforma(array $bajaAnterior, ?array $altaNueva): array
{
    $paquete = $bajaAnterior;
    if ($altaNueva !== null) {
        $paquete[] = $altaNueva;
    }
    if (empty($paquete)) {
        return ['status' => 'idle', 'enviados' => 0];
    }
    try {
        $res = enviarPaquetePlataforma($paquete);
        if (($res['status'] ?? '') === 'error') {
            registrarLogSincronizacion('ERROR EDICION (' . ($res['http_code'] ?? 0) . '): ' . ($res['mensaje'] ?? 'desconocido'));
        } else {
            registrarLogSincronizacion('OK EDICION enviados=' . count($paquete));
        }
        return $res;
    } catch (Throwable $e) {
        registrarLogSincronizacion('EXCEPCION sincronizarCambioPlataforma: ' . $e->getMessage());
        return ['status' => 'error', 'mensaje' => $e->getMessage(), 'enviados' => 0];
    }
}

/**
 * Compara el estado anterior (obtenido con prepararBajaPlataforma antes del UPDATE)
 * con el estado posterior al UPDATE; si cambió indicador o región, descuenta (-1)
 * el anterior y suma (+1) el nuevo.
 *
 * @param array<int, array<string, mixed>> $bajaAnterior
 * @return array<string, mixed>
 */
function sincronizarEdicionRegistro(PDO $conn, string $tabla, int $id, array $bajaAnterior): array
{
    $despuesBaja = prepararBajaPlataforma($conn, $tabla, $id);
    $ant = $bajaAnterior[0] ?? null;
    $des = $despuesBaja[0] ?? null;

    if ($ant !== null && $des !== null) {
        if (
            ($ant['id_indicador'] ?? '') === ($des['id_indicador'] ?? '') &&
            ($ant['id_region'] ?? '') === ($des['id_region'] ?? '')
        ) {
            return ['status' => 'idle', 'enviados' => 0];
        }
    } elseif ($ant === null && $des === null) {
        return ['status' => 'idle', 'enviados' => 0];
    }

    $altaNueva = null;
    if ($des !== null) {
        $altaNueva = $des;
        $altaNueva['valor'] = 1;
        $altaNueva['valor_mujeres'] = -1 * (int)$des['valor_mujeres'];
        $altaNueva['valor_hombres'] = -1 * (int)$des['valor_hombres'];
    }

    return sincronizarCambioPlataforma($bajaAnterior, $altaNueva);
}

// Ejecución directa (navegador o CLI): sincroniza pendientes desde gesmujer_sigd2
if (
    isset($_SERVER['SCRIPT_FILENAME']) &&
    realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'])
) {
    if (PHP_SAPI !== 'cli') {
        header('Content-Type: application/json; charset=utf-8');
    }

    require_once __DIR__ . '/../db/config.php';
    $reiniciar = isset($_GET['reiniciar_base']) && $_GET['reiniciar_base'] === '1';
    $salida = sincronizarPendientesDesdeBD($conn, $reiniciar);

    echo json_encode($salida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
