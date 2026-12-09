<?php
/**
 * api.php — Passerelle HTTPS pour déposer et récupérer des instructions en file d'attente.
 *
 * Types supportés : sql, python, terminal, table, image, pdf, text
 * Actions :
 *   - POST (ou ?action=push)     : Déposer une instruction (JSON ou multipart/form-data)
 *   - GET|POST ?action=pop       : Récupérer et verrouiller la prochaine instruction en attente (FIFO + priorité)
 *   - GET ?action=list           : Lister les instructions et statistiques de la file
 *   - GET ?action=get&uuid=...   : Consulter une instruction par UUID
 *   - GET ?action=download&uuid= : Télécharger le fichier attaché (image, pdf, table)
 *   - POST|PATCH ?action=ack     : Marquer une instruction (done, failed, pending, cancelled)
 *   - DELETE|POST ?action=delete : Supprimer une instruction
 *   - GET ?action=health         : Vérifier l'état du service
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/storage/logs/php_errors.log');
error_reporting(E_ALL);

require_once __DIR__ . '/connexion.php';
require_once __DIR__ . '/data_formatter.php';

// -----------------------------------------------------------------------------
// CORS & En-têtes
// -----------------------------------------------------------------------------
$corsOriginsRaw = $_ENV['PASS_CORS_ORIGINS'] ?? '*';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($corsOriginsRaw === '*') {
    header('Access-Control-Allow-Origin: *');
} else {
    $allowed = array_map('trim', explode(',', $corsOriginsRaw));
    if ($origin !== '' && in_array($origin, $allowed, true)) {
        header("Access-Control-Allow-Origin: $origin");
    }
}
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-KEY, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

const VALID_TYPES = ['sql', 'python', 'terminal', 'table', 'image', 'pdf', 'text'];
const VALID_STATUSES = ['pending', 'processing', 'done', 'failed', 'cancelled'];

// -----------------------------------------------------------------------------
// Helpers
// -----------------------------------------------------------------------------
function jsonResponse(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function generateUuidV4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function getRequestInput(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                jsonResponse(['success' => false, 'message' => 'JSON invalide : ' . json_last_error_msg()], 400);
            }
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }
    return $_POST;
}

function authenticateRequest(PDO $db): void
{
    $requireKey = filter_var($_ENV['PASS_REQUIRE_API_KEY'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    if (!$requireKey) {
        return;
    }

    $provided = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if ($provided === '' && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
        if (preg_match('/Bearer\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'], $m)) {
            $provided = trim($m[1]);
        }
    }
    if ($provided === '' && !empty($_GET['api_key'])) {
        $provided = (string) $_GET['api_key'];
    }

    $masterKey = $_ENV['PASS_API_KEY'] ?? '';
    if ($provided !== '' && $masterKey !== '' && hash_equals($masterKey, $provided)) {
        return;
    }

    if ($provided !== '') {
        $stmt = $db->prepare('SELECT id FROM api_keys WHERE api_key = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$provided]);
        if ($stmt->fetch()) {
            return;
        }
    }

    jsonResponse(['success' => false, 'message' => 'Clé API manquante ou invalide.'], 401);
}

function saveUploadedPayload(string $type, array $file, string $uuid): array
{
    $maxMb = (int) ($_ENV['PASS_MAX_UPLOAD_MB'] ?? 25);
    $maxBytes = $maxMb * 1024 * 1024;

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        jsonResponse(['success' => false, 'message' => 'Erreur lors du téléversement du fichier.'], 400);
    }
    if (($file['size'] ?? 0) > $maxBytes) {
        jsonResponse(['success' => false, 'message' => "Fichier trop volumineux (max {$maxMb} Mo)."], 413);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: 'application/octet-stream';
    $originalName = basename((string) ($file['name'] ?? 'fichier'));
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    $allowedByType = [
        'image' => ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'],
        'pdf'   => ['application/pdf' => 'pdf'],
        'table' => ['text/csv' => 'csv', 'text/plain' => 'csv', 'application/json' => 'json', 'application/vnd.ms-excel' => 'csv'],
    ];

    if (isset($allowedByType[$type])) {
        if (!array_key_exists($mime, $allowedByType[$type])) {
            jsonResponse([
                'success' => false,
                'message' => "Type MIME non autorisé pour '$type' ($mime)."
            ], 415);
        }
        if ($ext === '') {
            $ext = $allowedByType[$type][$mime];
        }
    }

    $subDir = date('Y-m');
    $targetDir = __DIR__ . '/uploads/' . $subDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        jsonResponse(['success' => false, 'message' => 'Impossible de créer le répertoire de stockage.'], 500);
    }

    $safeExt = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
    $relPath = "uploads/{$subDir}/{$uuid}.{$safeExt}";
    $absPath = __DIR__ . '/' . $relPath;

    if (!move_uploaded_file($file['tmp_name'], $absPath)) {
        jsonResponse(['success' => false, 'message' => 'Échec de sauvegarde du fichier.'], 500);
    }

    return [
        'file_path' => $relPath,
        'file_name' => $originalName,
        'mime_type' => $mime,
        'file_size' => (int) $file['size'],
    ];
}

function saveBase64Payload(string $type, string $base64Data, ?string $fileName, string $uuid): array
{
    if (preg_match('/^data:([^;]+);base64,(.+)$/s', $base64Data, $m)) {
        $base64Data = $m[2];
    }
    $binary = base64_decode($base64Data, true);
    if ($binary === false) {
        jsonResponse(['success' => false, 'message' => 'Contenu base64 invalide.'], 400);
    }

    $maxMb = (int) ($_ENV['PASS_MAX_UPLOAD_MB'] ?? 25);
    if (strlen($binary) > $maxMb * 1024 * 1024) {
        jsonResponse(['success' => false, 'message' => "Fichier trop volumineux (max {$maxMb} Mo)."], 413);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($binary) ?: 'application/octet-stream';
    $extMap = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'text/csv' => 'csv',
        'application/json' => 'json',
    ];
    if ($type === 'image' && !str_starts_with($mime, 'image/')) {
        jsonResponse(['success' => false, 'message' => "Le fichier base64 n'est pas une image valide ($mime)."], 415);
    }
    if ($type === 'pdf' && $mime !== 'application/pdf') {
        jsonResponse(['success' => false, 'message' => "Le fichier base64 n'est pas un PDF valide ($mime)."], 415);
    }

    $ext = $extMap[$mime] ?? ($type === 'pdf' ? 'pdf' : 'bin');
    $subDir = date('Y-m');
    $targetDir = __DIR__ . '/uploads/' . $subDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        jsonResponse(['success' => false, 'message' => 'Impossible de créer le répertoire de stockage.'], 500);
    }

    $relPath = "uploads/{$subDir}/{$uuid}.{$ext}";
    file_put_contents(__DIR__ . '/' . $relPath, $binary);

    return [
        'file_path' => $relPath,
        'file_name' => $fileName ?: "{$uuid}.{$ext}",
        'mime_type' => $mime,
        'file_size' => strlen($binary),
    ];
}

function formatItem(array $row): array
{
    if (!empty($row['metadata']) && is_string($row['metadata'])) {
        $decoded = json_decode($row['metadata'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $row['metadata'] = $decoded;
        }
    }
    $preferredFormat = is_array($row['metadata'] ?? null) ? ($row['metadata']['data_format'] ?? null) : null;
    $parsed = detectAndParseContent((string) ($row['type'] ?? 'text'), $row['content'] ?? null, $preferredFormat);
    $row['content_format'] = $parsed['content_format'];
    $row['formatted_content'] = $parsed['formatted_content'];
    $row['structured_data'] = $parsed['structured_data'];
    $row['download_url'] = !empty($row['file_path']) ? 'api.php?action=download&uuid=' . urlencode($row['uuid']) : null;
    return $row;
}

// -----------------------------------------------------------------------------
// Routage
// -----------------------------------------------------------------------------
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
if ($action === '') {
    $action = match ($method) {
        'POST' => 'push',
        'GET' => 'list',
        'PATCH', 'PUT' => 'ack',
        'DELETE' => 'delete',
        default => 'list',
    };
}

if ($action === 'health') {
    jsonResponse(['success' => true, 'service' => 'pass.bammite', 'status' => 'ok', 'timestamp' => date(DATE_ATOM)]);
}

if ($action === 'docs' || $action === 'doc') {
    require_once __DIR__ . '/docs_spec.php';
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    $baseUrl = $host !== '' ? "{$scheme}://{$host}{$dir}" : '';
    $spec = getPassDocumentationSpec($baseUrl);

    $format = strtolower(trim((string) ($_GET['format'] ?? 'json')));
    if ($format === 'md' || $format === 'markdown') {
        header('Content-Type: text/markdown; charset=utf-8');
        echo renderPassDocumentationMarkdown($spec);
        exit;
    }

    jsonResponse(['success' => true, 'documentation' => $spec]);
}

authenticateRequest($connexion);

try {
    switch ($action) {
        case 'push':
        case 'enqueue':
            if ($method !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Méthode POST requise pour déposer une instruction.'], 405);
            }
            $input = getRequestInput();
            $type = strtolower(trim((string) ($input['type'] ?? '')));
            if (!in_array($type, VALID_TYPES, true)) {
                jsonResponse([
                    'success' => false,
                    'message' => 'Type invalide. Types acceptés : ' . implode(', ', VALID_TYPES)
                ], 422);
            }

            $queueName = trim((string) ($input['queue_name'] ?? 'default')) ?: 'default';
            $title = isset($input['title']) ? trim((string) $input['title']) : null;
            $priority = (int) ($input['priority'] ?? 0);
            $source = (($input['source'] ?? 'api') === 'gui') ? 'gui' : 'api';

            $content = $input['content'] ?? null;
            if ($content === null && (isset($input['rows']) || isset($input['data']) || isset($input['columns']))) {
                $payloadObj = [];
                if (isset($input['columns'])) {
                    $payloadObj['columns'] = $input['columns'];
                }
                if (isset($input['rows'])) {
                    $payloadObj['rows'] = $input['rows'];
                } elseif (isset($input['data'])) {
                    $payloadObj['data'] = $input['data'];
                }
                $content = $payloadObj;
            }
            if (is_array($content)) {
                $content = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            $dataFormat = strtolower(trim((string) ($input['data_format'] ?? $input['format'] ?? 'auto')));
            if (!in_array($dataFormat, ['auto', 'json', 'csv', 'tsv', 'sql_table', 'raw'], true)) {
                $dataFormat = 'auto';
            }

            $metadataArr = [];
            $metadataInput = $input['metadata'] ?? null;
            if (is_array($metadataInput)) {
                $metadataArr = $metadataInput;
            } elseif (is_string($metadataInput) && trim($metadataInput) !== '') {
                $decodedMeta = json_decode($metadataInput, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedMeta)) {
                    jsonResponse(['success' => false, 'message' => 'Le champ metadata doit être un JSON valide.'], 422);
                }
                $metadataArr = $decodedMeta;
            }
            if ($dataFormat !== 'auto' && !isset($metadataArr['data_format'])) {
                $metadataArr['data_format'] = $dataFormat;
            }

            $uuid = generateUuidV4();
            $fileMeta = ['file_path' => null, 'file_name' => null, 'mime_type' => null, 'file_size' => null];

            if (!empty($_FILES['file']) && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $fileMeta = saveUploadedPayload($type, $_FILES['file'], $uuid);
                if ($type === 'table' && ($content === null || $content === '')) {
                    $rawTable = file_get_contents(__DIR__ . '/' . $fileMeta['file_path']);
                    if ($rawTable !== false) {
                        $content = $rawTable;
                    }
                }
            } elseif (!empty($input['file_base64'])) {
                $fileMeta = saveBase64Payload($type, (string) $input['file_base64'], $input['file_name'] ?? null, $uuid);
            }

            if (in_array($type, ['sql', 'python', 'terminal', 'text'], true) && trim((string) $content) === '') {
                jsonResponse(['success' => false, 'message' => "Le champ 'content' est requis pour le type '$type'."], 422);
            }
            if ($type === 'table' && trim((string) $content) === '' && $fileMeta['file_path'] === null) {
                jsonResponse(['success' => false, 'message' => "Fournissez un contenu JSON/CSV ou un fichier pour le type 'table'."], 422);
            }
            if (in_array($type, ['image', 'pdf'], true) && $fileMeta['file_path'] === null && trim((string) $content) === '') {
                jsonResponse(['success' => false, 'message' => "Un fichier (multipart 'file' ou 'file_base64') est requis pour '$type'."], 422);
            }

            // Détection / normalisation du format pour conserver la lisibilité
            $parsedMeta = detectAndParseContent($type, is_string($content) ? $content : null, $dataFormat);
            if ($parsedMeta['content_format'] === 'json' && is_string($parsedMeta['formatted_content'])) {
                $content = $parsedMeta['formatted_content'];
            }
            if (!isset($metadataArr['detected_format'])) {
                $metadataArr['detected_format'] = $parsedMeta['content_format'];
            }
            if (is_array($parsedMeta['structured_data']) && ($parsedMeta['structured_data']['kind'] ?? '') === 'table') {
                $metadataArr['row_count'] = $parsedMeta['structured_data']['row_count'];
                $metadataArr['columns'] = $parsedMeta['structured_data']['columns'];
            }
            $metadata = !empty($metadataArr)
                ? json_encode($metadataArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;

            $stmt = $connexion->prepare(
                'INSERT INTO instructions_queue
                 (uuid, queue_name, type, title, content, file_path, file_name, mime_type, file_size, metadata, status, priority, source)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "pending", ?, ?)'
            );
            $stmt->execute([
                $uuid,
                $queueName,
                $type,
                $title !== '' ? $title : null,
                $content,
                $fileMeta['file_path'],
                $fileMeta['file_name'],
                $fileMeta['mime_type'],
                $fileMeta['file_size'],
                $metadata,
                $priority,
                $source,
            ]);

            $fetch = $connexion->prepare('SELECT * FROM instructions_queue WHERE uuid = ?');
            $fetch->execute([$uuid]);
            $item = formatItem($fetch->fetch());

            jsonResponse(['success' => true, 'message' => 'Instruction ajoutée à la file.', 'item' => $item], 201);

        case 'pop':
        case 'dequeue':
            $input = ($method === 'POST') ? getRequestInput() : $_GET;
            $queueName = trim((string) ($input['queue_name'] ?? $_GET['queue_name'] ?? 'default'));
            $typeFilter = trim((string) ($input['type'] ?? $_GET['type'] ?? ''));

            $connexion->beginTransaction();
            $sql = 'SELECT * FROM instructions_queue WHERE status = "pending"';
            $params = [];
            if ($queueName !== '' && $queueName !== '*') {
                $sql .= ' AND queue_name = ?';
                $params[] = $queueName;
            }
            if ($typeFilter !== '' && in_array($typeFilter, VALID_TYPES, true)) {
                $sql .= ' AND type = ?';
                $params[] = $typeFilter;
            }
            $sql .= ' ORDER BY priority DESC, id ASC LIMIT 1 FOR UPDATE';

            $stmt = $connexion->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch();

            if (!$row) {
                $connexion->commit();
                jsonResponse(['success' => true, 'item' => null, 'message' => 'Aucune instruction en attente.']);
            }

            $upd = $connexion->prepare('UPDATE instructions_queue SET status = "processing", picked_at = NOW() WHERE id = ?');
            $upd->execute([$row['id']]);
            $connexion->commit();

            $row['status'] = 'processing';
            jsonResponse(['success' => true, 'item' => formatItem($row)]);

        case 'list':
            $queueName = trim((string) ($_GET['queue_name'] ?? ''));
            $typeFilter = trim((string) ($_GET['type'] ?? ''));
            $statusFilter = trim((string) ($_GET['status'] ?? ''));
            $limit = min(200, max(1, (int) ($_GET['limit'] ?? 50)));

            $sql = 'SELECT * FROM instructions_queue WHERE 1=1';
            $params = [];
            if ($queueName !== '' && $queueName !== '*') {
                $sql .= ' AND queue_name = ?';
                $params[] = $queueName;
            }
            if ($typeFilter !== '' && in_array($typeFilter, VALID_TYPES, true)) {
                $sql .= ' AND type = ?';
                $params[] = $typeFilter;
            }
            if ($statusFilter !== '' && in_array($statusFilter, VALID_STATUSES, true)) {
                $sql .= ' AND status = ?';
                $params[] = $statusFilter;
            }
            $sort = trim((string) ($_GET['sort'] ?? 'recent'));
            if ($sort === 'queue') {
                $sql .= ' ORDER BY CASE WHEN status = "pending" THEN 0 WHEN status = "processing" THEN 1 ELSE 2 END, priority DESC, id DESC LIMIT ' . $limit;
            } else {
                $sql .= ' ORDER BY id DESC LIMIT ' . $limit;
            }

            $stmt = $connexion->prepare($sql);
            $stmt->execute($params);
            $items = array_map('formatItem', $stmt->fetchAll());

            $statsStmt = $connexion->query('SELECT status, COUNT(*) AS total FROM instructions_queue GROUP BY status');
            $stats = ['pending' => 0, 'processing' => 0, 'done' => 0, 'failed' => 0, 'cancelled' => 0];
            foreach ($statsStmt->fetchAll() as $s) {
                $stats[$s['status']] = (int) $s['total'];
            }

            jsonResponse(['success' => true, 'stats' => $stats, 'items' => $items]);

        case 'get':
            $uuid = trim((string) ($_GET['uuid'] ?? ''));
            if ($uuid === '') {
                jsonResponse(['success' => false, 'message' => 'Paramètre uuid requis.'], 400);
            }
            $stmt = $connexion->prepare('SELECT * FROM instructions_queue WHERE uuid = ? LIMIT 1');
            $stmt->execute([$uuid]);
            $row = $stmt->fetch();
            if (!$row) {
                jsonResponse(['success' => false, 'message' => 'Instruction introuvable.'], 404);
            }
            jsonResponse(['success' => true, 'item' => formatItem($row)]);

        case 'download':
            $uuid = trim((string) ($_GET['uuid'] ?? ''));
            if ($uuid === '') {
                jsonResponse(['success' => false, 'message' => 'Paramètre uuid requis.'], 400);
            }
            $stmt = $connexion->prepare('SELECT file_path, file_name, mime_type FROM instructions_queue WHERE uuid = ? LIMIT 1');
            $stmt->execute([$uuid]);
            $row = $stmt->fetch();
            if (!$row || empty($row['file_path'])) {
                jsonResponse(['success' => false, 'message' => 'Fichier introuvable.'], 404);
            }
            $abs = __DIR__ . '/' . $row['file_path'];
            if (!is_file($abs)) {
                jsonResponse(['success' => false, 'message' => 'Fichier absent sur le disque.'], 404);
            }
            $mime = $row['mime_type'] ?: 'application/octet-stream';
            $disposition = (isset($_GET['inline']) && $_GET['inline'] === '1') ? 'inline' : 'attachment';
            header('Content-Type: ' . $mime);
            header('Content-Disposition: ' . $disposition . '; filename="' . addslashes($row['file_name'] ?: basename($abs)) . '"');
            header('Content-Length: ' . filesize($abs));
            readfile($abs);
            exit;

        case 'ack':
        case 'update':
            $input = getRequestInput();
            $uuid = trim((string) ($input['uuid'] ?? $_GET['uuid'] ?? ''));
            $status = trim((string) ($input['status'] ?? 'done'));
            $resultOutput = $input['result_output'] ?? null;

            if ($uuid === '') {
                jsonResponse(['success' => false, 'message' => 'Paramètre uuid requis.'], 400);
            }
            if (!in_array($status, VALID_STATUSES, true)) {
                jsonResponse(['success' => false, 'message' => 'Statut invalide.'], 422);
            }

            $completedClause = in_array($status, ['done', 'failed', 'cancelled'], true) ? ', completed_at = NOW()' : ', completed_at = NULL';
            $stmt = $connexion->prepare("UPDATE instructions_queue SET status = ?, result_output = ? {$completedClause} WHERE uuid = ?");
            $stmt->execute([$status, $resultOutput, $uuid]);

            if ($stmt->rowCount() === 0) {
                $check = $connexion->prepare('SELECT id FROM instructions_queue WHERE uuid = ?');
                $check->execute([$uuid]);
                if (!$check->fetch()) {
                    jsonResponse(['success' => false, 'message' => 'Instruction introuvable.'], 404);
                }
            }

            $fetch = $connexion->prepare('SELECT * FROM instructions_queue WHERE uuid = ?');
            $fetch->execute([$uuid]);
            jsonResponse(['success' => true, 'item' => formatItem($fetch->fetch())]);

        case 'delete':
            $input = ($method === 'POST') ? getRequestInput() : [];
            $uuid = trim((string) ($input['uuid'] ?? $_GET['uuid'] ?? ''));
            if ($uuid === '') {
                jsonResponse(['success' => false, 'message' => 'Paramètre uuid requis.'], 400);
            }
            $stmt = $connexion->prepare('SELECT file_path FROM instructions_queue WHERE uuid = ? LIMIT 1');
            $stmt->execute([$uuid]);
            $row = $stmt->fetch();
            if (!$row) {
                jsonResponse(['success' => false, 'message' => 'Instruction introuvable.'], 404);
            }
            if (!empty($row['file_path'])) {
                $abs = __DIR__ . '/' . $row['file_path'];
                if (is_file($abs)) {
                    @unlink($abs);
                }
            }
            $del = $connexion->prepare('DELETE FROM instructions_queue WHERE uuid = ?');
            $del->execute([$uuid]);
            jsonResponse(['success' => true, 'message' => 'Instruction supprimée.']);

        default:
            jsonResponse(['success' => false, 'message' => "Action inconnue : $action"], 400);
    }
} catch (Throwable $e) {
    if ($connexion->inTransaction()) {
        $connexion->rollBack();
    }
    error_log('ERROR api.php: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Erreur interne du serveur.'], 500);
}
