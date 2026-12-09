<?php
/**
 * data_formatter.php — Détection, normalisation et structuration des données
 * (tableaux JSON, CSV, TSV, sorties de requêtes SQL, texte brut).
 */

function parseDelimitedRows(string $raw, string $delimiter): ?array
{
    $lines = preg_split('/\r\n|\r|\n/', trim($raw));
    if (!$lines || count($lines) < 2) {
        return null;
    }

    $parsedLines = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $parsedLines[] = str_getcsv($line, $delimiter, '"', '\\');
    }

    if (count($parsedLines) < 2) {
        return null;
    }

    $headers = array_map(static fn($h, $idx) => trim((string) $h) !== '' ? trim((string) $h) : 'col_' . ($idx + 1), $parsedLines[0], array_keys($parsedLines[0]));
    $colCount = count($headers);
    if ($colCount < 2 && $delimiter !== "\t") {
        // Un seul champ par ligne n'est généralement pas un tableau CSV fiable
        return null;
    }

    $rows = [];
    for ($i = 1, $len = count($parsedLines); $i < $len; $i++) {
        $cells = $parsedLines[$i];
        $assoc = [];
        for ($c = 0; $c < $colCount; $c++) {
            $assoc[$headers[$c]] = isset($cells[$c]) ? trim((string) $cells[$c]) : null;
        }
        $rows[] = $assoc;
    }

    return [
        'kind' => 'table',
        'columns' => $headers,
        'rows' => $rows,
        'row_count' => count($rows),
    ];
}

function parsePipeSqlTable(string $raw): ?array
{
    $lines = preg_split('/\r\n|\r|\n/', trim($raw));
    if (!$lines || count($lines) < 2) {
        return null;
    }

    $dataLines = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '') {
            continue;
        }
        // Ignorer les bordures ASCII (+---+---+) et séparateurs Markdown (|---|---|)
        if (preg_match('/^\+[-+]+\+$/', $trimmed)) {
            continue;
        }
        if (preg_match('/^\|[\s:|-]+\|$/', $trimmed)) {
            continue;
        }
        if (str_starts_with($trimmed, '|') && str_ends_with($trimmed, '|')) {
            $inner = substr($trimmed, 1, -1);
            $cells = array_map(static fn($v) => trim($v), explode('|', $inner));
            $dataLines[] = $cells;
        }
    }

    if (count($dataLines) < 2) {
        return null;
    }

    $headers = array_map(static fn($h, $idx) => $h !== '' ? $h : 'col_' . ($idx + 1), $dataLines[0], array_keys($dataLines[0]));
    $colCount = count($headers);
    $rows = [];
    for ($i = 1, $len = count($dataLines); $i < $len; $i++) {
        $cells = $dataLines[$i];
        $assoc = [];
        for ($c = 0; $c < $colCount; $c++) {
            $assoc[$headers[$c]] = $cells[$c] ?? null;
        }
        $rows[] = $assoc;
    }

    return [
        'kind' => 'table',
        'columns' => $headers,
        'rows' => $rows,
        'row_count' => count($rows),
    ];
}

function normalizeJsonTableStructure(mixed $decoded): ?array
{
    if (!is_array($decoded)) {
        return null;
    }

    // Cas 1 : { "columns": [...], "rows": [...] }
    if (isset($decoded['columns'], $decoded['rows']) && is_array($decoded['columns']) && is_array($decoded['rows'])) {
        $columns = array_values(array_map(static fn($c) => (string) $c, $decoded['columns']));
        $rows = [];
        foreach ($decoded['rows'] as $row) {
            if (is_array($row) && array_is_list($row)) {
                $assoc = [];
                foreach ($columns as $idx => $col) {
                    $assoc[$col] = $row[$idx] ?? null;
                }
                $rows[] = $assoc;
            } elseif (is_array($row)) {
                $rows[] = $row;
            }
        }
        return [
            'kind' => 'table',
            'columns' => $columns,
            'rows' => $rows,
            'row_count' => count($rows),
        ];
    }

    // Cas 2 : { "rows": [...] } ou { "data": [...] } ou { "results": [...] }
    foreach (['rows', 'data', 'results', 'records', 'items'] as $wrapperKey) {
        if (isset($decoded[$wrapperKey]) && is_array($decoded[$wrapperKey]) && array_is_list($decoded[$wrapperKey])) {
            $nested = normalizeJsonTableStructure($decoded[$wrapperKey]);
            if ($nested !== null) {
                return $nested;
            }
        }
    }

    // Cas 3 : liste d'objets associatifs [ {"id": 1, "nom": "Ali"}, ... ]
    if (array_is_list($decoded) && count($decoded) > 0 && is_array($decoded[0]) && !array_is_list($decoded[0])) {
        $columns = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                return null;
            }
            foreach (array_keys($row) as $k) {
                $kStr = (string) $k;
                if (!in_array($kStr, $columns, true)) {
                    $columns[] = $kStr;
                }
            }
        }
        return [
            'kind' => 'table',
            'columns' => $columns,
            'rows' => $decoded,
            'row_count' => count($decoded),
        ];
    }

    return null;
}

function detectAndParseContent(string $type, ?string $content, ?string $preferredFormat = null): array
{
    if ($content === null || trim($content) === '') {
        return [
            'content_format' => in_array($type, ['image', 'pdf'], true) ? 'file' : 'text',
            'formatted_content' => $content,
            'structured_data' => null,
        ];
    }

    $pref = $preferredFormat ? strtolower(trim($preferredFormat)) : 'auto';
    if ($pref === 'raw') {
        return [
            'content_format' => in_array($type, ['sql', 'python', 'terminal'], true) ? 'code' : 'text',
            'formatted_content' => $content,
            'structured_data' => null,
        ];
    }

    $trimmed = trim($content);

    // 1. Tentative JSON (si demandé ou si ça ressemble à du JSON)
    if ($pref === 'json' || ($pref === 'auto' && (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')))) {
        $decoded = json_decode($trimmed, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $table = normalizeJsonTableStructure($decoded);
            return [
                'content_format' => 'json',
                'formatted_content' => $pretty !== false ? $pretty : $content,
                'structured_data' => $table ?? ['kind' => 'json', 'data' => $decoded],
            ];
        }
    }

    // 2. Tableau SQL ASCII / Markdown (| col1 | col2 |)
    if ($pref === 'sql_table' || ($pref === 'auto' && str_contains($trimmed, '|'))) {
        $pipeTable = parsePipeSqlTable($trimmed);
        if ($pipeTable !== null) {
            return [
                'content_format' => 'sql_table',
                'formatted_content' => $content,
                'structured_data' => $pipeTable,
            ];
        }
    }

    // 3. TSV (sortie SQL CLI / copier-coller tableur)
    if ($pref === 'tsv' || ($pref === 'auto' && str_contains($trimmed, "\t"))) {
        $tsvTable = parseDelimitedRows($trimmed, "\t");
        if ($tsvTable !== null) {
            return [
                'content_format' => 'tsv',
                'formatted_content' => $content,
                'structured_data' => $tsvTable,
            ];
        }
    }

    // 4. CSV (point-virgule ou virgule)
    if ($pref === 'csv' || ($pref === 'auto' && $type === 'table')) {
        $firstLine = strtok($trimmed, "\r\n") ?: '';
        $delimiter = (substr_count($firstLine, ';') >= substr_count($firstLine, ',')) && str_contains($firstLine, ';') ? ';' : ',';
        $csvTable = parseDelimitedRows($trimmed, $delimiter);
        if ($csvTable !== null) {
            return [
                'content_format' => 'csv',
                'formatted_content' => $content,
                'structured_data' => $csvTable,
            ];
        }
    }

    return [
        'content_format' => in_array($type, ['sql', 'python', 'terminal'], true) ? 'code' : 'text',
        'formatted_content' => $content,
        'structured_data' => null,
    ];
}
