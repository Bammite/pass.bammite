<?php
/**
 * Spécification centralisée de la documentation Passerelle Bammite (`pass.bammite`).
 * Conçue pour les développeurs et les agents de code (JSON, Markdown et Interface Web).
 */

function getPassDocumentationSpec(string $baseUrl = ''): array
{
    $base = rtrim($baseUrl, '/');
    $apiUrl = ($base !== '' ? $base . '/' : '') . 'api.php';

    return [
        'service' => 'pass.bammite',
        'title' => 'Passerelle Bammite — Documentation API & Guide Agent',
        'version' => '1.1.0',
        'description' => 'Passerelle de file d\'attente d\'instructions (FIFO + priorité) permettant aux applications et agents de code de déposer, dépiler, lire et acquitter des instructions (SQL, Python, Terminal, Tableaux, Images, PDF, Texte) via requêtes HTTPS.',
        'base_endpoint' => $apiUrl,
        'authentication' => [
            'mode' => 'Clé API optionnelle (obligatoire uniquement si PASS_REQUIRE_API_KEY=true dans .env)',
            'headers' => ['X-API-KEY: <votre_cle>', 'Authorization: Bearer <votre_cle>'],
            'query_param' => '?api_key=<votre_cle>',
            'public_endpoints' => ['health', 'docs'],
        ],
        'agent_workflow' => [
            [
                'step' => 1,
                'name' => 'Découverte & Santé',
                'description' => 'Vérifier que le service répond (GET ?action=health) et charger la spécification (?action=docs ou ?action=docs&format=md).',
            ],
            [
                'step' => 2,
                'name' => 'Dépôt (Producer)',
                'description' => 'Envoyer une instruction avec POST ?action=push (JSON, multipart/form-data ou file_base64). Conserver item.uuid retourné.',
            ],
            [
                'step' => 3,
                'name' => 'Récupération atomique (Consumer / Worker)',
                'description' => 'Appeler GET ou POST ?action=pop&queue_name=default. L\'API verrouille atomiquement l\'élément le plus prioritaire (priority DESC, id ASC) et passe son statut à "processing". Si la file est vide, item vaut null.',
            ],
            [
                'step' => 4,
                'name' => 'Lecture selon le type & format',
                'description' => 'Lire item.structured_data pour les tableaux/JSON/sorties SQL, item.formatted_content pour la version lisible, item.content pour le contenu brut, ou GET ?action=download&uuid=<uuid> pour les fichiers (image, pdf).',
            ],
            [
                'step' => 5,
                'name' => 'Acquittement (Ack)',
                'description' => 'Appeler POST ?action=ack avec {"uuid":"...","status":"done","result_output":"..."} (ou "failed" en cas d\'erreur, ou "pending" pour remettre en file).',
            ],
        ],
        'supported_types' => [
            [
                'type' => 'sql',
                'description' => 'Requête SQL ou résultat/sortie de requête SQL (JSON, tableau ASCII/Markdown | col |, TSV).',
                'payload' => 'content (ou rows/data/columns)',
                'how_to_read' => 'Lire content (requête brute) ou structured_data si c\'est un résultat tabulaire/JSON.',
            ],
            [
                'type' => 'python',
                'description' => 'Script ou bloc de code Python à exécuter ou transmettre.',
                'payload' => 'content (texte)',
                'how_to_read' => 'Lire item.content.',
            ],
            [
                'type' => 'terminal',
                'description' => 'Commande shell / terminale.',
                'payload' => 'content (texte)',
                'how_to_read' => 'Lire item.content.',
            ],
            [
                'type' => 'table',
                'description' => 'Données tabulaires : liste d\'objets JSON, {columns, rows}, CSV (, ou ;), TSV ou tableau | col |.',
                'payload' => 'content, rows/data/columns, ou fichier multipart (.csv/.json)',
                'how_to_read' => 'Lire item.structured_data (columns, rows, row_count) et item.formatted_content.',
            ],
            [
                'type' => 'image',
                'description' => 'Image PNG, JPG, GIF ou WEBP (max 25 Mo par défaut).',
                'payload' => 'multipart file ou file_base64 (+ file_name)',
                'how_to_read' => 'Télécharger les octets via GET api.php?action=download&uuid=<uuid>.',
            ],
            [
                'type' => 'pdf',
                'description' => 'Document PDF (max 25 Mo par défaut).',
                'payload' => 'multipart file ou file_base64 (+ file_name)',
                'how_to_read' => 'Télécharger le PDF via GET api.php?action=download&uuid=<uuid>.',
            ],
            [
                'type' => 'text',
                'description' => 'Texte brut ou objet JSON libre.',
                'payload' => 'content (texte ou JSON)',
                'how_to_read' => 'Lire item.content (ou item.structured_data si JSON valide).',
            ],
        ],
        'data_formats' => [
            'auto' => 'Détection automatique (JSON -> tableau SQL | col | -> TSV -> CSV -> texte/code).',
            'json' => 'Force l\'analyse JSON, formate avec indentation (JSON_PRETTY_PRINT) et extrait structured_data.',
            'csv' => 'Parse un tableau CSV (, ou ;) avec gestion des guillemets.',
            'tsv' => 'Parse une sortie tabulée (\\t), typique des exports SQL CLI ou tableurs.',
            'sql_table' => 'Parse un tableau ASCII/Markdown avec bordures | col1 | col2 |.',
            'raw' => 'Conserve le contenu tel quel sans interprétation tabulaire/JSON.',
        ],
        'statuses' => ['pending', 'processing', 'done', 'failed', 'cancelled'],
        'http_status_codes' => [
            ['code' => 200, 'meaning' => 'Succès (lecture, pop, ack, delete, health, docs).'],
            ['code' => 201, 'meaning' => 'Instruction créée et ajoutée à la file (push).'],
            ['code' => 204, 'meaning' => 'Preflight CORS OPTIONS accepté.'],
            ['code' => 400, 'meaning' => 'Paramètre manquant (ex: uuid) ou JSON malformé.'],
            ['code' => 401, 'meaning' => 'Clé API manquante ou invalide (si PASS_REQUIRE_API_KEY=true).'],
            ['code' => 404, 'meaning' => 'Instruction ou fichier introuvable.'],
            ['code' => 405, 'meaning' => 'Méthode HTTP non autorisée pour cette action.'],
            ['code' => 413, 'meaning' => 'Fichier trop volumineux (> PASS_MAX_UPLOAD_MB).'],
            ['code' => 415, 'meaning' => 'Type MIME du fichier non autorisé pour ce type d\'instruction.'],
            ['code' => 422, 'meaning' => 'Validation échouée (type invalide, content manquant, metadata invalide).'],
            ['code' => 500, 'meaning' => 'Erreur interne serveur ou base de données.'],
        ],
        'item_schema' => [
            'id' => 'integer — Identifiant auto-incrémenté',
            'uuid' => 'string (UUID v4) — Identifiant public unique à utiliser pour get/download/ack/delete',
            'queue_name' => 'string — Nom de la file (défaut: "default")',
            'type' => 'enum — sql | python | terminal | table | image | pdf | text',
            'title' => 'string|null — Titre descriptif',
            'content' => 'string|null — Contenu brut stocké (JSON formaté si JSON)',
            'content_format' => 'string — Format détecté : json | csv | tsv | sql_table | code | text | file',
            'formatted_content' => 'string|null — Version lisible / indentée du contenu',
            'structured_data' => 'object|null — {"kind":"table","columns":[...],"rows":[...],"row_count":N} ou {"kind":"json","data":...}',
            'file_path' => 'string|null — Chemin relatif interne du fichier',
            'file_name' => 'string|null — Nom original du fichier',
            'mime_type' => 'string|null — Type MIME détecté côté serveur',
            'file_size' => 'integer|null — Taille en octets',
            'metadata' => 'object|null — Métadonnées JSON + detected_format / row_count / columns',
            'status' => 'enum — pending | processing | done | failed | cancelled',
            'priority' => 'integer — Priorité (plus élevé = dépilé en premier)',
            'source' => 'enum — gui | api',
            'result_output' => 'string|null — Sortie ou message renseigné lors du ack',
            'download_url' => 'string|null — URL relative pour télécharger le fichier (si présent)',
            'created_at' => 'string (DATETIME) — Date de création',
            'picked_at' => 'string|null — Date de prise en charge (pop)',
            'completed_at' => 'string|null — Date de fin (ack done/failed/cancelled)',
        ],
        'endpoints' => [
            [
                'id' => 'health',
                'method' => 'GET',
                'path' => 'api.php?action=health',
                'summary' => 'Vérifier l\'état du service (sans authentification).',
                'auth_required' => false,
                'params' => [],
                'example_curl' => "curl \"{$apiUrl}?action=health\"",
                'example_response' => [
                    'success' => true,
                    'service' => 'pass.bammite',
                    'status' => 'ok',
                    'timestamp' => '2026-12-09T21:30:00+00:00',
                ],
            ],
            [
                'id' => 'docs',
                'method' => 'GET',
                'path' => 'api.php?action=docs',
                'summary' => 'Récupérer cette documentation complète en JSON ou Markdown (?format=md) pour les agents.',
                'auth_required' => false,
                'params' => [
                    ['name' => 'format', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'json (défaut) ou md'],
                ],
                'example_curl' => "curl \"{$apiUrl}?action=docs&format=md\"",
                'example_response' => [
                    'success' => true,
                    'documentation' => ['service' => 'pass.bammite', 'version' => '1.1.0', 'endpoints' => ['...']],
                ],
            ],
            [
                'id' => 'push',
                'method' => 'POST',
                'path' => 'api.php?action=push',
                'summary' => 'Déposer une instruction (JSON, multipart/form-data ou file_base64) dans la file.',
                'auth_required' => true,
                'params' => [
                    ['name' => 'type', 'in' => 'body', 'required' => true, 'type' => 'enum', 'description' => 'sql | python | terminal | table | image | pdf | text'],
                    ['name' => 'queue_name', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Nom de la file (défaut: default)'],
                    ['name' => 'title', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Titre descriptif'],
                    ['name' => 'content', 'in' => 'body', 'required' => false, 'type' => 'string|json|array', 'description' => 'Contenu texte/code/JSON/CSV/TSV/tableau SQL'],
                    ['name' => 'rows / data / columns', 'in' => 'body', 'required' => false, 'type' => 'array', 'description' => 'Alternative directe à content pour envoyer un tableau JSON'],
                    ['name' => 'data_format', 'in' => 'body', 'required' => false, 'type' => 'enum', 'description' => 'auto (défaut) | json | csv | tsv | sql_table | raw'],
                    ['name' => 'file', 'in' => 'multipart', 'required' => false, 'type' => 'file', 'description' => 'Fichier image, PDF ou CSV/JSON (max 25 Mo)'],
                    ['name' => 'file_base64', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Fichier encodé en base64 (ou Data URI) pour image/pdf en JSON'],
                    ['name' => 'file_name', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Nom du fichier avec file_base64'],
                    ['name' => 'priority', 'in' => 'body', 'required' => false, 'type' => 'integer', 'description' => 'Priorité (défaut: 0, plus élevé = traité plus tôt)'],
                    ['name' => 'metadata', 'in' => 'body', 'required' => false, 'type' => 'object|json', 'description' => 'Métadonnées JSON libres'],
                ],
                'example_curl' => "curl -X POST \"{$apiUrl}?action=push\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"type\":\"table\",\"queue_name\":\"default\",\"title\":\"Clients\",\"content\":[{\"id\":1,\"nom\":\"Ali\"}]}'",
                'example_response' => [
                    'success' => true,
                    'message' => 'Instruction ajoutée à la file.',
                    'item' => [
                        'id' => 12,
                        'uuid' => '372385cd-1e0e-4aaa-9ba5-829284a60ef9',
                        'queue_name' => 'default',
                        'type' => 'table',
                        'status' => 'pending',
                        'content_format' => 'json',
                        'structured_data' => ['kind' => 'table', 'columns' => ['id', 'nom'], 'rows' => [['id' => 1, 'nom' => 'Ali']], 'row_count' => 1],
                    ],
                ],
            ],
            [
                'id' => 'pop',
                'method' => 'GET | POST',
                'path' => 'api.php?action=pop',
                'summary' => 'Récupérer et verrouiller atomiquement (FOR UPDATE) la prochaine instruction pending (priority DESC, id ASC).',
                'auth_required' => true,
                'params' => [
                    ['name' => 'queue_name', 'in' => 'query|body', 'required' => false, 'type' => 'string', 'description' => 'File cible (défaut: default, ou * pour toutes les files)'],
                    ['name' => 'type', 'in' => 'query|body', 'required' => false, 'type' => 'string', 'description' => 'Filtrer par type d\'instruction'],
                ],
                'example_curl' => "curl \"{$apiUrl}?action=pop&queue_name=default\"",
                'example_response' => [
                    'success' => true,
                    'item' => [
                        'id' => 12,
                        'uuid' => '372385cd-1e0e-4aaa-9ba5-829284a60ef9',
                        'queue_name' => 'default',
                        'type' => 'table',
                        'status' => 'processing',
                        'content_format' => 'json',
                        'structured_data' => ['kind' => 'table', 'columns' => ['id', 'nom'], 'rows' => [['id' => 1, 'nom' => 'Ali']], 'row_count' => 1],
                    ],
                ],
            ],
            [
                'id' => 'list',
                'method' => 'GET',
                'path' => 'api.php?action=list',
                'summary' => 'Lister les instructions (les plus récentes en premier par défaut) et obtenir les compteurs par statut.',
                'auth_required' => true,
                'params' => [
                    ['name' => 'queue_name', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'Filtrer par file (* pour toutes)'],
                    ['name' => 'type', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'Filtrer par type'],
                    ['name' => 'status', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'Filtrer par statut'],
                    ['name' => 'sort', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'recent (défaut, id DESC) ou queue (priorité file)'],
                    ['name' => 'limit', 'in' => 'query', 'required' => false, 'type' => 'integer', 'description' => 'Nombre max de résultats (1-200, défaut: 50)'],
                ],
                'example_curl' => "curl \"{$apiUrl}?action=list&status=pending&limit=20\"",
                'example_response' => [
                    'success' => true,
                    'stats' => ['pending' => 2, 'processing' => 1, 'done' => 10, 'failed' => 0, 'cancelled' => 0],
                    'items' => [['id' => 12, 'uuid' => '...', 'queue_name' => 'default', 'type' => 'table', 'status' => 'pending']],
                ],
            ],
            [
                'id' => 'get',
                'method' => 'GET',
                'path' => 'api.php?action=get&uuid={uuid}',
                'summary' => 'Consulter le détail complet d\'une instruction par son UUID.',
                'auth_required' => true,
                'params' => [
                    ['name' => 'uuid', 'in' => 'query', 'required' => true, 'type' => 'string', 'description' => 'UUID de l\'instruction'],
                ],
                'example_curl' => "curl \"{$apiUrl}?action=get&uuid=UUID_ITEM\"",
                'example_response' => [
                    'success' => true,
                    'item' => ['id' => 12, 'uuid' => 'UUID_ITEM', 'status' => 'done', 'result_output' => 'OK'],
                ],
            ],
            [
                'id' => 'download',
                'method' => 'GET',
                'path' => 'api.php?action=download&uuid={uuid}',
                'summary' => 'Télécharger ou afficher le fichier binaire attaché (image, pdf, table CSV/JSON).',
                'auth_required' => true,
                'params' => [
                    ['name' => 'uuid', 'in' => 'query', 'required' => true, 'type' => 'string', 'description' => 'UUID de l\'instruction'],
                    ['name' => 'inline', 'in' => 'query', 'required' => false, 'type' => '0|1', 'description' => '1 pour affichage navigateur, 0 pour pièce jointe'],
                ],
                'example_curl' => "curl -O \"{$apiUrl}?action=download&uuid=UUID_ITEM\"",
                'example_response' => '(Flux binaire avec Content-Type et Content-Disposition adaptés)',
            ],
            [
                'id' => 'ack',
                'method' => 'POST | PATCH | PUT',
                'path' => 'api.php?action=ack',
                'summary' => 'Mettre à jour le statut d\'une instruction après traitement et enregistrer le résultat.',
                'auth_required' => true,
                'params' => [
                    ['name' => 'uuid', 'in' => 'body|query', 'required' => true, 'type' => 'string', 'description' => 'UUID de l\'instruction'],
                    ['name' => 'status', 'in' => 'body', 'required' => false, 'type' => 'enum', 'description' => 'done (défaut) | failed | cancelled | pending'],
                    ['name' => 'result_output', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Journal, sortie ou message d\'erreur'],
                ],
                'example_curl' => "curl -X POST \"{$apiUrl}?action=ack\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"uuid\":\"UUID_ITEM\",\"status\":\"done\",\"result_output\":\"Exécuté avec succès\"}'",
                'example_response' => [
                    'success' => true,
                    'item' => ['uuid' => 'UUID_ITEM', 'status' => 'done', 'result_output' => 'Exécuté avec succès'],
                ],
            ],
            [
                'id' => 'delete',
                'method' => 'POST | DELETE',
                'path' => 'api.php?action=delete',
                'summary' => 'Supprimer définitivement une instruction et son fichier associé sur disque.',
                'auth_required' => true,
                'params' => [
                    ['name' => 'uuid', 'in' => 'query|body', 'required' => true, 'type' => 'string', 'description' => 'UUID de l\'instruction'],
                ],
                'example_curl' => "curl -X POST \"{$apiUrl}?action=delete\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"uuid\":\"UUID_ITEM\"}'",
                'example_response' => [
                    'success' => true,
                    'message' => 'Instruction supprimée.',
                ],
            ],
        ],
        'worker_examples' => [
            'python' => <<<PY
import requests

BASE_URL = "{$apiUrl}"
HEADERS = {"X-API-KEY": "VOTRE_CLE_API"}  # Optionnel si PASS_REQUIRE_API_KEY=false

# 1. Déposer une instruction
push_res = requests.post(f"{BASE_URL}?action=push", headers=HEADERS, json={
    "type": "table",
    "queue_name": "default",
    "title": "Utilisateurs actifs",
    "content": [{"id": 1, "nom": "Ali"}, {"id": 2, "nom": "Sara"}],
})
push_res.raise_for_status()

# 2. Dépiler la prochaine instruction en attente
pop_res = requests.get(f"{BASE_URL}?action=pop", headers=HEADERS, params={"queue_name": "default"})
item = pop_res.json().get("item")

if item:
    uuid = item["uuid"]
    try:
        if item["structured_data"] and item["structured_data"]["kind"] == "table":
            rows = item["structured_data"]["rows"]
            print("Lignes reçues :", rows)
        elif item["download_url"]:
            file_bytes = requests.get(f"{BASE_URL.rsplit('/', 1)[0]}/{item['download_url']}", headers=HEADERS).content
        else:
            print("Contenu :", item["content"])

        # 3. Acquitter le traitement
        requests.post(f"{BASE_URL}?action=ack", headers=HEADERS, json={
            "uuid": uuid,
            "status": "done",
            "result_output": "Traité par agent Python",
        })
    except Exception as exc:
        requests.post(f"{BASE_URL}?action=ack", headers=HEADERS, json={
            "uuid": uuid,
            "status": "failed",
            "result_output": str(exc),
        })
PY,
            'javascript' => <<<JS
const BASE_URL = "{$apiUrl}";
const HEADERS = { "Content-Type": "application/json", "X-API-KEY": "VOTRE_CLE_API" };

async function processNext() {
  const popRes = await fetch(`\${BASE_URL}?action=pop&queue_name=default`, { headers: HEADERS });
  const { item } = await popRes.json();
  if (!item) return console.log("File vide");

  try {
    if (item.structured_data?.kind === "table") {
      console.table(item.structured_data.rows);
    } else {
      console.log(item.formatted_content ?? item.content);
    }

    await fetch(`\${BASE_URL}?action=ack`, {
      method: "POST",
      headers: HEADERS,
      body: JSON.stringify({ uuid: item.uuid, status: "done", result_output: "OK" }),
    });
  } catch (err) {
    await fetch(`\${BASE_URL}?action=ack`, {
      method: "POST",
      headers: HEADERS,
      body: JSON.stringify({ uuid: item.uuid, status: "failed", result_output: err.message }),
    });
  }
}
processNext();
JS,
            'php' => <<<PHP
<?php
\$baseUrl = '{$apiUrl}';
\$ch = curl_init("\$baseUrl?action=pop&queue_name=default");
curl_setopt(\$ch, CURLOPT_RETURNTRANSFER, true);
\$res = json_decode(curl_exec(\$ch), true);
\$item = \$res['item'] ?? null;

if (\$item) {
    \$uuid = \$item['uuid'];
    // Lire \$item['structured_data'] ou \$item['content']
    \$ack = curl_init("\$baseUrl?action=ack");
    curl_setopt(\$ack, CURLOPT_POST, true);
    curl_setopt(\$ack, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt(\$ack, CURLOPT_POSTFIELDS, json_encode([
        'uuid' => \$uuid,
        'status' => 'done',
        'result_output' => 'Traité par PHP'
    ]));
    curl_setopt(\$ack, CURLOPT_RETURNTRANSFER, true);
    curl_exec(\$ack);
}
PHP,
        ],
    ];
}

function renderPassDocumentationMarkdown(array $spec): string
{
    $lines = [
        "# {$spec['title']} (v{$spec['version']})",
        '',
        $spec['description'],
        '',
        "- **Endpoint de base** : `{$spec['base_endpoint']}`",
        "- **Authentification** : {$spec['authentication']['mode']} (`X-API-KEY` ou `Authorization: Bearer ...`)",
        '- **Endpoints publics** : `' . implode('`, `', $spec['authentication']['public_endpoints']) . '`',
        '',
        '## Cycle de vie recommandé pour un agent / worker',
        '',
    ];

    foreach ($spec['agent_workflow'] as $step) {
        $lines[] = "{$step['step']}. **{$step['name']}** : {$step['description']}";
    }

    $lines[] = '';
    $lines[] = '## Types d\'instructions supportés';
    $lines[] = '';
    $lines[] = '| Type | Payload attendu | Comment le lire | Description |';
    $lines[] = '| --- | --- | --- | --- |';
    foreach ($spec['supported_types'] as $t) {
        $lines[] = "| `{$t['type']}` | {$t['payload']} | {$t['how_to_read']} | {$t['description']} |";
    }

    $lines[] = '';
    $lines[] = '## Options `data_format`';
    $lines[] = '';
    foreach ($spec['data_formats'] as $fmt => $desc) {
        $lines[] = "- `{$fmt}` : {$desc}";
    }

    $lines[] = '';
    $lines[] = '## Schéma d\'un objet `item` retourné';
    $lines[] = '';
    foreach ($spec['item_schema'] as $field => $desc) {
        $lines[] = "- `{$field}` : {$desc}";
    }

    $lines[] = '';
    $lines[] = '## Codes de réponse HTTP';
    $lines[] = '';
    foreach ($spec['http_status_codes'] as $st) {
        $lines[] = "- `{$st['code']}` : {$st['meaning']}";
    }

    $lines[] = '';
    $lines[] = '## Endpoints';
    $lines[] = '';
    foreach ($spec['endpoints'] as $ep) {
        $lines[] = "### `{$ep['method']}` `{$ep['path']}`";
        $lines[] = $ep['summary'];
        if (!empty($ep['params'])) {
            $lines[] = '';
            $lines[] = '| Paramètre | Emplacement | Requis | Type | Description |';
            $lines[] = '| --- | --- | --- | --- | --- |';
            foreach ($ep['params'] as $p) {
                $req = $p['required'] ? 'oui' : 'non';
                $lines[] = "| `{$p['name']}` | {$p['in']} | {$req} | {$p['type']} | {$p['description']} |";
            }
        }
        $lines[] = '';
        $lines[] = '```bash';
        $lines[] = $ep['example_curl'];
        $lines[] = '```';
        if (isset($ep['example_response'])) {
            $lines[] = '';
            $lines[] = 'Réponse exemple :';
            $lines[] = is_string($ep['example_response'])
                ? $ep['example_response']
                : "```json\n" . json_encode($ep['example_response'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n```";
        }
        $lines[] = '';
    }

    $lines[] = '## Exemples complets de Worker (Agent)';
    $lines[] = '';
    foreach ($spec['worker_examples'] as $lang => $code) {
        $lines[] = '### ' . ucfirst($lang);
        $lines[] = "```{$lang}";
        $lines[] = $code;
        $lines[] = '```';
        $lines[] = '';
    }

    return implode("\n", $lines);
}
