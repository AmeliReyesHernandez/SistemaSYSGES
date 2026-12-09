<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../seccion.php';
require_once __DIR__ . '/../../../db/config.php';

$vista = isset($_GET['vista']) ? trim($_GET['vista']) : 'todos';
$q     = isset($_GET['q']) ? trim($_GET['q']) : '';

/**
 * Normaliza texto a minúsculas sin acentos ni eñes para comparar palabras clave.
 */
function normalizarBusquedaPrincipal(string $texto): string
{
    $texto = mb_strtolower(trim($texto), 'UTF-8');
    $reemplazos = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n',
    ];
    return strtr($texto, $reemplazos);
}

/**
 * Detecta si la búsqueda menciona un mes en español y devuelve su número (1..12) o null.
 */
function detectarMesEnBusqueda(string $qNorm): ?int
{
    $meses = [
        'enero'      => 1,
        'febrero'    => 2,
        'marzo'      => 3,
        'abril'      => 4,
        'mayo'       => 5,
        'junio'      => 6,
        'julio'      => 7,
        'agosto'     => 8,
        'septiembre' => 9,
        'setiembre'  => 9,
        'octubre'    => 10,
        'noviembre'  => 11,
        'diciembre'  => 12,
    ];
    foreach ($meses as $nombre => $num) {
        if (preg_match('/\b' . $nombre . '\b/', $qNorm)) {
            return $num;
        }
    }
    return null;
}

/**
 * Divide la búsqueda en palabras útiles (ignorando conectores cortos).
 */
function extraerTokensBusqueda(string $q): array
{
    $stopwords = ['de', 'del', 'la', 'las', 'el', 'los', 'en', 'con', 'por', 'para', 'y', 'o', 'a', 'un', 'una'];
    $partes = preg_split('/\s+/', trim($q)) ?: [];
    $tokens = [];
    foreach ($partes as $p) {
        $pLimpio = trim($p);
        if ($pLimpio === '') {
            continue;
        }
        $pNorm = normalizarBusquedaPrincipal($pLimpio);
        if (in_array($pNorm, $stopwords, true)) {
            continue;
        }
        $tokens[] = $pLimpio;
    }
    return $tokens;
}

$qNorm = normalizarBusquedaPrincipal($q);
$mesDetectado = $qNorm !== '' ? detectarMesEnBusqueda($qNorm) : null;
$esConsultaCumple = $qNorm !== '' && (strpos($qNorm, 'cumple') !== false || strpos($qNorm, 'nacimiento') !== false);
$esConsultaHoy = $qNorm !== '' && (bool)preg_match('/\bhoy\b/', $qNorm);

try {
    if ($vista === 'donativos_recientes') {
        $where = [];
        $params = [];

        if ($q !== '') {
            if ($mesDetectado !== null && preg_match('/^(en\s+|de\s+|del\s+mes\s+de\s+)?(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre)$/', $qNorm)) {
                $where[] = "MONTH(d.FechaDonacion) = :mesDon";
                $params[':mesDon'] = $mesDetectado;
            } else {
                $tokens = extraerTokensBusqueda($q);
                if (empty($tokens)) {
                    $tokens = [$q];
                }
                foreach ($tokens as $idx => $tok) {
                    $tokNorm = normalizarBusquedaPrincipal($tok);
                    $k = ":qd{$idx}";
                    if ($tokNorm === 'deducible' || $tokNorm === 'recibo' || $tokNorm === 'cfdi') {
                        $where[] = "COALESCE(d.RequiereRecibo, 0) = 1";
                    } else {
                        $tokSinGato = ltrim($tok, '#');
                        $kNum = ":qdn{$idx}";
                        $where[] = "(
                            CONCAT(dn.Nombre, ' ', dn.ApellidoPaterno, ' ', COALESCE(dn.ApellidoMaterno, '')) LIKE $k
                            OR COALESCE(dn.Email, '') LIKE $k
                            OR COALESCE(d.TipoDonacion, '') LIKE $k
                            OR COALESCE(d.DescripcionEspecie, '') LIKE $k
                            OR CAST(d.MontoDonacion AS CHAR) LIKE $k
                            OR CAST(d.ID_Donativo AS CHAR) = $kNum
                        )";
                        $params[$k] = "%$tok%";
                        $params[$kNum] = $tokSinGato;
                    }
                }
            }
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $conn->prepare("
            SELECT d.ID_Donativo, d.MontoDonacion, d.TipoDonacion, d.DescripcionEspecie, d.FechaDonacion,
                   dn.ID_Donante,
                   TRIM(CONCAT(dn.Nombre, ' ', dn.ApellidoPaterno, ' ', COALESCE(dn.ApellidoMaterno, ''))) AS NombreCompleto,
                   dn.Email
            FROM donativos d
            INNER JOIN donantes dn ON d.ID_Donante = dn.ID_Donante
            $whereSql
            ORDER BY d.FechaDonacion DESC, d.ID_Donativo DESC
            LIMIT 80
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success'   => true,
            'tipo'      => 'donativos',
            'total'     => count($rows),
            'registros' => $rows
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Consultas de donantes
    $where = [];
    $params = [];
    $order = 'd.ID_Donante DESC';

    // Si el usuario escribió explícitamente un cumpleaños o mes en el buscador, priorizar ese filtro sobre cumples_mes
    $ignorarVistaCumples = ($vista === 'cumples_mes' && ($esConsultaCumple || $mesDetectado !== null));

    switch ($vista) {
        case 'cumples_mes':
            if (!$ignorarVistaCumples) {
                $where[] = "d.FechaNacimiento IS NOT NULL AND MONTH(d.FechaNacimiento) = MONTH(CURDATE())";
                $order = "DAY(d.FechaNacimiento) ASC, d.Nombre ASC";
            }
            break;
        case 'activos':
            $where[] = "COALESCE(d.Estatus, 'Activo') = 'Activo'";
            $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            break;
        case 'inactivos':
            $where[] = "d.Estatus = 'Inactivo'";
            $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            break;
        case 'con_rfc':
            $where[] = "d.RFC IS NOT NULL AND TRIM(d.RFC) != ''";
            $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            break;
        case 'recientes':
            $order = "d.ID_Donante DESC";
            break;
        case 'todos':
        default:
            $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            break;
    }

    if ($q !== '') {
        if ($esConsultaCumple) {
            if ($esConsultaHoy) {
                $where[] = "d.FechaNacimiento IS NOT NULL AND DATE_FORMAT(d.FechaNacimiento, '%m-%d') = DATE_FORMAT(CURDATE(), '%m-%d')";
                $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            } elseif ($mesDetectado !== null) {
                $where[] = "d.FechaNacimiento IS NOT NULL AND MONTH(d.FechaNacimiento) = :mesCumple";
                $params[':mesCumple'] = $mesDetectado;
                $order = "DAY(d.FechaNacimiento) ASC, d.Nombre ASC";
            } else {
                // "cumpleaños" / "cumpleaños del mes" / "cumpleaños de este mes"
                if (strpos($qNorm, 'todos') !== false) {
                    $where[] = "d.FechaNacimiento IS NOT NULL";
                    $order = "MONTH(d.FechaNacimiento) ASC, DAY(d.FechaNacimiento) ASC, d.Nombre ASC";
                } else {
                    $where[] = "d.FechaNacimiento IS NOT NULL AND MONTH(d.FechaNacimiento) = MONTH(CURDATE())";
                    $order = "DAY(d.FechaNacimiento) ASC, d.Nombre ASC";
                }
            }
        } elseif ($mesDetectado !== null && preg_match('/^(en\s+|de\s+|mes\s+de\s+)?(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre)$/', $qNorm)) {
            // Si escribió solo el nombre de un mes (ej. "noviembre" o "en diciembre"), busca cumpleaños O donativos de ese mes
            $where[] = "(
                (d.FechaNacimiento IS NOT NULL AND MONTH(d.FechaNacimiento) = :mesSolo)
                OR EXISTS (
                    SELECT 1 FROM donativos dmes
                    WHERE dmes.ID_Donante = d.ID_Donante
                      AND dmes.FechaDonacion IS NOT NULL
                      AND MONTH(dmes.FechaDonacion) = :mesSoloDon
                )
            )";
            $params[':mesSolo'] = $mesDetectado;
            $params[':mesSoloDon'] = $mesDetectado;
            $order = "DAY(d.FechaNacimiento) ASC, d.Nombre ASC";
        } elseif (in_array($qNorm, ['activo', 'activos'], true)) {
            $where[] = "COALESCE(d.Estatus, 'Activo') = 'Activo'";
        } elseif (in_array($qNorm, ['inactivo', 'inactivos'], true)) {
            $where[] = "d.Estatus = 'Inactivo'";
        } elseif (in_array($qNorm, ['rfc', 'con rfc', 'datos fiscales', 'fiscal'], true)) {
            $where[] = "d.RFC IS NOT NULL AND TRIM(d.RFC) != ''";
        } else {
            // Búsqueda flexible por palabras en todos los campos del donante y sus donativos/actividades
            $tokens = extraerTokensBusqueda($q);
            if (empty($tokens)) {
                $tokens = [$q];
            }

            foreach ($tokens as $idx => $tok) {
                $tokNorm = normalizarBusquedaPrincipal($tok);
                $mesTok = detectarMesEnBusqueda($tokNorm);
                if ($mesTok !== null) {
                    $kMes1 = ":mesT1_{$idx}";
                    $kMes2 = ":mesT2_{$idx}";
                    $where[] = "(
                        (d.FechaNacimiento IS NOT NULL AND MONTH(d.FechaNacimiento) = $kMes1)
                        OR EXISTS (
                            SELECT 1 FROM donativos dmt
                            WHERE dmt.ID_Donante = d.ID_Donante
                              AND dmt.FechaDonacion IS NOT NULL
                              AND MONTH(dmt.FechaDonacion) = $kMes2
                        )
                    )";
                    $params[$kMes1] = $mesTok;
                    $params[$kMes2] = $mesTok;
                    continue;
                }

                $k = ":q{$idx}";
                $kExact = ":qe{$idx}";
                $tokSinGato = ltrim($tok, '#');
                $where[] = "(
                    TRIM(CONCAT(d.Nombre, ' ', d.ApellidoPaterno, ' ', COALESCE(d.ApellidoMaterno, ''))) LIKE $k
                    OR COALESCE(d.Email, '') LIKE $k
                    OR COALESCE(d.Telefono, '') LIKE $k
                    OR COALESCE(d.RFC, '') LIKE $k
                    OR COALESCE(d.Domicilio, '') LIKE $k
                    OR COALESCE(d.Ciudad, '') LIKE $k
                    OR COALESCE(d.Estado, '') LIKE $k
                    OR COALESCE(d.Ocupacion, '') LIKE $k
                    OR COALESCE(d.RazonSocialFiscal, '') LIKE $k
                    OR COALESCE(d.Estatus, 'Activo') LIKE $k
                    OR CAST(d.ID_Donante AS CHAR) = $kExact
                    OR EXISTS (
                        SELECT 1 FROM donativos dsub
                        WHERE dsub.ID_Donante = d.ID_Donante
                          AND (
                              COALESCE(dsub.TipoDonacion, '') LIKE $k
                              OR COALESCE(dsub.DescripcionEspecie, '') LIKE $k
                              OR CAST(dsub.MontoDonacion AS CHAR) LIKE $k
                              OR CAST(dsub.ID_Donativo AS CHAR) = $kExact
                          )
                    )
                )";
                $params[$k] = "%$tok%";
                $params[$kExact] = $tokSinGato;
            }
        }
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = $conn->prepare("
        SELECT d.ID_Donante,
               d.Nombre,
               TRIM(CONCAT(d.Nombre, ' ', d.ApellidoPaterno, ' ', COALESCE(d.ApellidoMaterno, ''))) AS NombreCompleto,
               d.Email,
               d.Telefono,
               d.Ciudad,
               d.Estado,
               d.RFC,
               d.FechaNacimiento,
               d.UltimoCumpleEnviado,
               COALESCE(d.Estatus, 'Activo') AS Estatus,
               COALESCE(SUM(dn.MontoDonacion), 0) AS TotalDonado,
               COUNT(dn.ID_Donativo) AS NumDonaciones
        FROM donantes d
        LEFT JOIN donativos dn ON d.ID_Donante = dn.ID_Donante
        $whereSql
        GROUP BY d.ID_Donante
        ORDER BY $order
        LIMIT 80
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success'   => true,
        'tipo'      => 'donantes',
        'total'     => count($rows),
        'registros' => $rows
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
