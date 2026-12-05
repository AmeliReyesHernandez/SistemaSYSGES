<?php
// Establece tipo de contenido ANTES de cualquier salida
header('Content-Type: application/json');

// --- 1. CONFIGURACIÓN DE LA BASE DE DATOS (usa db/configoaxaca.php sin modificar db/) ---
require_once __DIR__ . '/../db/configoaxaca.php';

// --- 2. EL "ROUTER" INTELIGENTE ---
$type = $_GET['type'] ?? '';
$query = $_GET['q'] ?? '';
// Parámetro base para el LIKE (permite buscar palabras intermedias)
$params = !empty($query) ? ['%' . str_replace(' ', '%', $query) . '%'] : [];

switch ($type) {
    // --- BÚSQUEDA DE REGIONES ---
    case 'region':
        try {
            if (empty($params)) {
                $stmt = $pdo->query("SELECT id_region, nombre FROM regiones WHERE TRIM(nombre) <> '' AND TRIM(nombre) <> '0' ORDER BY nombre LIMIT 20");
            } else {
                $stmt = $pdo->prepare("SELECT id_region, nombre FROM regiones WHERE TRIM(nombre) <> '' AND TRIM(nombre) <> '0' AND nombre LIKE ? ORDER BY nombre LIMIT 20");
                $stmt->execute($params);
            }
            echo json_encode($stmt->fetchAll());
        } catch (\PDOException $e) {
             http_response_code(500);
             echo json_encode(['error' => 'Error consulta región: ' . $e->getMessage()]);
        }
        break;

    // --- BÚSQUEDA DE DISTRITOS (Filtro corregido) ---
    case 'distrito':
        $hasRegion = !empty($_GET['region_id']);
        if (empty($params) && !$hasRegion) { echo json_encode([]); break; }
        $sql = "SELECT dis.id_distrito, dis.nombre
                FROM distritos AS dis";
        $joins = "";
        $conditions = [];
        $queryParams = [];
        if (!empty($params)) {
            $conditions[] = "dis.nombre LIKE ?";
            $queryParams[] = $params[0];
        }

        // Filtro por ID de región
        if ($hasRegion) {
             if (!ctype_digit((string)$_GET['region_id'])) {
                 http_response_code(400); echo json_encode(['error' => 'region_id inválido']); break;
             }
             // El JOIN es necesario SOLO si filtramos por región
             $joins .= " JOIN regiones AS reg ON dis.id_region_fk = reg.id_region";
             $conditions[] = "reg.id_region = ?";
             $queryParams[] = $_GET['region_id']; // Añade region_id a los parámetros
        }
        $whereClause = !empty($conditions) ? " WHERE " . implode(" AND ", $conditions) : "";
        $sql .= $joins . $whereClause . " ORDER BY dis.nombre LIMIT 50";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($queryParams); // Usa los parámetros construidos
            echo json_encode($stmt->fetchAll());
        } catch (\PDOException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Error en consulta de distrito: ' . $e->getMessage(), 'sql' => $sql, 'params' => $queryParams]);
        }
        break;

    // --- BÚSQUEDA DE MUNICIPIOS (Filtro corregido y DISTINCT para los 570 municipios) ---
    case 'municipio':
        $hasParent = !empty($_GET['distrito_id']) || !empty($_GET['region_id']);
        if (empty($params) && !$hasParent) { echo json_encode([]); break; }
        $sql = "SELECT DISTINCT mun.id_municipio_inegi, mun.nombre
                FROM municipios AS mun";
        $joins = "";
        $conditions = [];
        $queryParams = [];
        if (!empty($params)) {
            $conditions[] = "mun.nombre LIKE ?";
            $queryParams[] = $params[0];
        }

        // Filtro por ID de distrito
        if (!empty($_GET['distrito_id'])) {
            if (!ctype_digit((string)$_GET['distrito_id'])) {
                http_response_code(400); echo json_encode(['error' => 'distrito_id inválido']); break;
            }
            $joins .= " JOIN distritos AS dis ON mun.id_distrito_fk = dis.id_distrito";
            $conditions[] = "dis.id_distrito = ?";
            $queryParams[] = $_GET['distrito_id'];
        }
        // Filtro ADICIONAL por ID de región (si se busca municipio sin saber distrito)
        else if (!empty($_GET['region_id'])) {
             if (!ctype_digit((string)$_GET['region_id'])) {
                http_response_code(400); echo json_encode(['error' => 'region_id inválido para municipio']); break;
             }
             $joins .= " JOIN distritos AS dis ON mun.id_distrito_fk = dis.id_distrito";
             $joins .= " JOIN regiones AS reg ON dis.id_region_fk = reg.id_region";
             $conditions[] = "reg.id_region = ?";
             $queryParams[] = $_GET['region_id'];
        }

        $whereClause = !empty($conditions) ? " WHERE " . implode(" AND ", $conditions) : "";
        $sql .= $joins . $whereClause . " ORDER BY mun.nombre LIMIT 570";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($queryParams);
            echo json_encode($stmt->fetchAll());
        } catch (\PDOException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Error en consulta de municipio: ' . $e->getMessage(), 'sql' => $sql, 'params' => $queryParams]);
        }
        break;

    // --- BÚSQUEDA DE LOCALIDADES (Asentamientos - Filtro corregido) ---
    case 'localidad':
        if (empty($params)) { echo json_encode([]); break; }
        $sql = "SELECT asen.id_asentamiento, asen.nombre, asen.tipo_asentamiento, asen.codigo_postal
                FROM asentamientos AS asen";
        $joins = "";
        $whereClause = " WHERE asen.nombre LIKE ?";
        $queryParams = $params;

        // Filtro por ID de municipio
        if (!empty($_GET['municipio_id'])) {
             if (!ctype_digit((string)$_GET['municipio_id'])) {
                 http_response_code(400); echo json_encode(['error' => 'municipio_id inválido']); break;
             }
             $whereClause .= " AND asen.id_municipio_fk = ?";
             $queryParams[] = $_GET['municipio_id'];
        }
         // Filtros adicionales (si se busca localidad sin saber municipio)
        else if (!empty($_GET['distrito_id'])) {
            // ... (código igual que en la versión anterior para joins y params) ...
            if (!ctype_digit((string)$_GET['distrito_id'])) { http_response_code(400); echo json_encode(['error'=>'distrito_id inválido']); break; }
            $joins .= " JOIN municipios AS mun ON asen.id_municipio_fk = mun.id_municipio_inegi JOIN distritos AS dis ON mun.id_distrito_fk = dis.id_distrito";
            $whereClause .= " AND dis.id_distrito = ?";
            $queryParams[] = $_GET['distrito_id'];
        }
        else if (!empty($_GET['region_id'])) {
            // ... (código igual que en la versión anterior para joins y params) ...
             if (!ctype_digit((string)$_GET['region_id'])) { http_response_code(400); echo json_encode(['error'=>'region_id inválido']); break; }
            $joins .= " JOIN municipios AS mun ON asen.id_municipio_fk = mun.id_municipio_inegi JOIN distritos AS dis ON mun.id_distrito_fk = dis.id_distrito JOIN regiones AS reg ON dis.id_region_fk = reg.id_region";
            $whereClause .= " AND reg.id_region = ?";
            $queryParams[] = $_GET['region_id'];
        }

        $sql .= $joins . $whereClause . " ORDER BY asen.nombre LIMIT 50";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($queryParams);
            echo json_encode($stmt->fetchAll());
        } catch (\PDOException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Error en consulta de localidad: ' . $e->getMessage(), 'sql' => $sql, 'params' => $queryParams]);
        }
        break;

    // --- OBTENER DETALLES COMPLETOS (Más robusto) ---
    case 'get_full_details':
        $sql = "";
        $params_details = []; // Parámetros específicos para esta consulta

        // Nombres de columnas consistentes
        $selectReg = "reg.id_region AS region_id, reg.nombre AS region_nombre";
        $selectDis = "dis.id_distrito AS distrito_id, dis.nombre AS distrito_nombre";
        $selectMun = "mun.id_municipio_inegi AS municipio_id, mun.nombre AS municipio_nombre";
        $selectLoc = "asen.id_asentamiento AS localidad_id, asen.nombre AS localidad_nombre, asen.tipo_asentamiento, asen.codigo_postal";

        $provided_id = null;

        // Determina la consulta según el ID proporcionado
        if (!empty($_GET['localidad_id'])) {
            $provided_id = $_GET['localidad_id'];
            $sql = "SELECT $selectReg, $selectDis, $selectMun, $selectLoc
                    FROM asentamientos AS asen
                    LEFT JOIN municipios AS mun ON asen.id_municipio_fk = mun.id_municipio_inegi
                    LEFT JOIN distritos AS dis ON mun.id_distrito_fk = dis.id_distrito
                    LEFT JOIN regiones AS reg ON dis.id_region_fk = reg.id_region
                    WHERE asen.id_asentamiento = ? LIMIT 1";
        }
        else if (!empty($_GET['municipio_id'])) {
            $provided_id = $_GET['municipio_id'];
            $sql = "SELECT $selectReg, $selectDis, $selectMun
                    FROM municipios AS mun
                    LEFT JOIN distritos AS dis ON mun.id_distrito_fk = dis.id_distrito
                    LEFT JOIN regiones AS reg ON dis.id_region_fk = reg.id_region
                    WHERE mun.id_municipio_inegi = ? LIMIT 1";
        }
        else if (!empty($_GET['distrito_id'])) {
            $provided_id = $_GET['distrito_id'];
            $sql = "SELECT $selectReg, $selectDis
                    FROM distritos AS dis
                    LEFT JOIN regiones AS reg ON dis.id_region_fk = reg.id_region
                    WHERE dis.id_distrito = ? LIMIT 1";
        }
        else if (!empty($_GET['region_id'])) {
            $provided_id = $_GET['region_id'];
            $sql = "SELECT $selectReg FROM regiones AS reg WHERE reg.id_region = ? LIMIT 1";
        }

        // Validar el ID
        if ($provided_id === null || !ctype_digit((string)$provided_id)) {
             http_response_code(400);
             echo json_encode(['error' => 'ID no proporcionado o inválido para get_full_details.']);
             break;
        }
        $params_details[] = $provided_id;

        // Ejecutar la consulta
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params_details);
            $result = $stmt->fetch(); // fetch() devuelve false si no hay resultados

            if ($result) {
                 // Asegurar que todas las claves esperadas por JS existan (incluso si son null)
                 $response = [
                     'region_id' => $result['region_id'] ?? null,
                     'region_nombre' => $result['region_nombre'] ?? null,
                     'distrito_id' => $result['distrito_id'] ?? null,
                     'distrito_nombre' => $result['distrito_nombre'] ?? null,
                     'municipio_id' => $result['municipio_id'] ?? null,
                     'municipio_nombre' => $result['municipio_nombre'] ?? null,
                     'localidad_id' => $result['localidad_id'] ?? null,
                     'localidad_nombre' => $result['localidad_nombre'] ?? null,
                     'tipo_asentamiento' => $result['tipo_asentamiento'] ?? null,
                     'codigo_postal' => $result['codigo_postal'] ?? null,
                 ];
                 echo json_encode($response);
            } else {
                 // Si no se encontró el ID en la base de datos
                 http_response_code(404); // Not Found
                 echo json_encode(['error' => 'No se encontraron detalles para el ID: ' . htmlspecialchars($provided_id)]);
            }
        } catch (\PDOException $e) {
            // Error durante la ejecución
            http_response_code(500);
            echo json_encode(['error' => 'Error en consulta get_full_details: ' . $e->getMessage(), 'sql' => $sql, 'params' => $params_details]);
        }
        break;

    // --- RESPUESTA POR DEFECTO ---
    default:
        http_response_code(400); // Bad Request
        echo json_encode(['error' => 'Tipo de solicitud no válida. Tipo recibido: ' . htmlspecialchars($type)]);
        break;
}
?>