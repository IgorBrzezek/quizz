<?php
/**
 * panel/modules/convert_file_bar.php - Pasek wyboru i ładowania plików z questions/
 * Wersja 0.0.9 | NetStudio Sp. z o.o.
 */
declare(strict_types=1);
?>
<!-- Pasek pliku pytań z questions/ -->
<div class="file-bar">
  <div class="select-wrap">
    <label for="fileSelector"><?= htmlspecialchars(__t('converter.file_label')) ?></label>

    <!-- Filtrowanie formatów: Wszystkie, JSON, XML, TXT -->
    <div class="file-format-tabs" role="group" aria-label="<?= htmlspecialchars(__t('converter.file_label')) ?>">
      <button type="button" class="btn-file-filter active" data-format="all" id="btnFilterFormatAll" title="<?= htmlspecialchars(__t('converter.all_filter')) ?>">
        <?= htmlspecialchars(__t('common.all')) ?> <span class="filter-count" id="cntAllFiles"><?= count($allFiles) ?></span>
      </button>
      <button type="button" class="btn-file-filter" data-format="json" id="btnFilterFormatJson" title="JSON">
        JSON <span class="filter-count" id="cntJsonFiles"><?= $jsonCount ?></span>
      </button>
      <button type="button" class="btn-file-filter" data-format="xml" id="btnFilterFormatXml" title="XML">
        XML <span class="filter-count" id="cntXmlFiles"><?= $xmlCount ?></span>
      </button>
      <button type="button" class="btn-file-filter" data-format="txt" id="btnFilterFormatTxt" title="TXT">
        TXT <span class="filter-count" id="cntTxtFiles"><?= $txtCount ?></span>
      </button>
    </div>

    <!-- Wyszukiwarka / filtr po nazwie lub fragmencie -->
    <div class="file-search-wrap">
      <input type="text" id="fileFilterInput" placeholder="<?= htmlspecialchars(__t('converter.search_file_placeholder')) ?>" title="<?= htmlspecialchars(__t('converter.search_file_tooltip')) ?>" autocomplete="off">
      <button type="button" id="btnClearFileFilter" title="<?= htmlspecialchars(__t('converter.clear_filter_tooltip')) ?>" class="btn-clear-filter" hidden>✕</button>
    </div>

    <!-- Rozwijana lista plików z questions/ -->
    <select id="fileSelector" title="<?= htmlspecialchars(__t('converter.search_file_tooltip')) ?>">
      <?php if (empty($allFiles)): ?>
        <option value=""><?= htmlspecialchars(__t('converter.no_files_found')) ?></option>
      <?php else: ?>
        <?php if (!empty($activeQuizFiles)): ?>
          <optgroup label="<?= htmlspecialchars(__t('converter.active_conf_files_group', ['config' => $activeConfigName])) ?>" id="optgroupActiveFiles">
            <?php foreach ($activeQuizFiles as $f): ?>
              <option value="<?= htmlspecialchars($f['name']) ?>" data-format="<?= htmlspecialchars($f['format']) ?>" data-count="<?= (int)$f['count'] ?>">
                <?= htmlspecialchars($f['label']) ?><?= ($f['draw_count'] ? " — {$f['draw_count']}" : '') ?>
              </option>
            <?php endforeach; ?>
          </optgroup>
        <?php endif; ?>
        <optgroup label="<?= htmlspecialchars(__t('converter.all_files_group', ['count' => (string)count($allFiles)])) ?>" id="optgroupAllFiles">
          <?php foreach ($allFiles as $f): ?>
            <option value="<?= htmlspecialchars($f['name']) ?>" data-format="<?= htmlspecialchars($f['format']) ?>" data-count="<?= (int)$f['count'] ?>">
              <?= htmlspecialchars($f['label']) ?>
            </option>
          <?php endforeach; ?>
        </optgroup>
      <?php endif; ?>
    </select>

    <span id="fileFilterMatchCount" title="<?= htmlspecialchars(__t('editor.filter_match_title')) ?>"></span>
  </div>

  <div class="file-bar-right">
    <button type="button" class="btn btn-primary" id="btnLoadSelectedFile" title="<?= htmlspecialchars(__t('converter.btn_load_file_title')) ?>">
      <?= htmlspecialchars(__t('converter.btn_load_file')) ?>
    </button>
    <button type="button" class="btn btn-dark" id="btnSaveAs" title="<?= htmlspecialchars(__t('converter.btn_save_as_title')) ?>">
      <?= htmlspecialchars(__t('converter.btn_save_as')) ?>
    </button>
    <button type="button" class="btn btn-ghost" id="btnValidateFileBar" title="<?= htmlspecialchars(__t('converter.btn_validate_structure_title')) ?>">
      <?= htmlspecialchars(__t('converter.btn_validate_structure')) ?>
    </button>
    <label class="btn btn-ghost" style="cursor:pointer" title="<?= htmlspecialchars(__t('converter.btn_load_disk_title')) ?>">
      <?= htmlspecialchars(__t('converter.btn_load_disk')) ?>
      <input type="file" id="fileBarUploadInput" accept=".xml,.json,.txt" style="display:none">
    </label>
    <button type="button" class="btn btn-ghost" id="btnReloadFile" title="<?= htmlspecialchars(__t('converter.btn_refresh_file_title')) ?>">
      <?= htmlspecialchars(__t('common.refresh')) ?>
    </button>

    <span class="file-badge" id="loadedFileBadge">questions/ —</span>
  </div>
</div>
