/**
 * Caricamento massivo sicuro: modale aperto dalla voce "Altro" della toolbar.
 * JavaScript senza dipendenze (nome file per convenzione dello script loader).
 * Parla con le viste JSON di csvimport (validate, confirm, status, undo, classes, template, valid_values, error_report).
 * Tutto ciò che arriva dal server si scrive con textContent: nessun HTML dal server viene interpretato.
 */
(function () {
  'use strict';

  var item = document.getElementById('csv-safe-import-item');
  if (!item || !document.getElementById('csv-safe-import-modal')) {
    return;
  }
  var nodeId = item.getAttribute('data-node-id');
  var base = item.getAttribute('data-base');
  var L = {};
  [].forEach.call(item.querySelectorAll('[data-l]'), function (n) {
    L[n.getAttribute('data-l')] = n.textContent.trim();
  });

  var classes = [];
  var current = null;      // classe scelta
  var modalEl = document.getElementById('csv-safe-import-modal');
  // la toolbar ha un suo livello di sovrapposizione: lasciato lì il modale finirebbe SOTTO lo sfondo scuro
  // (backdrop, che Bootstrap mette nel body) e non sarebbe cliccabile. I modali di pagina stanno nel body.
  if (modalEl && modalEl.parentNode !== document.body) {
    document.body.appendChild(modalEl);
  }
  var body = modalEl ? modalEl.querySelector('.modal-body') : null;
  var pollTimer = null;

  // ---- utilità ----------------------------------------------------------

  function h(tag, props, children) {
    var e = document.createElement(tag);
    Object.keys(props || {}).forEach(function (k) {
      if (k === 'text') { e.textContent = props[k]; }
      else if (k === 'class') { e.className = props[k]; }
      else if (k.indexOf('on') === 0) { e.addEventListener(k.slice(2), props[k]); }
      else if (props[k] !== null && props[k] !== undefined && props[k] !== false) { e.setAttribute(k, props[k]); }
    });
    [].concat(children || []).forEach(function (c) {
      if (c === null || c === undefined || c === false) { return; }
      e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    });
    return e;
  }

  /**
   * Le pagine del frontend sono in cache: il <meta csrf-token> dell'<head> può essere di un'altra sessione.
   * La toolbar invece si carica per l'utente e il suo <form> ha il token giusto (lo usano le sue azioni POST).
   */
  function token() {
    var form = item.closest('form');
    var input = form ? form.querySelector('input[name="ezxform_token"]') : null;
    if (input && input.value) { return input.value; }
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  function query(extra) {
    var q = 'NodeID=' + encodeURIComponent(nodeId);
    Object.keys(extra || {}).forEach(function (k) { q += '&' + k + '=' + encodeURIComponent(extra[k]); });
    return q;
  }

  /** Risponde sempre con un oggetto: un errore del kernel (HTML) diventa un messaggio comprensibile. */
  function api(path, options) {
    options = options || {};
    var init = { method: options.method || 'GET', credentials: 'same-origin', headers: {} };
    if (init.method === 'POST') {
      init.headers['X-CSRF-Token'] = token();
      if (options.form) {
        init.body = options.form;
      } else if (options.fields) {
        init.headers['Content-Type'] = 'application/x-www-form-urlencoded';
        init.body = Object.keys(options.fields).map(function (k) {
          return encodeURIComponent(k) + '=' + encodeURIComponent(options.fields[k]);
        }).join('&');
      }
    }
    return fetch(base + path, init).then(function (r) {
      return r.text().then(function (t) {
        try {
          var j = JSON.parse(t);
          j.http = r.status;
          return j;
        } catch (e) {
          return { ok: false, http: r.status, message: L.session_error };
        }
      });
    }).catch(function () {
      return { ok: false, http: 0, message: L.session_error };
    });
  }

  /**
   * Icone del tema (Bootstrap Italia, viewBox 24x24) incorporate: leggere lo sprite dal sito con <use> a volte
   * non disegna l'icona al primo caricamento. Decorative: il significato è nel testo.
   */
  var ICON_PATHS = {
    'it-check-circle': 'm17.1 7.9.7.7-7.8 7.6-4.7-4.6.7-.7 4 3.9 7.1-6.9zM22 12c0 5.5-4.5 10-10 10S2 17.5 2 12 6.5 2 12 2s10 4.5 10 10zm-1 0c0-5-4-9-9-9s-9 4-9 9 4 9 9 9 9-4 9-9z',
    'it-clock': 'M11.5 5h1v7.5H7v-1h4.5V5zM22 12c0 5.5-4.5 10-10 10S2 17.5 2 12 6.5 2 12 2s10 4.5 10 10zm-1 0c0-5-4-9-9-9s-9 4-9 9 4 9 9 9 9-4 9-9z',
    'it-warning-circle': 'M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10 10-4.5 10-10S17.5 2 12 2zm0 19c-5 0-9-4-9-9s4-9 9-9 9 4 9 9-4 9-9 9zm-.5-6.8V5.7h1.2v8.5h-1.2zm-.1 2.3h1.2v1.8h-1.2v-1.8z',
    'it-close-circle': 'M16.3 8.3 12.6 12l3.7 3.6-.7.7-3.7-3.6-3.6 3.6-.7-.7 3.6-3.6-3.6-3.7.7-.7 3.6 3.7 3.7-3.7.7.7zM22 12c0 5.5-4.5 10-10 10S2 17.5 2 12 6.5 2 12 2s10 4.5 10 10zm-1 0c0-5-4-9-9-9s-9 4-9 9 4 9 9 9 9-4 9-9z',
    'it-info-circle': 'M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10 10-4.5 10-10S17.5 2 12 2zm0 19c-5 0-9-4-9-9s4-9 9-9 9 4 9 9-4 9-9 9zm-.7-15h1.5v2h-1.5V6zm0 3h1.5v9h-1.5V9z',
    'it-restore': 'M12 2C9.3 2 6.8 3 4.9 4.9c-.3.4-.6.7-.9 1.1V2.5H3V8h5.5V7h-4c.3-.5.7-.9 1.1-1.4 3.5-3.5 9.2-3.6 12.7-.1s3.6 9.2.1 12.7-9.2 3.6-12.7.1C4 16.7 3 14.4 3 12H2c0 5.5 4.5 10 10 10s10-4.5 10-10S17.5 2 12 2z',
    'it-upload': 'M12 3.8 16.3 8.1l-.7.7-3.1-3.1V15h-1V5.7L8.4 8.8l-.7-.7L12 3.8zm7 8.2v7.5c0 .3-.2.5-.5.5h-13c-.3 0-.5-.2-.5-.5V12H4v7.5c0 .8.7 1.5 1.5 1.5h13c.8 0 1.5-.7 1.5-1.5V12h-1z',
    'it-download': 'M12 14.2 7.7 9.9l.7-.7 3.1 3.1V3h1v9.2l3.1-3 .7.7-4.3 4.3zm7-2.2v7.5c0 .3-.2.5-.5.5h-13c-.3 0-.5-.2-.5-.5V12H4v7.5c0 .8.7 1.5 1.5 1.5h13c.8 0 1.5-.7 1.5-1.5V12h-1z'
  };

  function icon(name, extra, kind) {
    var ns = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', 'icon icon-sm flex-shrink-0 ' + (extra || ''));
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', '24');
    svg.setAttribute('height', '24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    // stesso colore pieno della barra (le classi text-* del tema sono più scure, per il contrasto del testo)
    svg.setAttribute('style', 'fill:currentColor' + (kind ? ';color:var(--bs-' + kind + ', currentColor)' : ''));
    var path = document.createElementNS(ns, 'path');
    path.setAttribute('d', ICON_PATHS[name] || ICON_PATHS['it-info-circle']);
    svg.appendChild(path);
    return svg;
  }

  var KIND_ICON = { success: 'it-check-circle', info: 'it-info-circle', warning: 'it-warning-circle', danger: 'it-close-circle', secondary: 'it-info-circle' };

  /**
   * Riga di avviso: barra colorata a sinistra, UNA icona colorata, testo. Non usa il componente `alert` del tema,
   * che disegna già una sua barra e una sua icona (e rientra il testo): qui bastano le utility di Bootstrap.
   */
  function notice(kind, iconName, children) {
    // riquadro: bordo sottile su tutti i lati + barra colorata a sinistra
    var box = 'border:1px solid #c5c7c9;border-left:4px solid var(--bs-' + kind + ', #5c6f82);background:#fff';
    return h('div', { class: 'ps-3 pe-3 py-2 mb-3 d-flex align-items-start gap-2', style: box, role: kind === 'danger' ? 'alert' : 'status' }, [
      icon(iconName, 'mt-1', kind),
      h('div', { class: 'flex-grow-1' }, children)
    ]);
  }

  function alertBox(kind, text, title, iconName) {
    return notice(kind, iconName || KIND_ICON[kind] || 'it-info-circle', [
      title ? h('strong', { text: title + (text ? ' ' : '') }) : null,
      text ? h('span', { text: text }) : null
    ]);
  }

  function stopPoll() {
    if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
  }

  function setBody(nodes) {
    stopPoll();
    body.textContent = '';
    [].concat(nodes).forEach(function (n) { if (n) { body.appendChild(n); } });
    moveFocus();
  }

  /**
   * Cambiando schermata il pulsante premuto sparisce e il focus tornerebbe al documento: chi usa la tastiera o un
   * lettore di schermo perderebbe il punto in cui si trova. Si porta il focus sul primo titolo (o sul contenitore).
   */
  function moveFocus() {
    var target = body.querySelector('h3, [role="alert"], [role="status"]') || body;
    if (!target.hasAttribute('tabindex')) { target.setAttribute('tabindex', '-1'); }
    try { target.focus({ preventScroll: true }); } catch (e) { /* browser senza opzioni di focus */ }
  }

  /**
   * Campo di modulo con le stesse classi dei form del prodotto (es. prenotazioni):
   * `form-group cmp-input`, `label.cmp-input__label`, testo di aiuto `form-text cmp-input__text`.
   */
  function field(id, labelText, control, helpNode, spacing) {
    return h('div', { class: 'form-group cmp-input ' + (spacing || 'mb-4') }, [
      h('label', { class: 'cmp-input__label active', for: id, text: labelText }),
      control,
      helpNode ? h('div', { class: 'd-flex' }, [helpNode]) : null
    ]);
  }

  // ---- modale -----------------------------------------------------------
  // Il markup del modale è nel template (csv_safe_import_modal.tpl) e si apre con data-bs-toggle,
  // come gli altri pannelli della toolbar: qui si disegna solo il contenuto.

  function open() {
    if (body) { renderForm(); }
  }

  // ---- 1. modulo di caricamento -----------------------------------------

  function renderForm(note) {
    var typeSelect = null;
    if (classes.length > 1) {
      typeSelect = h('select', { id: 'csv-safe-type', 'data-focus-mouse': 'false', onchange: function (e) {
        current = classes.filter(function (c) { return c.identifier === e.target.value; })[0];
        renderForm();
      } }, classes.map(function (c) {
        return h('option', { value: c.identifier, selected: c === current ? 'selected' : null, text: c.name });
      }));
    }

    var fileHint = h('div', { class: 'mt-2', id: 'csv-safe-filehint', 'aria-live': 'polite' });
    // stesso pulsante (btn btn-primary) degli altri comandi del modale: apre il selettore file, che resta nascosto
    var fileName = h('span', { class: 'ms-3 text-break', id: 'csv-safe-filename', 'aria-live': 'polite', text: L.no_file });
    var fileInput = h('input', { class: 'visually-hidden', type: 'file', id: 'csv-safe-file', accept: '.csv,text/csv', tabindex: '-1', onchange: function (e) {
      var f = e.target.files && e.target.files[0];
      fileName.textContent = f ? f.name : L.no_file;
      checkFileSize(e.target, fileHint);
    } });
    var chooseButton = h('button', { class: 'btn btn-primary', type: 'button', onclick: function () { fileInput.click(); } }, [icon('it-upload', 'icon-white me-2'), h('span', { text: L.choose_file })]);
    var fileControl = h('div', { class: 'd-flex flex-wrap align-items-center' }, [fileInput, chooseButton, fileName]);
    var sheetInput = h('input', { class: 'form-control', type: 'url', id: 'csv-safe-sheet', inputmode: 'url', autocomplete: 'off', placeholder: 'https://docs.google.com/spreadsheets/d/…' });
    var status = h('div', { 'aria-live': 'polite' });
    var button = h('button', { class: 'btn btn-primary', type: 'button', text: L.check });

    button.addEventListener('click', function () {
      var hasFile = fileInput.files && fileInput.files.length > 0;
      var sheet = sheetInput.value.trim();
      if (!hasFile && !sheet) {
        status.textContent = '';
        status.appendChild(alertBox('warning', L.nothing_chosen));
        return;
      }
      var fd = new FormData();
      fd.append('NodeID', nodeId);
      fd.append('ClassIdentifier', current.identifier);
      if (hasFile) { fd.append('ImportFile', fileInput.files[0], fileInput.files[0].name); }
      else { fd.append('GoogleSheetUrl', sheet); }
      button.disabled = true;
      status.textContent = '';
      status.appendChild(alertBox('info', L.checking));
      api('/validate', { method: 'POST', form: fd }).then(function (res) { renderResult(res); });
    });

    var valueLinks = (current.value_columns || []).map(function (c) {
      return h('li', { class: 'mb-1', 'data-column': c.identifier }, [
        icon('it-download', 'me-1'),
        h('a', { href: base + '/valid_values?' + query({ ClassIdentifier: current.identifier, Column: c.identifier }), text: c.label + ' (CSV)' })
      ]);
    });
    // molti elenchi (es. bando): si raccolgono in un blocco chiuso, che si apre solo se serve
    var valuesList = h('ul', { class: 'list-unstyled mb-0 mt-2' }, valueLinks);
    var valuesBlock = valueLinks.length > 5
      ? h('details', {}, [h('summary', { class: 'fw-semibold', text: L.values_title + ' (' + valueLinks.length + ')' }), h('p', { class: 'small mb-0 mt-2', text: L.values_help }), valuesList])
      : h('div', {}, [h('div', { class: 'fw-semibold', text: L.values_title }), h('p', { class: 'small mb-2', text: L.values_help }), valuesList]);

    setBody([
      note,
      classes.length > 1 ? field('csv-safe-type', L.type, h('div', { class: 'select-wrapper p-0 mt-1' }, [typeSelect])) : h('p', { class: 'fw-semibold', text: current.name }),
      h('h3', { class: 'h6', text: L.step1 }),
      // modello a indirizzo fisso (csvimport.ini TemplateUrl, solo https: il server scarta gli altri): link in una scheda nuova al posto del download del CSV
      h('p', { class: 'mb-3', text: current.template_url ? L.help_link : L.help }),
      h('p', { class: 'mb-4' }, [current.template_url
        ? h('a', { class: 'btn btn-outline-primary btn-xs', href: current.template_url, target: '_blank', rel: 'noopener noreferrer', text: L.template_link })
        : h('a', { class: 'btn btn-outline-primary btn-xs', href: base + '/template?' + query({ ClassIdentifier: current.identifier }), text: L.template })]),
      valueLinks.length ? h('div', { class: 'mb-3', id: 'csv-safe-values', hidden: 'hidden' }, [valuesBlock]) : null,
      h('h3', { class: 'h6 mt-4', text: L.step2 }),
      field('csv-safe-file', L.file, fileControl, h('span', { class: 'form-text cmp-input__text', text: L.limits.replace('%rows', current.max_rows).replace('%mb', current.max_mb) }), 'mt-0 mb-3'),
      fileHint,
      h('p', { class: 'text-center my-2', text: L.or }),
      field('csv-safe-sheet', L.sheet, sheetInput),
      h('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, [
        button,
        h('button', { class: 'btn btn-outline-primary', type: 'button', text: L.show_history, onclick: function () { renderHistory(); } })
      ]),
      status
    ]);
    showNonEmptyValueLists();
  }

  /** Gli elenchi dei valori ammessi si mostrano solo se non sono vuoti (conteggio all'apertura, non a ogni pagina). */
  var countsCache = {};
  function showNonEmptyValueLists() {
    var box = document.getElementById('csv-safe-values');
    if (!box || !current) { return; }
    var apply = function (counts) {
      box = document.getElementById('csv-safe-values');
      if (!box) { return; }
      var any = false;
      [].forEach.call(box.querySelectorAll('li[data-column]'), function (li) {
        var n = counts[li.getAttribute('data-column')];
        li.hidden = !(n > 0);
        any = any || n > 0;
      });
      box.hidden = !any;
    };
    if (countsCache[current.identifier]) { return apply(countsCache[current.identifier]); }
    var id = current.identifier;
    api('/value_counts?' + query({ ClassIdentifier: id })).then(function (r) {
      if (r.ok) { countsCache[id] = r.counts; apply(r.counts); }
    });
  }

  /**
   * Avviso immediato (prima di caricare) se il file supera i limiti. Non blocca: l'ultima parola è del server,
   * qui le righe sono contate sulle righe di testo, quindi "circa" (una cella con a capo conta più righe).
   */
  function checkFileSize(input, hint) {
    hint.textContent = '';
    var file = input.files && input.files[0];
    if (!file || !file.text) { return; }
    var maxBytes = current.max_mb * 1048576;
    if (file.size > maxBytes) {
      hint.appendChild(notice('warning', 'it-warning-circle', [h('div', { text: L.file_too_big.replace('%mb', Math.round(file.size / 104857.6) / 10).replace('%max', current.max_mb) })]));
      return;
    }
    file.text().then(function (text) {
      var lines = text.split(/\r\n|\r|\n/).filter(function (l) { return l.trim() !== ''; }).length - 1;
      if (lines > current.max_rows) {
        hint.appendChild(notice('warning', 'it-warning-circle', [h('div', { text: L.file_too_many.replace('%n', lines).split('%max').join(current.max_rows).replace('%files', Math.ceil(lines / current.max_rows)) })]));
      } else if (lines > 0) {
        hint.appendChild(h('div', { class: 'small text-muted', text: L.file_rows_ok.replace('%n', lines).replace('%max', current.max_rows) }));
      }
    });
  }

  // ---- 2. esito del controllo -------------------------------------------

  function renderResult(res) {
    if (!res.ok) {
      return renderForm(alertBox('danger', res.message || L.session_error));
    }
    if (res.fatal) {
      return renderForm(alertBox('danger', res.fatal.message));
    }

    var back = h('button', { class: 'btn btn-outline-primary', type: 'button', text: L.again, onclick: function () { renderForm(); } });

    if (!res.valid) {
      var rows = res.errors.map(function (e) {
        return h('tr', {}, [h('th', { scope: 'row', text: e.row > 0 ? String(e.row) : '' }), h('td', { text: e.message })]);
      });
      var more = res.errors_total > res.errors.length ? h('p', { text: (res.errors_total - res.errors.length) + ' ' + L.more_errors }) : null;
      return setBody([
        alertBox('danger', '', L.errors_title),
        h('div', { class: 'table-responsive' }, [h('table', { class: 'table table-sm' }, [
          h('thead', {}, [h('tr', {}, [h('th', { scope: 'col', text: L.row }), h('th', { scope: 'col', text: L.message })])]),
          h('tbody', {}, rows)
        ])]),
        more,
        h('div', { class: 'd-flex gap-2' }, [
          res.error_report_id ? h('a', { class: 'btn btn-primary', href: base + '/error_report?ValidationID=' + encodeURIComponent(res.error_report_id), text: L.download_report }) : null,
          back
        ])
      ]);
    }

    var warnings = (res.warnings || []).length ? h('div', { class: 'mb-3' }, [h('strong', { text: L.warnings_title })].concat(
      res.warnings.map(function (w) { return h('div', { class: 'text-warning-emphasis', text: w.message }); }))) : null;

    if (res.nothing_to_do || !res.validation_id) {
      return setBody([alertBox('info', L.nothing_to_do), warnings, back]);
    }

    var n = res.counts['new'];
    var word = n === 1 ? L.content : L.contents;
    var preview = (res.preview.rows || []).length ? h('div', { class: 'mt-4 mb-4' }, [
      h('h3', { class: 'h6 mb-2', text: L.preview }),
      h('div', { class: 'table-responsive' }, [h('table', { class: 'table table-sm mb-0' }, [
        h('thead', {}, [h('tr', {}, [h('th', { scope: 'col', text: L.row })].concat(res.preview.headers.map(function (c) { return h('th', { scope: 'col', text: c }); })))]),
        h('tbody', {}, res.preview.rows.map(function (r) {
          return h('tr', {}, [h('th', { scope: 'row', text: String(r.row) })].concat(r.cells.map(function (c) { return h('td', { text: c }); })));
        }))
      ])])
    ]) : null;

    var go = h('button', { class: 'btn btn-primary', type: 'button', text: L['import'] + ' ' + n + ' ' + word });
    go.addEventListener('click', function () {
      go.disabled = true;
      api('/confirm', { method: 'POST', fields: { ValidationID: res.validation_id } }).then(function (c) {
        if (!c.ok) { return setBody([alertBox('danger', c.message || L.session_error), back]); }
        renderHistory(c.import_id, notice('info', 'it-clock', [h('strong', { text: L.started_title }), h('div', { class: 'mt-1', text: L.started + ' (' + c.code + ')' })]));
      });
    });

    var skipped = res.counts.identical;
    var lines = [h('div', { class: 'mt-1', text: n === 1 ? L.create_one : L.create_many.replace('%n', n) })];
    if (skipped > 0) {
      lines.push(h('div', { text: skipped === 1 ? L.skip_one : L.skip_many.replace('%n', skipped) }));
    }
    setBody([
      notice('success', 'it-check-circle', [h('strong', { text: L.ready_title })].concat(lines)),
      warnings ? h('div', { class: 'mb-3' }, [warnings]) : null,
      preview,
      h('div', { class: 'd-flex gap-2 mt-4' }, [go, back])
    ]);
  }

  // ---- 3. storico e stato ------------------------------------------------

  /** Vista "Caricamenti recenti": elenco degli import di questa pagina, con aggiornamento automatico finché ce n'è uno in corso. */
  function renderHistory(highlightId, note) {
    setBody([
      note,
      h('div', { class: 'd-flex justify-content-between align-items-center mb-3 gap-2' }, [
        h('h3', { class: 'h6 mb-0', text: L.history + (classes.length > 1 ? ' · ' + current.name : '') }),
        h('button', { class: 'btn btn-primary btn-xs', type: 'button', text: L.new_upload, onclick: function () { renderForm(); } })
      ]),
      h('div', { id: 'csv-safe-history' })
    ]);
    refreshHistory(highlightId);
  }

  function refreshHistory(highlightId) {
    var box = document.getElementById('csv-safe-history');
    if (!box || !current) { return; }
    api('/status?' + query({ ClassIdentifier: current.identifier })).then(function (s) {
      box = document.getElementById('csv-safe-history');
      if (!box) { return; }
      box.textContent = '';
      if (!s.ok) { box.appendChild(alertBox('danger', s.message || L.session_error)); return; }
      if (!s.items.length) { box.appendChild(h('p', { class: 'text-muted', text: L.no_history })); return; }
      s.items.forEach(function (i) { box.appendChild(historyRow(i, highlightId)); });
      if (s.active) {
        stopPoll();
        pollTimer = setTimeout(function () { refreshHistory(highlightId); }, 3000);
      }
    });
  }

  /**
   * Annulla un import a lotti: il server toglie qualche decina di contenuti per richiesta e risponde con l'avanzamento,
   * qui si richiama finché ha finito. Se si interrompe (rete, modale chiuso) si può riprendere da dove era.
   */
  function runUndo(i, box) {
    var bar = h('div', { class: 'progress-bar', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': '0', style: 'width:0%' });
    var label = h('div', { class: 'small mt-1', 'aria-live': 'polite', text: L.undo_working });
    box.textContent = '';
    box.appendChild(h('div', { class: 'progress' }, [bar]));
    box.appendChild(label);
    var busyRetries = 0;

    function fail(r) {
      box.textContent = '';
      box.appendChild(alertBox('danger', (r && r.message) || L.session_error));
      box.appendChild(h('p', { class: 'small mt-2 mb-1', text: L.undo_error }));
      box.appendChild(h('button', { class: 'btn btn-outline-danger btn-xs', type: 'button', text: L.undo_resume, onclick: function () { runUndo(i, box); } }));
    }

    function step() {
      api('/undo', { method: 'POST', fields: { ImportID: i.import_id } }).then(function (r) {
        if (!r.ok) {
          // un altro lotto è ancora in corso (doppio clic, altra scheda): si riprova un paio di volte
          if (r.code === 'undo_busy' && busyRetries < 5) { busyRetries++; return setTimeout(step, 2000); }
          return fail(r);
        }
        var pct = r.total > 0 ? Math.min(100, Math.round(r.processed * 100 / r.total)) : 100;
        bar.style.width = pct + '%';
        bar.setAttribute('aria-valuenow', String(pct));
        if (!r.done) {
          label.textContent = r.message;
          return step();
        }
        box.textContent = '';
        box.appendChild(alertBox(r.left > 0 ? 'warning' : 'success', r.message));
        setTimeout(function () { refreshHistory(i.import_id); }, 800);
      });
    }
    step();
  }

  function historyRow(i, highlightId) {
    var kind = { completed: 'success', undone: 'secondary', queued: 'info', running: 'info', rejected: 'warning', interrupted: 'danger', failed: 'danger' }[i.state] || 'secondary';
    var iconName = { queued: 'it-clock', running: 'it-clock', undone: 'it-restore' }[i.state] || KIND_ICON[kind];
    var row = notice(kind, iconName, [
      h('div', { class: 'small text-muted', text: i.requested_time }),
      h('div', { text: i.message })
    ]);
    var info = row.lastChild;
    if (highlightId && i.import_id === highlightId) {
      row.style.boxShadow = '0 0 0 2px var(--bs-primary, #0066cc)'; // l'import appena avviato
    }
    if (i.undo_available) {
      info.appendChild(h('div', { class: 'small text-muted mt-2', text: L.list_link }));
    }
    var undoBox = h('div', { class: 'mt-2' });
    if (i.state === 'undoing' && i.undo_available) {
      // annullamento iniziato e non finito: si riprende da dove era
      info.appendChild(h('button', { class: 'btn btn-outline-danger btn-xs mt-2', type: 'button', text: L.undo_resume, onclick: function () { runUndo(i, undoBox); } }));
      info.appendChild(undoBox);
    } else if (i.undo_available) {
      info.appendChild(h('div', { class: 'small mt-2', text: L.undo_window }));
      var undo = h('button', { class: 'btn btn-link btn-xs p-0 d-block', type: 'button', text: L.undo, onclick: function () {
        undoBox.textContent = '';
        undoBox.appendChild(h('p', { class: 'mb-1', text: L.undo_ask }));
        undoBox.appendChild(h('button', { class: 'btn btn-danger btn-xs me-2', type: 'button', text: L.yes, onclick: function () { runUndo(i, undoBox); } }));
        undoBox.appendChild(h('button', { class: 'btn btn-outline-secondary btn-xs', type: 'button', text: L.no, onclick: function () { undoBox.textContent = ''; } }));
      } });
      info.appendChild(undo);
      info.appendChild(undoBox);
    }
    return row;
  }

  // ---- avvio -------------------------------------------------------------

  item.querySelector('[data-csv-safe-import-open]').addEventListener('click', open);
  if (modalEl) {
    modalEl.addEventListener('hidden.bs.modal', stopPoll);
    if (window.jQuery) { window.jQuery(modalEl).on('hidden.bs.modal', stopPoll); }
  }

  api('/classes?' + query()).then(function (r) {
    if (r.ok && r.classes && r.classes.length) {
      classes = r.classes;
      current = classes[0];
      item.hidden = false;
    }
  });
})();
