<?php
/**
 * panel/modules/convert_panels.php - Główne panele robocze konwertera (Wejście | Wyjście | Podgląd)
 * Wersja 0.0.9 | NetStudio Sp. z o.o.
 */
declare(strict_types=1);
?>
<!-- Mode switcher: 6 XML - JSON - TXT conversion directions -->
<div class="mode-nav" role="tablist" aria-label="<?= htmlspecialchars(__t('converter.mode_nav_aria')) ?>">
  <button type="button" class="mode-tab active" data-mode="xml2json" id="tabXmlToJson" title="XML Moodle ➔ JSON">
    <span>XML ➔ JSON</span>
  </button>
  <button type="button" class="mode-tab" data-mode="xml2txt" id="tabXmlToTxt" title="XML Moodle ➔ TXT">
    <span>XML ➔ TXT</span>
  </button>
  <button type="button" class="mode-tab" data-mode="json2xml" id="tabJsonToXml" title="JSON ➔ XML Moodle">
    <span>JSON ➔ XML</span>
  </button>
  <button type="button" class="mode-tab" data-mode="json2txt" id="tabJsonToTxt" title="JSON ➔ TXT">
    <span>JSON ➔ TXT</span>
  </button>
  <button type="button" class="mode-tab" data-mode="txt2json" id="tabTxtToJson" title="TXT ➔ JSON">
    <span>TXT ➔ JSON</span>
  </button>
  <button type="button" class="mode-tab" data-mode="txt2xml" id="tabTxtToXml" title="TXT ➔ XML Moodle">
    <span>TXT ➔ XML</span>
  </button>
</div>

<!-- Current conversion mode description banner -->
<div id="modeDescriptionBanner" class="notice notice-info" style="margin-bottom:18px;font-size:0.88rem;display:flex;align-items:center;justify-content:space-between;gap:10px">
  <span id="lblModeDescription"><?= htmlspecialchars(__t('converter.mode_banner_xml2json')) ?></span>
  <span class="stat-chip" id="lblModePairBadge" style="background:#ffffff;border:1px solid var(--accent);color:var(--brand)">XML ➔ JSON</span>
</div>

<!-- Main converter layout: 2 panels (Input | Output) -->
<div class="converter-grid">
  <!-- Input Panel -->
  <div class="panel-card">
    <div class="panel-head">
      <h2 class="panel-title" id="lblInputTitle"><?= htmlspecialchars(__t('converter.input_panel_title', ['format' => 'XML Moodle'])) ?></h2>
      <div style="display:flex;gap:6px">
        <button type="button" class="btn btn-sm btn-ghost" id="btnLoadSample" title="<?= htmlspecialchars(__t('converter.btn_sample_data')) ?>"><?= htmlspecialchars(__t('converter.btn_sample_data')) ?></button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnClearInput" title="<?= htmlspecialchars(__t('converter.btn_clear')) ?>"><?= htmlspecialchars(__t('converter.btn_clear')) ?></button>
      </div>
    </div>
    <div class="panel-body">
      <!-- Dropzone and file upload from disk -->
      <div class="dropzone" id="dropzoneBox" title="<?= htmlspecialchars(__t('converter.dropzone_prompt')) ?>">
        <div style="font-weight:700;margin-bottom:4px" id="lblDropPrompt"><?= htmlspecialchars(__t('converter.dropzone_prompt')) ?></div>
        <div style="font-size:0.8rem;color:var(--muted)"><?= htmlspecialchars(__t('converter.dropzone_supported')) ?></div>
        <input type="file" id="fileInputEl" accept=".xml,.json,.txt" style="display:none">
      </div>

      <div style="display:flex;justify-content:space-between;align-items:center">
        <label for="inputTextarea" style="font-weight:700;font-size:0.86rem"><?= htmlspecialchars(__t('converter.content_to_process')) ?></label>
        <span style="font-size:0.8rem;color:var(--muted)" id="inputCharCount"><?= htmlspecialchars(__t('converter.chars_count', ['count' => '0'])) ?></span>
      </div>
      <textarea id="inputTextarea" class="text-editor" placeholder="<?= htmlspecialchars(__t('converter.input_placeholder')) ?>"></textarea>

      <!-- Input action bar -->
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" class="btn btn-primary" id="btnCheckSyntax" title="<?= htmlspecialchars(__t('converter.btn_check_syntax')) ?>"><?= htmlspecialchars(__t('converter.btn_check_syntax')) ?></button>
        <button type="button" class="btn btn-success" id="btnConvert" title="<?= htmlspecialchars(__t('converter.btn_convert_now')) ?>"><?= htmlspecialchars(__t('converter.btn_convert_now')) ?></button>
        <button type="button" class="btn btn-ghost btn-sm" id="btnSampleWithImages" style="display:none"><?= htmlspecialchars(__t('converter.btn_sample_with_images')) ?></button>
      </div>

      <!-- Syntax check result -->
      <div id="syntaxNotice" class="notice notice-info" hidden>
        <div id="syntaxNoticeMsg"><?= htmlspecialchars(__t('converter.syntax_ready')) ?></div>
        <div class="stats-row" id="syntaxStatsRow" style="margin-top:8px" hidden></div>
      </div>
    </div>
  </div>

  <!-- Output Panel -->
  <div class="panel-card">
    <div class="panel-head">
      <h2 class="panel-title" id="lblOutputTitle"><?= htmlspecialchars(__t('converter.output_panel_title', ['format' => 'JSON'])) ?></h2>
      <div style="display:flex;gap:6px">
        <button type="button" class="btn btn-sm btn-ghost" id="btnCopyOutput" title="<?= htmlspecialchars(__t('converter.btn_copy')) ?>"><?= htmlspecialchars(__t('converter.btn_copy')) ?></button>
        <button type="button" class="btn btn-sm btn-ghost" id="btnDownloadOutput" title="<?= htmlspecialchars(__t('converter.btn_download_file')) ?>"><?= htmlspecialchars(__t('converter.btn_download_file')) ?></button>
      </div>
    </div>
    <div class="panel-body">
      <div class="stats-row" id="outputStatsRow">
        <span class="stat-chip" id="chipTotalQ"><?= htmlspecialchars(__t('converter.chip_questions_count', ['count' => '0'])) ?></span>
        <span class="stat-chip" id="chipSingleQ"><?= htmlspecialchars(__t('converter.chip_single_count', ['count' => '0'])) ?></span>
        <span class="stat-chip" id="chipMultiQ"><?= htmlspecialchars(__t('converter.chip_multi_count', ['count' => '0'])) ?></span>
        <span class="stat-chip stat-chip-warning" id="chipSkippedImg" hidden><?= htmlspecialchars(__t('converter.chip_skipped_img_count', ['count' => '0'])) ?></span>
      </div>

      <textarea id="outputTextarea" class="text-editor" readonly placeholder="<?= htmlspecialchars(__t('converter.output_placeholder')) ?>"></textarea>

      <!-- Opcje konfiguracji formatu wyjściowego -->
      <div id="boxOutputOptions" style="background:#f8fafc;border:1px solid var(--line);padding:10px 12px;margin-top:4px">
        <!-- Opcje dla JSON -->
        <div id="optJsonGroup" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
          <label style="display:flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:700;cursor:pointer">
            <input type="checkbox" id="chkJsonObjectFormat" checked>
            <?= htmlspecialchars(__t('converter.opt_json_format_obj')) ?>
          </label>
          <div style="display:flex;align-items:center;gap:6px">
            <label for="metaShortName" style="font-size:0.78rem;font-weight:700;color:var(--muted)"><?= htmlspecialchars(__t('converter.modal_save_as_meta_short')) ?></label>
            <input type="text" id="metaShortName" placeholder="MOD" value="LAB" style="width:70px;padding:3px 6px;font-size:0.8rem;border:1px solid var(--line)">
          </div>
          <div style="display:flex;align-items:center;gap:6px;flex:1;min-width:160px">
            <label for="metaFullName" style="font-size:0.78rem;font-weight:700;color:var(--muted)"><?= htmlspecialchars(__t('converter.modal_save_as_meta_full')) ?></label>
            <input type="text" id="metaFullName" placeholder="<?= htmlspecialchars(__t('converter.meta_full_placeholder')) ?>" value="<?= htmlspecialchars(__t('converter.meta_full_default')) ?>" style="width:100%;padding:3px 6px;font-size:0.8rem;border:1px solid var(--line)">
          </div>
          <div style="display:flex;align-items:center;gap:6px">
            <label for="metaLevel" style="font-size:0.78rem;font-weight:700;color:var(--muted)"><?= htmlspecialchars(__t('configurator.col_level', [], 'Level')) ?>:</label>
            <select id="metaLevel" style="width:72px;padding:3px 6px;font-size:0.8rem;border:1px solid var(--line)">
              <option value="3.0">3.0</option>
              <option value="4.0">4.0</option>
              <option value="5.0">5.0</option>
              <option value="0.0">0.0</option>
            </select>
          </div>
          <div style="display:flex;align-items:center;gap:6px">
            <label for="metaSource" style="font-size:0.78rem;font-weight:700;color:var(--muted)"><?= htmlspecialchars(__t('configurator.col_source', [], 'Source')) ?>:</label>
            <select id="metaSource" style="width:130px;padding:3px 6px;font-size:0.8rem;border:1px solid var(--line)">
              <option value="exercises"><?= htmlspecialchars(__t('configurator.source_exercises', [], 'E - EXERCISES')) ?></option>
              <option value="lectures"><?= htmlspecialchars(__t('configurator.source_lectures', [], 'L - LECTURES')) ?></option>
            </select>
          </div>
        </div>
        <!-- Opcje dla TXT -->
        <div id="optTxtGroup" style="display:none;align-items:center;gap:12px;flex-wrap:wrap">
          <label style="display:flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:700;cursor:pointer">
            <input type="checkbox" id="chkTxtTaskHeaders" checked>
            <?= htmlspecialchars(__t('converter.opt_txt_generate_headers')) ?>
          </label>
          <span style="font-size:0.78rem;color:var(--muted)"><?= htmlspecialchars(__t('converter.opt_txt_correct_hint')) ?></span>
        </div>
        <!-- Opcje dla XML -->
        <div id="optXmlGroup" style="display:none;font-size:0.82rem;color:var(--muted)">
          <?= htmlspecialchars(__t('converter.opt_xml_notice')) ?>
        </div>
      </div>

      <!-- Save on server in questions/ & Output Validation -->
      <div style="background:#f8fafc;border:1px solid var(--line);padding:12px;margin-top:6px">
        <label for="serverSaveFileName" style="font-weight:700;font-size:0.86rem;display:block;margin-bottom:6px">
          <?= htmlspecialchars(__t('converter.server_save_label')) ?>
        </label>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
          <input type="text" id="serverSaveFileName" value="moodle_converted_questions.json" style="flex:1;min-width:200px;padding:6px 10px;font-size:0.86rem;border:1px solid var(--line)">
          <button type="button" class="btn btn-dark btn-sm" id="btnSaveServerQuestions" title="<?= htmlspecialchars(__t('converter.btn_save_in_questions')) ?>"><?= htmlspecialchars(__t('converter.btn_save_in_questions')) ?></button>
          <button type="button" class="btn btn-ghost btn-sm" id="btnSaveAsFromOutput" title="<?= htmlspecialchars(__t('converter.btn_save_as')) ?>"><?= htmlspecialchars(__t('converter.btn_save_as')) ?></button>
          <button type="button" class="btn btn-primary btn-sm" id="btnOpenInEditor" title="<?= htmlspecialchars(__t('converter.btn_open_in_editor')) ?>"><?= htmlspecialchars(__t('converter.btn_open_in_editor')) ?></button>
        </div>
        <div id="outputValidationNotice" class="notice notice-success" style="margin-top:8px;font-size:0.82rem" hidden></div>
        <div id="serverSaveMsg" style="font-size:0.8rem;margin-top:6px;font-weight:600" hidden></div>
      </div>
    </div>
  </div>
</div>

<!-- Question preview section (question cards) -->
<div class="panel-card" style="margin-top:24px" id="previewSection" hidden>
  <div class="panel-head">
    <h2 class="panel-title"><?= str_replace('{count}', '<span id="lblPreviewCount">0</span>', htmlspecialchars(__t('converter.preview_title'))) ?></h2>
    <button type="button" class="btn btn-sm btn-ghost" id="btnTogglePreview"><?= htmlspecialchars(__t('converter.btn_toggle_preview')) ?></button>
  </div>
  <div class="panel-body" id="previewContainer"></div>
</div>
