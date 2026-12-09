<?php
/**
 * Spécification centralisée de la documentation Passerelle Bammite (`pass.bammite`).
 * Utilisée à la fois par `GET api.php?action=docs` (JSON/Markdown) et `documentation.php` (Interface Web).
 */

function getPassDocumentationSpec(string $baseUrl = ''): array
{
    $base = rtrim($baseUrl, '/');
    $apiUrl = ($base !== '' ? $base . '/' : '') . 'api.php';

    return [
        'service' => 'pass.bammite',
        'title' => 'Passerelle Bammite — API & File d\'instructions',
        'version' => '1.0.0',
        'description' => 'Service passerelle permettant de déposer et récupérer des instructions en file d\'attente (FIFO + priorité) via interface graphique ou requêtes HTTPS.',
        'base_endpoint' => $apiUrl,
        'authentication' => [
            'mode' => 'Clé API optionnelle (activée si PASS_REQUIRE_API_KEY=true dans .env)',
            'headers' => ['X-API-KEY: <votre_cle>', 'Authorization: Bearer <votre_cle>'],
            'query_param' => '?api_key=<votre_cle>',
        ],
        'supported_types' => [
            ['type' => 'sql', 'description' => 'Requête ou script SQL brut (champ content).', 'payload' => 'content (texte)'],
            ['type' => 'python', 'description' => 'Script ou bloc de code Python (champ content).', 'payload' => 'content (texte)'],
            ['type' => 'terminal', 'description' => 'Commande shell / terminale (champ content).', 'payload' => 'content (texte)'],
            ['type' => 'table', 'description' => 'Données tabulaires JSON ou CSV (content ou fichier .csv/.json).', 'payload' => 'content ou file'],
            ['type' => 'image', 'description' => 'Image PNG, JPG, GIF ou WEBP (multipart file ou file_base64).', 'payload' => 'file ou file_base64'],
            ['type' => 'pdf', 'description' => 'Document PDF (multipart file ou file_base64).', 'payload' => 'file ou file_base64'],
            ['type' => 'text', 'description' => 'Texte brut quelconque (champ content).', 'payload' => 'content (texte)'],
        ],
        'statuses' => ['pending', 'processing', 'done', 'failed', 'cancelled'],
        'endpoints' => [
            [
                'id' => 'health',
                'method' => 'GET',
                'path' => 'api.php?action=health',
                'summary' => 'Vérifier l\'état du service',
                'auth_required' => false,
                'params' => [],
                'example_curl' => "curl \"{$apiUrl}?action=health\"",
            ],
            [
                'id' => 'docs',
                'method' => 'GET',
                'path' => 'api.php?action=docs',
                'summary' => 'Récupérer cette documentation au format JSON (ou ?format=md pour Markdown)',
                'auth_required' => false,
                'params' => [
                    ['name' => 'format', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'json (défaut) ou md'],
                ],
                'example_curl' => "curl \"{$apiUrl}?action=docs\"",
            ],
            [
                'id' => 'push',
                'method' => 'POST',
                'path' => 'api.php?action=push',
                'summary' => 'Déposer une nouvelle instruction dans la file',
                'auth_required' => true,
                'params' => [
                    ['name' => 'type', 'in' => 'body', 'required' => true, 'type' => 'enum', 'description' => 'sql | python | terminal | table | image | pdf | text'],
                    ['name' => 'queue_name', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Nom de la file (défaut: default)'],
                    ['name' => 'title', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Titre descriptif'],
                    ['name' => 'content', 'in' => 'body', 'required' => false, 'type' => 'string|json|array', 'description' => 'Contenu texte/code/JSON/CSV/TSV/tableau SQL'],
                    ['name' => 'data_format', 'in' => 'body', 'required' => false, 'type' => 'enum', 'description' => 'auto (défaut) | json | csv | tsv | sql_table | raw'],
                    ['name' => 'file', 'in' => 'multipart', 'required' => false, 'type' => 'file', 'description' => 'Fichier image, PDF ou CSV/JSON (max 25 Mo)'],
                    ['name' => 'file_base64', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Alternative base64 pour image/pdf en JSON'],
                    ['name' => 'priority', 'in' => 'body', 'required' => false, 'type' => 'integer', 'description' => 'Priorité (défaut: 0, plus élevé = traité plus tôt)'],
                    ['name' => 'metadata', 'in' => 'body', 'required' => false, 'type' => 'object|json', 'description' => 'Métadonnées JSON libres'],
                ],
                'example_curl' => "curl -X POST \"{$apiUrl}?action=push\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"type\":\"python\",\"queue_name\":\"default\",\"title\":\"Calcul\",\"content\":\"print(2+2)\"}'",
            ],
            [
                'id' => 'pop',
                'method' => 'GET | POST',
                'path' => 'api.php?action=pop',
                'summary' => 'Récupérer et verrouiller atomiquement la prochaine instruction pending (FIFO + priorité)',
                'auth_required' => true,
                'params' => [
                    ['name' => 'queue_name', 'in' => 'query|body', 'required' => false, 'type' => 'string', 'description' => 'File cible (défaut: default, ou * pour toutes)'],
                    ['name' => 'type', 'in' => 'query|body', 'required' => false, 'type' => 'string', 'description' => 'Filtrer par type d\'instruction'],
                ],
                'example_curl' => "curl \"{$apiUrl}?action=pop&queue_name=default\"",
            ],
            [
                'id' => 'list',
                'method' => 'GET',
                'path' => 'api.php?action=list',
                'summary' => 'Lister les instructions et obtenir les statistiques de la file',
                'auth_required' => true,
                'params' => [
                    ['name' => 'queue_name', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'Filtrer par file'],
                    ['name' => 'type', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'Filtrer par type'],
                    ['name' => 'status', 'in' => 'query', 'required' => false, 'type' => 'string', 'description' => 'Filtrer par statut'],
                    ['name' => 'limit', 'in' => 'query', 'required' => false, 'type' => 'integer', 'description' => 'Nombre max de résultats (1-200, défaut: 50)'],
                ],
                'example_curl' => "curl \"{$apiUrl}?action=list&status=pending&limit=20\"",
            ],
            [
                'id' => 'get',
                'method' => 'GET',
                'path' => 'api.php?action=get&uuid={uuid}',
                'summary' => 'Consulter le détail d\'une instruction par UUID',
                'auth_required' => true,
                'params' => [
                    ['name' => 'uuid', 'in' => 'query', 'required' => true, 'type' => 'string', 'description' => 'UUID de l\'instruction'],
                ],
                'example_curl' => "curl \"{$apiUrl}?action=get&uuid=UUID_ITEM\"",
            ],
            [
                'id' => 'download',
                'method' => 'GET',
                'path' => 'api.php?action=download&uuid={uuid}',
                'summary' => 'Télécharger ou afficher le fichier attaché (image, pdf, table)',
                'auth_required' => true,
                'params' => [
                    ['name' => 'uuid', 'in' => 'query', 'required' => true, 'type' => 'string', 'description' => 'UUID de l\'instruction'],
                    ['name' => 'inline', 'in' => 'query', 'required' => false, 'type' => '0|1', 'description' => '1 pour affichage navigateur, 0 pour téléchargement'],
                ],
                'example_curl' => "curl -O \"{$apiUrl}?action=download&uuid=UUID_ITEM\"",
            ],
            [
                'id' => 'ack',
                'method' => 'POST | PATCH',
                'path' => 'api.php?action=ack',
                'summary' => 'Mettre à jour le statut d\'une instruction (done, failed, cancelled, pending)',
                'auth_required' => true,
                'params' => [
                    ['name' => 'uuid', 'in' => 'body|query', 'required' => true, 'type' => 'string', 'description' => 'UUID de l\'instruction'],
                    ['name' => 'status', 'in' => 'body', 'required' => false, 'type' => 'enum', 'description' => 'done (défaut) | failed | cancelled | pending'],
                    ['name' => 'result_output', 'in' => 'body', 'required' => false, 'type' => 'string', 'description' => 'Journal ou résultat d\'exécution'],
                ],
                'example_curl' => "curl -X POST \"{$apiUrl}?action=ack\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"uuid\":\"UUID_ITEM\",\"status\":\"done\",\"result_output\":\"Exécuté avec succès\"}'",
            ],
            [
                'id' => 'delete',
                'method' => 'DELETE | POST',
                'path' => 'api.php?action=delete&uuid={uuid}',
                'summary' => 'Supprimer une instruction (et son fichier associé)',
                'auth_required' => true,
                'params' => [
                    ['name' => 'uuid', 'in' => 'query|body', 'required' => true, 'type' => 'string', 'description' => 'UUID de l\'instruction'],
                ],
                'example_curl' => "curl -X DELETE \"{$apiUrl}?action=delete&uuid=UUID_ITEM\"",
            ],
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
        '',
        '## Types d\'instructions supportés',
        '',
    ];
    foreach ($spec['supported_types'] as $t) {
        $lines[] = "- `{$t['type']}` : {$t['description']} ({$t['payload']})";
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
        $lines[] = '';
    }
    return implode("\n", $lines);
}
