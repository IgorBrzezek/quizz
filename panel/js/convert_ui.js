/**
 * panel/js/convert_ui.js - Kontroler interfejsu konwertera pytań
 * Wersja 0.0.9 | NetStudio Sp. z o.o.
 */
(function(window, document) {
  'use strict';

  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => Array.from(root.querySelectorAll(s));

  function safeEndpoint(ep) {
    if (!ep) return ep;
    if (/^https?:\/\//i.test(ep)) return ep;
    const base = window.location.origin + window.location.pathname.substring(0, window.location.pathname.lastIndexOf('/') + 1);
    if (ep.startsWith('/')) {
      return window.location.origin + ep;
    }
    return base + ep;
  }

  function t(key, params, fallback) {
    if (window.I18n && typeof window.I18n.t === 'function') {
      return window.I18n.t(key, params, fallback);
    }
    let out = fallback !== undefined ? String(fallback) : String(key);
    if (params && typeof params === 'object') {
      Object.keys(params).forEach(k => {
        out = out.split('{' + k + '}').join(String(params[k]));
      });
    }
    return out;
  }

  const state = {
    mode: 'xml2json',
    activeFormatFilter: 'all',
    loadedFileName: null,
    inputRaw: '',
    convertedData: null,
    convertedText: '',
    parsedQuestions: [],
    skippedImageQuestionsCount: 0,
    allowSkipImages: false,
    activeValidationFilter: 'all',
    lastValidationResult: null
  };

  function init() {
    setupFileBar();
    setupConverterEvents();
    setupSaveAsModal();
    setupValidationModal();

    // Ustaw domyślny tryb
    setMode('xml2json');

    // Sprawdź czy parametr URL zawiera plik do wczytania (np. convert.php?file=LAB2...)
    const urlParams = new URLSearchParams(window.location.search);
    const fileParam = urlParams.get('file');
    if (fileParam && $('#fileSelector')) {
      $('#fileSelector').value = fileParam;
      loadQuestionFileFromServer(fileParam);
    } else {
      // Domyślnie zaznacz pierwszy plik z listy
      const sel = $('#fileSelector');
      if (sel && sel.value) {
        // Nie ładujemy od razu automatycznie ciężkich plików, dopóki użytkownik nie kliknie lub nie zmieni opcji,
        // ale ustawiamy plakietkę
        $('#loadedFileBadge').textContent = t('converter.file_ready_to_load', { file: sel.value }, `questions/${sel.value} (ready to load)`);
      }
    }
  }

  // ==============================================================================
  // PASEK PLIKÓW QUESTIONS/ (FILTROWANIE, SELEKCJA, ŁADOWANIE)
  // ==============================================================================
  function setupFileBar() {
    const selector = $('#fileSelector');
    const filterInput = $('#fileFilterInput');
    const clearBtn = $('#btnClearFileFilter');
    const btnLoad = $('#btnLoadSelectedFile');
    const btnReload = $('#btnReloadFile');
    const uploadInput = $('#fileBarUploadInput');

    // Zakładki formatów: Wszystkie, JSON, XML, TXT
    $$('.file-format-tabs .btn-file-filter').forEach(btn => {
      btn.addEventListener('click', () => {
        const fmt = btn.dataset.format;
        if (!fmt) return;
        state.activeFormatFilter = fmt;

        $$('.file-format-tabs .btn-file-filter').forEach(b => {
          if (b.dataset.format === fmt) b.classList.add('active');
          else b.classList.remove('active');
        });

        applyFileFilters();
      });
    });

    // Filtrowanie tekstem
    if (filterInput) {
      filterInput.addEventListener('input', () => {
        if (clearBtn) clearBtn.hidden = !filterInput.value.trim();
        applyFileFilters();
      });
    }

    if (clearBtn) {
      clearBtn.addEventListener('click', () => {
        filterInput.value = '';
        clearBtn.hidden = true;
        filterInput.focus();
        applyFileFilters();
      });
    }

    // Automatyczne załadowanie po zmianie wyboru z listy
    if (selector) {
      selector.addEventListener('change', () => {
        const fname = selector.value;
        if (fname) {
          loadQuestionFileFromServer(fname);
        }
      });
    }

    // Przycisk "Wczytaj plik"
    if (btnLoad) {
      btnLoad.addEventListener('click', () => {
        const fname = selector ? selector.value : '';
        if (fname) {
          loadQuestionFileFromServer(fname);
        } else {
          alert(t('converter.select_file_alert', null, 'Select a file from the list in questions/.'));
        }
      });
    }

    // Przeładowanie pliku z serwera
    if (btnReload) {
      btnReload.addEventListener('click', () => {
        const fname = state.loadedFileName || (selector ? selector.value : '');
        if (fname) {
          loadQuestionFileFromServer(fname);
        }
      });
    }

    // Wczytanie z dysku z poziomu paska pliku
    if (uploadInput) {
      uploadInput.addEventListener('change', (e) => {
        if (e.target.files && e.target.files[0]) {
          loadFileFromDisk(e.target.files[0]);
        }
      });
    }

    // Inicjalne przeliczenie filtrów
    applyFileFilters();
  }

  function applyFileFilters() {
    const selector = $('#fileSelector');
    if (!selector) return;

    const query = ($('#fileFilterInput')?.value || '').trim().toLowerCase();
    const fmtFilter = state.activeFormatFilter || 'all';

    let matchedCount = 0;
    let totalOptions = 0;

    const optgroups = Array.from(selector.querySelectorAll('optgroup'));
    const allOptions = Array.from(selector.querySelectorAll('option'));

    allOptions.forEach(opt => {
      if (!opt.value) return; // pusta opcja
      totalOptions++;

      const val = opt.value.toLowerCase();
      const text = opt.textContent.toLowerCase();
      const optFormat = opt.dataset.format || (val.endsWith('.json') ? 'json' : (val.endsWith('.xml') ? 'xml' : 'txt'));

      const matchesFormat = (fmtFilter === 'all' || optFormat === fmtFilter);
      const matchesQuery = (!query || val.includes(query) || text.includes(query));

      if (matchesFormat && matchesQuery) {
        opt.hidden = false;
        opt.disabled = false;
        matchedCount++;
      } else {
        opt.hidden = true;
        opt.disabled = true;
      }
    });

    // Ukryj puste grupy optgroup
    optgroups.forEach(og => {
      const visibleChildren = Array.from(og.querySelectorAll('option')).filter(o => !o.hidden);
      og.hidden = (visibleChildren.length === 0);
    });

    // Jeśli aktualnie zaznaczona opcja została ukryta, zaznacz pierwszą widoczną
    const selectedOpt = selector.selectedOptions[0];
    if (selectedOpt && selectedOpt.hidden) {
      const firstVisible = allOptions.find(o => !o.hidden && o.value);
      if (firstVisible) {
        selector.value = firstVisible.value;
      }
    }

    const matchBadge = $('#fileFilterMatchCount');
    if (matchBadge) {
      if (query || fmtFilter !== 'all') {
        matchBadge.textContent = t('converter.files_matched', { matched: matchedCount, total: totalOptions }, `(found: ${matchedCount} of ${totalOptions})`);
      } else {
        matchBadge.textContent = t('converter.files_total', { total: totalOptions }, `(${totalOptions} files)`);
      }
    }
  }

  async function loadQuestionFileFromServer(filename) {
    if (!filename) return;

    const badge = $('#loadedFileBadge');
    if (badge) {
      badge.textContent = t('converter.loading_file', { file: filename }, `Loading questions/${filename}...`);
      badge.style.background = 'var(--brand-light)';
      badge.style.color = 'var(--accent)';
    }

    const endpoints = [
      `save_config.php?action=get_question_file&file=${encodeURIComponent(filename)}`,
      `../save_config.php?action=get_question_file&file=${encodeURIComponent(filename)}`,
      `../questions/${encodeURIComponent(filename)}`,
      `questions/${encodeURIComponent(filename)}`
    ];

    let contentText = null;

    for (const ep of endpoints) {
      try {
        const res = await fetch(safeEndpoint(ep), {
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (res.ok) {
          contentText = await res.text();
          break;
        }
      } catch (err) {}
    }

    if (contentText === null) {
      if (badge) {
        badge.textContent = t('converter.load_error_badge', { file: filename }, `Load error: ${filename}`);
        badge.style.background = 'var(--danger-bg)';
        badge.style.color = 'var(--danger)';
      }
      alert(t('converter.load_error_alert', { file: filename }, `Failed to load file questions/${filename} from server.`));
      return;
    }

    state.loadedFileName = filename;
    state.inputRaw = contentText;

    if ($('#inputTextarea')) {
      $('#inputTextarea').value = contentText;
      updateInputCharCount();
    }

    if (badge) {
      badge.textContent = `questions/${filename}`;
      badge.style.background = '#e2e8f0';
      badge.style.color = 'var(--muted)';
    }

    // Automatyczne dopasowanie trybu konwersji
    const ext = filename.split('.').pop().toLowerCase();
    const currentModeCfg = window.ConvertEngine.MODES[state.mode];

    if (ext === 'xml') {
      if (currentModeCfg.from !== 'xml') setMode('xml2json');
    } else if (ext === 'json') {
      if (currentModeCfg.from !== 'json') setMode('json2xml');
    } else if (ext === 'txt') {
      if (currentModeCfg.from !== 'txt') setMode('txt2json');
    }

    // Sugerowana nazwa docelowa zapisu
    const baseName = filename.replace(/\.[^/.]+$/, '');
    const activeCfg = window.ConvertEngine.MODES[state.mode];
    const targetExt = activeCfg.to;
    if ($('#serverSaveFileName')) {
      $('#serverSaveFileName').value = `${baseName}_converted.${targetExt}`;
    }
    if ($('#saveAsFileName')) {
      $('#saveAsFileName').value = `${baseName}_copy.${targetExt}`;
    }

    // Szybka analiza składni
    handleCheckSyntax();
  }

  // ==============================================================================
  // KONTROLER ZDARZEŃ GŁÓWNYCH KONWERTERA
  // ==============================================================================
  function setupConverterEvents() {
    // Zakładki 6 trybów
    $$('.mode-tab').forEach(btn => {
      btn.addEventListener('click', () => {
        const mode = btn.dataset.mode;
        if (mode) setMode(mode);
      });
    });

    $('#btnLoadSample')?.addEventListener('click', loadSampleData);
    $('#btnClearInput')?.addEventListener('click', clearAll);
    $('#btnCheckSyntax')?.addEventListener('click', handleCheckSyntax);
    $('#btnConvert')?.addEventListener('click', handleConvert);
    $('#btnSampleWithImages')?.addEventListener('click', () => {
      if ($('#inputTextarea')) {
        $('#inputTextarea').value = window.ConvertEngine.SAMPLE_MOODLE_XML_WITH_IMAGE;
        updateInputCharCount();
        handleCheckSyntax();
      }
    });

    // Dropzone
    const dz = $('#dropzoneBox');
    const fileInput = $('#fileInputEl');
    if (dz && fileInput) {
      dz.addEventListener('click', () => fileInput.click());
      fileInput.addEventListener('change', (e) => {
        if (e.target.files && e.target.files[0]) {
          loadFileFromDisk(e.target.files[0]);
        }
      });
      dz.addEventListener('dragover', (e) => {
        e.preventDefault();
        dz.classList.add('dragover');
      });
      dz.addEventListener('dragleave', () => dz.classList.remove('dragover'));
      dz.addEventListener('drop', (e) => {
        e.preventDefault();
        dz.classList.remove('dragover');
        if (e.dataTransfer.files && e.dataTransfer.files[0]) {
          loadFileFromDisk(e.dataTransfer.files[0]);
        }
      });
    }

    $('#inputTextarea')?.addEventListener('input', updateInputCharCount);
    $('#btnCopyOutput')?.addEventListener('click', copyOutputToClipboard);
    $('#btnDownloadOutput')?.addEventListener('click', downloadOutputFile);
    $('#btnSaveServerQuestions')?.addEventListener('click', saveOutputToServer);
    $('#btnOpenInEditor')?.addEventListener('click', openInEditor);

    // Modal obrazów
    $('#btnModalClose')?.addEventListener('click', () => closeModal('imageWarningModal'));
    $('#btnModalCancel')?.addEventListener('click', () => closeModal('imageWarningModal'));
    $('#btnModalImportTextOnly')?.addEventListener('click', () => {
      closeModal('imageWarningModal');
      state.allowSkipImages = true;
      handleConvert();
    });

    // Zwijanie / rozwijanie podglądu
    $('#btnTogglePreview')?.addEventListener('click', () => {
      const c = $('#previewContainer');
      if (!c) return;
      c.hidden = !c.hidden;
      $('#btnTogglePreview').textContent = c.hidden
        ? t('converter.preview_expand', null, 'Expand')
        : t('converter.preview_collapse', null, 'Collapse');
    });

    // Skróty klawiszowe (Ctrl+S, Ctrl+Enter)
    document.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key === 's') {
        e.preventDefault();
        openSaveAsModal();
      } else if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
        e.preventDefault();
        handleConvert();
      }
    });
  }

  function setMode(mode) {
    if (!window.ConvertEngine.MODES[mode]) mode = 'xml2json';
    state.mode = mode;
    state.allowSkipImages = false;

    $$('.mode-tab').forEach(tab => {
      if (tab.dataset.mode === mode) tab.classList.add('active');
      else tab.classList.remove('active');
    });

    const cfg = window.ConvertEngine.MODES[mode];
    if ($('#lblInputTitle')) $('#lblInputTitle').textContent = cfg.titleInput;
    if ($('#lblOutputTitle')) $('#lblOutputTitle').textContent = cfg.titleOutput;
    if ($('#lblModeDescription')) $('#lblModeDescription').textContent = cfg.desc;
    if ($('#lblModePairBadge')) $('#lblModePairBadge').textContent = cfg.badge;

    if ($('#inputTextarea')) $('#inputTextarea').placeholder = cfg.placeholderInput;
    if ($('#outputTextarea')) $('#outputTextarea').placeholder = cfg.placeholderOutput;
    if ($('#serverSaveFileName')) $('#serverSaveFileName').value = cfg.defaultFile;

    // Przycisk testowania XML z obrazami
    if ($('#btnSampleWithImages')) {
      $('#btnSampleWithImages').style.display = (cfg.from === 'xml') ? 'inline-flex' : 'none';
    }

    // Opcje panelu wyjściowego
    if ($('#optJsonGroup')) $('#optJsonGroup').style.display = (cfg.to === 'json') ? 'flex' : 'none';
    if ($('#optTxtGroup')) $('#optTxtGroup').style.display = (cfg.to === 'txt') ? 'flex' : 'none';
    if ($('#optXmlGroup')) $('#optXmlGroup').style.display = (cfg.to === 'xml') ? 'block' : 'none';

    clearOutputs();
    updateInputCharCount();
  }

  function loadSampleData() {
    const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];
    if ($('#inputTextarea')) {
      if (cfg.from === 'xml') {
        $('#inputTextarea').value = window.ConvertEngine.SAMPLE_MOODLE_XML;
      } else if (cfg.from === 'json') {
        $('#inputTextarea').value = window.ConvertEngine.SAMPLE_JSON_INPUT;
      } else if (cfg.from === 'txt') {
        $('#inputTextarea').value = window.ConvertEngine.SAMPLE_TXT_INPUT;
      }
      updateInputCharCount();
      handleCheckSyntax();
    }
  }

  function clearAll() {
    if ($('#inputTextarea')) $('#inputTextarea').value = '';
    clearOutputs();
    updateInputCharCount();
    state.loadedFileName = null;
    if ($('#loadedFileBadge')) $('#loadedFileBadge').textContent = 'questions/ —';
  }

  function clearOutputs() {
    if ($('#outputTextarea')) $('#outputTextarea').value = '';
    if ($('#syntaxNotice')) $('#syntaxNotice').hidden = true;
    if ($('#syntaxStatsRow')) $('#syntaxStatsRow').hidden = true;
    if ($('#outputValidationNotice')) $('#outputValidationNotice').hidden = true;
    if ($('#previewSection')) $('#previewSection').hidden = true;
    if ($('#previewContainer')) $('#previewContainer').innerHTML = '';
    if ($('#serverSaveMsg')) $('#serverSaveMsg').hidden = true;
    if ($('#chipSkippedImg')) $('#chipSkippedImg').hidden = true;
    if ($('#chipTotalQ')) $('#chipTotalQ').textContent = t('converter.chip_questions_count', { count: 0 }, 'Questions: 0');
    if ($('#chipSingleQ')) $('#chipSingleQ').textContent = t('converter.chip_single_count', { count: 0 }, 'Single: 0');
    if ($('#chipMultiQ')) $('#chipMultiQ').textContent = t('converter.chip_multi_count', { count: 0 }, 'Multi: 0');
  }

  function updateInputCharCount() {
    const len = ($('#inputTextarea')?.value || '').length;
    if ($('#inputCharCount')) $('#inputCharCount').textContent = t('converter.chars_count', { count: len }, `${len} characters`);
  }

  function loadFileFromDisk(file) {
    const reader = new FileReader();
    reader.onload = (e) => {
      const content = e.target.result;
      if ($('#inputTextarea')) {
        $('#inputTextarea').value = content;
        updateInputCharCount();
      }

      const fname = file.name.toLowerCase();
      const base = file.name.replace(/\.[^/.]+$/, '');
      const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];

      if (fname.endsWith('.xml') && cfg.from !== 'xml') {
        setMode('xml2json');
      } else if (fname.endsWith('.json') && cfg.from !== 'json') {
        setMode('json2xml');
      } else if (fname.endsWith('.txt') && cfg.from !== 'txt') {
        setMode('txt2json');
      }

      state.loadedFileName = file.name;
      if ($('#loadedFileBadge')) {
        $('#loadedFileBadge').textContent = t('converter.disk_badge', { file: file.name }, `Disk: ${file.name}`);
      }

      const activeCfg = window.ConvertEngine.MODES[state.mode];
      const ext = activeCfg.to;
      if ($('#serverSaveFileName')) $('#serverSaveFileName').value = `${base}.${ext}`;

      handleCheckSyntax();
    };
    reader.readAsText(file, 'UTF-8');
  }

  function handleCheckSyntax() {
    const raw = ($('#inputTextarea')?.value || '').trim();
    if (!raw) {
      showSyntaxMessage(t('converter.enter_text_syntax_warn', null, 'Enter text or load a file to check syntax and structure.'), 'warning');
      return;
    }

    const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];
    const res = window.ConvertValidator.validateAuto(raw, cfg.from);
    state.lastValidationResult = res;

    let type = res.status === 'ok' ? 'success' : (res.status === 'warning' ? 'warning' : 'danger');
    let msg = '';

    if (res.ok) {
      const okBanner = t('converter.syntax_ok_banner', { format: res.format, score: res.score }, `Input: ${res.format} valid (${res.score}% compliance)`);
      const okDetails = t('converter.syntax_ok_details', { total: res.totalQuestions, single: res.singleCount, multi: res.multiCount, warnings: res.warningsCount }, `Detected ${res.totalQuestions} questions (${res.singleCount} single-choice, ${res.multiCount} multiple-choice) | Errors: 0, Warnings: ${res.warningsCount}.`);
      const btnReport = t('converter.btn_report_details', null, 'Report details');
      msg = `✓ <strong>${okBanner}</strong> | ${okDetails} <button type="button" id="btnOpenInputValReport" style="background:none;border:none;color:inherit;font-weight:700;text-decoration:underline;cursor:pointer;padding:0;margin-left:8px">${btnReport} ↗</button>`;
    } else {
      const errBanner = t('converter.syntax_err_banner', { format: res.format }, `Input structure issues (${res.format})`);
      const errCounts = t('converter.syntax_err_counts', { errors: res.errorsCount, warnings: res.warningsCount }, `(Errors: ${res.errorsCount}, Warnings: ${res.warningsCount})`);
      const btnShow = t('converter.btn_show_errors', null, 'Show errors');
      msg = `✗ <strong>${errBanner}</strong> ${errCounts}: ${res.issues.filter(i => i.type === 'err').map(i => i.title).slice(0, 2).join(' | ')}. <button type="button" id="btnOpenInputValReport" style="background:none;border:none;color:inherit;font-weight:700;text-decoration:underline;cursor:pointer;padding:0;margin-left:8px">${btnShow} ↗</button>`;
    }

    showSyntaxMessage(msg, type, {
      total: res.totalQuestions,
      single: res.singleCount,
      multi: res.multiCount,
      errors: res.errorsCount,
      warnings: res.warningsCount,
      score: res.score
    });

    $('#btnOpenInputValReport')?.addEventListener('click', (e) => {
      e.preventDefault();
      openValidationModal('input');
    });
  }

  function showSyntaxMessage(msg, type = 'info', stats = null) {
    const box = $('#syntaxNotice');
    if (!box) return;
    box.className = `notice notice-${type}`;
    box.hidden = false;
    const msgEl = $('#syntaxNoticeMsg');
    if (msgEl) msgEl.innerHTML = msg;

    const srow = $('#syntaxStatsRow');
    if (srow) {
      if (stats) {
        srow.hidden = false;
        const scoreClass = stats.errors === 0 && stats.warnings === 0 ? 'stat-chip-success' : (stats.errors === 0 ? 'stat-chip-warning' : 'stat-chip-danger');
        srow.innerHTML = `
          <span class="stat-chip">${t('converter.chip_questions_count', { count: stats.total }, `Questions: ${stats.total}`)}</span>
          <span class="stat-chip">${t('converter.chip_single_count', { count: stats.single }, `Single: ${stats.single}`)}</span>
          <span class="stat-chip">${t('converter.chip_multi_count', { count: stats.multi }, `Multi: ${stats.multi}`)}</span>
          ${stats.errors > 0 ? `<span class="stat-chip stat-chip-danger">${t('converter.val_badge_err', null, 'ERROR')}: ${stats.errors}</span>` : ''}
          ${stats.warnings > 0 ? `<span class="stat-chip stat-chip-warning">${t('converter.val_badge_warn', null, 'WARNING')}: ${stats.warnings}</span>` : ''}
          <span class="stat-chip ${scoreClass}" id="chipInputScore" style="cursor:pointer" title="${t('converter.input_compliance_title', null, 'Click to open input validation report')}">${t('converter.input_compliance_chip', { score: stats.score ?? 100 }, `Input compliance: ${stats.score ?? 100}%`)}</span>
        `;
        $('#chipInputScore')?.addEventListener('click', () => openValidationModal('input'));
      } else {
        srow.hidden = true;
      }
    }
  }

  function handleConvert() {
    const raw = ($('#inputTextarea')?.value || '').trim();
    if (!raw) {
      alert(t('converter.enter_input_before_convert', null, 'Enter input data before converting.'));
      return;
    }

    const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];
    let questions = [];

    // KROK 1: Parsowanie wejścia
    try {
      if (cfg.from === 'xml') {
        const parsed = window.ConvertEngine.parseXmlQuestions(raw, false, state.allowSkipImages);
        if (parsed.hasImages) {
          showImageModal(parsed.imgCount, parsed.totalCount, parsed.textOnlyCount);
          return;
        }
        questions = parsed.questions;
        state.skippedImageQuestionsCount = parsed.skippedImages || 0;
      } else if (cfg.from === 'json') {
        const parsed = window.ConvertEngine.parseJsonQuestions(raw);
        questions = parsed.questions;
        state.skippedImageQuestionsCount = 0;
        if (parsed.meta) {
          const sName = parsed.meta.short_name || parsed.meta.nazwa_skrocona || '';
          const fName = parsed.meta.full_name || parsed.meta.nazwa_pelna || '';
          const lvlVal = parsed.meta.level || '';
          const srcVal = parsed.meta.source || '';
          if ($('#metaShortName') && sName) $('#metaShortName').value = sName;
          if ($('#metaFullName') && fName) $('#metaFullName').value = fName;
          if ($('#metaLevel') && lvlVal) $('#metaLevel').value = lvlVal;
          if ($('#metaSource') && srcVal) $('#metaSource').value = srcVal;
        }
      } else if (cfg.from === 'txt') {
        const parsed = window.ConvertEngine.parseTxtQuestions(raw);
        questions = parsed;
        state.skippedImageQuestionsCount = 0;
        if (parsed.meta) {
          const sName = parsed.meta.short_name || parsed.meta.nazwa_skrocona || '';
          const fName = parsed.meta.full_name || parsed.meta.nazwa_pelna || '';
          const lvlVal = parsed.meta.level || '';
          const srcVal = parsed.meta.source || '';
          if ($('#metaShortName') && sName) $('#metaShortName').value = sName;
          if ($('#metaFullName') && fName) $('#metaFullName').value = fName;
          if ($('#metaLevel') && lvlVal) $('#metaLevel').value = lvlVal;
          if ($('#metaSource') && srcVal) $('#metaSource').value = srcVal;
        }
      }
    } catch (err) {
      alert(t('converter.parse_error_alert', { format: cfg.from.toUpperCase(), error: err.message }, `Error processing input data (${cfg.from.toUpperCase()}): ${err.message}`));
      return;
    }

    if (!questions || !questions.length) {
      alert(t('converter.no_questions_extracted', null, 'Could not extract any questions from the provided input data.'));
      return;
    }

    // KROK 2: Generowanie formatu wyjściowego
    let outText = '';
    try {
      if (cfg.to === 'xml') {
        outText = window.ConvertEngine.generateXml(questions);
      } else if (cfg.to === 'json') {
        const isObj = $('#chkJsonObjectFormat') ? $('#chkJsonObjectFormat').checked : true;
        outText = window.ConvertEngine.generateJson(questions, {
          isObjectFormat: isObj,
          shortName: $('#metaShortName')?.value.trim() || 'MOD',
          fullName: $('#metaFullName')?.value.trim() || t('converter.meta_full_default', null, 'Converted question bank'),
          level: $('#metaLevel')?.value || '3.0',
          source: $('#metaSource')?.value || 'exercises'
        });
      } else if (cfg.to === 'txt') {
        const withHeaders = $('#chkTxtTaskHeaders') ? $('#chkTxtTaskHeaders').checked : true;
        outText = window.ConvertEngine.generateTxt(questions, withHeaders, {
          shortName: $('#metaShortName')?.value.trim() || 'MOD',
          fullName: $('#metaFullName')?.value.trim() || t('converter.meta_full_default', null, 'Converted question bank')
        });
      }
    } catch (err) {
      alert(t('converter.generate_error_alert', { format: cfg.to.toUpperCase(), error: err.message }, `Error generating output format (${cfg.to.toUpperCase()}): ${err.message}`));
      return;
    }

    state.parsedQuestions = questions;
    state.convertedData = questions;
    state.convertedText = outText;

    if ($('#outputTextarea')) $('#outputTextarea').value = outText;

    let singleCount = 0;
    let multiCount = 0;
    questions.forEach(q => {
      const isMulti = q.type === 'multi' || q.typ === 'multi' || (Array.isArray(q.correct_answers) && q.correct_answers.length > 1) || (Array.isArray(q.poprawne_odpowiedzi) && q.poprawne_odpowiedzi.length > 1);
      if (isMulti) multiCount++; else singleCount++;
    });

    // ZAWSZE AUTOMATYCZNA WALIDACJA WYNIKU WYJŚCIOWEGO PO KONWERSJI
    runAutomaticOutputValidation(outText, cfg.to, questions.length, singleCount, multiCount);

    renderPreview(questions);
  }

  function runAutomaticOutputValidation(outText, format, totalQ, singleQ, multiQ) {
    const res = window.ConvertValidator.validateAuto(outText, format);

    // Aktualizacja wiersza statystyk wyjścia
    const statsRow = $('#outputStatsRow');
    if (statsRow) {
      const scoreClass = res.status === 'ok' ? 'stat-chip-success' : (res.status === 'warning' ? 'stat-chip-warning' : 'stat-chip-danger');
      statsRow.innerHTML = `
        <span class="stat-chip" id="chipTotalQ">${t('converter.chip_questions_count', { count: totalQ }, `Questions: ${totalQ}`)}</span>
        <span class="stat-chip" id="chipSingleQ">${t('converter.chip_single_count', { count: singleQ }, `Single: ${singleQ}`)}</span>
        <span class="stat-chip" id="chipMultiQ">${t('converter.chip_multi_count', { count: multiQ }, `Multi: ${multiQ}`)}</span>
        <span class="stat-chip ${scoreClass}" id="chipOutputValStatus" style="cursor:pointer" title="${t('converter.output_compliance_title', null, 'Click to open output validation report')}">
          ${res.status === 'ok' ? '✓' : (res.status === 'warning' ? '!' : '✗')} ${t('converter.output_compliance_chip', { score: res.score }, `Output validation: ${res.score}% compliance`)}
        </span>
      `;
      $('#chipOutputValStatus')?.addEventListener('click', () => openValidationModal('output'));
    }

    // Aktualizacja powiadomienia wyjścia
    const notice = $('#outputValidationNotice');
    if (notice) {
      notice.className = `notice notice-${res.status === 'ok' ? 'success' : (res.status === 'warning' ? 'warning' : 'danger')}`;
      notice.hidden = false;
      const titleStatus = res.status === 'ok'
        ? '✓ ' + t('converter.output_verified_ok', null, 'Output verified successfully')
        : '! ' + t('converter.output_needs_review', null, 'Output requires verification');
      const sumLine = t('converter.output_summary_line', { score: res.score, total: res.totalQuestions, errors: res.errorsCount, warnings: res.warningsCount }, `Compliance ${res.score}% | Questions: ${res.totalQuestions} | Errors: ${res.errorsCount}, Warnings: ${res.warningsCount}.`);
      const btnReport = t('converter.btn_report_details', null, 'Report details');
      notice.innerHTML = `
        <strong>${titleStatus} (${res.format}):</strong> ${sumLine}
        <button type="button" id="btnOpenOutputValReport" style="background:none;border:none;color:inherit;font-weight:700;text-decoration:underline;cursor:pointer;padding:0;margin-left:8px">${btnReport} ↗</button>
      `;
      $('#btnOpenOutputValReport')?.addEventListener('click', (e) => {
        e.preventDefault();
        openValidationModal('output');
      });
    }
  }

  function updateOutputStats(total, single, multi, skippedImg) {
    if ($('#chipTotalQ')) $('#chipTotalQ').textContent = t('converter.chip_questions_count', { count: total }, `Questions: ${total}`);
    if ($('#chipSingleQ')) $('#chipSingleQ').textContent = t('converter.chip_single_count', { count: single }, `Single: ${single}`);
    if ($('#chipMultiQ')) $('#chipMultiQ').textContent = t('converter.chip_multi_count', { count: multi }, `Multi: ${multi}`);
    if ($('#chipSkippedImg')) {
      if (skippedImg > 0) {
        $('#chipSkippedImg').hidden = false;
        $('#chipSkippedImg').textContent = t('converter.chip_skipped_img_count', { count: skippedImg }, `Skipped with images: ${skippedImg}`);
      } else {
        $('#chipSkippedImg').hidden = true;
      }
    }
  }

  function renderPreview(questions) {
    const container = $('#previewContainer');
    if (!container) return;
    container.innerHTML = '';
    if ($('#lblPreviewCount')) $('#lblPreviewCount').textContent = questions.length;
    if ($('#previewSection')) $('#previewSection').hidden = false;

    questions.forEach((q, idx) => {
      const card = document.createElement('div');
      card.className = 'q-preview-card';

      const isMulti = q.type === 'multi' || q.typ === 'multi' || (Array.isArray(q.correct_answers) && q.correct_answers.length > 1) || (Array.isArray(q.poprawne_odpowiedzi) && q.poprawne_odpowiedzi.length > 1);
      const correctIndices = isMulti ?
        (Array.isArray(q.correct_answers) ? q.correct_answers : (Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.correct_answer) ? q.correct_answer : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0])))) :
        [(q.correct_answer != null && !Array.isArray(q.correct_answer) ? parseInt(q.correct_answer, 10) : ((q.poprawna_odpowiedz != null && !Array.isArray(q.poprawna_odpowiedz)) ? parseInt(q.poprawna_odpowiedz, 10) : 0))];

      const letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
      const correctLetters = correctIndices.map(i => letters[i] || (i + 1)).join(', ');

      let optionsHtml = '';
      (q.answers || q.odpowiedzi || q.options || []).forEach((opt, oIdx) => {
        const isCorr = correctIndices.includes(oIdx);
        const l = letters[oIdx] || (oIdx + 1);
        optionsHtml += `
          <div class="q-preview-opt ${isCorr ? 'is-correct' : ''}">
            <span style="font-weight:700;min-width:24px">${l})</span>
            <span style="flex:1">${window.ConvertEngine.escapeXml(opt)}</span>
            ${isCorr ? `<span style="color:var(--success);font-size:0.75rem;font-weight:700">✓ ${t('converter.preview_correct', null, 'Correct')}</span>` : ''}
          </div>
        `;
      });

      card.innerHTML = `
        <div class="q-preview-head">
          <div style="font-weight:700">#${idx + 1}. ${window.ConvertEngine.escapeXml(q.pytanie || q.question || '—')}</div>
          <div>
            <span class="q-badge ${isMulti ? 'q-badge-multi' : 'q-badge-single'}">${isMulti ? t('converter.preview_multi', null, 'Multi') : t('converter.preview_single', null, 'Single')}</span>
            <span style="font-size:0.8rem;font-weight:700;color:var(--brand);margin-left:6px">${t('converter.preview_ans_prefix', { letters: correctLetters }, `Ans: ${correctLetters}`)}</span>
          </div>
        </div>
        <div>${optionsHtml}</div>
      `;
      container.appendChild(card);
    });
  }

  async function copyOutputToClipboard() {
    const text = $('#outputTextarea')?.value;
    if (!text) {
      alert(t('converter.no_output_to_copy', null, 'No output data to copy.'));
      return;
    }
    try {
      await navigator.clipboard.writeText(text);
      alert(t('converter.copied_to_clipboard', null, 'Content copied to clipboard!'));
    } catch (e) {
      $('#outputTextarea').select();
      document.execCommand('copy');
      alert(t('converter.copied_to_clipboard', null, 'Content copied to clipboard!'));
    }
  }

  function downloadOutputFile() {
    const text = $('#outputTextarea')?.value;
    if (!text) {
      alert(t('converter.no_output_to_download', null, 'No output data to download.'));
      return;
    }
    const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];
    const filename = $('#serverSaveFileName')?.value.trim() || cfg.defaultFile;
    const mime = cfg.to === 'json' ? 'application/json;charset=utf-8' : (cfg.to === 'xml' ? 'application/xml;charset=utf-8' : 'text/plain;charset=utf-8');

    const blob = new Blob([text], { type: mime });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  }

  async function saveOutputToServer() {
    const text = $('#outputTextarea')?.value;
    if (!text) {
      alert(t('converter.no_converted_to_save', null, 'No converted data to save on server.'));
      return;
    }
    const fname = $('#serverSaveFileName')?.value.trim();
    if (!fname) {
      alert(t('converter.enter_filename_alert', null, 'Enter a valid filename to save.'));
      return;
    }

    const msgEl = $('#serverSaveMsg');
    if (msgEl) {
      msgEl.hidden = false;
      msgEl.style.color = 'var(--brand)';
      msgEl.textContent = t('converter.saving_file', { file: fname }, `Saving file questions/${fname}...`);
    }

    const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];
    let payloadContent = text;
    if (cfg.to === 'json') {
      try {
        payloadContent = JSON.parse(text);
      } catch (e) {
        payloadContent = text;
      }
    }

    const payload = {
      action: 'save_question_file',
      file: fname,
      content: payloadContent
    };

    const endpoints = [
      'save_config.php?action=save_question_file',
      '../save_config.php?action=save_question_file'
    ];

    let saved = false;
    let message = '';

    for (const ep of endpoints) {
      try {
        const res = await fetch(safeEndpoint(ep), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          credentials: 'same-origin',
          body: JSON.stringify(payload)
        });
        if (!res.ok) continue;
        const data = await res.json();
        if (data && data.ok) {
          saved = true;
          message = data.message || t('converter.saved_on_server_ok', { file: fname }, `File questions/${fname} was saved successfully on server.`);
          break;
        }
      } catch (err) {}
    }

    if (saved) {
      if (msgEl) {
        msgEl.style.color = 'var(--success)';
        msgEl.textContent = `✓ ${message}`;
      }
      addFileToSelectorList(fname, cfg.to);
    } else {
      if (msgEl) {
        msgEl.style.color = 'var(--danger)';
        msgEl.textContent = t('converter.server_save_error', null, "Error saving on server. Use the 'Download file' button to save locally to disk.");
      }
    }
  }

  function openInEditor() {
    const text = $('#outputTextarea')?.value;
    if (!text) {
      alert(t('converter.convert_first_alert', null, 'Run conversion first.'));
      return;
    }

    const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];
    if (cfg.to === 'xml') {
      alert(t('converter.xml_not_for_editor', null, 'Moodle XML format is intended for Moodle course import. To open these questions in the Question Editor, select JSON or TXT target format.'));
      return;
    }

    const fname = $('#serverSaveFileName')?.value.trim() || cfg.defaultFile;
    try {
      sessionStorage.setItem('editor_import_data', text);
      sessionStorage.setItem('editor_import_filename', fname);
      window.location.href = `edit.php?import=session&file=${encodeURIComponent(fname)}`;
    } catch (e) {
      window.location.href = `edit.php?file=${encodeURIComponent(fname)}`;
    }
  }

  function showImageModal(imgCount, totalCount, textOnlyCount) {
    if ($('#lblModalImgCount')) $('#lblModalImgCount').textContent = imgCount;
    if ($('#lblModalTotalCount')) $('#lblModalTotalCount').textContent = totalCount;
    if ($('#lblModalTextOnlyCount')) $('#lblModalTextOnlyCount').textContent = textOnlyCount;
    if ($('#btnModalTextOnlyCount')) $('#btnModalTextOnlyCount').textContent = textOnlyCount;
    const modal = $('#imageWarningModal');
    if (modal) modal.hidden = false;
  }

  function closeModal(modalId) {
    const m = $(`#${modalId}`);
    if (m) m.hidden = true;
  }

  // ==============================================================================
  // MODAL: ZAPISZ JAKO...
  // ==============================================================================
  function setupSaveAsModal() {
    $('#btnSaveAs')?.addEventListener('click', () => openSaveAsModal('output'));
    $('#btnSaveAsFromOutput')?.addEventListener('click', () => openSaveAsModal('output'));
    $('#btnCloseSaveAsModal')?.addEventListener('click', () => closeModal('saveAsModal'));
    $('#btnCancelSaveAs')?.addEventListener('click', () => closeModal('saveAsModal'));

    // Zmiana formatu w modalu: aktualizacja rozszerzenia
    $('#saveAsFormat')?.addEventListener('change', (e) => {
      const fmt = e.target.value;
      const fnInput = $('#saveAsFileName');
      if (fnInput) {
        const base = fnInput.value.replace(/\.[^/.]+$/, '');
        fnInput.value = `${base}.${fmt}`;
      }
      if ($('#saveAsMetaBox')) {
        $('#saveAsMetaBox').style.display = (fmt === 'json') ? 'flex' : 'none';
      }
    });

    // Zapis w questions/ z modalu
    $('#btnConfirmSaveAsServer')?.addEventListener('click', handleSaveAsServer);

    // Pobranie na dysk z modalu
    $('#btnConfirmSaveAsDownload')?.addEventListener('click', handleSaveAsDownload);
  }

  function openSaveAsModal(defaultSource = 'output') {
    const modal = $('#saveAsModal');
    if (!modal) return;

    const outText = $('#outputTextarea')?.value || '';
    const inText = $('#inputTextarea')?.value || '';

    // Jeśli prawe okno puste, przełącz na wejście
    let source = defaultSource;
    if (source === 'output' && !outText.trim() && inText.trim()) {
      source = 'input';
    }

    const rOutput = $('#saveAsSourceOutput');
    const rInput = $('#saveAsSourceInput');
    if (source === 'output' && rOutput) rOutput.checked = true;
    else if (rInput) rInput.checked = true;

    // Ustal format
    const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];
    const fmt = (source === 'output') ? cfg.to : cfg.from;

    const fmtSel = $('#saveAsFormat');
    if (fmtSel) fmtSel.value = fmt;

    if ($('#saveAsMetaBox')) {
      $('#saveAsMetaBox').style.display = (fmt === 'json') ? 'flex' : 'none';
    }

    // Sugerowana nazwa
    const base = state.loadedFileName ? state.loadedFileName.replace(/\.[^/.]+$/, '') : 'pytania';
    const suggested = `${base}_${source === 'output' ? 'konwertowane' : 'kopia'}.${fmt}`;
    if ($('#saveAsFileName')) $('#saveAsFileName').value = suggested;

    if ($('#saveAsMetaShort') && $('#metaShortName')) $('#saveAsMetaShort').value = $('#metaShortName').value;
    if ($('#saveAsMetaFull') && $('#metaFullName')) $('#saveAsMetaFull').value = $('#metaFullName').value;
    if ($('#saveAsMetaLevel') && $('#metaLevel')) $('#saveAsMetaLevel').value = $('#metaLevel').value;
    if ($('#saveAsMetaSource') && $('#metaSource')) $('#saveAsMetaSource').value = $('#metaSource').value;
    if ($('#saveAsFeedbackMsg')) $('#saveAsFeedbackMsg').hidden = true;

    modal.hidden = false;
  }

  async function handleSaveAsServer() {
    const fnInput = $('#saveAsFileName');
    const fname = fnInput ? fnInput.value.trim() : '';
    if (!fname) {
      alert(t('converter.enter_filename_alert', null, 'Enter a valid filename to save.'));
      return;
    }

    const source = $('#saveAsSourceInput')?.checked ? 'input' : 'output';
    const rawContent = (source === 'input') ? ($('#inputTextarea')?.value || '') : ($('#outputTextarea')?.value || '');

    if (!rawContent.trim()) {
      const srcName = source === 'input'
        ? t('converter.source_input_name', null, 'input data')
        : t('converter.source_output_name', null, 'conversion result');
      alert(t('converter.window_empty_alert', { source: srcName }, `The ${srcName} window is empty. Nothing to save.`));
      return;
    }

    const fmt = $('#saveAsFormat')?.value || (fname.endsWith('.json') ? 'json' : (fname.endsWith('.xml') ? 'xml' : 'txt'));
    let payloadContent = rawContent;
    if (fmt === 'json') {
      try {
        payloadContent = JSON.parse(rawContent);
      } catch (e) {
        payloadContent = rawContent;
      }
    }

    const fb = $('#saveAsFeedbackMsg');
    if (fb) {
      fb.className = 'notice notice-info';
      fb.hidden = false;
      fb.textContent = t('converter.saving_file', { file: fname }, `Saving file questions/${fname}...`);
    }

    const shortVal = $('#saveAsMetaShort')?.value.trim() || undefined;
    const fullVal = $('#saveAsMetaFull')?.value.trim() || undefined;
    const levelVal = $('#saveAsMetaLevel')?.value || undefined;
    const sourceVal = $('#saveAsMetaSource')?.value || undefined;
    const payload = {
      action: 'save_question_file',
      file: fname,
      content: payloadContent,
      short_name: shortVal,
      full_name: fullVal,
      level: levelVal,
      source: sourceVal,
      nazwa_skrocona: shortVal,
      nazwa_pelna: fullVal
    };

    const endpoints = [
      'save_config.php?action=save_question_file',
      '../save_config.php?action=save_question_file'
    ];

    let ok = false;
    let message = '';

    for (const ep of endpoints) {
      try {
        const res = await fetch(safeEndpoint(ep), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          credentials: 'same-origin',
          body: JSON.stringify(payload)
        });
        if (!res.ok) continue;
        const d = await res.json();
        if (d && d.ok) {
          ok = true;
          message = d.message || t('converter.saved_on_server_ok', { file: fname }, `File questions/${fname} was saved successfully on server.`);
          break;
        }
      } catch (e) {}
    }

    if (ok) {
      if (fb) {
        fb.className = 'notice notice-success';
        fb.textContent = `✓ ${message}`;
      }
      addFileToSelectorList(fname, fmt);
      setTimeout(() => {
        closeModal('saveAsModal');
      }, 1200);
    } else {
      if (fb) {
        fb.className = 'notice notice-danger';
        fb.textContent = t('converter.server_save_permissions_err', null, 'Error saving on server. Verify the filename and write permissions on the questions/ directory.');
      }
    }
  }

  function handleSaveAsDownload() {
    const fnInput = $('#saveAsFileName');
    const fname = fnInput ? fnInput.value.trim() : 'questions.json';
    const source = $('#saveAsSourceInput')?.checked ? 'input' : 'output';
    const rawContent = (source === 'input') ? ($('#inputTextarea')?.value || '') : ($('#outputTextarea')?.value || '');

    if (!rawContent.trim()) {
      const srcName = source === 'input'
        ? t('converter.source_input_name', null, 'input data')
        : t('converter.source_output_name', null, 'conversion result');
      alert(t('converter.window_empty_download', { source: srcName }, `No content to download in the ${srcName} window.`));
      return;
    }

    const fmt = $('#saveAsFormat')?.value || (fname.endsWith('.json') ? 'json' : (fname.endsWith('.xml') ? 'xml' : 'txt'));
    const mime = fmt === 'json' ? 'application/json;charset=utf-8' : (fmt === 'xml' ? 'application/xml;charset=utf-8' : 'text/plain;charset=utf-8');

    const blob = new Blob([rawContent], { type: mime });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = fname;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
    closeModal('saveAsModal');
  }

  function addFileToSelectorList(fname, format) {
    const sel = $('#fileSelector');
    if (!sel) return;

    let opt = Array.from(sel.querySelectorAll('option')).find(o => o.value === fname);
    if (!opt) {
      opt = document.createElement('option');
      opt.value = fname;
      opt.dataset.format = format;
      opt.textContent = `${fname} ${t('converter.newly_saved_tag', null, '[newly saved]')}`;

      const allGroup = $('#optgroupAllFiles') || sel;
      allGroup.appendChild(opt);
    }

    sel.value = fname;
    state.loadedFileName = fname;
    if ($('#loadedFileBadge')) {
      $('#loadedFileBadge').textContent = `questions/${fname}`;
    }

    // Odśwież liczniki formatów
    updateFormatCounters();
    applyFileFilters();
  }

  function updateFormatCounters() {
    const sel = $('#fileSelector');
    if (!sel) return;

    const allOpts = Array.from(sel.querySelectorAll('option')).filter(o => o.value);
    const jCount = allOpts.filter(o => o.value.endsWith('.json')).length;
    const xCount = allOpts.filter(o => o.value.endsWith('.xml')).length;
    const tCount = allOpts.filter(o => o.value.endsWith('.txt')).length;

    if ($('#cntAllFiles')) $('#cntAllFiles').textContent = allOpts.length;
    if ($('#cntJsonFiles')) $('#cntJsonFiles').textContent = jCount;
    if ($('#cntXmlFiles')) $('#cntXmlFiles').textContent = xCount;
    if ($('#cntTxtFiles')) $('#cntTxtFiles').textContent = tCount;
  }

  // ==============================================================================
  // MODAL: WALIDACJA STRUKTURY PLIKU
  // ==============================================================================
  function setupValidationModal() {
    $('#btnValidateFileBar')?.addEventListener('click', () => openValidationModal('input'));
    $('#btnValidateInput')?.addEventListener('click', () => openValidationModal('input'));
    $('#btnValidateOutput')?.addEventListener('click', () => openValidationModal('output'));

    $('#btnCloseValidationModal')?.addEventListener('click', () => closeModal('validationModal'));
    $('#btnModalCloseValidation')?.addEventListener('click', () => closeModal('validationModal'));

    // Przełącznik radio źródła walidacji
    $('#valSourceInputRadio')?.addEventListener('change', () => runValidation('input'));
    $('#valSourceOutputRadio')?.addEventListener('change', () => runValidation('output'));

    // Filtry uwag
    $('#btnValFilterAll')?.addEventListener('click', () => setValidationFilter('all'));
    $('#btnValFilterErrors')?.addEventListener('click', () => setValidationFilter('err'));
    $('#btnValFilterWarnings')?.addEventListener('click', () => setValidationFilter('warn'));

    // Kopiowanie raportu
    $('#btnCopyValidationReport')?.addEventListener('click', copyValidationReport);
  }

  function openValidationModal(source = 'input') {
    const modal = $('#validationModal');
    if (!modal) return;

    const rInput = $('#valSourceInputRadio');
    const rOutput = $('#valSourceOutputRadio');
    if (source === 'input' && rInput) rInput.checked = true;
    else if (rOutput) rOutput.checked = true;

    modal.hidden = false;
    runValidation(source);
  }

  function runValidation(source) {
    const isInput = (source === 'input');
    const rawText = isInput ? ($('#inputTextarea')?.value || '') : ($('#outputTextarea')?.value || '');

    const cfg = window.ConvertEngine.MODES[state.mode] || window.ConvertEngine.MODES['xml2json'];
    const fmtHint = isInput ? cfg.from : cfg.to;

    const res = window.ConvertValidator.validateAuto(rawText, fmtHint);
    state.lastValidationResult = res;

    renderValidationResult(res, source);
  }

  function renderValidationResult(res, source) {
    if ($('#valFormatBadge')) {
      const srcLabel = source === 'input'
        ? t('converter.val_format_input', null, 'INPUT')
        : t('converter.val_format_output', null, 'OUTPUT');
      $('#valFormatBadge').textContent = `FORMAT: ${res.format} (${srcLabel})`;
    }

    const banner = $('#valSummaryBanner');
    const title = $('#valStatusTitle');
    const sub = $('#valStatusSubtitle');
    const chip = $('#valScoreChip');

    if (banner && title && sub && chip) {
      banner.className = `val-summary-banner val-${res.status}`;
      chip.textContent = t('converter.val_score_pct', { score: res.score }, `${res.score}% Compliance`);

      if (res.status === 'ok') {
        title.textContent = '✓ ' + t('converter.val_ok_title', null, 'Valid structure (100% compliance)');
        sub.textContent = t('converter.val_ok_sub', { total: res.totalQuestions }, `Detected ${res.totalQuestions} questions with no structure errors. The file is ready for use in a quiz.`);
      } else if (res.status === 'warning') {
        title.textContent = '! ' + t('converter.val_warn_title', { count: res.warningsCount }, `Structure notices detected (${res.warningsCount} warnings)`);
        sub.textContent = t('converter.val_warn_sub', null, 'Questions can be converted and run, though reviewing the flagged items is recommended.');
      } else {
        title.textContent = '✗ ' + t('converter.val_err_title', { count: res.errorsCount }, `Critical structure errors (${res.errorsCount} errors)`);
        sub.textContent = t('converter.val_err_sub', null, 'Issues detected that may prevent proper display or scoring of questions.');
      }
    }

    // KPI
    if ($('#valKpiTotal')) $('#valKpiTotal').textContent = res.totalQuestions;
    if ($('#valKpiSingle')) $('#valKpiSingle').textContent = res.singleCount;
    if ($('#valKpiMulti')) $('#valKpiMulti').textContent = res.multiCount;
    if ($('#valKpiErrors')) $('#valKpiErrors').textContent = res.errorsCount;
    if ($('#valKpiWarnings')) $('#valKpiWarnings').textContent = res.warningsCount;

    // Liczniki zakładek
    const allCount = res.issues.length;
    const errCount = res.issues.filter(i => i.type === 'err').length;
    const warnCount = res.issues.filter(i => i.type === 'warn').length;

    if ($('#valFilterAllCnt')) $('#valFilterAllCnt').textContent = allCount;
    if ($('#valFilterErrorsCnt')) $('#valFilterErrorsCnt').textContent = errCount;
    if ($('#valFilterWarningsCnt')) $('#valFilterWarningsCnt').textContent = warnCount;

    setValidationFilter('all');
  }

  function setValidationFilter(filter) {
    state.activeValidationFilter = filter;
    const btnAll = $('#btnValFilterAll');
    const btnErr = $('#btnValFilterErrors');
    const btnWarn = $('#btnValFilterWarnings');

    [btnAll, btnErr, btnWarn].forEach(b => b?.classList.remove('active'));
    if (filter === 'all' && btnAll) btnAll.classList.add('active');
    else if (filter === 'err' && btnErr) btnErr.classList.add('active');
    else if (filter === 'warn' && btnWarn) btnWarn.classList.add('active');

    renderValidationIssuesList();
  }

  function renderValidationIssuesList() {
    const listEl = $('#valIssuesList');
    if (!listEl) return;
    listEl.innerHTML = '';

    const res = state.lastValidationResult;
    if (!res || !res.issues || res.issues.length === 0) {
      listEl.innerHTML = `
        <div style="padding:24px;text-align:center;color:var(--success)">
          <div style="font-size:1.8rem;margin-bottom:6px">✓</div>
          <strong>${t('converter.val_clean_title', null, 'No structural issues!')}</strong>
          <div style="font-size:0.82rem;color:var(--muted)">${t('converter.val_clean_sub', null, 'All questions and options meet the quiz platform standards.')}</div>
        </div>
      `;
      return;
    }

    const filter = state.activeValidationFilter || 'all';
    const filtered = res.issues.filter(i => {
      if (filter === 'err') return i.type === 'err';
      if (filter === 'warn') return i.type === 'warn';
      return true;
    });

    if (filtered.length === 0) {
      const fLabel = filter === 'err' ? t('converter.val_badge_err', null, 'ERROR') : t('converter.val_badge_warn', null, 'WARNING');
      listEl.innerHTML = `
        <div style="padding:20px;text-align:center;color:var(--muted)">
          ${t('converter.val_filter_empty', { filter: fLabel }, `No entries for selected filter (${fLabel}).`)}
        </div>
      `;
      return;
    }

    filtered.forEach(issue => {
      const item = document.createElement('div');
      item.className = 'val-issue-item';

      const badgeClass = issue.type === 'err' ? 'err' : (issue.type === 'warn' ? 'warn' : 'info');
      const badgeText = issue.type === 'err'
        ? t('converter.val_badge_err', null, 'ERROR')
        : (issue.type === 'warn' ? t('converter.val_badge_warn', null, 'WARNING') : t('converter.val_badge_info', null, 'INFO'));

      item.innerHTML = `
        <span class="val-issue-badge ${badgeClass}">${badgeText}</span>
        <div style="flex:1">
          <div style="font-weight:700;color:var(--text)">${window.ConvertEngine.escapeXml(issue.title)}</div>
          <div style="font-size:0.8rem;color:var(--muted);margin-top:2px">${window.ConvertEngine.escapeXml(issue.detail)}</div>
        </div>
        ${issue.qNum ? `<span class="stat-chip">${t('converter.val_q_chip', { num: issue.qNum }, `Question #${issue.qNum}`)}</span>` : ''}
      `;
      listEl.appendChild(item);
    });
  }

  async function copyValidationReport() {
    const res = state.lastValidationResult;
    if (!res) {
      alert(t('converter.no_report_to_copy', null, 'No report to copy.'));
      return;
    }

    let report = `${t('converter.report_title', { format: res.format }, `QUESTION STRUCTURE VALIDATION REPORT (${res.format})`)}\n`;
    report += `${t('converter.report_date', { date: new Date().toLocaleString() }, `Check date: ${new Date().toLocaleString()}`)}\n`;
    report += `${t('converter.report_status', { status: res.status.toUpperCase(), score: res.score }, `Status: ${res.status.toUpperCase()} | Compliance: ${res.score}%`)}\n`;
    report += `${t('converter.report_totals', { total: res.totalQuestions, single: res.singleCount, multi: res.multiCount }, `Total questions: ${res.totalQuestions} (Single-choice: ${res.singleCount}, Multiple-choice: ${res.multiCount})`)}\n`;
    report += `${t('converter.report_counts', { errors: res.errorsCount, warnings: res.warningsCount }, `Critical errors: ${res.errorsCount} | Warnings: ${res.warningsCount}`)}\n\n`;
    report += `${t('converter.report_details_hdr', { count: res.issues.length }, `DETAILED NOTICES (${res.issues.length}):`)}\n`;

    const lblDetails = t('converter.report_details_lbl', null, 'Details:');
    res.issues.forEach((iss, idx) => {
      const typeTag = iss.type === 'err'
        ? `[${t('converter.val_badge_err', null, 'ERROR')}]`
        : (iss.type === 'warn' ? `[${t('converter.val_badge_warn', null, 'WARNING')}]` : `[${t('converter.val_badge_info', null, 'INFO')}]`);
      const qTag = iss.qNum ? ` (${t('converter.val_q_chip', { num: iss.qNum }, `Question #${iss.qNum}`)})` : '';
      report += `${idx + 1}. ${typeTag}${qTag} ${iss.title}\n   ${lblDetails} ${iss.detail}\n`;
    });

    try {
      await navigator.clipboard.writeText(report);
      alert(t('converter.report_copied_alert', null, 'Validation report copied to clipboard!'));
    } catch (e) {
      alert(report);
    }
  }

  // Uruchomienie po załadowaniu drzewa DOM
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  window.ConvertUI = {
    init,
    setMode,
    loadQuestionFileFromServer,
    openSaveAsModal,
    openValidationModal
  };
})(window, document);
