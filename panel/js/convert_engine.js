/**
 * panel/js/convert_engine.js - Silnik konwersji XML Moodle / JSON / TXT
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

  function cleanHtml(html) {
    if (!html) return '';
    try {
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const text = doc.body.textContent || '';
      return text.replace(/\s+/g, ' ').trim();
    } catch (e) {
      return (html || '').replace(/<[^>]+>/g, '').trim();
    }
  }

  function escapeXml(unsafe) {
    return (unsafe || '').replace(/[<>&'"]/g, c => {
      switch (c) {
        case '<': return '&lt;';
        case '>': return '&gt;';
        case '&': return '&amp;';
        case '\'': return '&apos;';
        case '"': return '&quot;';
        default: return c;
      }
    });
  }

  function escapeCdata(text) {
    return (text || '').replace(/\]\]>/g, ']]]]><![CDATA[>');
  }

  function questionContainsImages(qNode) {
    if (!qNode) return false;
    const files = qNode.querySelectorAll('file');
    if (files.length > 0) return true;

    const xmlStr = qNode.outerHTML || '';
    if (/<img\b[^>]*>/i.test(xmlStr)) return true;
    if (/data:image\//i.test(xmlStr)) return true;
    if (/@@PLUGINFILE@@/i.test(xmlStr)) return true;
    if (/<image\b[^>]*>/i.test(xmlStr)) return true;
    if (/<image_base64\b[^>]*>/i.test(xmlStr)) return true;

    return false;
  }

  function getModes() {
    return {
      'xml2json': {
        from: 'xml',
        to: 'json',
        titleInput: t('converter.mode_xml2json_title_in', null, 'Input data: Moodle XML Multichoice'),
        titleOutput: t('converter.mode_xml2json_title_out', null, 'Conversion result: JSON format'),
        placeholderInput: t('converter.mode_xml2json_ph_in', null, 'Paste Moodle XML export code (<quiz>...) or load a .xml file from disk...'),
        placeholderOutput: t('converter.mode_xml2json_ph_out', null, 'Converted JSON questions will appear here...'),
        defaultFile: 'moodle_converted_questions.json',
        badge: 'XML ➔ JSON',
        desc: t('converter.mode_banner_xml2json', null, 'Converts Moodle XML Multichoice export to JSON format preserving single and multiple choice questions.')
      },
      'xml2txt': {
        from: 'xml',
        to: 'txt',
        titleInput: t('converter.mode_xml2json_title_in', null, 'Input data: Moodle XML Multichoice'),
        titleOutput: t('converter.mode_xml2txt_title_out', null, 'Conversion result: Quiz TXT text format'),
        placeholderInput: t('converter.mode_xml2json_ph_in', null, 'Paste Moodle XML export code (<quiz>...) or load a .xml file from disk...'),
        placeholderOutput: t('converter.mode_xml2txt_ph_out', null, 'Converted TXT file ([1]\n(1)Question\n*Answer...) will appear here...'),
        defaultFile: 'moodle_converted_questions.txt',
        badge: 'XML ➔ TXT',
        desc: t('converter.mode_banner_xml2txt', null, 'Converts Moodle XML Multichoice export to lightweight TXT question bank format.')
      },
      'json2xml': {
        from: 'json',
        to: 'xml',
        titleInput: t('converter.mode_json2xml_title_in', null, 'Input data: JSON format (*.json)'),
        titleOutput: t('converter.mode_json2xml_title_out', null, 'Conversion result: Moodle XML Multichoice'),
        placeholderInput: t('converter.mode_json2xml_ph_in', null, 'Paste quiz questions JSON content ([{ ... }] or { questions: [...] })...'),
        placeholderOutput: t('converter.mode_json2xml_ph_out', null, 'Moodle XML Multichoice output code will appear here...'),
        defaultFile: 'moodle_export_questions.xml',
        badge: 'JSON ➔ XML',
        desc: t('converter.mode_banner_json2xml', null, 'Exports JSON questions to Moodle XML format with balanced scoring rules.')
      },
      'json2txt': {
        from: 'json',
        to: 'txt',
        titleInput: t('converter.mode_json2xml_title_in', null, 'Input data: JSON format (*.json)'),
        titleOutput: t('converter.mode_xml2txt_title_out', null, 'Conversion result: Quiz TXT text format'),
        placeholderInput: t('converter.mode_json2xml_ph_in', null, 'Paste quiz questions JSON content ([{ ... }] or { questions: [...] })...'),
        placeholderOutput: t('converter.mode_xml2txt_ph_out', null, 'Converted TXT file ([1]\n(1)Question\n*Answer...) will appear here...'),
        defaultFile: 'converted_questions.txt',
        badge: 'JSON ➔ TXT',
        desc: t('converter.mode_banner_json2txt', null, 'Converts JSON question database to standardized TXT format.')
      },
      'txt2json': {
        from: 'txt',
        to: 'json',
        titleInput: t('converter.mode_txt2json_title_in', null, 'Input data: TXT text format (*.txt)'),
        titleOutput: t('converter.mode_xml2json_title_out', null, 'Conversion result: JSON format'),
        placeholderInput: t('converter.mode_txt2json_ph_in', null, 'Paste TXT questions (e.g. [1]\n(1)Question\n*Correct\nWrong...) or load a .txt file...'),
        placeholderOutput: t('converter.mode_txt2json_ph_out', null, 'JSON file ready for use in the quiz and question editor will appear here...'),
        defaultFile: 'txt_converted_questions.json',
        badge: 'TXT ➔ JSON',
        desc: t('converter.mode_banner_txt2json', null, 'Parses standardized TXT question files into structured JSON format.')
      },
      'txt2xml': {
        from: 'txt',
        to: 'xml',
        titleInput: t('converter.mode_txt2json_title_in', null, 'Input data: TXT text format (*.txt)'),
        titleOutput: t('converter.mode_json2xml_title_out', null, 'Conversion result: Moodle XML Multichoice'),
        placeholderInput: t('converter.mode_txt2json_ph_in', null, 'Paste TXT questions (e.g. [1]\n(1)Question\n*Correct\nWrong...) or load a .txt file...'),
        placeholderOutput: t('converter.mode_json2xml_ph_out', null, 'Moodle XML Multichoice output code will appear here...'),
        defaultFile: 'txt_export_moodle.xml',
        badge: 'TXT ➔ XML',
        desc: t('converter.mode_banner_txt2xml', null, 'Converts TXT questions directly into Moodle XML import package.')
      }
    };
  }

  const SAMPLE_MOODLE_XML = `<?xml version="1.0" encoding="UTF-8"?>
<quiz>
  <question type="category">
    <category>
      <text>$course$/top/Cryptography</text>
    </category>
  </question>

  <!-- Question 1: Single choice (single=true) -->
  <question type="multichoice">
    <name>
      <text>Question 1: AES standard</text>
    </name>
    <questiontext format="html">
      <text><![CDATA[<p>What is the standard block size in the AES algorithm regardless of key size?</p>]]></text>
    </questiontext>
    <single>true</single>
    <shuffleanswers>true</shuffleanswers>
    <answernumbering>abc</answernumbering>
    <answer fraction="100" format="html">
      <text><![CDATA[<p>128 bits</p>]]></text>
    </answer>
    <answer fraction="0" format="html">
      <text><![CDATA[<p>64 bits</p>]]></text>
    </answer>
    <answer fraction="0" format="html">
      <text><![CDATA[<p>256 bits</p>]]></text>
    </answer>
    <answer fraction="0" format="html">
      <text><![CDATA[<p>512 bits</p>]]></text>
    </answer>
  </question>

  <!-- Question 2: Multiple choice (single=false) -->
  <question type="multichoice">
    <name>
      <text>Question 2: Asymmetric algorithms</text>
    </name>
    <questiontext format="html">
      <text><![CDATA[<p>Select asymmetric (public-key) cryptography algorithms:</p>]]></text>
    </questiontext>
    <single>false</single>
    <shuffleanswers>true</shuffleanswers>
    <answernumbering>abc</answernumbering>
    <answer fraction="50" format="html">
      <text><![CDATA[<p>RSA</p>]]></text>
    </answer>
    <answer fraction="50" format="html">
      <text><![CDATA[<p>ECC (Elliptic Curve / ECDSA)</p>]]></text>
    </answer>
    <answer fraction="-50" format="html">
      <text><![CDATA[<p>AES-256</p>]]></text>
    </answer>
    <answer fraction="-50" format="html">
      <text><![CDATA[<p>ChaCha20</p>]]></text>
    </answer>
  </question>

  <!-- Question 3: Single choice -->
  <question type="multichoice">
    <name>
      <text>Question 3: Hash function</text>
    </name>
    <questiontext format="html">
      <text><![CDATA[<p>What characterizes a cryptographic hash function?</p>]]></text>
    </questiontext>
    <single>true</single>
    <shuffleanswers>true</shuffleanswers>
    <answernumbering>abc</answernumbering>
    <answer fraction="100"><text>One-wayness and collision resistance</text></answer>
    <answer fraction="0"><text>Reversibility (decrypting the digest back to input)</text></answer>
    <answer fraction="0"><text>Variable digest length for the same algorithm</text></answer>
    <answer fraction="0"><text>Requirement of a shared symmetric secret key</text></answer>
  </question>
</quiz>`;

  const SAMPLE_MOODLE_XML_WITH_IMAGE = `<?xml version="1.0" encoding="UTF-8"?>
<quiz>
  <question type="multichoice">
    <name><text>Question with diagram</text></name>
    <questiontext format="html">
      <text><![CDATA[<p>What does the block diagram below show?</p><p><img src="@@PLUGINFILE@@/feistel.png" alt="Feistel network"></p>]]></text>
      <file name="feistel.png" path="/" encoding="base64">iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==</file>
    </questiontext>
    <single>true</single>
    <answer fraction="100"><text>Feistel cipher round (DES)</text></answer>
    <answer fraction="0"><text>AES MixColumns operation</text></answer>
  </question>
  <question type="multichoice">
    <name><text>Text-only question</text></name>
    <questiontext format="html"><text><![CDATA[<p>What is the output length of SHA-256 in bits?</p>]]></text></questiontext>
    <single>true</single>
    <answer fraction="100"><text>256 bits</text></answer>
    <answer fraction="0"><text>128 bits</text></answer>
  </question>
</quiz>`;

  const SAMPLE_JSON_INPUT = JSON.stringify({
    "short_name": "LAB2",
    "full_name": "Lab 2 - Cryptography Fundamentals",
    "version": "1.0.0",
    "date": new Date().toISOString().slice(0, 10),
    "questions": [
      {
        "task_number": 1,
        "question_number": 1,
        "type": "single",
        "question": "What is the standard block size in the AES algorithm regardless of key size?",
        "answers": [
          "128 bits",
          "64 bits",
          "256 bits",
          "512 bits"
        ],
        "correct_answer": 0
      },
      {
        "task_number": 1,
        "question_number": 2,
        "type": "multi",
        "question": "Select asymmetric (public-key) cryptography algorithms:",
        "answers": [
          "RSA",
          "ECC (Elliptic Curve / ECDSA)",
          "AES-256",
          "ChaCha20"
        ],
        "correct_answers": [0, 1],
        "correct_answer": [0, 1]
      }
    ]
  }, null, 2);

  const SAMPLE_TXT_INPUT = `# Short name: LAB2
# Full name: Lab 2 - Cryptography Fundamentals
# Version: 1.0.0
# Date: 2026-11-24

[1]
(1)What is the standard block size in the AES algorithm regardless of key size?
*128 bits
64 bits
256 bits
512 bits

[1]
(2)Select asymmetric (public-key) cryptography algorithms:
*RSA
*ECC (Elliptic Curve / ECDSA)
AES-256
ChaCha20

[1]
(3)What does Kerckhoffs's principle state in cryptography?
*A cryptosystem should be secure even if everything about the system, except the key, is public knowledge.
The encryption algorithm itself must remain strictly secret.
The key length must equal the message length.
Ciphertext must never contain repeating characters.`;

  // Parsery
  function parseXmlQuestions(raw, forceSkipImages = false, allowSkipImages = false) {
    const parser = new DOMParser();
    const xmlDoc = parser.parseFromString(raw, 'text/xml');
    const parseError = xmlDoc.querySelector('parsererror');
    if (parseError) {
      throw new Error(t('converter.err_xml_parse', { error: parseError.textContent }, `XML Error: ${parseError.textContent}`));
    }

    const qNodes = Array.from(xmlDoc.querySelectorAll('question')).filter(q => q.getAttribute('type') === 'multichoice');
    if (!qNodes.length) {
      throw new Error(t('converter.err_xml_no_multichoice', null, 'No multichoice questions found in the provided XML.'));
    }

    const questionsWithImages = [];
    const questionsWithoutImages = [];

    qNodes.forEach(q => {
      if (questionContainsImages(q)) {
        questionsWithImages.push(q);
      } else {
        questionsWithoutImages.push(q);
      }
    });

    if (questionsWithImages.length > 0 && !forceSkipImages && !allowSkipImages) {
      return {
        hasImages: true,
        imgCount: questionsWithImages.length,
        totalCount: qNodes.length,
        textOnlyCount: questionsWithoutImages.length,
        questions: []
      };
    }

    const nodesToProcess = (forceSkipImages || allowSkipImages) ? questionsWithoutImages : qNodes;
    const resultQuestions = [];

    nodesToProcess.forEach((q, idx) => {
      const qTextNode = q.querySelector('questiontext text');
      const rawQText = qTextNode ? qTextNode.textContent : (q.querySelector('name text')?.textContent || `Question ${idx + 1}`);
      const cleanQText = cleanHtml(rawQText);

      const singleTag = q.querySelector('single');
      const isSingle = singleTag ? (singleTag.textContent.trim().toLowerCase() === 'true') : true;

      const ansNodes = Array.from(q.querySelectorAll('answer'));
      const options = [];
      const correctIndices = [];
      let bestSingleIdx = 0;
      let maxFraction = -9999;

      ansNodes.forEach((aNode, aIdx) => {
        const aTextNode = aNode.querySelector('text');
        const cleanAText = cleanHtml(aTextNode ? aTextNode.textContent : `Option ${aIdx + 1}`);
        options.push(cleanAText);

        const frac = parseFloat(aNode.getAttribute('fraction') || '0');
        if (frac > 0) {
          correctIndices.push(aIdx);
        }
        if (frac > maxFraction) {
          maxFraction = frac;
          bestSingleIdx = aIdx;
        }
      });

      if (isSingle) {
        resultQuestions.push({
          numer_zadania: 1,
          numer_pytania: idx + 1,
          typ: "single",
          type: "single",
          pytanie: cleanQText,
          odpowiedzi: options.length ? options : ["Option A", "Option B"],
          poprawna_odpowiedz: bestSingleIdx,
          poprawne_odpowiedzi: [bestSingleIdx]
        });
      } else {
        const finalCorrect = correctIndices.length ? correctIndices : [bestSingleIdx];
        resultQuestions.push({
          numer_zadania: 1,
          numer_pytania: idx + 1,
          typ: "multi",
          type: "multi",
          pytanie: cleanQText,
          odpowiedzi: options.length ? options : ["Option A", "Option B", "Option C", "Option D"],
          poprawne_odpowiedzi: finalCorrect,
          poprawna_odpowiedz: finalCorrect
        });
      }
    });

    return {
      hasImages: false,
      questions: resultQuestions,
      skippedImages: questionsWithImages.length
    };
  }

  function parseJsonQuestions(raw) {
    const data = JSON.parse(raw);
    let rawList = [];
    let meta = {};

    if (Array.isArray(data)) {
      rawList = data;
    } else if (data && typeof data === 'object') {
      if (Array.isArray(data.questions)) rawList = data.questions;
      else if (Array.isArray(data.pytania)) rawList = data.pytania;
      const rawLvl = data.level !== undefined ? data.level : data.poziom;
      let lvlStr = '3.0';
      if (rawLvl !== undefined && rawLvl !== null && String(rawLvl).trim() !== '') {
        const numLvl = Number(String(rawLvl).trim().replace(',', '.'));
        if (Number.isFinite(numLvl) && numLvl >= 0) lvlStr = numLvl.toFixed(1);
      }
      const rawSrc = String(data.source !== undefined ? data.source : (data.zrodlo || '')).trim().toLowerCase();
      const srcStr = ['lectures', 'lecture', 'wyklady', 'wyklad', 'w', 'l'].includes(rawSrc) ? 'lectures' : 'exercises';
      meta = {
        short_name: data.short_name || data.shortName || data.nazwa_skrocona || '',
        full_name: data.full_name || data.fullName || data.nazwa_pelna || '',
        version: data.version || data.wersja || '1.0.0',
        date: data.date || data.data || new Date().toISOString().slice(0, 10),
        level: lvlStr,
        source: srcStr,
        nazwa_skrocona: data.short_name || data.shortName || data.nazwa_skrocona || '',
        nazwa_pelna: data.full_name || data.fullName || data.nazwa_pelna || '',
        wersja: data.version || data.wersja || '1.0.0',
        data: data.date || data.data || new Date().toISOString().slice(0, 10)
      };
    }

    if (!Array.isArray(rawList) || !rawList.length) {
      throw new Error(t('converter.err_json_no_array', null, 'Main JSON structure must contain a questions array ([...] or { questions: [...] }).'));
    }

    const questions = rawList.map((item, idx) => {
      const isMulti = item.type === 'multi' || item.typ === 'multi' || (Array.isArray(item.correct_answers) && item.correct_answers.length > 1) || (Array.isArray(item.poprawne_odpowiedzi) && item.poprawne_odpowiedzi.length > 1) || (Array.isArray(item.correct_answer) && item.correct_answer.length > 1) || (Array.isArray(item.poprawna_odpowiedz) && item.poprawna_odpowiedz.length > 1);
      const rawCorrect = Array.isArray(item.correct_answers) ? item.correct_answers : (Array.isArray(item.poprawne_odpowiedzi) ? item.poprawne_odpowiedzi : (Array.isArray(item.correct_answer) ? item.correct_answer : (Array.isArray(item.poprawna_odpowiedz) ? item.poprawna_odpowiedz : [(item.correct_answer != null ? parseInt(item.correct_answer, 10) : (item.poprawna_odpowiedz != null ? parseInt(item.poprawna_odpowiedz, 10) : 0))])));
      const correctIndices = rawCorrect.map(Number);
      const options = Array.isArray(item.answers) ? [...item.answers] : (Array.isArray(item.odpowiedzi) ? [...item.odpowiedzi] : (Array.isArray(item.options) ? [...item.options] : ['Option A', 'Option B']));

      const taskNum = item.task_number || item.taskNumber || item.numer_zadania || 1;
      const qNum = item.question_number || item.questionNumber || item.numer_pytania || (idx + 1);
      const qText = item.question || item.pytanie || `Question ${idx + 1}`;

      return {
        task_number: taskNum,
        question_number: qNum,
        numer_zadania: taskNum,
        numer_pytania: qNum,
        type: isMulti ? 'multi' : 'single',
        typ: isMulti ? 'multi' : 'single',
        question: qText,
        pytanie: qText,
        answers: options,
        odpowiedzi: options,
        correct_answer: isMulti ? correctIndices : (correctIndices[0] ?? 0),
        poprawna_odpowiedz: isMulti ? correctIndices : (correctIndices[0] ?? 0),
        correct_answers: correctIndices,
        poprawne_odpowiedzi: correctIndices
      };
    });

    return { questions, meta };
  }

  function parseTxtQuestions(raw) {
    const allLines = raw.split(/\r?\n/);
    const meta = {
      short_name: '',
      full_name: '',
      version: '1.0.0',
      date: new Date().toISOString().slice(0, 10),
      nazwa_skrocona: '',
      nazwa_pelna: '',
      wersja: '1.0.0',
      data: new Date().toISOString().slice(0, 10)
    };

    // Odczyt metadanych z komentarzy # na początku pliku
    for (const l of allLines) {
      const tr = l.trim();
      if (!tr) continue;
      if (!tr.startsWith('#')) break;
      const b = tr.replace(/^#+\s*/, '');
      if (/^(?:short[\s_]*name|nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i.test(b)) {
        const val = b.match(/^(?:short[\s_]*name|nazwa\s*skr[oó]cona|skr[oó]t)\s*[:=]\s*(.+)$/i)[1].trim();
        meta.short_name = val;
        meta.nazwa_skrocona = val;
      } else if (/^(?:full[\s_]*name|nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i.test(b)) {
        const val = b.match(/^(?:full[\s_]*name|nazwa\s*pe[łl]na|nazwa|title)\s*[:=]\s*(.+)$/i)[1].trim();
        meta.full_name = val;
        meta.nazwa_pelna = val;
      } else if (/^(?:version|wersja)\s*[:=]\s*(.+)$/i.test(b)) {
        const val = b.match(/^(?:version|wersja)\s*[:=]\s*(.+)$/i)[1].trim();
        meta.version = val;
        meta.wersja = val;
      } else if (/^(?:date|data)\s*[:=]\s*(.+)$/i.test(b)) {
        const val = b.match(/^(?:date|data)\s*[:=]\s*(.+)$/i)[1].trim();
        meta.date = val;
        meta.data = val;
      }
    }

    // Podział na bloki z pominięciem bloków będących wyłącznie komentarzami
    const rawBlocks = raw.trim().split(/\n\s*\n/).filter(Boolean);
    const blocks = rawBlocks.filter(b => {
      const nonCommentLines = b.split(/\r?\n/).map(l => l.trim()).filter(l => l && !l.startsWith('#'));
      return nonCommentLines.length > 0;
    });

    const questions = [];

    blocks.forEach((block, idx) => {
      const lines = block.split(/\r?\n/).map(l => l.trim()).filter(l => l && !l.startsWith('#'));
      if (!lines.length) return;

      let taskNum = 1;
      let qNum = idx + 1;
      let qText = '';
      let rawAnswers = [];

      let lineIdx = 0;
      const mTask = lines[lineIdx].match(/^\[(?:zadanie\s*)?(\d+)\]$/i);
      if (mTask) {
        taskNum = parseInt(mTask[1], 10);
        lineIdx++;
      }

      if (lineIdx < lines.length) {
        const mQ = lines[lineIdx].match(/^\((\d+)\)\s*(.*)$/) || lines[lineIdx].match(/^(\d+)[\.\)]\s*(.*)$/);
        if (mQ) {
          qNum = parseInt(mQ[1], 10);
          qText = mQ[2].trim();
        } else {
          qText = lines[lineIdx];
        }
        lineIdx++;
      }

      rawAnswers = lines.slice(lineIdx);
      if (!rawAnswers.length) {
        rawAnswers = ['*Option A', 'Option B', 'Option C', 'Option D'];
      }

      const options = [];
      const correctIndices = [];

      rawAnswers.forEach((ans, aIdx) => {
        let isCorrect = false;
        let cleanAns = ans;

        if (cleanAns.startsWith('*')) {
          isCorrect = true;
          cleanAns = cleanAns.substring(1).trim();
        } else if (/^\(\*\)/.test(cleanAns)) {
          isCorrect = true;
          cleanAns = cleanAns.replace(/^\(\*\)\s*/, '').trim();
        } else if (/^\[x\]/i.test(cleanAns)) {
          isCorrect = true;
          cleanAns = cleanAns.replace(/^\[x\]\s*/i, '').trim();
        } else if (/^\(\+\)/.test(cleanAns)) {
          isCorrect = true;
          cleanAns = cleanAns.replace(/^\(\+\)\s*/, '').trim();
        }

        cleanAns = cleanAns.replace(/^[A-Ha-h][\.\)]\s+/, '').trim();
        options.push(cleanAns || `Option ${aIdx + 1}`);
        if (isCorrect) correctIndices.push(aIdx);
      });

      let isMulti = false;
      let finalCorrectIndices = [];
      let finalCorrectSingle = 0;

      if (correctIndices.length > 1) {
        isMulti = true;
        finalCorrectIndices = correctIndices;
        finalCorrectSingle = correctIndices[0];
      } else if (correctIndices.length === 1) {
        isMulti = false;
        finalCorrectSingle = correctIndices[0];
        finalCorrectIndices = [correctIndices[0]];
      } else {
        // Fallback dla starych plików bez gwiazdki: pierwsza odpowiedź poprawna
        isMulti = false;
        finalCorrectSingle = 0;
        finalCorrectIndices = [0];
      }

      questions.push({
        numer_zadania: taskNum,
        numer_pytania: qNum,
        typ: isMulti ? 'multi' : 'single',
        type: isMulti ? 'multi' : 'single',
        pytanie: qText || `Question ${qNum}`,
        odpowiedzi: options,
        poprawna_odpowiedz: isMulti ? finalCorrectIndices : finalCorrectSingle,
        poprawne_odpowiedzi: isMulti ? finalCorrectIndices : [finalCorrectSingle]
      });
    });

    questions.meta = meta;
    return questions;
  }

  // Generatory
  function generateXml(questions) {
    let xml = '<?xml version="1.0" encoding="UTF-8"?>\n<quiz>\n';

    questions.forEach((q, idx) => {
      const qNum = idx + 1;
      const qText = q.pytanie || q.question || `Question ${qNum}`;
      const options = q.odpowiedzi || q.options || [];
      const isMulti = q.typ === 'multi' || q.type === 'multi' || (Array.isArray(q.poprawne_odpowiedzi) && q.poprawne_odpowiedzi.length > 1);

      xml += `  <!-- Question ${qNum} (${isMulti ? 'Multi' : 'Single'}) -->\n`;
      xml += `  <question type="multichoice">\n`;
      xml += `    <name>\n      <text>${escapeXml(`Question ${qNum}`)}</text>\n    </name>\n`;
      xml += `    <questiontext format="html">\n      <text><![CDATA[<p>${escapeCdata(qText)}</p>]]></text>\n    </questiontext>\n`;
      xml += `    <generalfeedback format="html">\n      <text></text>\n    </generalfeedback>\n`;
      xml += `    <defaultgrade>1.0000000</defaultgrade>\n`;
      xml += `    <penalty>0.3333333</penalty>\n`;
      xml += `    <hidden>0</hidden>\n`;
      xml += `    <single>${isMulti ? 'false' : 'true'}</single>\n`;
      xml += `    <shuffleanswers>true</shuffleanswers>\n`;
      xml += `    <answernumbering>abc</answernumbering>\n`;

      if (!isMulti) {
        const correctIdx = (q.poprawna_odpowiedz != null && !Array.isArray(q.poprawna_odpowiedz)) ? parseInt(q.poprawna_odpowiedz, 10) : 0;
        options.forEach((opt, oIdx) => {
          const frac = (oIdx === correctIdx) ? '100' : '0';
          xml += `    <answer fraction="${frac}" format="html">\n`;
          xml += `      <text><![CDATA[<p>${escapeCdata(opt)}</p>]]></text>\n`;
          xml += `      <feedback format="html"><text></text></feedback>\n`;
          xml += `    </answer>\n`;
        });
      } else {
        const correctArr = Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0]);
        const cCount = correctArr.length || 1;
        const wCount = Math.max(1, options.length - cCount);

        const posFrac = (100 / cCount).toFixed(5);
        const negFrac = (-100 / wCount).toFixed(5);

        options.forEach((opt, oIdx) => {
          const isCorr = correctArr.includes(oIdx);
          const frac = isCorr ? posFrac : negFrac;
          xml += `    <answer fraction="${frac}" format="html">\n`;
          xml += `      <text><![CDATA[<p>${escapeCdata(opt)}</p>]]></text>\n`;
          xml += `      <feedback format="html"><text></text></feedback>\n`;
          xml += `    </answer>\n`;
        });
      }

      xml += `  </question>\n\n`;
    });

    xml += `</quiz>\n`;
    return xml;
  }

  function generateJson(questions, options = {}) {
    const isObjectFormat = options.isObjectFormat !== false;
    const cleanQuestions = (questions || []).map((q, idx) => {
      const isMulti = q.type === 'multi' || q.typ === 'multi';
      const isOpen = q.type === 'open' || q.typ === 'open';
      const taskNum = q.task_number || q.numer_zadania || 1;
      const qNum = q.question_number || q.numer_pytania || (idx + 1);
      const qText = q.question || q.pytanie || '';

      if (isOpen) {
        return {
          task_number: taskNum,
          question_number: qNum,
          type: 'open',
          question: qText,
          answer: q.answer || q.odpowiedz || ''
        };
      }

      const ansArr = q.answers || q.odpowiedzi || q.options || [];
      const corrArr = q.correct_answers || q.poprawne_odpowiedzi || (Array.isArray(q.correct_answer) ? q.correct_answer : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0]));
      const corrSingle = (q.correct_answer != null && !Array.isArray(q.correct_answer)) ? q.correct_answer : ((q.poprawna_odpowiedz != null && !Array.isArray(q.poprawna_odpowiedz)) ? q.poprawna_odpowiedz : 0);

      return {
        task_number: taskNum,
        question_number: qNum,
        type: isMulti ? 'multi' : 'single',
        question: qText,
        answers: ansArr,
        correct_answer: isMulti ? corrArr : corrSingle,
        ...(isMulti ? { correct_answers: corrArr } : {})
      };
    });

    if (isObjectFormat) {
      const shortName = options.shortName || options.short_name || options.nazwa_skrocona || 'MOD';
      const fullName = options.fullName || options.full_name || options.nazwa_pelna || t('converter.meta_full_default', null, 'Converted question bank');
      const ver = options.version || options.wersja || '1.0.0';
      const dt = options.date || options.data || new Date().toISOString().slice(0, 10);
      const rawLvl = options.level !== undefined ? options.level : options.poziom;
      let lvl = '3.0';
      if (rawLvl !== undefined && rawLvl !== null && String(rawLvl).trim() !== '') {
        const numLvl = Number(String(rawLvl).trim().replace(',', '.'));
        if (Number.isFinite(numLvl) && numLvl >= 0) lvl = numLvl.toFixed(1);
      }
      const rawSrcOpt = String(options.source !== undefined ? options.source : (options.zrodlo || '')).trim().toLowerCase();
      const src = ['lectures', 'lecture', 'wyklady', 'wyklad', 'w', 'l'].includes(rawSrcOpt) ? 'lectures' : 'exercises';

      const obj = {
        short_name: shortName,
        full_name: fullName,
        version: ver,
        date: dt,
        level: lvl,
        source: src,
        questions: cleanQuestions
      };
      return JSON.stringify(obj, null, 2);
    } else {
      return JSON.stringify(cleanQuestions, null, 2);
    }
  }

  function generateTxt(questions, withTaskHeaders = true, meta = {}) {
    if (!Array.isArray(questions)) return '';

    const shortName = meta.short_name || meta.shortName || meta.nazwa_skrocona || 'MOD';
    const fullName = meta.full_name || meta.fullName || meta.nazwa_pelna || t('converter.meta_full_default', null, 'Converted question bank');
    const ver = meta.version || meta.wersja || '1.0.0';
    const dt = meta.date || meta.data || new Date().toISOString().slice(0, 10);

    const header = [
      `# Short name: ${shortName}`,
      `# Full name: ${fullName}`,
      `# Version: ${ver}`,
      `# Date: ${dt}`,
      ''
    ].join('\n');

    const blocks = [];

    questions.forEach((q, idx) => {
      const taskNum = q.task_number || q.numer_zadania || 1;
      const qNum = q.question_number || q.numer_pytania || (idx + 1);
      const qText = q.question || q.pytanie || `Question ${qNum}`;
      const options = q.answers || q.odpowiedzi || q.options || [];

      const isMulti = q.type === 'multi' || q.typ === 'multi' || (Array.isArray(q.correct_answers) && q.correct_answers.length > 1) || (Array.isArray(q.poprawne_odpowiedzi) && q.poprawne_odpowiedzi.length > 1);
      const correctIndices = isMulti ?
        (Array.isArray(q.correct_answers) ? q.correct_answers : (Array.isArray(q.poprawne_odpowiedzi) ? q.poprawne_odpowiedzi : (Array.isArray(q.correct_answer) ? q.correct_answer : (Array.isArray(q.poprawna_odpowiedz) ? q.poprawna_odpowiedz : [0])))) :
        [(q.correct_answer != null && !Array.isArray(q.correct_answer) ? parseInt(q.correct_answer, 10) : ((q.poprawna_odpowiedz != null && !Array.isArray(q.poprawna_odpowiedz)) ? parseInt(q.poprawna_odpowiedz, 10) : 0))];

      const lines = [];
      if (withTaskHeaders) {
        lines.push(`[${taskNum}]`);
        lines.push(`(${qNum})${qText}`);
      } else {
        lines.push(qText);
      }

      if (!isMulti) {
        const corrIdx = correctIndices[0] ?? 0;
        const correctText = (options[corrIdx] || options[0] || '').trim();
        if (correctText) lines.push(`*${correctText}`);
        options.forEach((opt, oIdx) => {
          if (oIdx !== corrIdx) {
            const optText = (opt || '').trim();
            if (optText) lines.push(optText);
          }
        });
      } else {
        options.forEach((opt, oIdx) => {
          const optText = (opt || '').trim();
          if (!optText) return;
          if (correctIndices.includes(oIdx)) {
            lines.push(`*${optText}`);
          } else {
            lines.push(optText);
          }
        });
      }

      blocks.push(lines.join('\n'));
    });

    return header + '\n' + blocks.join('\n\n') + '\n';
  }

  window.ConvertEngine = {
    get MODES() { return getModes(); },
    SAMPLE_MOODLE_XML,
    SAMPLE_MOODLE_XML_WITH_IMAGE,
    SAMPLE_JSON_INPUT,
    SAMPLE_TXT_INPUT,
    cleanHtml,
    escapeXml,
    escapeCdata,
    questionContainsImages,
    parseXmlQuestions,
    parseJsonQuestions,
    parseTxtQuestions,
    generateXml,
    generateJson,
    generateTxt
  };
})(window);
