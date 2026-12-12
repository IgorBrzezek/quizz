/**
 * panel/js/convert_validator.js - Moduł walidacji strukturalnej baz pytań (JSON / XML / TXT)
 * Wersja 0.0.9 | NetStudio Sp. z o.o.
 */
(function(window) {
  'use strict';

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

  function validateJson(raw) {
    const issues = [];
    let totalQuestions = 0;
    let singleCount = 0;
    let multiCount = 0;

    let data;
    try {
      data = JSON.parse(raw);
    } catch (e) {
      return {
        format: 'JSON',
        ok: false,
        status: 'error',
        score: 0,
        totalQuestions: 0,
        singleCount: 0,
        multiCount: 0,
        errorsCount: 1,
        warningsCount: 0,
        issues: [{
          type: 'err',
          qNum: null,
          title: t('converter.v_json_syntax_title', null, 'Critical JSON syntax error'),
          detail: e.message
        }]
      };
    }

    let qList = [];
    let isObject = false;

    if (Array.isArray(data)) {
      qList = data;
      issues.push({
        type: 'info',
        qNum: null,
        title: t('converter.v_json_array_info_title', null, 'Simple JSON array format'),
        detail: t('converter.v_json_array_info_detail', null, 'Recommended object format: { short_name, full_name, version, date, questions: [...] }')
      });
    } else if (data && typeof data === 'object') {
      isObject = true;
      if (Array.isArray(data.questions)) {
        qList = data.questions;
      } else if (Array.isArray(data.pytania)) {
        qList = data.pytania;
      } else {
        issues.push({
          type: 'err',
          qNum: null,
          title: t('converter.v_json_no_questions_title', null, 'Missing questions array in JSON object'),
          detail: t('converter.v_json_no_questions_detail', null, 'JSON object must contain a "questions" or "pytania" array field.')
        });
      }

      // Sprawdzenie metadanych
      if (!data.short_name && !data.nazwa_skrocona) {
        issues.push({
          type: 'warn',
          qNum: null,
          title: t('converter.v_json_no_short_title', null, 'Missing question bank short name'),
          detail: t('converter.v_json_no_short_detail', null, 'Recommended field "short_name" (e.g. "LAB2", "POLICY") to identify module in quiz.')
        });
      }
      if (!data.full_name && !data.nazwa_pelna) {
        issues.push({
          type: 'info',
          qNum: null,
          title: t('converter.v_json_no_full_title', null, 'Missing full name'),
          detail: t('converter.v_json_no_full_detail', null, 'Recommended field "full_name" for clear description in the configurator.')
        });
      }
      if (!data.version && !data.wersja) {
        issues.push({
          type: 'info',
          qNum: null,
          title: t('converter.v_json_no_ver_title', null, 'Missing version number'),
          detail: t('converter.v_json_no_ver_detail', null, 'Default version will be set to "1.0.0".')
        });
      }
    } else {
      return {
        format: 'JSON',
        ok: false,
        status: 'error',
        score: 0,
        totalQuestions: 0,
        singleCount: 0,
        multiCount: 0,
        errorsCount: 1,
        warningsCount: 0,
        issues: [{
          type: 'err',
          qNum: null,
          title: t('converter.v_json_invalid_root_title', null, 'Invalid JSON root structure'),
          detail: t('converter.v_json_invalid_root_detail', null, 'Data must be a JSON object or array.')
        }]
      };
    }

    totalQuestions = qList.length;
    if (totalQuestions === 0) {
      issues.push({
        type: 'err',
        qNum: null,
        title: t('converter.v_json_empty_title', null, 'Question bank is empty'),
        detail: t('converter.v_json_empty_detail', null, 'No questions found in file.')
      });
    }

    const seenQuestions = new Set();
    const seenNumbers = new Set();

    qList.forEach((q, idx) => {
      const qTask = (q.task_number !== undefined && q.task_number !== null) ? q.task_number : ((q.numer_zadania !== undefined && q.numer_zadania !== null) ? q.numer_zadania : null);
      const qNum = (q.question_number !== undefined && q.question_number !== null) ? q.question_number : ((q.numer_pytania !== undefined && q.numer_pytania !== null) ? q.numer_pytania : (idx + 1));
      const numberKey = (qTask !== null) ? `${qTask}:${qNum}` : `${qNum}`;

      if (seenNumbers.has(numberKey)) {
        const qNumDisp = (qTask !== null) ? `${qNum} [${qTask}]` : qNum;
        issues.push({
          type: 'warn',
          qNum,
          title: t('converter.v_dup_qnum_title', { qNum: qNumDisp }, `Duplicate question number #${qNumDisp}`),
          detail: t('converter.v_dup_qnum_detail', { qNum: qNumDisp }, `Detected multiple questions with number ${qNumDisp}. Question numbering within a task should be unique.`)
        });
      } else {
        seenNumbers.add(numberKey);
      }

      const qText = (q.pytanie || q.question || '').trim();

      if (!qText) {
        issues.push({
          type: 'err',
          qNum,
          title: t('converter.v_missing_qtext_title', { qNum }, `Question #${qNum}: Missing question text`),
          detail: t('converter.v_missing_qtext_detail', null, 'The "question" (or "pytanie") field cannot be empty.')
        });
      } else {
        const textKey = qText.toLowerCase().replace(/\s+/g, ' ');
        if (seenQuestions.has(textKey)) {
          issues.push({
            type: 'warn',
            qNum,
            title: t('converter.v_dup_qtext_title', { qNum }, `Question #${qNum}: Duplicate question text`),
            detail: t('converter.v_dup_qtext_detail', null, 'Another question in this file has identical or nearly identical wording.')
          });
        } else {
          seenQuestions.add(textKey);
        }
      }

      const isOpen = q.type === 'open' || q.typ === 'open';
      if (isOpen) {
        const aText = (q.answer || q.odpowiedz || '').trim();
        if (!aText) {
          issues.push({
            type: 'warn',
            qNum,
            title: t('converter.v_open_no_ans_title', { qNum }, `Question #${qNum} [Open]: Missing model answer`),
            detail: t('converter.v_open_no_ans_detail', null, 'Providing a model answer in the "answer" field is recommended.')
          });
        }
        return;
      }

      const answers = q.answers || q.odpowiedzi || q.options;
      if (!Array.isArray(answers)) {
        issues.push({
          type: 'err',
          qNum,
          title: t('converter.v_no_answers_arr_title', { qNum }, `Question #${qNum}: Missing answers array`),
          detail: t('converter.v_no_answers_arr_detail', null, 'Field "answers" (or "odpowiedzi") must be an array of answer choices.')
        });
        return;
      }

      if (answers.length < 2) {
        issues.push({
          type: 'err',
          qNum,
          title: t('converter.v_too_few_ans_title', { qNum, count: answers.length }, `Question #${qNum}: Too few answers (${answers.length})`),
          detail: t('converter.v_too_few_ans_detail', null, 'Each quiz question must contain at least 2 answer choices (typically 4).')
        });
      } else if (answers.length > 8) {
        issues.push({
          type: 'warn',
          qNum,
          title: t('converter.v_many_ans_title', { qNum, count: answers.length }, `Question #${qNum}: Large number of answers (${answers.length})`),
          detail: t('converter.v_many_ans_detail', null, 'Recommended number of options in quiz UI is 2-6.')
        });
      }

      const seenAnswers = new Set();
      answers.forEach((ans, aIdx) => {
        const aText = (typeof ans === 'string' ? ans : String(ans || '')).trim();
        if (!aText) {
          issues.push({
            type: 'err',
            qNum,
            title: t('converter.v_empty_ans_title', { qNum, pos: aIdx + 1 }, `Question #${qNum}: Empty answer at position #${aIdx + 1}`),
            detail: t('converter.v_empty_ans_detail', null, 'All answer choices must have readable text content.')
          });
        } else {
          const aKey = aText.toLowerCase();
          if (seenAnswers.has(aKey)) {
            issues.push({
              type: 'warn',
              qNum,
              title: t('converter.v_dup_ans_title', { qNum, text: aText }, `Question #${qNum}: Duplicate answer choice "${aText}"`),
              detail: t('converter.v_dup_ans_detail', { text: aText }, `Choice "${aText}" appears multiple times in the answer list.`)
            });
          } else {
            seenAnswers.add(aKey);
          }
        }
      });

      const isMulti = q.type === 'multi' || q.typ === 'multi' || (Array.isArray(q.correct_answers) && q.correct_answers.length > 1) || (Array.isArray(q.poprawne_odpowiedzi) && q.poprawne_odpowiedzi.length > 1);
      if (isMulti) {
        multiCount++;
        const rawCorr = q.correct_answers ?? q.poprawne_odpowiedzi ?? q.correct_answer ?? q.poprawna_odpowiedz;
        if (!Array.isArray(rawCorr) || rawCorr.length === 0) {
          issues.push({
            type: 'err',
            qNum,
            title: t('converter.v_multi_no_corr_title', { qNum }, `Question #${qNum} [Multi]: Missing correct answers`),
            detail: t('converter.v_multi_no_corr_detail', null, 'Multiple-choice question must define "correct_answers" array with at least 1 index.')
          });
        } else {
          rawCorr.forEach(cIdx => {
            const numIdx = parseInt(cIdx, 10);
            if (isNaN(numIdx) || numIdx < 0 || numIdx >= answers.length) {
              issues.push({
                type: 'err',
                qNum,
                title: t('converter.v_multi_bad_idx_title', { qNum, idx: cIdx }, `Question #${qNum} [Multi]: Invalid correct answer index (${cIdx})`),
                detail: t('converter.v_multi_bad_idx_detail', { idx: cIdx, maxIdx: answers.length - 1 }, `Index ${cIdx} is outside available answers range (0 to ${answers.length - 1}).`)
              });
            }
          });
          if (rawCorr.length === answers.length && answers.length > 1) {
            issues.push({
              type: 'warn',
              qNum,
              title: t('converter.v_multi_all_corr_title', { qNum }, `Question #${qNum} [Multi]: All answers marked as correct`),
              detail: t('converter.v_multi_all_corr_detail', null, 'All answer options are marked as correct.')
            });
          }
        }
      } else {
        singleCount++;
        let rawCorr = q.correct_answer !== undefined ? q.correct_answer : q.poprawna_odpowiedz;
        if (Array.isArray(rawCorr)) {
          if (rawCorr.length === 1) {
            rawCorr = rawCorr[0];
          } else {
            issues.push({
              type: 'warn',
              qNum,
              title: t('converter.v_single_arr_warn_title', { qNum }, `Question #${qNum} [Single]: Array provided for single-choice question`),
              detail: t('converter.v_single_arr_warn_detail', { vals: rawCorr.join(', '), first: rawCorr[0] }, `Value [${rawCorr.join(', ')}] will be reduced to the first index (${rawCorr[0]}).`)
            });
            rawCorr = rawCorr[0];
          }
        }

        if (rawCorr === undefined || rawCorr === null) {
          issues.push({
            type: 'err',
            qNum,
            title: t('converter.v_single_no_corr_title', { qNum }, `Question #${qNum} [Single]: Missing correct answer`),
            detail: t('converter.v_single_no_corr_detail', null, 'Field "correct_answer" (or "poprawna_odpowiedz") with index (0 to N-1) is required.')
          });
        } else {
          const numIdx = parseInt(rawCorr, 10);
          if (isNaN(numIdx) || numIdx < 0 || numIdx >= answers.length) {
            issues.push({
              type: 'err',
              qNum,
              title: t('converter.v_single_bad_idx_title', { qNum, raw: rawCorr }, `Question #${qNum} [Single]: Correct answer index (${rawCorr}) out of range`),
              detail: t('converter.v_single_bad_idx_detail', { maxIdx: answers.length - 1 }, `Available index range for this question is 0 to ${answers.length - 1}.`)
            });
          }
        }
      }
    });

    const errCount = issues.filter(i => i.type === 'err').length;
    const warnCount = issues.filter(i => i.type === 'warn').length;

    let score = 100;
    if (errCount > 0) score -= Math.min(80, errCount * 15);
    if (warnCount > 0) score -= Math.min(20, warnCount * 4);
    if (totalQuestions === 0) score = 0;
    score = Math.max(0, Math.min(100, score));

    const status = errCount > 0 ? 'error' : (warnCount > 0 ? 'warning' : 'ok');

    return {
      format: 'JSON',
      ok: errCount === 0,
      status,
      score,
      totalQuestions,
      singleCount,
      multiCount,
      errorsCount: errCount,
      warningsCount: warnCount,
      issues
    };
  }

  function validateXml(raw) {
    const issues = [];
    let totalQuestions = 0;
    let singleCount = 0;
    let multiCount = 0;

    let xmlDoc;
    try {
      const parser = new DOMParser();
      xmlDoc = parser.parseFromString(raw, 'text/xml');
      const parseError = xmlDoc.querySelector('parsererror');
      if (parseError) {
        return {
          format: 'XML',
          ok: false,
          status: 'error',
          score: 0,
          totalQuestions: 0,
          singleCount: 0,
          multiCount: 0,
          errorsCount: 1,
          warningsCount: 0,
          issues: [{
            type: 'err',
            qNum: null,
            title: t('converter.v_xml_wellformed_title', null, 'XML structural error (Well-formedness)'),
            detail: parseError.textContent
          }]
        };
      }
    } catch (e) {
      return {
        format: 'XML',
        ok: false,
        status: 'error',
        score: 0,
        totalQuestions: 0,
        singleCount: 0,
        multiCount: 0,
        errorsCount: 1,
        warningsCount: 0,
        issues: [{
          type: 'err',
          qNum: null,
          title: t('converter.v_xml_exception_title', null, 'XML parser exception'),
          detail: e.message
        }]
      };
    }

    const rootTag = xmlDoc.documentElement ? xmlDoc.documentElement.nodeName.toLowerCase() : '';
    if (rootTag !== 'quiz') {
      issues.push({
        type: 'warn',
        qNum: null,
        title: t('converter.v_xml_root_title', { root: rootTag }, `Unexpected XML root element <${rootTag}>`),
        detail: t('converter.v_xml_root_detail', null, 'Standard Moodle XML export should have root element <quiz>.')
      });
    }

    const allQuestions = Array.from(xmlDoc.querySelectorAll('question'));
    const multichoiceQuestions = allQuestions.filter(q => q.getAttribute('type') === 'multichoice');
    const otherQuestions = allQuestions.filter(q => q.getAttribute('type') !== 'multichoice');

    if (otherQuestions.length > 0) {
      const types = Array.from(new Set(otherQuestions.map(q => q.getAttribute('type') || 'unknown')));
      issues.push({
        type: 'info',
        qNum: null,
        title: t('converter.v_xml_skipped_other_title', { count: otherQuestions.length }, `Skipped questions of other types (${otherQuestions.length})`),
        detail: t('converter.v_xml_skipped_other_detail', { types: types.join(', ') }, `Types: ${types.join(', ')}. Converter processes multichoice questions.`)
      });
    }

    totalQuestions = multichoiceQuestions.length;
    if (totalQuestions === 0) {
      issues.push({
        type: 'err',
        qNum: null,
        title: t('converter.v_xml_no_mc_title', null, 'No multichoice questions in XML'),
        detail: t('converter.v_xml_no_mc_detail', null, 'No <question type="multichoice"> tag found in the XML document.')
      });
    }

    multichoiceQuestions.forEach((q, idx) => {
      const qNum = idx + 1;
      const qTextNode = q.querySelector('questiontext text');
      const qText = qTextNode ? qTextNode.textContent.trim() : '';

      if (!qText) {
        issues.push({
          type: 'err',
          qNum,
          title: t('converter.v_xml_missing_qtext_title', { qNum }, `XML Question #${qNum}: Missing question text`),
          detail: t('converter.v_xml_missing_qtext_detail', null, 'Missing <questiontext><text> tag or its content is empty.')
        });
      }

      // Sprawdzenie obrazów
      if (window.ConvertEngine && window.ConvertEngine.questionContainsImages(q)) {
        issues.push({
          type: 'warn',
          qNum,
          title: t('converter.v_xml_has_img_title', { qNum }, `XML Question #${qNum}: Contains embedded image / graphic`),
          detail: t('converter.v_xml_has_img_detail', null, 'Detected <file>, <img>, or base64 element. Text-only import confirmation required.')
        });
      }

      const singleTag = q.querySelector('single');
      const isSingle = singleTag ? (singleTag.textContent.trim().toLowerCase() === 'true') : true;
      if (isSingle) singleCount++; else multiCount++;

      const ansNodes = Array.from(q.querySelectorAll('answer'));
      if (ansNodes.length < 2) {
        issues.push({
          type: 'err',
          qNum,
          title: t('converter.v_xml_few_ans_title', { qNum, count: ansNodes.length }, `XML Question #${qNum}: Too few answers (${ansNodes.length})`),
          detail: t('converter.v_xml_few_ans_detail', null, 'Moodle XML question must have at least 2 <answer> elements.')
        });
      }

      let has100Fraction = false;
      let positiveFractionsSum = 0;

      ansNodes.forEach((aNode, aIdx) => {
        const frac = parseFloat(aNode.getAttribute('fraction') || '0');
        const aTextNode = aNode.querySelector('text');
        const aText = aTextNode ? aTextNode.textContent.trim() : '';

        if (!aText) {
          issues.push({
            type: 'warn',
            qNum,
            title: t('converter.v_xml_empty_ans_title', { qNum, pos: aIdx + 1 }, `XML Question #${qNum}: Empty answer text #${aIdx + 1}`),
            detail: t('converter.v_xml_empty_ans_detail', null, 'The <answer> element has an empty text node.')
          });
        }

        if (frac === 100) has100Fraction = true;
        if (frac > 0) positiveFractionsSum += frac;
      });

      if (isSingle) {
        if (!has100Fraction) {
          issues.push({
            type: 'err',
            qNum,
            title: t('converter.v_xml_single_100_title', { qNum }, `XML Question #${qNum} [Single]: Missing answer with fraction="100"`),
            detail: t('converter.v_xml_single_100_detail', null, 'For single-choice questions, the correct answer must have weight 100%.')
          });
        }
      } else {
        if (Math.abs(positiveFractionsSum - 100) > 1.0) {
          issues.push({
            type: 'warn',
            qNum,
            title: t('converter.v_xml_multi_sum_title', { qNum, sum: positiveFractionsSum.toFixed(1) }, `XML Question #${qNum} [Multi]: Positive weights sum is ${positiveFractionsSum.toFixed(1)}% (expected 100%)`),
            detail: t('converter.v_xml_multi_sum_detail', null, 'Balancing Moodle scores so positive fractions sum to 100% is recommended.')
          });
        }
      }
    });

    const errCount = issues.filter(i => i.type === 'err').length;
    const warnCount = issues.filter(i => i.type === 'warn').length;

    let score = 100;
    if (errCount > 0) score -= Math.min(80, errCount * 15);
    if (warnCount > 0) score -= Math.min(20, warnCount * 4);
    if (totalQuestions === 0) score = 0;
    score = Math.max(0, Math.min(100, score));

    return {
      format: 'XML',
      ok: errCount === 0,
      status: errCount > 0 ? 'error' : (warnCount > 0 ? 'warning' : 'ok'),
      score,
      totalQuestions,
      singleCount,
      multiCount,
      errorsCount: errCount,
      warningsCount: warnCount,
      issues
    };
  }

  function validateTxt(raw) {
    const issues = [];
    const allLines = raw.split(/\r?\n/);
    let hasHeaderMeta = false;

    // Sprawdzenie obecności nagłówka z komentarzami #
    for (const l of allLines) {
      const tr = l.trim();
      if (!tr) continue;
      if (!tr.startsWith('#')) break;
      hasHeaderMeta = true;
    }

    if (!hasHeaderMeta) {
      issues.push({
        type: 'info',
        qNum: null,
        title: t('converter.v_txt_no_meta_title', null, 'Missing # metadata comment header'),
        detail: t('converter.v_txt_no_meta_detail', null, 'Recommended header standard at top of TXT file: # Short name: ..., # Full name: ..., # Version: ..., # Date: ...')
      });
    }

    // Podział na bloki z odfiltrowaniem bloków będących wyłącznie komentarzami
    const rawBlocks = raw.trim().split(/\n\s*\n/).filter(Boolean);
    const blocks = rawBlocks.filter(b => {
      const nonCommentLines = b.split(/\r?\n/).map(l => l.trim()).filter(l => l && !l.startsWith('#'));
      return nonCommentLines.length > 0;
    });

    const totalQuestions = blocks.length;

    if (totalQuestions === 0) {
      return {
        format: 'TXT',
        ok: false,
        status: 'error',
        score: 0,
        totalQuestions: 0,
        singleCount: 0,
        multiCount: 0,
        errorsCount: 1,
        warningsCount: 0,
        issues: [{
          type: 'err',
          qNum: null,
          title: t('converter.v_txt_empty_title', null, 'Empty TXT document'),
          detail: t('converter.v_txt_empty_detail', null, 'No question blocks separated by blank lines.')
        }]
      };
    }

    let singleCount = 0;
    let multiCount = 0;
    const seenNumbers = new Set();

    blocks.forEach((block, idx) => {
      const lines = block.split(/\r?\n/).map(l => l.trim()).filter(l => l && !l.startsWith('#'));
      if (!lines.length) return;

      let taskNum = 1;
      let qNum = idx + 1;
      let lineIdx = 0;

      const mTask = lines[lineIdx].match(/^\[(?:(?:zadanie|task)\s*)?(\d+)\]$/i);
      if (mTask) {
        taskNum = parseInt(mTask[1], 10);
        lineIdx++;
      }

      if (lineIdx >= lines.length) {
        issues.push({
          type: 'err',
          qNum,
          title: t('converter.v_txt_header_only_title', { qNum }, `TXT Block #${qNum}: Contains only task header without question`),
          detail: t('converter.v_txt_header_only_detail', null, 'Add question text and answers below the [number] header.')
        });
        return;
      }

      const qLine = lines[lineIdx];
      lineIdx++;

      if (qLine.startsWith('(')) {
        const mQ = qLine.match(/^\((\d+)\)\s*(.*)$/);
        if (mQ) {
          qNum = parseInt(mQ[1], 10);
        }
      }

      const numberKey = `${taskNum}:${qNum}`;
      if (seenNumbers.has(numberKey)) {
        issues.push({
          type: 'warn',
          qNum,
          title: t('converter.v_txt_dup_num_title', { taskNum, qNum }, `Task [${taskNum}], question (${qNum}): duplicate number`),
          detail: t('converter.v_txt_dup_num_detail', { taskNum, qNum }, `Detected multiple questions assigned to task [${taskNum}], number (${qNum}).`)
        });
      } else {
        seenNumbers.add(numberKey);
      }

      if (!qLine) {
        issues.push({
          type: 'err',
          qNum,
          title: t('converter.v_txt_empty_q_title', { qNum }, `TXT Question #${qNum}: Empty question text`),
          detail: t('converter.v_txt_empty_q_detail', null, 'The question line contains no text.')
        });
      }

      const ansLines = lines.slice(lineIdx);
      if (ansLines.length < 2) {
        issues.push({
          type: 'err',
          qNum,
          title: t('converter.v_txt_few_ans_title', { qNum, count: ansLines.length }, `TXT Question #${qNum}: Too few answer options (${ansLines.length})`),
          detail: t('converter.v_txt_few_ans_detail', null, 'Each question block in a TXT file must contain at least 2 answer choices.')
        });
      }

      let starCount = 0;
      ansLines.forEach(a => {
        if (a.startsWith('*') || /^\(\*\)/.test(a) || /^\[x\]/i.test(a) || /^\(\+\)/.test(a)) {
          starCount++;
        }
      });

      if (starCount > 1) {
        multiCount++;
      } else if (starCount === 1) {
        singleCount++;
      } else {
        singleCount++;
      }
    });

    const errCount = issues.filter(i => i.type === 'err').length;
    const warnCount = issues.filter(i => i.type === 'warn').length;

    let score = 100;
    if (errCount > 0) score -= Math.min(80, errCount * 15);
    if (warnCount > 0) score -= Math.min(20, warnCount * 4);
    if (totalQuestions === 0) score = 0;
    score = Math.max(0, Math.min(100, score));

    return {
      format: 'TXT',
      ok: errCount === 0,
      status: errCount > 0 ? 'error' : (warnCount > 0 ? 'warning' : 'ok'),
      score,
      totalQuestions,
      singleCount,
      multiCount,
      errorsCount: errCount,
      warningsCount: warnCount,
      issues
    };
  }

  function detectFormat(text) {
    const trimmed = (text || '').trim();
    if (trimmed.startsWith('<') && trimmed.includes('<question')) return 'xml';
    if (trimmed.startsWith('{') || trimmed.startsWith('[')) return 'json';
    return 'txt';
  }

  function validateAuto(text, formatHint = null) {
    const fmt = (formatHint || detectFormat(text)).toLowerCase();
    if (fmt === 'xml') return validateXml(text);
    if (fmt === 'json') return validateJson(text);
    return validateTxt(text);
  }

  window.ConvertValidator = {
    validateJson,
    validateXml,
    validateTxt,
    validateAuto,
    detectFormat
  };
})(window);
