<?php
require_once __DIR__ . '/docs_spec.php';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? '';
$dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$baseUrl = $host !== '' ? "{$scheme}://{$host}{$dir}" : '';
$spec = getPassDocumentationSpec($baseUrl);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Documentation — Passerelle Bammite</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <header class="topbar">
    <div class="container topbar-inner">
      <div>
        <h1>Passerelle Bammite — Documentation</h1>
        <p class="subtitle">Guide complet API HTTPS &amp; intégration Agents (v<?= htmlspecialchars($spec['version']) ?>)</p>
      </div>
      <nav class="top-nav" aria-label="Navigation principale">
        <a href="index.php" class="btn btn-secondary btn-sm">File d'instructions</a>
        <a href="documentation.php" class="btn btn-primary btn-sm" aria-current="page">Documentation</a>
        <a href="api.php?action=docs" class="btn btn-secondary btn-sm" target="_blank" rel="noopener">JSON</a>
        <a href="api.php?action=docs&amp;format=md" class="btn btn-secondary btn-sm" target="_blank" rel="noopener">Markdown</a>
      </nav>
    </div>
  </header>

  <main class="container doc-layout">
    <section class="card" aria-labelledby="doc-intro">
      <h2 id="doc-intro">Présentation &amp; Authentification</h2>
      <p><?= htmlspecialchars($spec['description']) ?></p>
      <ul>
        <li><strong>Endpoint de base :</strong> <code><?= htmlspecialchars($spec['base_endpoint']) ?></code></li>
        <li><strong>Documentation machine (Agents) :</strong> <code>GET api.php?action=docs</code> (JSON) ou <code>GET api.php?action=docs&amp;format=md</code> (Markdown)</li>
        <li><strong>Authentification :</strong> <?= htmlspecialchars($spec['authentication']['mode']) ?></li>
        <li><strong>En-têtes acceptés :</strong> <code>X-API-KEY</code> ou <code>Authorization: Bearer &lt;cle&gt;</code></li>
      </ul>
      <nav class="doc-toc" aria-label="Sommaire de la documentation">
        <a href="#doc-workflow" class="btn btn-secondary btn-xs">Workflow Agent</a>
        <a href="#doc-types" class="btn btn-secondary btn-xs">Types &amp; Formats</a>
        <a href="#doc-schema" class="btn btn-secondary btn-xs">Schéma Item</a>
        <a href="#doc-http" class="btn btn-secondary btn-xs">Codes HTTP</a>
        <a href="#doc-endpoints" class="btn btn-secondary btn-xs">Endpoints (9)</a>
        <a href="#doc-workers" class="btn btn-secondary btn-xs">Exemples Python / JS / PHP</a>
      </nav>
    </section>

    <section class="card" id="doc-workflow" aria-labelledby="doc-workflow-h">
      <h2 id="doc-workflow-h">Cycle de vie pour un Agent / Worker</h2>
      <ol class="doc-steps">
        <?php foreach ($spec['agent_workflow'] as $step): ?>
          <li>
            <strong><?= htmlspecialchars($step['name']) ?> :</strong>
            <?= htmlspecialchars($step['description']) ?>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>

    <section class="card" id="doc-types" aria-labelledby="doc-types-h">
      <h2 id="doc-types-h">Types d'instructions &amp; Options <code>data_format</code></h2>
      <div tabindex="0" role="region" aria-labelledby="doc-types-h" class="table-wrapper">
        <table>
          <thead>
            <tr>
              <th>Type</th>
              <th>Payload attendu</th>
              <th>Lecture recommandée</th>
              <th>Description</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($spec['supported_types'] as $t): ?>
              <tr>
                <th scope="row"><code><?= htmlspecialchars($t['type']) ?></code></th>
                <td><?= htmlspecialchars($t['payload']) ?></td>
                <td><?= htmlspecialchars($t['how_to_read']) ?></td>
                <td><?= htmlspecialchars($t['description']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <h3>Formats de données (<code>data_format</code>)</h3>
      <ul>
        <?php foreach ($spec['data_formats'] as $fmt => $desc): ?>
          <li><code><?= htmlspecialchars($fmt) ?></code> : <?= htmlspecialchars($desc) ?></li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="card" id="doc-schema" aria-labelledby="doc-schema-h">
      <h2 id="doc-schema-h">Schéma de l'objet <code>item</code> retourné</h2>
      <div tabindex="0" role="region" aria-labelledby="doc-schema-h" class="table-wrapper">
        <table>
          <thead>
            <tr>
              <th>Champ</th>
              <th>Type &amp; Rôle</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($spec['item_schema'] as $field => $desc): ?>
              <tr>
                <th scope="row"><code><?= htmlspecialchars($field) ?></code></th>
                <td><?= htmlspecialchars($desc) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" id="doc-http" aria-labelledby="doc-http-h">
      <h2 id="doc-http-h">Codes de réponse HTTP</h2>
      <div tabindex="0" role="region" aria-labelledby="doc-http-h" class="table-wrapper">
        <table>
          <thead>
            <tr>
              <th>Code</th>
              <th>Signification</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($spec['http_status_codes'] as $st): ?>
              <tr>
                <th scope="row"><code><?= (int) $st['code'] ?></code></th>
                <td><?= htmlspecialchars($st['meaning']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" id="doc-endpoints" aria-labelledby="doc-endpoints-h">
      <h2 id="doc-endpoints-h">Endpoints disponibles</h2>
      <div class="doc-endpoints-list">
        <?php foreach ($spec['endpoints'] as $ep): ?>
          <article class="doc-endpoint" id="ep-<?= htmlspecialchars($ep['id']) ?>">
            <div class="doc-endpoint-head">
              <span class="badge badge-processing"><?= htmlspecialchars($ep['method']) ?></span>
              <code><?= htmlspecialchars($ep['path']) ?></code>
              <?php if (!$ep['auth_required']): ?>
                <span class="badge badge-done">Public</span>
              <?php endif; ?>
            </div>
            <p><?= htmlspecialchars($ep['summary']) ?></p>

            <?php if (!empty($ep['params'])): ?>
              <div tabindex="0" role="region" aria-label="Paramètres pour <?= htmlspecialchars($ep['id']) ?>" class="table-wrapper">
                <table>
                  <thead>
                    <tr>
                      <th>Paramètre</th>
                      <th>Zone</th>
                      <th>Requis</th>
                      <th>Type</th>
                      <th>Description</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($ep['params'] as $p): ?>
                      <tr>
                        <th scope="row"><code><?= htmlspecialchars($p['name']) ?></code></th>
                        <td><?= htmlspecialchars($p['in']) ?></td>
                        <td><?= $p['required'] ? 'Oui' : 'Non' ?></td>
                        <td><?= htmlspecialchars($p['type']) ?></td>
                        <td><?= htmlspecialchars($p['description']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>

            <pre><code><?= htmlspecialchars($ep['example_curl']) ?></code></pre>

            <?php if (isset($ep['example_response'])): ?>
              <details>
                <summary>Voir exemple de réponse</summary>
                <pre><code><?= htmlspecialchars(is_string($ep['example_response']) ? $ep['example_response'] : json_encode($ep['example_response'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></code></pre>
              </details>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="card" id="doc-workers" aria-labelledby="doc-workers-h">
      <h2 id="doc-workers-h">Exemples complets d'intégration Worker / Agent</h2>
      <div class="doc-endpoints-list">
        <?php foreach ($spec['worker_examples'] as $lang => $code): ?>
          <article class="doc-endpoint">
            <h3><?= htmlspecialchars(ucfirst($lang)) ?></h3>
            <pre><code><?= htmlspecialchars($code) ?></code></pre>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  </main>
</body>
</html>
