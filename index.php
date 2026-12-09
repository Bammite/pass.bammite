<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Passerelle Bammite — File d'instructions</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <header class="topbar">
    <div class="container topbar-inner">
      <div>
        <h1>Passerelle Bammite</h1>
        <p class="subtitle">File d'attente d'instructions (GUI &amp; API HTTPS)</p>
      </div>
      <div class="topbar-right">
        <nav class="top-nav" aria-label="Navigation principale">
          <a href="index.php" class="btn btn-primary btn-sm" aria-current="page">File d'instructions</a>
          <a href="documentation.php" class="btn btn-secondary btn-sm">Documentation</a>
        </nav>
        <div class="stats-bar" id="stats-bar" aria-live="polite">
          <span class="stat-pill stat-pending">En attente : <strong id="stat-pending">0</strong></span>
          <span class="stat-pill stat-processing">En cours : <strong id="stat-processing">0</strong></span>
          <span class="stat-pill stat-done">Terminées : <strong id="stat-done">0</strong></span>
          <span class="stat-pill stat-failed">Échouées : <strong id="stat-failed">0</strong></span>
        </div>
      </div>
    </div>
  </header>

  <main class="container layout-grid">
    <!-- Formulaire de dépôt -->
    <section class="card" aria-labelledby="enqueue-heading">
      <h2 id="enqueue-heading">Déposer une instruction</h2>
      <form id="enqueue-form" action="api.php?action=push" method="POST" enctype="multipart/form-data" aria-labelledby="enqueue-heading">
        <div class="form-row">
          <div class="field">
            <label for="inst-type">Type d'instruction <span aria-hidden="true">*</span></label>
            <select id="inst-type" name="type" required>
              <option value="sql">SQL</option>
              <option value="python">Python</option>
              <option value="terminal">Commande terminale</option>
              <option value="table">Tableau (JSON / CSV)</option>
              <option value="image">Image (PNG, JPG, WEBP, GIF)</option>
              <option value="pdf">Document PDF</option>
              <option value="text">Texte brut</option>
            </select>
          </div>

          <div class="field">
            <label for="inst-queue">Nom de la file</label>
            <input type="text" id="inst-queue" name="queue_name" value="default" autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false">
          </div>

          <div class="field">
            <label for="inst-priority">Priorité</label>
            <input type="text" id="inst-priority" name="priority" value="0" inputmode="numeric" pattern="-?\d+" aria-describedby="priority-hint">
            <span id="priority-hint" class="hint">Plus élevé = prioritaire</span>
          </div>
        </div>

        <div class="field">
          <label for="inst-title">Titre / Libellé (optionnel)</label>
          <input type="text" id="inst-title" name="title" maxlength="255" placeholder="Ex : Export utilisateurs, Script nettoyage...">
        </div>

        <div class="field" id="format-group">
          <label for="inst-data-format">Format des données</label>
          <select id="inst-data-format" name="data_format" aria-describedby="format-hint">
            <option value="auto">Détection automatique (recommandé)</option>
            <option value="json">JSON (objet ou tableau)</option>
            <option value="csv">CSV (virgule / point-virgule)</option>
            <option value="tsv">TSV / Sortie SQL (tabulations)</option>
            <option value="sql_table">Tableau SQL ASCII / Markdown (| col |)</option>
            <option value="raw">Texte / Code brut (sans transformation)</option>
          </select>
          <span id="format-hint" class="hint">Conserve le format d'origine et prépare l'aperçu structuré lors de la récupération.</span>
        </div>

        <div class="field" id="content-group">
          <div class="label-row">
            <label for="inst-content" id="content-label">Contenu de l'instruction</label>
            <button type="button" class="btn btn-secondary btn-xs" id="format-json-btn">Formater JSON</button>
          </div>
          <textarea id="inst-content" name="content" rows="6" spellcheck="false" aria-describedby="content-hint"></textarea>
          <span id="content-hint" class="hint">Saisissez votre requête SQL, script Python, commande, tableau JSON/CSV/SQL ou texte brut.</span>
        </div>

        <div class="field" id="file-group" hidden>
          <label for="inst-file" id="file-label">Fichier joint</label>
          <input type="file" id="inst-file" name="file">
          <span id="file-hint" class="hint">Max 25 Mo.</span>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary" id="submit-btn">Ajouter à la file</button>
          <button type="button" class="btn btn-secondary" id="pop-btn">Dépiler la suivante (Pop)</button>
        </div>

        <div id="form-status" class="status-banner" role="status" aria-live="polite" hidden></div>
      </form>
    </section>

    <!-- File d'attente -->
    <section class="card" aria-labelledby="queue-heading">
      <div class="section-header">
        <h2 id="queue-heading">File d'instructions</h2>
        <div class="header-actions">
          <button type="button" class="btn btn-secondary btn-sm" id="refresh-btn">Actualiser</button>
          <button type="button" class="btn btn-secondary btn-sm" id="api-key-btn">Clé API</button>
        </div>
      </div>

      <search>
        <form id="filter-form" class="filter-bar" aria-label="Filtrer la file">
          <div class="field-inline">
            <label for="filter-status">Statut</label>
            <select id="filter-status" name="status">
              <option value="">Tous</option>
              <option value="pending">En attente</option>
              <option value="processing">En cours</option>
              <option value="done">Terminée</option>
              <option value="failed">Échouée</option>
            </select>
          </div>
          <div class="field-inline">
            <label for="filter-type">Type</label>
            <select id="filter-type" name="type">
              <option value="">Tous</option>
              <option value="sql">SQL</option>
              <option value="python">Python</option>
              <option value="terminal">Terminal</option>
              <option value="table">Tableau</option>
              <option value="image">Image</option>
              <option value="pdf">PDF</option>
              <option value="text">Texte</option>
            </select>
          </div>
          <div class="field-inline">
            <label for="filter-queue">File</label>
            <input type="search" id="filter-queue" name="queue_name" placeholder="default" autocorrect="off" autocapitalize="none" spellcheck="false">
          </div>
          <button type="submit" class="btn btn-secondary btn-sm">Filtrer</button>
        </form>
      </search>

      <div tabindex="0" role="region" aria-labelledby="queue-heading" class="table-wrapper">
        <table>
          <thead>
            <tr>
              <th>ID / Date</th>
              <th>UUID</th>
              <th>Type</th>
              <th>queue_name</th>
              <th>Titre / Aperçu</th>
              <th>Statut</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="queue-tbody">
            <tr>
              <td colspan="7" class="empty-cell">Chargement de la file...</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Documentation rapide API HTTPS -->
    <section class="card full-span" aria-labelledby="api-heading">
      <h2 id="api-heading">Utilisation via requêtes HTTPS</h2>
      <p class="hint">Endpoint : <code id="api-endpoint-url">api.php</code> — En-tête optionnel : <code>X-API-KEY: VOTRE_CLE</code></p>
      <div class="code-grid">
        <div>
          <h3>1. Déposer (JSON)</h3>
          <pre><code>curl -X POST "<span class="base-url"></span>api.php?action=push" \
  -H "Content-Type: application/json" \
  -d '{"type":"sql","queue_name":"default","title":"Sync","content":"SELECT NOW();"}'</code></pre>
        </div>
        <div>
          <h3>2. Déposer (Image / PDF / CSV)</h3>
          <pre><code>curl -X POST "<span class="base-url"></span>api.php?action=push" \
  -F "type=pdf" \
  -F "title=Rapport" \
  -F "file=@document.pdf"</code></pre>
        </div>
        <div>
          <h3>3. Récupérer la suivante (Pop FIFO)</h3>
          <pre><code>curl "<span class="base-url"></span>api.php?action=pop&amp;queue_name=default"</code></pre>
        </div>
        <div>
          <h3>4. Valider l'exécution (Ack)</h3>
          <pre><code>curl -X POST "<span class="base-url"></span>api.php?action=ack" \
  -H "Content-Type: application/json" \
  -d '{"uuid":"UUID_ITEM","status":"done","result_output":"OK"}'</code></pre>
        </div>
      </div>
    </section>
  </main>

  <!-- Modale d'aperçu -->
  <dialog id="preview-dialog" aria-labelledby="dialog-title">
    <div class="dialog-header">
      <h2 id="dialog-title">Détail de l'instruction</h2>
      <button type="button" class="btn btn-secondary btn-sm" id="close-dialog-btn">Fermer</button>
    </div>
    <div id="dialog-body" class="dialog-body"></div>
  </dialog>

  <script src="assets/app.js"></script>
</body>
</html>
