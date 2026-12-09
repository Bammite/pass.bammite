(() => {
  const form = document.getElementById('enqueue-form');
  const typeSelect = document.getElementById('inst-type');
  const formatGroup = document.getElementById('format-group');
  const dataFormatSelect = document.getElementById('inst-data-format');
  const formatJsonBtn = document.getElementById('format-json-btn');
  const contentGroup = document.getElementById('content-group');
  const contentInput = document.getElementById('inst-content');
  const contentHint = document.getElementById('content-hint');
  const fileGroup = document.getElementById('file-group');
  const fileInput = document.getElementById('inst-file');
  const fileHint = document.getElementById('file-hint');
  const submitBtn = document.getElementById('submit-btn');
  const popBtn = document.getElementById('pop-btn');
  const refreshBtn = document.getElementById('refresh-btn');
  const apiKeyBtn = document.getElementById('api-key-btn');
  const filterForm = document.getElementById('filter-form');
  const formStatus = document.getElementById('form-status');
  const tbody = document.getElementById('queue-tbody');
  const dialog = document.getElementById('preview-dialog');
  const dialogTitle = document.getElementById('dialog-title');
  const dialogBody = document.getElementById('dialog-body');
  const closeDialogBtn = document.getElementById('close-dialog-btn');

  const baseUrl = window.location.href.replace(/[^/]*$/, '');
  document.querySelectorAll('.base-url').forEach((el) => {
    el.textContent = baseUrl;
  });
  document.getElementById('api-endpoint-url').textContent = baseUrl + 'api.php';

  function getHeaders() {
    const headers = {};
    const key = localStorage.getItem('pass_api_key');
    if (key) {
      headers['X-API-KEY'] = key;
    }
    return headers;
  }

  function showStatus(message, isError = false) {
    formStatus.hidden = false;
    formStatus.textContent = message;
    formStatus.className = 'status-banner ' + (isError ? 'is-error' : 'is-success');
  }

  function updateFieldVisibility() {
    const type = typeSelect.value;
    if (type === 'image' || type === 'pdf') {
      formatGroup.hidden = true;
      contentGroup.hidden = true;
      contentInput.required = false;
      fileGroup.hidden = false;
      fileInput.required = true;
      fileInput.accept = type === 'image' ? 'image/png,image/jpeg,image/gif,image/webp' : 'application/pdf';
      fileHint.textContent = type === 'image'
        ? 'Formats acceptés : PNG, JPG, GIF, WEBP (max 25 Mo).'
        : 'Format accepté : PDF (max 25 Mo).';
    } else if (type === 'table') {
      formatGroup.hidden = false;
      contentGroup.hidden = false;
      contentInput.required = false;
      fileGroup.hidden = false;
      fileInput.required = false;
      fileInput.accept = '.csv,.tsv,.txt,.json,text/csv,application/json';
      contentHint.textContent = 'Collez un tableau JSON, CSV, TSV ou sortie SQL (| col |), ou joignez un fichier .csv/.json.';
      fileHint.textContent = 'Optionnel : fichier CSV ou JSON.';
    } else {
      formatGroup.hidden = false;
      contentGroup.hidden = false;
      contentInput.required = true;
      fileGroup.hidden = true;
      fileInput.required = false;
      fileInput.value = '';
      const hints = {
        sql: 'Requête SQL ou sortie/résultat de requête SQL (JSON, tableau, TSV...).',
        python: 'Script ou bloc Python à exécuter.',
        terminal: 'Commande shell / terminale.',
        text: 'Texte brut ou données JSON.'
      };
      contentHint.textContent = hints[type] || '';
    }
  }

  formatJsonBtn.addEventListener('click', () => {
    const raw = contentInput.value.trim();
    if (!raw) return;
    try {
      const parsed = JSON.parse(raw);
      contentInput.value = JSON.stringify(parsed, null, 2);
      if (dataFormatSelect.value === 'auto') {
        dataFormatSelect.value = 'json';
      }
      showStatus('JSON valide et formaté.');
    } catch (err) {
      showStatus(`JSON invalide : ${err.message}`, true);
    }
  });

  typeSelect.addEventListener('change', updateFieldVisibility);
  updateFieldVisibility();

  async function loadQueue() {
    const params = new URLSearchParams({ action: 'list' });
    const status = document.getElementById('filter-status').value;
    const type = document.getElementById('filter-type').value;
    const queueName = document.getElementById('filter-queue').value.trim();
    if (status) params.set('status', status);
    if (type) params.set('type', type);
    if (queueName) params.set('queue_name', queueName);

    try {
      const res = await fetch(`api.php?${params.toString()}`, { headers: getHeaders() });
      const data = await res.json();
      if (!res.ok || !data.success) {
        throw new Error(data.message || 'Erreur de chargement.');
      }
      renderStats(data.stats || {});
      renderRows(data.items || []);
    } catch (err) {
      tbody.innerHTML = '';
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 7;
      td.className = 'empty-cell';
      td.textContent = err.message;
      tr.appendChild(td);
      tbody.appendChild(tr);
    }
  }

  function renderStats(stats) {
    document.getElementById('stat-pending').textContent = stats.pending ?? 0;
    document.getElementById('stat-processing').textContent = stats.processing ?? 0;
    document.getElementById('stat-done').textContent = stats.done ?? 0;
    document.getElementById('stat-failed').textContent = stats.failed ?? 0;
  }

  function renderRows(items) {
    tbody.innerHTML = '';
    if (!items.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 7;
      td.className = 'empty-cell';
      td.textContent = 'Aucune instruction dans la file.';
      tr.appendChild(td);
      tbody.appendChild(tr);
      return;
    }

    for (const item of items) {
      const tr = document.createElement('tr');

      const th = document.createElement('th');
      th.scope = 'row';
      th.innerHTML = `#${item.id}<br><span class="hint">${escapeHtml(item.created_at || '')}</span>`;
      tr.appendChild(th);

      const tdUuid = document.createElement('td');
      const uuidCode = document.createElement('code');
      uuidCode.className = 'uuid-code';
      uuidCode.textContent = item.uuid;
      const copyBtn = document.createElement('button');
      copyBtn.type = 'button';
      copyBtn.className = 'btn btn-secondary btn-xs';
      copyBtn.textContent = 'Copier';
      copyBtn.addEventListener('click', async () => {
        try {
          await navigator.clipboard.writeText(item.uuid);
          copyBtn.textContent = 'Copié';
          setTimeout(() => { copyBtn.textContent = 'Copier'; }, 1200);
        } catch (_) {}
      });
      tdUuid.append(uuidCode, ' ', copyBtn);
      tr.appendChild(tdUuid);

      const tdType = document.createElement('td');
      tdType.textContent = item.type.toUpperCase();
      if (item.content_format && !['code', 'text', 'file'].includes(item.content_format)) {
        const fmtBadge = document.createElement('span');
        fmtBadge.className = 'badge badge-format';
        fmtBadge.textContent = item.content_format;
        tdType.append(' ', fmtBadge);
      }
      tr.appendChild(tdType);

      const tdQueue = document.createElement('td');
      const queueCode = document.createElement('code');
      queueCode.textContent = item.queue_name;
      const prioSpan = document.createElement('span');
      prioSpan.className = 'hint';
      prioSpan.textContent = ` (p:${item.priority})`;
      tdQueue.append(queueCode, prioSpan);
      tr.appendChild(tdQueue);

      const tdPreview = document.createElement('td');
      const titleEl = document.createElement('div');
      titleEl.textContent = item.title || item.file_name || '(Sans titre)';
      const snippetEl = document.createElement('div');
      snippetEl.className = 'preview-snippet';
      if (item.structured_data && item.structured_data.kind === 'table') {
        const colsCount = (item.structured_data.columns || []).length;
        snippetEl.textContent = `Tableau · ${item.structured_data.row_count} ligne(s), ${colsCount} colonne(s)`;
      } else {
        snippetEl.textContent = item.content ? item.content.slice(0, 120) : (item.mime_type || item.uuid);
      }
      tdPreview.append(titleEl, snippetEl);
      tr.appendChild(tdPreview);

      const tdStatus = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `badge badge-${item.status}`;
      badge.textContent = item.status;
      tdStatus.appendChild(badge);
      tr.appendChild(tdStatus);

      const tdActions = document.createElement('td');
      const actionsWrap = document.createElement('div');
      actionsWrap.className = 'row-actions';

      const viewBtn = document.createElement('button');
      viewBtn.type = 'button';
      viewBtn.className = 'btn btn-secondary btn-sm';
      viewBtn.textContent = 'Voir';
      viewBtn.addEventListener('click', () => openPreview(item));
      actionsWrap.appendChild(viewBtn);

      if (item.status === 'pending' || item.status === 'processing') {
        const doneBtn = document.createElement('button');
        doneBtn.type = 'button';
        doneBtn.className = 'btn btn-secondary btn-sm';
        doneBtn.textContent = 'Terminer';
        doneBtn.addEventListener('click', () => ackItem(item.uuid, 'done'));
        actionsWrap.appendChild(doneBtn);
      }

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-danger btn-sm';
      delBtn.textContent = 'Supprimer';
      delBtn.addEventListener('click', () => deleteItem(item));
      actionsWrap.appendChild(delBtn);

      tdActions.appendChild(actionsWrap);
      tr.appendChild(tdActions);
      tbody.appendChild(tr);
    }
  }

  function escapeHtml(str) {
    return String(str)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;');
  }

  function openPreview(item) {
    dialogTitle.textContent = `#${item.id} — ${item.type.toUpperCase()} (${item.uuid})`;
    dialogBody.innerHTML = '';

    const meta = document.createElement('p');
    meta.className = 'hint';
    const fmtLabel = item.content_format ? ` | Format : ${item.content_format}` : '';
    meta.textContent = `File : ${item.queue_name} | Statut : ${item.status} | Source : ${item.source}${fmtLabel} | Créé le : ${item.created_at}`;
    dialogBody.appendChild(meta);

    if (item.type === 'image' && item.download_url) {
      const img = document.createElement('img');
      img.src = item.download_url + '&inline=1';
      img.alt = item.title || item.file_name || 'Image déposée';
      dialogBody.appendChild(img);
    } else if (item.type === 'pdf' && item.download_url) {
      const frame = document.createElement('iframe');
      frame.src = item.download_url + '&inline=1';
      frame.title = item.file_name || 'Aperçu PDF';
      dialogBody.appendChild(frame);
    } else if (item.content !== null && item.content !== undefined) {
      const toolbar = document.createElement('div');
      toolbar.className = 'preview-toolbar';
      const contentHost = document.createElement('div');

      const hasTable = item.structured_data && item.structured_data.kind === 'table';
      const hasJson = item.content_format === 'json' || (item.structured_data && item.structured_data.kind === 'json');
      const modes = [];
      if (hasTable) modes.push({ id: 'table', label: 'Vue tableau' });
      if (hasJson || item.formatted_content !== item.content) {
        modes.push({ id: 'formatted', label: hasJson ? 'JSON formaté' : 'Format lisible' });
      }
      modes.push({ id: 'raw', label: 'Texte brut' });

      let activeMode = modes[0].id;
      const modeButtons = [];

      function getTextForMode(mode) {
        if (mode === 'formatted') return item.formatted_content || item.content || '';
        if (mode === 'table' && hasTable) return JSON.stringify(item.structured_data.rows, null, 2);
        return item.content || '';
      }

      function renderMode(mode) {
        activeMode = mode;
        modeButtons.forEach((btn) => {
          btn.setAttribute('aria-pressed', btn.dataset.mode === mode ? 'true' : 'false');
          btn.className = btn.dataset.mode === mode ? 'btn btn-primary btn-xs' : 'btn btn-secondary btn-xs';
        });
        contentHost.innerHTML = '';

        if (mode === 'table' && hasTable) {
          const tbl = buildStructuredTable(item.structured_data);
          if (tbl) {
            contentHost.appendChild(tbl);
            return;
          }
        }
        const pre = document.createElement('pre');
        pre.textContent = mode === 'formatted' ? (item.formatted_content || item.content) : item.content;
        contentHost.appendChild(pre);
      }

      modes.forEach((m) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.dataset.mode = m.id;
        btn.textContent = m.label;
        btn.addEventListener('click', () => renderMode(m.id));
        modeButtons.push(btn);
        toolbar.appendChild(btn);
      });

      const copyContentBtn = document.createElement('button');
      copyContentBtn.type = 'button';
      copyContentBtn.className = 'btn btn-secondary btn-xs';
      copyContentBtn.textContent = 'Copier';
      copyContentBtn.addEventListener('click', async () => {
        try {
          await navigator.clipboard.writeText(getTextForMode(activeMode));
          copyContentBtn.textContent = 'Copié';
          setTimeout(() => { copyContentBtn.textContent = 'Copier'; }, 1200);
        } catch (_) {}
      });
      toolbar.appendChild(copyContentBtn);

      const exportBtn = document.createElement('button');
      exportBtn.type = 'button';
      exportBtn.className = 'btn btn-secondary btn-xs';
      exportBtn.textContent = hasJson || hasTable ? 'Télécharger (.json)' : 'Télécharger (.txt)';
      exportBtn.addEventListener('click', () => {
        const ext = (hasJson || hasTable) ? 'json' : 'txt';
        const mime = ext === 'json' ? 'application/json' : 'text/plain';
        const payload = (hasJson || hasTable) ? (item.formatted_content || getTextForMode(activeMode)) : (item.content || '');
        const blob = new Blob([payload], { type: `${mime};charset=utf-8` });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `${item.title || item.type || 'instruction'}-${item.id}.${ext}`;
        a.click();
        URL.revokeObjectURL(url);
      });
      toolbar.appendChild(exportBtn);

      dialogBody.append(toolbar, contentHost);
      renderMode(activeMode);
    }

    if (item.download_url) {
      const linkWrap = document.createElement('p');
      const link = document.createElement('a');
      link.href = item.download_url;
      link.textContent = `Télécharger (${item.file_name || 'fichier'})`;
      link.className = 'btn btn-secondary btn-sm';
      linkWrap.appendChild(link);
      dialogBody.appendChild(linkWrap);
    }

    dialog.showModal();
  }

  function formatCellValue(val) {
    if (val === null || val === undefined) return 'NULL';
    if (typeof val === 'object') return JSON.stringify(val);
    return String(val);
  }

  function buildStructuredTable(structured) {
    if (!structured || structured.kind !== 'table') return null;
    const cols = structured.columns || [];
    const rows = structured.rows || [];
    if (!cols.length) return null;

    const wrap = document.createElement('div');
    wrap.className = 'table-wrapper';
    wrap.tabIndex = 0;

    const tbl = document.createElement('table');
    tbl.className = 'data-table-preview';
    const thead = document.createElement('thead');
    const headRow = document.createElement('tr');
    cols.forEach((c) => {
      const th = document.createElement('th');
      th.textContent = c;
      headRow.appendChild(th);
    });
    thead.appendChild(headRow);

    const tb = document.createElement('tbody');
    rows.slice(0, 200).forEach((row) => {
      const tr = document.createElement('tr');
      cols.forEach((c) => {
        const td = document.createElement('td');
        const val = row[c];
        if (val === null || val === undefined) {
          const nullSpan = document.createElement('span');
          nullSpan.className = 'cell-null';
          nullSpan.textContent = 'NULL';
          td.appendChild(nullSpan);
        } else {
          td.textContent = formatCellValue(val);
        }
        tr.appendChild(td);
      });
      tb.appendChild(tr);
    });
    tbl.append(thead, tb);
    wrap.appendChild(tbl);
    return wrap;
  }

  closeDialogBtn.addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (e) => {
    if (e.target === dialog) dialog.close();
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    submitBtn.disabled = true;
    try {
      const fd = new FormData(form);
      fd.set('source', 'gui');
      const res = await fetch('api.php?action=push', {
        method: 'POST',
        headers: getHeaders(),
        body: fd
      });
      const data = await res.json();
      if (!res.ok || !data.success) {
        throw new Error(data.message || 'Échec du dépôt.');
      }
      showStatus(`Instruction #${data.item.id} (${data.item.type}) ajoutée à la file "${data.item.queue_name}".`);
      contentInput.value = '';
      fileInput.value = '';
      document.getElementById('inst-title').value = '';
      await loadQueue();
    } catch (err) {
      showStatus(err.message, true);
    } finally {
      submitBtn.disabled = false;
    }
  });

  popBtn.addEventListener('click', async () => {
    const queueName = document.getElementById('inst-queue').value.trim() || 'default';
    try {
      const res = await fetch(`api.php?action=pop&queue_name=${encodeURIComponent(queueName)}`, {
        method: 'POST',
        headers: getHeaders()
      });
      const data = await res.json();
      if (!res.ok || !data.success) {
        throw new Error(data.message || 'Erreur lors du pop.');
      }
      if (!data.item) {
        showStatus(`La file "${queueName}" est vide.`);
      } else {
        showStatus(`Instruction #${data.item.id} (${data.item.type}) récupérée.`);
        openPreview(data.item);
      }
      await loadQueue();
    } catch (err) {
      showStatus(err.message, true);
    }
  });

  async function ackItem(uuid, status) {
    try {
      const res = await fetch('api.php?action=ack', {
        method: 'POST',
        headers: { ...getHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ uuid, status })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.message || 'Erreur.');
      await loadQueue();
    } catch (err) {
      showStatus(err.message, true);
    }
  }

  async function deleteItem(item) {
    try {
      const res = await fetch('api.php?action=delete', {
        method: 'POST',
        headers: { ...getHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({ uuid: item.uuid })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.message || 'Erreur.');
      showStatus(`Instruction #${item.id} (${item.uuid}) supprimée.`);
      await loadQueue();
    } catch (err) {
      showStatus(err.message, true);
    }
  }

  filterForm.addEventListener('submit', (e) => {
    e.preventDefault();
    loadQueue();
  });

  refreshBtn.addEventListener('click', loadQueue);

  apiKeyBtn.addEventListener('click', () => {
    const current = localStorage.getItem('pass_api_key') || '';
    const next = window.prompt('Clé API (X-API-KEY) pour les requêtes authentifiées :', current);
    if (next !== null) {
      if (next.trim() === '') {
        localStorage.removeItem('pass_api_key');
      } else {
        localStorage.setItem('pass_api_key', next.trim());
      }
      loadQueue();
    }
  });

  loadQueue();
})();
