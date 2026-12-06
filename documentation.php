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
        <p class="subtitle">Référence complète de l'API HTTPS (v<?= htmlspecialchars($spec['version']) ?>)</p>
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
        <li><strong>Documentation via GET :</strong> <code>GET api.php?action=docs</code> (JSON) ou <code>GET api.php?action=docs&amp;format=md</code> (Markdown)</li>
        <li><strong>Authentification :</strong> <?= htmlspecialchars($spec['authentication']['mode']) ?></li>
        <li><strong>En-têtes acceptés :</strong> <code>X-API-KEY</code> ou <code>Authorization: Bearer &lt;cle&gt;</code></li>
      </ul>
    </section>

    <section class="card" aria-labelledby="doc-types">
      <h2 id="doc-types">Types d'instructions supportés</h2>
      <div tabindex="0" role="region" aria-labelledby="doc-types" class="table-wrapper">
        <table>
          <thead>
            <tr>
              <th>Type</th>
              <th>Payload attendu</th>
              <th>Description</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($spec['supported_types'] as $t): ?>
              <tr>
                <th scope="row"><code><?= htmlspecialchars($t['type']) ?></code></th>
                <td><?= htmlspecialchars($t['payload']) ?></td>
                <td><?= htmlspecialchars($t['description']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" aria-labelledby="doc-endpoints">
      <h2 id="doc-endpoints">Endpoints disponibles</h2>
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
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  </main>
</body>
</html>
