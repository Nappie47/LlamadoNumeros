<?php
/**
 * Parser nativo de planillas de citaciones RAYEN (ESTADO CITACIONES).
 * Soporta .xlsx (ZipArchive + DOMDocument), .xls (tabla HTML) y .csv.
 * 100% compatible con PHP 5.6+ sin librerías externas ni Composer.
 */

/**
 * Normaliza un texto de encabezado para emparejar columnas sin tildes/puntuación.
 */
function parser_norm_header($str)
{
    $s = trim((string) $str);
    if ($s === '') {
        return '';
    }
    $s = parser_to_utf8($s);
    $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    $map = array(
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
        '°' => '', 'º' => '', '.' => ' ', '_' => ' ', '-' => ' ', '/' => ' ',
    );
    $s = strtr($s, $map);
    $s = preg_replace('/\s+/', ' ', $s);
    return trim($s);
}

/**
 * Asegura codificación UTF-8 limpia (útil para CSV exportados en Windows-1252).
 */
function parser_to_utf8($str)
{
    $s = (string) $str;
    if ($s === '') {
        return '';
    }
    // Quitar BOM UTF-8
    if (substr($s, 0, 3) === "\xEF\xBB\xBF") {
        $s = substr($s, 3);
    }
    if (function_exists('mb_check_encoding') && !mb_check_encoding($s, 'UTF-8')) {
        $s = @mb_convert_encoding($s, 'UTF-8', 'Windows-1252,ISO-8859-1');
    }
    return trim($s);
}

/**
 * Convierte referencia de columna Excel ('A' => 0, 'Z' => 25, 'AA' => 26, 'BK' => 62).
 */
function parser_col_ref_to_index($cellRef)
{
    if (!preg_match('/^([A-Za-z]+)/', (string) $cellRef, $m)) {
        return -1;
    }
    $letters = strtoupper($m[1]);
    $len = strlen($letters);
    $idx = 0;
    for ($i = 0; $i < $len; $i++) {
        $idx = $idx * 26 + (ord($letters[$i]) - 64);
    }
    return $idx - 1;
}

/**
 * Normaliza la hora de cita a formato HH:MM (soporta serial/fracción Excel y texto).
 */
function normalize_hora_cita($val)
{
    $s = trim((string) $val);
    if ($s === '' || $s === '--' || $s === '-') {
        return '';
    }

    // Formato HH:MM o HH:MM:SS
    if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?/', $s, $m)) {
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($h >= 0 && $h <= 23 && $min >= 0 && $min <= 59) {
            return sprintf('%02d:%02d', $h, $min);
        }
    }

    // Número decimal / fracción de día de Excel (ej: 0.375 => 09:00 o 46379.375)
    $numCandidate = str_replace(',', '.', $s);
    if (is_numeric($numCandidate)) {
        $f = (float) $numCandidate;
        if ($f >= 0) {
            $frac = $f - floor($f);
            $totalMinutes = (int) round($frac * 1440);
            if ($totalMinutes === 1440) {
                $totalMinutes = 0;
            }
            $h = (int) floor($totalMinutes / 60);
            $min = $totalMinutes % 60;
            if ($h >= 0 && $h <= 23 && $min >= 0 && $min <= 59) {
                return sprintf('%02d:%02d', $h, $min);
            }
        }
    }

    return '';
}

/**
 * Normaliza fecha de cita a formato dd/mm/YYYY (soporta serial numérico Excel).
 */
function normalize_fecha_cita($val)
{
    $s = trim((string) $val);
    if ($s === '' || $s === '--' || $s === '-') {
        return '';
    }
    if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $s)) {
        return $s;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }
    $numCandidate = str_replace(',', '.', $s);
    if (is_numeric($numCandidate)) {
        $serial = (float) $numCandidate;
        if ($serial > 25000 && $serial < 80000) {
            // Época Excel Windows: 1899-12-30
            $unix = (int) round(($serial - 25569) * 86400);
            if ($unix > 0) {
                return gmdate('d/m/Y', $unix);
            }
        }
    }
    return str_sub_utf8($s, 0, 20);
}

/**
 * Lee todas las filas de un archivo .xlsx usando ZipArchive + DOMDocument.
 */
function parser_read_xlsx_rows($filePath)
{
    if (!class_exists('ZipArchive')) {
        throw new Exception('La extensión ZipArchive de PHP no está habilitada. Exporte la planilla como CSV o habilite php_zip en php.ini.');
    }

    $zip = new ZipArchive();
    $res = $zip->open($filePath);
    if ($res !== true) {
        throw new Exception('No se pudo abrir el archivo .xlsx. Verifique que no esté dañado o protegido.');
    }

    $sharedStrings = array();
    $ssXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssXml !== false && $ssXml !== '') {
        $prevErr = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        if (@$dom->loadXML($ssXml)) {
            $siNodes = $dom->getElementsByTagName('si');
            for ($i = 0; $i < $siNodes->length; $i++) {
                $tNodes = $siNodes->item($i)->getElementsByTagName('t');
                $text = '';
                for ($j = 0; $j < $tNodes->length; $j++) {
                    $text .= $tNodes->item($j)->nodeValue;
                }
                $sharedStrings[] = $text;
            }
        }
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);
    }

    // Ubicar la primera hoja desde workbook.xml + workbook.xml.rels
    $sheetPath = 'xl/worksheets/sheet1.xml';
    $wbXml = $zip->getFromName('xl/workbook.xml');
    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

    if ($wbXml !== false && $relsXml !== false) {
        $prevErr = libxml_use_internal_errors(true);
        $firstRid = '';
        $wbDom = new DOMDocument();
        if (@$wbDom->loadXML($wbXml)) {
            $sheets = $wbDom->getElementsByTagName('sheet');
            if ($sheets->length > 0) {
                $sheetEl = $sheets->item(0);
                $firstRid = $sheetEl->getAttribute('r:id');
                if ($firstRid === '') {
                    $firstRid = $sheetEl->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
                }
            }
        }
        if ($firstRid !== '') {
            $relsDom = new DOMDocument();
            if (@$relsDom->loadXML($relsXml)) {
                $rels = $relsDom->getElementsByTagName('Relationship');
                for ($k = 0; $k < $rels->length; $k++) {
                    $rel = $rels->item($k);
                    if ($rel->getAttribute('Id') === $firstRid) {
                        $target = ltrim(str_replace('\\', '/', $rel->getAttribute('Target')), '/');
                        if (strpos($target, 'xl/') === 0) {
                            $sheetPath = $target;
                        } else {
                            $sheetPath = 'xl/' . $target;
                        }
                        break;
                    }
                }
            }
        }
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);
    }

    $sheetXml = $zip->getFromName($sheetPath);
    if ($sheetXml === false) {
        // Fallback: primera hoja disponible en xl/worksheets/
        for ($idx = 0; $idx < $zip->numFiles; $idx++) {
            $name = $zip->getNameIndex($idx);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                $sheetXml = $zip->getFromIndex($idx);
                break;
            }
        }
    }

    $zip->close();

    if ($sheetXml === false || $sheetXml === '') {
        throw new Exception('No se encontró ninguna hoja de datos dentro del archivo .xlsx.');
    }

    $rows = array();
    $prevErr = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    if (!@$dom->loadXML($sheetXml)) {
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);
        throw new Exception('No se pudo leer el contenido XML de la hoja Excel.');
    }

    $rowNodes = $dom->getElementsByTagName('row');
    for ($r = 0; $r < $rowNodes->length; $r++) {
        $rowEl = $rowNodes->item($r);
        $cellNodes = $rowEl->getElementsByTagName('c');
        $rowArr = array();
        $nextCol = 0;
        $maxCol = -1;

        for ($c = 0; $c < $cellNodes->length; $c++) {
            $cellEl = $cellNodes->item($c);
            $ref = $cellEl->getAttribute('r');
            $colIdx = parser_col_ref_to_index($ref);
            if ($colIdx < 0) {
                $colIdx = $nextCol;
            }
            $nextCol = $colIdx + 1;

            $type = $cellEl->getAttribute('t');
            $value = '';

            if ($type === 'inlineStr') {
                $tNodes = $cellEl->getElementsByTagName('t');
                for ($ti = 0; $ti < $tNodes->length; $ti++) {
                    $value .= $tNodes->item($ti)->nodeValue;
                }
            } else {
                $vNodes = $cellEl->getElementsByTagName('v');
                if ($vNodes->length > 0) {
                    $rawV = $vNodes->item(0)->nodeValue;
                    if ($type === 's') {
                        $sIdx = (int) $rawV;
                        $value = isset($sharedStrings[$sIdx]) ? $sharedStrings[$sIdx] : '';
                    } elseif ($type === 'b') {
                        $value = ($rawV === '1') ? '1' : '0';
                    } else {
                        $value = $rawV;
                    }
                }
            }

            $rowArr[$colIdx] = trim((string) $value);
            if ($colIdx > $maxCol) {
                $maxCol = $colIdx;
            }
        }

        if ($maxCol >= 0) {
            $dense = array();
            for ($ci = 0; $ci <= $maxCol; $ci++) {
                $dense[$ci] = isset($rowArr[$ci]) ? $rowArr[$ci] : '';
            }
            $rows[] = $dense;
        }
    }

    libxml_clear_errors();
    libxml_use_internal_errors($prevErr);
    return $rows;
}

/**
 * Lee filas desde un archivo .xls exportado como tabla HTML.
 */
function parser_read_html_table_rows($filePath)
{
    $html = @file_get_contents($filePath);
    if ($html === false || trim($html) === '') {
        throw new Exception('El archivo .xls está vacío o no pudo leerse.');
    }
    $html = parser_to_utf8($html);

    $rows = array();
    $prevErr = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);

    $trNodes = $dom->getElementsByTagName('tr');
    for ($i = 0; $i < $trNodes->length; $i++) {
        $tr = $trNodes->item($i);
        $rowArr = array();
        foreach ($tr->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $tag = strtolower($child->nodeName);
                if ($tag === 'th' || $tag === 'td') {
                    $rowArr[] = trim(preg_replace('/\s+/', ' ', parser_to_utf8($child->nodeValue)));
                }
            }
        }
        if (!empty($rowArr)) {
            $rows[] = $rowArr;
        }
    }

    libxml_clear_errors();
    libxml_use_internal_errors($prevErr);
    return $rows;
}

/**
 * Lee filas desde un archivo CSV detectando delimitador (;, , o tab).
 */
function parser_read_csv_rows($filePath)
{
    $raw = @file_get_contents($filePath);
    if ($raw === false || trim($raw) === '') {
        throw new Exception('El archivo CSV está vacío o no pudo leerse.');
    }
    $raw = parser_to_utf8($raw);

    $firstLineEnd = strpos($raw, "\n");
    $firstLine = ($firstLineEnd !== false) ? substr($raw, 0, $firstLineEnd) : $raw;
    $countSemi = substr_count($firstLine, ';');
    $countComma = substr_count($firstLine, ',');
    $countTab = substr_count($firstLine, "\t");

    $delim = ';';
    if ($countTab > $countSemi && $countTab > $countComma) {
        $delim = "\t";
    } elseif ($countComma > $countSemi) {
        $delim = ',';
    }

    $rows = array();
    $fp = fopen('php://memory', 'r+');
    fwrite($fp, $raw);
    rewind($fp);

    while (($line = fgetcsv($fp, 0, $delim)) !== false) {
        $cleaned = array();
        $hasData = false;
        foreach ($line as $cell) {
            $val = trim((string) $cell);
            if ($val !== '') {
                $hasData = true;
            }
            $cleaned[] = $val;
        }
        if ($hasData) {
            $rows[] = $cleaned;
        }
    }
    fclose($fp);
    return $rows;
}

/**
 * Mapea los índices de las columnas buscadas según los encabezados de la fila.
 */
function parser_map_columns($headerRow)
{
    $aliases = array(
        'id_atencion'   => array('id atencion', 'id_atencion'),
        'estado'        => array('estado'),
        'rut'           => array('rut', 'run'),
        'paciente'      => array('nombres', 'nombre', 'paciente', 'nombre paciente', 'nombres paciente'),
        'fecha_cita'    => array('fecha cita', 'fecha'),
        'hora_cita'     => array('hora cita', 'hora', 'hora citacion'),
        'agenda'        => array('agenda', 'box', 'especialidad o box', 'especialidad box'),
        'profesional'   => array('profesional', 'medico', 'nombre profesional'),
        'tipo_atencion' => array('tipo atencion', 'prestacion', 'tipo'),
    );

    $map = array();
    foreach ($headerRow as $colIdx => $rawName) {
        $norm = parser_norm_header($rawName);
        if ($norm === '') {
            continue;
        }
        foreach ($aliases as $field => $names) {
            if (isset($map[$field])) {
                continue;
            }
            if (in_array($norm, $names, true)) {
                $map[$field] = (int) $colIdx;
                break;
            }
        }
    }

    return $map;
}

/**
 * Parsea un archivo de citaciones (.xlsx, .xls HTML o .csv) y retorna citas normalizadas.
 */
function parse_citaciones_file($filePath, $originalName)
{
    $fh = @fopen($filePath, 'rb');
    if (!$fh) {
        throw new Exception('No se pudo leer el archivo subido: ' . $originalName);
    }
    $head = (string) fread($fh, 256);
    fclose($fh);

    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $rows = array();

    if (substr($head, 0, 4) === "PK\x03\x04" || $ext === 'xlsx') {
        $rows = parser_read_xlsx_rows($filePath);
    } elseif (stripos($head, '<html') !== false || stripos($head, '<table') !== false || stripos($head, '<meta') !== false) {
        $rows = parser_read_html_table_rows($filePath);
    } elseif ($ext === 'xls' && substr($head, 0, 4) === "\xD0\xCF\x11\xE0") {
        throw new Exception('El archivo "' . $originalName . '" está en formato Excel binario antiguo (.xls). Ábralo en Excel y guárdelo como .xlsx o .csv.');
    } else {
        $rows = parser_read_csv_rows($filePath);
    }

    if (empty($rows)) {
        throw new Exception('El archivo "' . $originalName . '" no contiene filas legibles.');
    }

    // Buscar fila de encabezados en las primeras 10 filas
    $headerIdx = -1;
    $colMap = array();
    $searchLimit = min(count($rows), 10);

    for ($i = 0; $i < $searchLimit; $i++) {
        $candidate = parser_map_columns($rows[$i]);
        if (isset($candidate['paciente']) && isset($candidate['hora_cita'])) {
            $headerIdx = $i;
            $colMap = $candidate;
            break;
        }
    }

    if ($headerIdx < 0) {
        throw new Exception('No se encontraron las columnas "Nombres" y "Hora Cita" en "' . $originalName . '". Verifique que sea una exportación ESTADO CITACIONES de RAYEN.');
    }

    $citas = array();
    $totalRows = count($rows);

    for ($r = $headerIdx + 1; $r < $totalRows; $r++) {
        $row = $rows[$r];
        $paciente = isset($colMap['paciente'], $row[$colMap['paciente']]) ? parser_to_utf8($row[$colMap['paciente']]) : '';
        $horaRaw = isset($colMap['hora_cita'], $row[$colMap['hora_cita']]) ? $row[$colMap['hora_cita']] : '';
        $horaCita = normalize_hora_cita($horaRaw);

        if ($paciente === '' || $horaCita === '') {
            continue;
        }

        $idAtencion = isset($colMap['id_atencion'], $row[$colMap['id_atencion']]) ? trim((string) $row[$colMap['id_atencion']]) : '';
        $rut = isset($colMap['rut'], $row[$colMap['rut']]) ? parser_to_utf8($row[$colMap['rut']]) : '';
        $fechaRaw = isset($colMap['fecha_cita'], $row[$colMap['fecha_cita']]) ? $row[$colMap['fecha_cita']] : '';
        $fechaCita = normalize_fecha_cita($fechaRaw);
        $agenda = isset($colMap['agenda'], $row[$colMap['agenda']]) ? parser_to_utf8($row[$colMap['agenda']]) : '';
        $profesional = isset($colMap['profesional'], $row[$colMap['profesional']]) ? parser_to_utf8($row[$colMap['profesional']]) : '';
        $tipoAtencion = isset($colMap['tipo_atencion'], $row[$colMap['tipo_atencion']]) ? parser_to_utf8($row[$colMap['tipo_atencion']]) : '';

        if ($profesional === '') {
            $profesional = ($agenda !== '') ? $agenda : 'Profesional sin asignar';
        }
        if ($agenda === '') {
            $agenda = 'Box de atención';
        }

        $citas[] = array(
            'id_atencion'   => str_sub_utf8($idAtencion, 0, 40),
            'rut'           => str_sub_utf8($rut, 0, 25),
            'paciente'      => str_sub_utf8($paciente, 0, 150),
            'fecha_cita'    => str_sub_utf8($fechaCita, 0, 20),
            'hora_cita'     => $horaCita,
            'agenda'        => str_sub_utf8($agenda, 0, 150),
            'profesional'   => str_sub_utf8($profesional, 0, 120),
            'tipo_atencion' => str_sub_utf8($tipoAtencion, 0, 150),
        );
    }

    return $citas;
}
