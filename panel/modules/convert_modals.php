<?php
/**
 * panel/modules/convert_modals.php - Okna modalne konwertera: Zapisz jako, Walidacja struktury, Ostrzeżenia
 * Wersja 0.0.9 | NetStudio Sp. z o.o.
 */
declare(strict_types=1);
?>

<!-- Modal: ZAPISZ JAKO (Zapis w questions/ lub pobranie na dysk) -->
<div class="modal-overlay" id="saveAsModal" hidden>
  <div class="modal-box" style="max-width:580px">
    <div class="modal-header">
      <span style="display:flex;align-items:center;gap:8px"><?= htmlspecialchars(__t('converter.modal_save_as_title')) ?></span>
      <button type="button" class="btn btn-sm btn-ghost" id="btnCloseSaveAsModal" title="<?= htmlspecialchars(__t('common.close')) ?>">✕</button>
    </div>
    <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
      <!-- Wybór źródła danych -->
      <div style="background:#f8fafc;border:1px solid var(--line);padding:10px 12px">
        <label style="font-size:0.8rem;font-weight:700;color:var(--muted);display:block;margin-bottom:6px"><?= htmlspecialchars(__t('converter.modal_save_as_source')) ?></label>
        <div style="display:flex;gap:16px;flex-wrap:wrap">
          <label style="display:flex;align-items:center;gap:6px;font-size:0.84rem;cursor:pointer">
            <input type="radio" name="saveAsSource" id="saveAsSourceOutput" value="output" checked>
            <strong><?= htmlspecialchars(__t('converter.modal_save_as_output')) ?></strong>
          </label>
          <label style="display:flex;align-items:center;gap:6px;font-size:0.84rem;cursor:pointer">
            <input type="radio" name="saveAsSource" id="saveAsSourceInput" value="input">
            <strong><?= htmlspecialchars(__t('converter.modal_save_as_input')) ?></strong>
          </label>
        </div>
      </div>

      <!-- Nazwa pliku i format -->
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <div style="flex:2;min-width:200px">
          <label for="saveAsFileName" style="font-size:0.8rem;font-weight:700;color:var(--muted);display:block;margin-bottom:4px">
            <?= htmlspecialchars(__t('converter.modal_save_as_filename')) ?>
          </label>
          <input type="text" id="saveAsFileName" value="new_questions.json" style="width:100%" placeholder="LAB3_90_30_questions.json">
        </div>
        <div style="flex:1;min-width:120px">
          <label for="saveAsFormat" style="font-size:0.8rem;font-weight:700;color:var(--muted);display:block;margin-bottom:4px">
            <?= htmlspecialchars(__t('common.format', [], 'Format')) ?>:
          </label>
          <select id="saveAsFormat" style="width:100%">
            <option value="json">JSON (*.json)</option>
            <option value="xml">XML (*.xml)</option>
            <option value="txt">TXT (*.txt)</option>
          </select>
        </div>
      </div>

      <!-- Opcje metadanych dla formatu JSON -->
      <div id="saveAsMetaBox" style="background:#f8fafc;border:1px solid var(--line);padding:10px 12px;display:flex;flex-direction:column;gap:8px">
        <div style="font-size:0.78rem;font-weight:700;color:var(--muted)"><?= htmlspecialchars(__t('converter.modal_save_as_meta_box')) ?></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <div style="width:110px">
            <label for="saveAsMetaShort" style="font-size:0.75rem;color:var(--muted);display:block"><?= htmlspecialchars(__t('converter.modal_save_as_meta_short')) ?></label>
            <input type="text" id="saveAsMetaShort" placeholder="MOD" value="LAB" style="width:100%;font-size:0.8rem">
          </div>
          <div style="flex:1;min-width:180px">
            <label for="saveAsMetaFull" style="font-size:0.75rem;color:var(--muted);display:block"><?= htmlspecialchars(__t('converter.modal_save_as_meta_full')) ?></label>
            <input type="text" id="saveAsMetaFull" placeholder="<?= htmlspecialchars(__t('converter.meta_full_placeholder')) ?>" value="<?= htmlspecialchars(__t('converter.meta_full_default')) ?>" style="width:100%;font-size:0.8rem">
          </div>
          <div style="width:80px">
            <label for="saveAsMetaLevel" style="font-size:0.75rem;color:var(--muted);display:block"><?= htmlspecialchars(__t('configurator.col_level', [], 'Level')) ?>:</label>
            <select id="saveAsMetaLevel" style="width:100%;font-size:0.8rem">
              <option value="3.0">3.0</option>
              <option value="4.0">4.0</option>
              <option value="5.0">5.0</option>
              <option value="0.0">0.0</option>
            </select>
          </div>
          <div style="width:135px">
            <label for="saveAsMetaSource" style="font-size:0.75rem;color:var(--muted);display:block"><?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?>:</label>
            <select id="saveAsMetaSource" style="width:100%;font-size:0.8rem">
              <option value="exercises"><?= htmlspecialchars(__t('configurator.source_exercises', [], 'E - EXERCISES')) ?></option>
              <option value="lectures"><?= htmlspecialchars(__t('configurator.source_lectures', [], 'L - LECTURES')) ?></option>
            </select>
          </div>
        </div>
      </div>

      <div id="saveAsFeedbackMsg" class="notice" hidden></div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost" id="btnCancelSaveAs"><?= htmlspecialchars(__t('common.cancel')) ?></button>
      <button type="button" class="btn btn-ghost" id="btnConfirmSaveAsDownload" title="<?= htmlspecialchars(__t('converter.modal_save_as_btn_download')) ?>">
        <?= htmlspecialchars(__t('converter.modal_save_as_btn_download')) ?>
      </button>
      <button type="button" class="btn btn-primary" id="btnConfirmSaveAsServer" title="<?= htmlspecialchars(__t('converter.modal_save_as_btn_server')) ?>">
        <?= htmlspecialchars(__t('converter.modal_save_as_btn_server')) ?>
      </button>
    </div>
  </div>
</div>

<!-- Modal: WALIDACJA STRUKTURY PLIKU -->
<div class="modal-overlay" id="validationModal" hidden>
  <div class="modal-box" style="max-width:820px">
    <div class="modal-header">
      <span style="display:flex;align-items:center;gap:8px"><?= htmlspecialchars(__t('converter.modal_val_title')) ?></span>
      <button type="button" class="btn btn-sm btn-ghost" id="btnCloseValidationModal" title="<?= htmlspecialchars(__t('common.close')) ?>">✕</button>
    </div>
    <div class="modal-body" style="display:flex;flex-direction:column;gap:12px">
      <!-- Przełącznik źródła walidacji -->
      <div style="display:flex;justify-content:space-between;align-items:center;background:#f8fafc;border:1px solid var(--line);padding:8px 12px;flex-wrap:wrap;gap:8px">
        <div style="display:flex;align-items:center;gap:14px;font-size:0.84rem">
          <span style="font-weight:700;color:var(--muted)"><?= htmlspecialchars(__t('converter.modal_val_source_lbl')) ?></span>
          <label style="cursor:pointer;display:inline-flex;align-items:center;gap:4px">
            <input type="radio" name="valSourceSelect" id="valSourceInputRadio" value="input" checked>
            <?= htmlspecialchars(__t('converter.modal_val_source_input')) ?>
          </label>
          <label style="cursor:pointer;display:inline-flex;align-items:center;gap:4px">
            <input type="radio" name="valSourceSelect" id="valSourceOutputRadio" value="output">
            <?= htmlspecialchars(__t('converter.modal_val_source_output')) ?>
          </label>
        </div>
        <span class="file-badge" id="valFormatBadge">FORMAT: —</span>
      </div>

      <!-- Baner podsumowujący stan poprawności -->
      <div class="val-summary-banner val-ok" id="valSummaryBanner">
        <div>
          <div style="font-weight:800;font-size:1.05rem" id="valStatusTitle"><?= htmlspecialchars(__t('converter.modal_val_ok_title')) ?></div>
          <div style="font-size:0.82rem;margin-top:2px" id="valStatusSubtitle"><?= htmlspecialchars(__t('converter.modal_val_ok_subtitle')) ?></div>
        </div>
        <div class="stat-chip" id="valScoreChip" style="font-size:1.1rem;padding:6px 12px"><?= htmlspecialchars(__t('converter.modal_val_score_chip')) ?></div>
      </div>

      <!-- Kafelki KPI podsumowania pytań i błędów -->
      <div class="val-kpi-grid">
        <div class="val-kpi-card">
          <div class="val-kpi-num" id="valKpiTotal">0</div>
          <div class="val-kpi-lbl"><?= htmlspecialchars(__t('converter.modal_val_kpi_total')) ?></div>
        </div>
        <div class="val-kpi-card">
          <div class="val-kpi-num" id="valKpiSingle">0</div>
          <div class="val-kpi-lbl"><?= htmlspecialchars(__t('converter.modal_val_kpi_single')) ?></div>
        </div>
        <div class="val-kpi-card">
          <div class="val-kpi-num" id="valKpiMulti">0</div>
          <div class="val-kpi-lbl"><?= htmlspecialchars(__t('converter.modal_val_kpi_multi')) ?></div>
        </div>
        <div class="val-kpi-card">
          <div class="val-kpi-num" style="color:var(--danger)" id="valKpiErrors">0</div>
          <div class="val-kpi-lbl"><?= htmlspecialchars(__t('converter.modal_val_kpi_errors')) ?></div>
        </div>
        <div class="val-kpi-card">
          <div class="val-kpi-num" style="color:var(--warning)" id="valKpiWarnings">0</div>
          <div class="val-kpi-lbl"><?= htmlspecialchars(__t('converter.modal_val_kpi_warnings')) ?></div>
        </div>
      </div>

      <!-- Filtrowanie listy uwag -->
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
        <div class="file-format-tabs" role="group">
          <button type="button" class="btn-file-filter active" id="btnValFilterAll"><?= htmlspecialchars(__t('converter.modal_val_filter_all')) ?> (<span id="valFilterAllCnt">0</span>)</button>
          <button type="button" class="btn-file-filter" id="btnValFilterErrors"><?= htmlspecialchars(__t('converter.modal_val_filter_errors')) ?> (<span id="valFilterErrorsCnt">0</span>)</button>
          <button type="button" class="btn-file-filter" id="btnValFilterWarnings"><?= htmlspecialchars(__t('converter.modal_val_filter_warnings')) ?> (<span id="valFilterWarningsCnt">0</span>)</button>
        </div>
        <span style="font-size:0.78rem;color:var(--muted)" id="valRulesNotice"><?= htmlspecialchars(__t('converter.modal_val_rules_notice')) ?></span>
      </div>

      <!-- Lista szczegółowa wykrytych problemów lub potwierdzenie czystości -->
      <div class="val-issues-list" id="valIssuesList">
        <!-- Generowane dynamicznie w JS -->
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost" id="btnCopyValidationReport" title="<?= htmlspecialchars(__t('converter.modal_val_copy_report')) ?>">
        <?= htmlspecialchars(__t('converter.modal_val_copy_report')) ?>
      </button>
      <button type="button" class="btn btn-primary" id="btnModalCloseValidation">
        <?= htmlspecialchars(__t('common.close')) ?>
      </button>
    </div>
  </div>
</div>

<!-- Modal: IMAGE WARNING IN MOODLE XML -->
<div class="modal-overlay" id="imageWarningModal" hidden>
  <div class="modal-box" style="max-width:540px">
    <div class="modal-header">
      <span style="color:var(--warning);font-weight:700"><?= htmlspecialchars(__t('converter.modal_img_warning_title')) ?></span>
      <button type="button" class="btn btn-sm btn-ghost" id="btnModalClose">✕</button>
    </div>
    <div class="modal-body">
      <p style="margin-top:0">
        <?= str_replace('{count}', '<strong id="lblModalImgCount">0</strong>', htmlspecialchars(__t('converter.modal_img_warning_p1'))) ?>
      </p>
      <div class="notice notice-warning" style="font-size:0.84rem">
        <?= htmlspecialchars(__t('converter.modal_img_warning_notice')) ?>
      </div>
      <p style="font-size:0.88rem">
        <?= str_replace(['{textCount}', '{totalCount}'], ['<strong id="lblModalTextOnlyCount">0</strong>', '<strong id="lblModalTotalCount">0</strong>'], htmlspecialchars(__t('converter.modal_img_warning_p2'))) ?>
      </p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost" id="btnModalCancel"><?= htmlspecialchars(__t('converter.modal_img_btn_cancel')) ?></button>
      <button type="button" class="btn btn-warning" id="btnModalImportTextOnly">
        <?= str_replace('{count}', '<span id="btnModalTextOnlyCount">0</span>', htmlspecialchars(__t('converter.modal_img_btn_import_text'))) ?>
      </button>
    </div>
  </div>
</div>
