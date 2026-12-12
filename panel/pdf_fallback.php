<?php
declare(strict_types=1);

/*
 * pdf_fallback.php - dependency-free PDF writer used when the hosting has no
 * Chrome/Chromium/wkhtmltopdf/WeasyPrint binary and command execution is not
 * available.
 *
 * The implementation embeds a TrueType font (Identity-H / CIDFontType2) and
 * lays the exam sheet HTML out as text. It needs only the PHP core, zlib for
 * optional stream compression and an embedded Unicode font. No mbstring, GD,
 * Imagick or external program is required.
 *
 * This file is included only by panel/save_config.php and is additionally
 * protected by panel/.htaccess and panel/fonts/.htaccess.
 */

if (!defined('QUIZZ_PDF_FALLBACK')) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(403);
    }
    exit;
}

/**
 * Minimal TrueType parser. It extracts character mapping, advance widths and
 * the font descriptor metrics needed to embed the whole font in a PDF file.
 */
final class QuizzPdfTrueTypeFont
{
    private string $data;
    /** @var array<string, array{0:int,1:int}> */
    private array $tables = [];
    private int $unitsPerEm = 1000;
    private int $numGlyphs = 0;
    /** @var array<int, int> glyph id => advance width in 1000 units */
    private array $widths = [];
    /** @var array<int, int> Unicode code point => glyph id */
    private array $cmap = [];
    /** @var array<int, int> glyph id => Unicode code point */
    private array $gidToUnicode = [];
    private int $ascent = 800;
    private int $descent = -200;
    private int $xMin = 0;
    private int $yMin = -200;
    private int $xMax = 1000;
    private int $yMax = 900;
    private int $capHeight = 700;

    public function __construct(string $path)
    {
        $data = @file_get_contents($path);
        if (!is_string($data) || strlen($data) < 12) {
            throw new RuntimeException('Cannot read TrueType font: ' . $path);
        }
        $this->data = $data;
        $this->parseTableDirectory();
        $this->parseHead();
        $this->parseHorizontalMetrics();
        $this->parseCharacterMap();
        $this->parseOs2();
        $this->buildWidths();
        $this->buildReverseMap();
    }

    private function u16(int $offset): int
    {
        if ($offset < 0 || $offset + 2 > strlen($this->data)) {
            return 0;
        }
        $v = unpack('n', substr($this->data, $offset, 2));
        return (int)($v[1] ?? 0);
    }

    private function s16(int $offset): int
    {
        $v = $this->u16($offset);
        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }

    private function u32(int $offset): int
    {
        if ($offset < 0 || $offset + 4 > strlen($this->data)) {
            return 0;
        }
        $v = unpack('N', substr($this->data, $offset, 4));
        return (int)($v[1] ?? 0);
    }

    private function parseTableDirectory(): void
    {
        $numTables = $this->u16(4);
        $offset = 12;
        for ($i = 0; $i < $numTables; $i++) {
            if ($offset + 16 > strlen($this->data)) {
                break;
            }
            $tag = substr($this->data, $offset, 4);
            $tableOffset = $this->u32($offset + 8);
            $tableLength = $this->u32($offset + 12);
            if ($tableOffset > 0 && $tableOffset + $tableLength <= strlen($this->data)) {
                $this->tables[$tag] = [$tableOffset, $tableLength];
            }
            $offset += 16;
        }
        if (!isset($this->tables['head'], $this->tables['hhea'], $this->tables['hmtx'], $this->tables['maxp'], $this->tables['cmap'])) {
            throw new RuntimeException('The font does not contain the required TrueType tables.');
        }
    }

    private function parseHead(): void
    {
        $head = $this->tables['head'][0];
        $this->unitsPerEm = max(16, $this->u16($head + 18));
        $this->xMin = $this->s16($head + 36);
        $this->yMin = $this->s16($head + 38);
        $this->xMax = $this->s16($head + 40);
        $this->yMax = $this->s16($head + 42);
    }

    private function parseHorizontalMetrics(): void
    {
        $hhea = $this->tables['hhea'][0];
        $this->ascent = $this->s16($hhea + 4);
        $this->descent = $this->s16($hhea + 6);
        $numberOfHMetrics = $this->u16($hhea + 34);

        $maxp = $this->tables['maxp'][0];
        $this->numGlyphs = $this->u16($maxp + 4);

        $hmtx = $this->tables['hmtx'][0];
        $raw = [];
        $lastAdvance = 0;
        $count = min($numberOfHMetrics, $this->numGlyphs);
        for ($gid = 0; $gid < $count; $gid++) {
            $advance = $this->u16($hmtx + $gid * 4);
            $raw[$gid] = $advance;
            $lastAdvance = $advance;
        }
        for ($gid = $count; $gid < $this->numGlyphs; $gid++) {
            $raw[$gid] = $lastAdvance;
        }
        $scale = 1000.0 / (float)$this->unitsPerEm;
        for ($gid = 0; $gid < $this->numGlyphs; $gid++) {
            $this->widths[$gid] = (int)round((float)($raw[$gid] ?? 0) * $scale);
        }
    }

    private function parseCharacterMap(): void
    {
        $cmap = $this->tables['cmap'][0];
        $numSubTables = $this->u16($cmap + 2);
        $candidates = [];
        for ($i = 0; $i < $numSubTables; $i++) {
            $record = $cmap + 4 + $i * 8;
            $platform = $this->u16($record);
            $encoding = $this->u16($record + 2);
            $relativeOffset = $this->u32($record + 4);
            if ($relativeOffset <= 0) {
                continue;
            }
            $subOffset = $cmap + $relativeOffset;
            if ($subOffset >= strlen($this->data)) {
                continue;
            }
            $format = $this->u16($subOffset);
            $score = 0;
            if ($format === 12) {
                $score = ($platform === 3 && $encoding === 10) ? 100 : 90;
            } elseif ($format === 4) {
                if ($platform === 3 && $encoding === 1) {
                    $score = 80;
                } elseif ($platform === 0) {
                    $score = 70;
                } else {
                    $score = 60;
                }
            } elseif ($format === 6) {
                $score = 40;
            } elseif ($format === 0) {
                $score = 20;
            }
            if ($score > 0) {
                $candidates[] = ['score' => $score, 'offset' => $subOffset, 'format' => $format];
            }
        }
        usort($candidates, static function (array $a, array $b): int {
            return $b['score'] <=> $a['score'];
        });

        foreach ($candidates as $candidate) {
            if ($candidate['format'] === 12) {
                $this->parseFormat12($candidate['offset']);
            } elseif ($candidate['format'] === 4) {
                $this->parseFormat4($candidate['offset']);
            } elseif ($candidate['format'] === 6) {
                $this->parseFormat6($candidate['offset']);
            } elseif ($candidate['format'] === 0) {
                $this->parseFormat0($candidate['offset']);
            }
            if (!empty($this->cmap)) {
                break;
            }
        }

        if (empty($this->cmap)) {
            throw new RuntimeException('The font contains no usable Unicode character map.');
        }
    }

    private function addMapping(int $codepoint, int $glyph): void
    {
        if ($glyph <= 0 || $glyph >= 0x10000 || $codepoint < 0 || $codepoint > 0x10FFFF) {
            return;
        }
        if (!isset($this->cmap[$codepoint])) {
            $this->cmap[$codepoint] = $glyph;
        }
    }

    private function parseFormat4(int $offset): void
    {
        $segCountX2 = $this->u16($offset + 6);
        $segCount = (int)($segCountX2 / 2);
        if ($segCount <= 0 || $segCount > 65535) {
            return;
        }
        $endOffset = $offset + 14;
        $startOffset = $endOffset + $segCountX2 + 2;
        $deltaOffset = $startOffset + $segCountX2;
        $rangeOffset = $deltaOffset + $segCountX2;
        $mapped = 0;

        for ($i = 0; $i < $segCount; $i++) {
            $end = $this->u16($endOffset + $i * 2);
            $start = $this->u16($startOffset + $i * 2);
            $delta = $this->s16($deltaOffset + $i * 2);
            $range = $this->u16($rangeOffset + $i * 2);
            if ($start > $end || $start === 0xFFFF) {
                continue;
            }
            if ($end - $start > 65535) {
                continue;
            }
            for ($cp = $start; $cp <= $end; $cp++) {
                if ($range === 0) {
                    $glyph = ($cp + $delta) & 0xFFFF;
                } else {
                    $address = $rangeOffset + $i * 2 + $range + ($cp - $start) * 2;
                    if ($address + 2 > strlen($this->data)) {
                        continue;
                    }
                    $glyph = $this->u16($address);
                    if ($glyph !== 0) {
                        $glyph = ($glyph + $delta) & 0xFFFF;
                    }
                }
                if ($glyph !== 0) {
                    $this->addMapping($cp, $glyph);
                    $mapped++;
                    if ($mapped >= 200000) {
                        return;
                    }
                }
            }
        }
    }

    private function parseFormat12(int $offset): void
    {
        $numGroups = $this->u32($offset + 12);
        if ($numGroups <= 0 || $numGroups > 100000) {
            return;
        }
        $groupsOffset = $offset + 16;
        $mapped = 0;
        for ($i = 0; $i < $numGroups; $i++) {
            $group = $groupsOffset + $i * 12;
            $start = $this->u32($group);
            $end = $this->u32($group + 4);
            $startGlyph = $this->u32($group + 8);
            if ($start > $end || $end - $start > 65535) {
                continue;
            }
            for ($cp = $start; $cp <= $end; $cp++) {
                $this->addMapping($cp, $startGlyph + ($cp - $start));
                $mapped++;
                if ($mapped >= 200000) {
                    return;
                }
            }
        }
    }

    private function parseFormat6(int $offset): void
    {
        $firstCode = $this->u16($offset + 6);
        $entryCount = $this->u16($offset + 8);
        for ($i = 0; $i < $entryCount; $i++) {
            $glyph = $this->u16($offset + 10 + $i * 2);
            if ($glyph !== 0) {
                $this->addMapping($firstCode + $i, $glyph);
            }
        }
    }

    private function parseFormat0(int $offset): void
    {
        for ($cp = 0; $cp < 256; $cp++) {
            $glyph = ord($this->data[$offset + 6 + $cp] ?? "\0");
            if ($glyph !== 0) {
                $this->addMapping($cp, $glyph);
            }
        }
    }

    private function parseOs2(): void
    {
        if (!isset($this->tables['OS/2'])) {
            $this->capHeight = $this->ascent;
            return;
        }
        $os2 = $this->tables['OS/2'][0];
        $version = $this->u16($os2);
        if ($version >= 2 && $this->tables['OS/2'][1] >= 90) {
            $cap = $this->s16($os2 + 88);
            if ($cap > 0) {
                $this->capHeight = $cap;
            }
        } else {
            $this->capHeight = $this->ascent;
        }
    }

    private function buildWidths(): void
    {
        $scale = 1000.0 / (float)$this->unitsPerEm;
        $this->ascent = (int)round($this->ascent * $scale);
        $this->descent = (int)round($this->descent * $scale);
        $this->xMin = (int)round($this->xMin * $scale);
        $this->yMin = (int)round($this->yMin * $scale);
        $this->xMax = (int)round($this->xMax * $scale);
        $this->yMax = (int)round($this->yMax * $scale);
        $this->capHeight = (int)round($this->capHeight * $scale);
    }

    private function buildReverseMap(): void
    {
        foreach ($this->cmap as $codepoint => $glyph) {
            if (!isset($this->gidToUnicode[$glyph])) {
                $this->gidToUnicode[$glyph] = $codepoint;
            }
        }
    }

    public function glyphFor(int $codepoint): int
    {
        if (isset($this->cmap[$codepoint])) {
            return $this->cmap[$codepoint];
        }
        if (isset($this->cmap[0x3F])) {
            return $this->cmap[0x3F];
        }
        return 0;
    }

    public function widthForGlyph(int $glyph): int
    {
        return $this->widths[$glyph] ?? 0;
    }

    public function widthForText(string $text, float $size): float
    {
        $width = 0;
        foreach ($this->utf8Codepoints($text) as $codepoint) {
            $width += $this->widthForGlyph($this->glyphFor($codepoint));
        }
        return $width * $size / 1000.0;
    }

    public function encodeText(string $text): string
    {
        $hex = '';
        foreach ($this->utf8Codepoints($text) as $codepoint) {
            $hex .= sprintf('%04X', $this->glyphFor($codepoint) & 0xFFFF);
        }
        return $hex;
    }

    /**
     * @return array<int, int>
     */
    public function utf8Codepoints(string $text): array
    {
        $out = [];
        $length = strlen($text);
        $i = 0;
        while ($i < $length) {
            $byte = ord($text[$i]);
            if ($byte < 0x80) {
                $out[] = $byte;
                $i++;
            } elseif (($byte & 0xE0) === 0xC0 && $i + 1 < $length) {
                $out[] = (($byte & 0x1F) << 6) | (ord($text[$i + 1]) & 0x3F);
                $i += 2;
            } elseif (($byte & 0xF0) === 0xE0 && $i + 2 < $length) {
                $out[] = (($byte & 0x0F) << 12) | ((ord($text[$i + 1]) & 0x3F) << 6) | (ord($text[$i + 2]) & 0x3F);
                $i += 3;
            } elseif (($byte & 0xF8) === 0xF0 && $i + 3 < $length) {
                $out[] = (($byte & 0x07) << 18) | ((ord($text[$i + 1]) & 0x3F) << 12) | ((ord($text[$i + 2]) & 0x3F) << 6) | (ord($text[$i + 3]) & 0x3F);
                $i += 4;
            } else {
                $out[] = 0xFFFD;
                $i++;
            }
        }
        return $out;
    }

    public function addToPdf(QuizzPdfDocument $pdf, string $baseName): int
    {
        $fontFileId = $pdf->reserve();
        $descriptorId = $pdf->reserve();
        $cidFontId = $pdf->reserve();
        $toUnicodeId = $pdf->reserve();
        $type0Id = $pdf->reserve();

        $pdf->set($fontFileId, $pdf->streamObject($this->data, '/Length1 ' . strlen($this->data)));

        $descriptor = '<< /Type /FontDescriptor'
            . ' /FontName /' . $baseName
            . ' /Flags 32'
            . ' /FontBBox [' . $this->xMin . ' ' . $this->yMin . ' ' . $this->xMax . ' ' . $this->yMax . ']'
            . ' /ItalicAngle 0'
            . ' /Ascent ' . $this->ascent
            . ' /Descent ' . $this->descent
            . ' /CapHeight ' . $this->capHeight
            . ' /StemV 80'
            . ' /FontFile2 ' . $fontFileId . ' 0 R'
            . ' >>';
        $pdf->set($descriptorId, $descriptor);

        $widths = [];
        for ($glyph = 0; $glyph < $this->numGlyphs; $glyph++) {
            $widths[] = (string)($this->widths[$glyph] ?? 0);
        }
        $widthArray = '[0 [' . implode(' ', $widths) . ']]';

        $cidFont = '<< /Type /Font /Subtype /CIDFontType2'
            . ' /BaseFont /' . $baseName
            . ' /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >>'
            . ' /FontDescriptor ' . $descriptorId . ' 0 R'
            . ' /W ' . $widthArray
            . ' /CIDToGIDMap /Identity'
            . ' /DW 1000'
            . ' >>';
        $pdf->set($cidFontId, $cidFont);

        $pdf->set($toUnicodeId, $pdf->streamObject($this->toUnicodeCMap()));

        $type0 = '<< /Type /Font /Subtype /Type0'
            . ' /BaseFont /' . $baseName
            . ' /Encoding /Identity-H'
            . ' /DescendantFonts [' . $cidFontId . ' 0 R]'
            . ' /ToUnicode ' . $toUnicodeId . ' 0 R'
            . ' >>';
        $pdf->set($type0Id, $type0);

        return $type0Id;
    }

    private function toUnicodeCMap(): string
    {
        $entries = [];
        foreach ($this->gidToUnicode as $glyph => $codepoint) {
            if ($glyph <= 0 || $glyph > 0xFFFF) {
                continue;
            }
            $entries[] = sprintf('<%04X> <%s>', $glyph, $this->utf16be($codepoint));
        }

        $out = "/CIDInit /ProcSet findresource begin\n"
            . "12 dict begin\n"
            . "begincmap\n"
            . "/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
            . "/CMapName /Adobe-Identity-UCS def\n"
            . "/CMapType 2 def\n"
            . "1 begincodespacerange\n"
            . "<0000> <FFFF>\n"
            . "endcodespacerange\n";

        foreach (array_chunk($entries, 100) as $chunk) {
            $out .= count($chunk) . " beginbfchar\n"
                . implode("\n", $chunk) . "\n"
                . "endbfchar\n";
        }

        return $out . "endcmap\n"
            . "CMapName currentdict /CMap defineresource pop\n"
            . "end\n"
            . "end\n";
    }

    private function utf16be(int $codepoint): string
    {
        if ($codepoint <= 0xFFFF) {
            return sprintf('%04X', $codepoint);
        }
        $codepoint -= 0x10000;
        $high = 0xD800 + ($codepoint >> 10);
        $low = 0xDC00 + ($codepoint & 0x3FF);
        return sprintf('%04X%04X', $high, $low);
    }
}

/**
 * Tiny PDF object container.
 */
final class QuizzPdfDocument
{
    /** @var array<int, string> */
    private array $objects = [];
    private int $nextId = 1;
    private int $catalogId;
    private int $pagesId;
    /** @var array<int, int> */
    private array $pageIds = [];

    public function __construct()
    {
        $this->catalogId = $this->reserve();
        $this->pagesId = $this->reserve();
    }

    public function reserve(): int
    {
        return $this->nextId++;
    }

    public function set(int $id, string $content): void
    {
        $this->objects[$id] = $content;
    }

    public function streamObject(string $data, string $extraDictionary = ''): string
    {
        if (function_exists('gzcompress')) {
            $compressed = gzcompress($data, 6);
            if (is_string($compressed) && $compressed !== '') {
                return '<< /Length ' . strlen($compressed)
                    . ' /Filter /FlateDecode ' . $extraDictionary . '>>'
                    . "\nstream\n" . $compressed . "\nendstream";
            }
        }
        return '<< /Length ' . strlen($data) . ' ' . $extraDictionary . '>>'
            . "\nstream\n" . $data . "\nendstream";
    }

    public function addPage(string $content, string $fontResources): void
    {
        $pageId = $this->reserve();
        $contentId = $this->reserve();
        $this->pageIds[] = $pageId;

        $this->set($contentId, $this->streamObject($content));
        $this->set($pageId, '<< /Type /Page'
            . ' /Parent ' . $this->pagesId . ' 0 R'
            . ' /MediaBox [0 0 595.28 841.89]'
            . ' /Resources << /Font << ' . $fontResources . ' >> >>'
            . ' /Contents ' . $contentId . ' 0 R'
            . ' >>');
    }

    public function build(): string
    {
        $this->set($this->catalogId, '<< /Type /Catalog /Pages ' . $this->pagesId . ' 0 R >>');

        $kids = [];
        foreach ($this->pageIds as $pageId) {
            $kids[] = $pageId . ' 0 R';
        }
        $this->set($this->pagesId, '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($this->pageIds) . ' >>');

        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        for ($id = 1; $id < $this->nextId; $id++) {
            if (!isset($this->objects[$id])) {
                $this->objects[$id] = 'null';
            }
            $offsets[$id] = strlen($out);
            $out .= $id . " 0 obj\n" . $this->objects[$id] . "\nendobj\n";
        }

        $xrefOffset = strlen($out);
        $count = $this->nextId;
        $out .= "xref\n0 " . $count . "\n";
        $out .= "0000000000 65535 f \n";
        for ($id = 1; $id < $count; $id++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $out .= "trailer\n<< /Size " . $count . ' /Root ' . $this->catalogId . " 0 R >>\n";
        $out .= "startxref\n" . $xrefOffset . "\n%%EOF\n";

        return $out;
    }
}

/**
 * Converts the generated exam-sheet HTML into styled text blocks. It is not a
 * full HTML engine - it keeps the readable content, ignores hidden/no-print
 * blocks and preserves headings, line breaks and page breaks.
 */
final class QuizzPdfHtmlParser
{
    /** @var array<int, array{type:string, runs?:array, spaceBefore?:float}> */
    private array $blocks = [];
    /** @var array<int, array{text:string, bold:bool, size:float}> */
    private array $runs = [];
    /** @var array<int, array{tag:string, state:array, block:bool, skip:bool}> */
    private array $stack = [];
    private bool $skip = false;
    private bool $bold = false;
    private float $size = 9.75;
    private bool $pre = false;
    private float $spaceBefore = 0.0;
    private int $blockCount = 0;
    private bool $pendingInlineSpace = false;

    private const BLOCK_TAGS = [
        'address', 'article', 'aside', 'blockquote', 'dd', 'div', 'dl', 'dt',
        'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3',
        'h4', 'h5', 'h6', 'header', 'li', 'main', 'nav', 'ol', 'p', 'pre',
        'section', 'table', 'tbody', 'tfoot', 'thead', 'tr', 'ul'
    ];

    private const VOID_TAGS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link',
        'meta', 'param', 'source', 'track', 'wbr'
    ];

    private const SKIP_TAGS = [
        'head', 'script', 'style', 'title', 'noscript', 'template', 'svg',
        'canvas', 'iframe', 'input', 'button', 'select', 'textarea', 'option'
    ];

    /**
     * @return array<int, array{type:string, runs?:array, spaceBefore?:float}>
     */
    public function parse(string $html): array
    {
        $html = preg_replace('/<!--.*?-->/s', '', $html) ?? $html;
        $tokens = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($tokens)) {
            return [];
        }

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }
            if ($token[0] === '<') {
                $this->handleTag($token);
            } else {
                $this->appendText(html_entity_decode($token, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        $this->flushBlock();
        return $this->blocks;
    }

    private function handleTag(string $token): void
    {
        if (!preg_match('/^<\s*(\/?)\s*([a-zA-Z0-9]+)(.*?)>$/s', $token, $match)) {
            return;
        }

        $closing = $match[1] === '/';
        $tag = strtolower($match[2]);
        $attributeText = trim($match[3]);
        $selfClosing = $attributeText !== '' && substr(rtrim($attributeText), -1) === '/';

        if ($closing) {
            $this->closeTag($tag);
            return;
        }

        $attributes = $this->parseAttributes($attributeText);
        $class = strtolower((string)($attributes['class'] ?? ''));
        $style = strtolower((string)($attributes['style'] ?? ''));
        $isVoid = in_array($tag, self::VOID_TAGS, true) || $selfClosing;

        if ($tag === 'br') {
            if (!$this->skip) {
                $this->pendingInlineSpace = false;
                $this->appendRun("\n");
            }
            return;
        }
        if ($tag === 'hr') {
            if (!$this->skip) {
                $this->flushBlock();
                $this->blocks[] = ['type' => 'rule', 'spaceBefore' => 8.0];
                $this->spaceBefore = 8.0;
            }
            return;
        }
        if ($isVoid) {
            return;
        }

        $state = ['bold' => $this->bold, 'size' => $this->size, 'pre' => $this->pre, 'skip' => $this->skip];

        $isNoPrint = strpos($class, 'no-print') !== false;
        $isHidden = preg_match('/display\s*:\s*none/i', $style) === 1;
        $isSkippedTag = in_array($tag, self::SKIP_TAGS, true);
        $shouldSkip = $this->skip || $isNoPrint || $isHidden || $isSkippedTag;

        $isPageBreak = strpos($class, 'exam-paper-page-break') !== false
            || preg_match('/(?:page-break-before|break-before)\s*:\s*(?:always|page)/i', $style) === 1;
        $isBlock = in_array($tag, self::BLOCK_TAGS, true) || $isPageBreak;

        if ($isBlock && !$this->skip) {
            $this->pendingInlineSpace = false;
            $this->flushBlock();
            if ($isPageBreak) {
                $this->blocks[] = ['type' => 'pagebreak'];
                $this->spaceBefore = 0.0;
            } else {
                $this->spaceBefore = in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true) ? 10.0 : 3.0;
            }
        }

        if (!$shouldSkip) {
            if (in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
                $headingSizes = ['h1' => 16.0, 'h2' => 14.0, 'h3' => 12.5, 'h4' => 11.0, 'h5' => 10.0, 'h6' => 9.75];
                $this->size = $headingSizes[$tag] ?? 9.75;
                $this->bold = true;
            }
            if (in_array($tag, ['strong', 'b'], true)) {
                $this->bold = true;
            }
            if (in_array($tag, ['small'], true)) {
                $this->size = max(6.0, $this->size * 0.85);
            }
            if (in_array($tag, ['li'], true)) {
                $this->appendRun('• ');
            }
            if (in_array($tag, ['td', 'th'], true) && !empty($this->runs)) {
                $this->appendRun(' | ');
            }
            if ($tag === 'pre') {
                $this->pre = true;
            }
            if (preg_match('/(?:white-space\s*:\s*pre(?:-wrap|-line)?)/i', $style) === 1) {
                $this->pre = true;
            }
            if (preg_match('/font-weight\s*:\s*(?:bold|[6-9]00)/i', $style) === 1) {
                $this->bold = true;
            }
            if (preg_match('/font-size\s*:\s*([0-9.]+)\s*(px|pt|rem|em)/i', $style, $sizeMatch)) {
                $value = (float)$sizeMatch[1];
                $unit = strtolower($sizeMatch[2]);
                if ($unit === 'px') {
                    $this->size = $value * 0.75;
                } elseif ($unit === 'pt') {
                    $this->size = $value;
                } else {
                    $this->size = $value * 12.0;
                }
                $this->size = max(6.0, min(30.0, $this->size));
            }
        }

        $this->stack[] = [
            'tag' => $tag,
            'state' => $state,
            'block' => $isBlock,
            'skip' => $shouldSkip,
        ];
        if ($shouldSkip) {
            $this->skip = true;
        }
    }

    private function closeTag(string $tag): void
    {
        $found = -1;
        for ($i = count($this->stack) - 1; $i >= 0; $i--) {
            if ($this->stack[$i]['tag'] === $tag) {
                $found = $i;
                break;
            }
        }
        if ($found < 0) {
            return;
        }

        $entry = $this->stack[$found];
        if ($entry['block'] && !$this->skip) {
            $this->pendingInlineSpace = false;
            $this->flushBlock();
        } elseif (!$this->skip && in_array($tag, ['span', 'strong', 'b', 'em', 'i', 'small', 'a', 'label', 'code', 'u', 's', 'sub', 'sup'], true)) {
            $this->pendingInlineSpace = true;
        }

        while (count($this->stack) > $found) {
            $popped = array_pop($this->stack);
            if (is_array($popped)) {
                $this->bold = (bool)$popped['state']['bold'];
                $this->size = (float)$popped['state']['size'];
                $this->pre = (bool)$popped['state']['pre'];
                $this->skip = (bool)$popped['state']['skip'];
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function parseAttributes(string $text): array
    {
        $attributes = [];
        $pattern = '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/s';
        if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $name = strtolower($match[1]);
                $value = $match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : ($match[4] ?? ''));
                $attributes[$name] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return $attributes;
    }

    private function appendText(string $text): void
    {
        if ($this->skip || $text === '') {
            return;
        }
        $text = str_replace("\xC2\xA0", ' ', $text);
        $text = strtr($text, [
            '✓' => '[OK]',
            '✗' => '[X]',
            '★' => '*',
            '⚠️' => '[!]',
            '⚠' => '[!]',
            '→' => '->',
            '←' => '<-',
            '⇒' => '=>',
            '–' => '-',
            '—' => '-',
            '−' => '-',
            '…' => '...',
            '„' => '"',
            '”' => '"',
            '«' => '"',
            '»' => '"',
            '’' => "'",
            '‘' => "'",
        ]);

        if ($this->pendingInlineSpace) {
            $this->pendingInlineSpace = false;
            if ($text !== '' && preg_match('/^[^\s.,;:!?\)\]}]/u', $text) === 1) {
                $text = ' ' . $text;
            }
        }

        if (!$this->pre) {
            $text = preg_replace('/[ \t\r\n\f]+/', ' ', $text) ?? $text;
        }

        if ($this->lineStartsNew()) {
            $text = ltrim($text, " \t");
        } else {
            $lastIndex = count($this->runs) - 1;
            if ($lastIndex >= 0) {
                $lastText = $this->runs[$lastIndex]['text'];
                if ($lastText !== '' && substr($lastText, -1) === ' ' && isset($text[0]) && $text[0] === ' ') {
                    $text = substr($text, 1);
                }
            }
        }

        if ($text !== '') {
            $this->appendRun($text);
        }
    }

    private function lineStartsNew(): bool
    {
        if (empty($this->runs)) {
            return true;
        }
        $last = $this->runs[count($this->runs) - 1]['text'];
        return $last === '' || substr($last, -1) === "\n";
    }

    private function appendRun(string $text): void
    {
        if ($text === '') {
            return;
        }
        $lastIndex = count($this->runs) - 1;
        if ($lastIndex >= 0
            && $this->runs[$lastIndex]['bold'] === $this->bold
            && abs($this->runs[$lastIndex]['size'] - $this->size) < 0.001) {
            $this->runs[$lastIndex]['text'] .= $text;
            return;
        }
        $this->runs[] = ['text' => $text, 'bold' => $this->bold, 'size' => $this->size];
    }

    private function flushBlock(): void
    {
        $this->pendingInlineSpace = false;
        if (empty($this->runs)) {
            return;
        }

        $first = 0;
        $last = count($this->runs) - 1;
        $this->runs[$first]['text'] = ltrim($this->runs[$first]['text'], " \t\n\r\0\x0B");
        $this->runs[$last]['text'] = rtrim($this->runs[$last]['text'], " \t\n\r\0\x0B");

        $runs = [];
        foreach ($this->runs as $run) {
            if ($run['text'] !== '') {
                $runs[] = $run;
            }
        }
        $this->runs = [];

        if (empty($runs)) {
            return;
        }

        $this->blocks[] = [
            'type' => 'text',
            'runs' => $runs,
            'spaceBefore' => $this->blockCount === 0 ? 0.0 : $this->spaceBefore,
        ];
        $this->blockCount++;
        $this->spaceBefore = 3.0;
    }
}

/**
 * Lays parsed blocks out on A4 pages and writes PDF text operators.
 */
final class QuizzPdfHtmlRenderer
{
    private QuizzPdfDocument $pdf;
    private QuizzPdfTrueTypeFont $regular;
    private QuizzPdfTrueTypeFont $bold;
    private int $regularFontId;
    private int $boldFontId;

    private float $pageWidth = 595.28;
    private float $pageHeight = 841.89;
    private float $marginLeft = 42.52;
    private float $marginRight = 42.52;
    private float $marginTop = 34.02;
    private float $marginBottom = 42.52;

    private string $content = '';
    private float $cursorY = 0.0;
    private bool $pageStarted = false;
    private int $pageCount = 0;

    public function __construct(
        QuizzPdfDocument $pdf,
        QuizzPdfTrueTypeFont $regular,
        QuizzPdfTrueTypeFont $bold,
        int $regularFontId,
        int $boldFontId
    ) {
        $this->pdf = $pdf;
        $this->regular = $regular;
        $this->bold = $bold;
        $this->regularFontId = $regularFontId;
        $this->boldFontId = $boldFontId;
    }

    /**
     * @param array<int, array{type:string, runs?:array, spaceBefore?:float}> $blocks
     */
    public function render(array $blocks): void
    {
        $this->startPage();

        foreach ($blocks as $block) {
            $type = (string)($block['type'] ?? 'text');
            if ($type === 'pagebreak') {
                $this->finishPage();
                $this->startPage();
                continue;
            }
            if ($type === 'rule') {
                $this->ensureSpace(8.0);
                $this->cursorY -= (float)($block['spaceBefore'] ?? 6.0);
                $this->drawRule();
                continue;
            }

            $spaceBefore = (float)($block['spaceBefore'] ?? 0.0);
            if ($spaceBefore > 0) {
                $this->ensureSpace($spaceBefore + 12.0);
                $this->cursorY -= $spaceBefore;
            }

            $lines = $this->wrapRuns($block['runs'] ?? []);
            foreach ($lines as $line) {
                $lineHeight = $this->lineHeight($line);
                $this->ensureSpace($lineHeight);
                $this->drawLine($line);
                $this->cursorY -= $lineHeight;
            }
        }

        $this->finishPage();

        if ($this->pageCount === 0) {
            $this->startPage();
            $this->finishPage();
        }
    }

    private function startPage(): void
    {
        $this->content = '';
        $this->cursorY = $this->pageHeight - $this->marginTop - 10.0;
        $this->pageStarted = true;
    }

    private function finishPage(): void
    {
        if (!$this->pageStarted) {
            return;
        }
        if (trim($this->content) !== '') {
            $resources = '/F1 ' . $this->regularFontId . ' 0 R /F2 ' . $this->boldFontId . ' 0 R';
            $this->pdf->addPage($this->content, $resources);
            $this->pageCount++;
        }
        $this->pageStarted = false;
        $this->content = '';
    }

    private function ensureSpace(float $needed): void
    {
        if (!$this->pageStarted) {
            $this->startPage();
        }
        if ($this->cursorY - $needed < $this->marginBottom) {
            $this->finishPage();
            $this->startPage();
        }
    }

    private function contentWidth(): float
    {
        return $this->pageWidth - $this->marginLeft - $this->marginRight;
    }

    /**
     * @param array<int, array{text:string, bold:bool, size:float}> $runs
     * @return array<int, array<int, array{text:string, bold:bool, size:float}>>
     */
    private function wrapRuns(array $runs): array
    {
        $lines = [];
        $line = [];
        $lineWidth = 0.0;
        $pendingSpace = null;
        $maxWidth = $this->contentWidth();

        $flushLine = static function () use (&$line, &$lineWidth, &$pendingSpace, &$lines): void {
            if (!empty($line)) {
                $lastIndex = count($line) - 1;
                $line[$lastIndex]['text'] = rtrim($line[$lastIndex]['text'], " \t");
                if ($line[$lastIndex]['text'] === '') {
                    array_pop($line);
                }
                if (!empty($line)) {
                    $lines[] = $line;
                }
            }
            $line = [];
            $lineWidth = 0.0;
            $pendingSpace = null;
        };

        foreach ($runs as $run) {
            $text = (string)($run['text'] ?? '');
            $bold = (bool)($run['bold'] ?? false);
            $size = (float)($run['size'] ?? 9.75);
            $font = $bold ? $this->bold : $this->regular;

            $parts = preg_split('/(\n)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (!is_array($parts)) {
                continue;
            }

            foreach ($parts as $part) {
                if ($part === '') {
                    continue;
                }
                if ($part === "\n") {
                    $flushLine();
                    continue;
                }

                $tokens = preg_split('/([ \t]+)/', $part, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
                if (!is_array($tokens)) {
                    continue;
                }

                foreach ($tokens as $token) {
                    if ($token === '') {
                        continue;
                    }
                    if (preg_match('/^[ \t]+$/', $token)) {
                        if (!empty($line)) {
                            $pendingSpace = ['text' => ' ', 'bold' => $bold, 'size' => $size];
                        }
                        continue;
                    }

                    $tokenWidth = $font->widthForText($token, $size);
                    $spaceWidth = $pendingSpace ? $this->regular->widthForText(' ', (float)$pendingSpace['size']) : 0.0;

                    if ($lineWidth + $spaceWidth + $tokenWidth > $maxWidth && !empty($line)) {
                        $flushLine();
                        $spaceWidth = 0.0;
                    }

                    if ($pendingSpace && !empty($line)) {
                        $line[] = $pendingSpace;
                        $lineWidth += $spaceWidth;
                        $pendingSpace = null;
                    }

                    if ($tokenWidth <= $maxWidth) {
                        $line[] = ['text' => $token, 'bold' => $bold, 'size' => $size];
                        $lineWidth += $tokenWidth;
                        continue;
                    }

                    $chars = $font->utf8Codepoints($token);
                    $chunk = '';
                    foreach ($chars as $codepoint) {
                        $char = $this->codepointToUtf8($codepoint);
                        $charWidth = $font->widthForText($char, $size);
                        if ($lineWidth + $charWidth > $maxWidth && !empty($line)) {
                            if ($chunk !== '') {
                                $line[] = ['text' => $chunk, 'bold' => $bold, 'size' => $size];
                            }
                            $flushLine();
                            $chunk = '';
                        }
                        $chunk .= $char;
                        $lineWidth += $charWidth;
                    }
                    if ($chunk !== '') {
                        $line[] = ['text' => $chunk, 'bold' => $bold, 'size' => $size];
                    }
                }
            }
        }

        $flushLine();
        return $lines;
    }

    private function codepointToUtf8(int $codepoint): string
    {
        if ($codepoint <= 0x7F) {
            return chr($codepoint);
        }
        if ($codepoint <= 0x7FF) {
            return chr(0xC0 | ($codepoint >> 6)) . chr(0x80 | ($codepoint & 0x3F));
        }
        if ($codepoint <= 0xFFFF) {
            return chr(0xE0 | ($codepoint >> 12)) . chr(0x80 | (($codepoint >> 6) & 0x3F)) . chr(0x80 | ($codepoint & 0x3F));
        }
        return chr(0xF0 | ($codepoint >> 18)) . chr(0x80 | (($codepoint >> 12) & 0x3F)) . chr(0x80 | (($codepoint >> 6) & 0x3F)) . chr(0x80 | ($codepoint & 0x3F));
    }

    /**
     * @param array<int, array{text:string, bold:bool, size:float}> $line
     */
    private function lineHeight(array $line): float
    {
        $size = 9.75;
        foreach ($line as $run) {
            $size = max($size, (float)($run['size'] ?? 9.75));
        }
        return $size * 1.35;
    }

    /**
     * @param array<int, array{text:string, bold:bool, size:float}> $line
     */
    private function drawLine(array $line): void
    {
        $x = $this->marginLeft;
        $y = $this->cursorY;

        foreach ($line as $run) {
            $text = (string)($run['text'] ?? '');
            if ($text === '') {
                continue;
            }
            $bold = (bool)($run['bold'] ?? false);
            $size = (float)($run['size'] ?? 9.75);
            $font = $bold ? $this->bold : $this->regular;
            $resourceName = $bold ? 'F2' : 'F1';
            $hex = $font->encodeText($text);
            if ($hex !== '') {
                $this->content .= sprintf(
                    "BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm <%s> Tj ET\n",
                    $resourceName,
                    $size,
                    $x,
                    $y,
                    $hex
                );
            }
            $x += $font->widthForText($text, $size);
        }
    }

    private function drawRule(): void
    {
        $y = $this->cursorY;
        $this->content .= sprintf(
            "0.75 G 0.4 w %.2F %.2F m %.2F %.2F l S\n",
            $this->marginLeft,
            $y,
            $this->pageWidth - $this->marginRight,
            $y
        );
        $this->cursorY -= 4.0;
    }
}

/**
 * Render an HTML exam sheet to a PDF file using the bundled Unicode fonts.
 *
 * @return array{ok:bool, error?:string}
 */
function qpdf_render_html_to_pdf(string $html, string $targetPath): array
{
    try {
        $fontDir = __DIR__ . '/fonts';
        $regularPath = $fontDir . '/LiberationSans-Regular.ttf';
        $boldPath = $fontDir . '/LiberationSans-Bold.ttf';

        if (!is_file($regularPath) || !is_readable($regularPath)) {
            return ['ok' => false, 'error' => 'The bundled PDF font is missing: panel/fonts/LiberationSans-Regular.ttf'];
        }

        $regular = new QuizzPdfTrueTypeFont($regularPath);
        $bold = is_file($boldPath) && is_readable($boldPath)
            ? new QuizzPdfTrueTypeFont($boldPath)
            : $regular;

        $pdf = new QuizzPdfDocument();
        $regularFontId = $regular->addToPdf($pdf, 'QuizzSans');
        $boldFontId = $bold === $regular
            ? $regularFontId
            : $bold->addToPdf($pdf, 'QuizzSans-Bold');

        $parser = new QuizzPdfHtmlParser();
        $blocks = $parser->parse($html);

        $renderer = new QuizzPdfHtmlRenderer($pdf, $regular, $bold, $regularFontId, $boldFontId);
        $renderer->render($blocks);

        $bytes = $pdf->build();
        if (@file_put_contents($targetPath, $bytes) === false) {
            return ['ok' => false, 'error' => 'Cannot write the generated PDF file.'];
        }

        return ['ok' => true];
    } catch (Throwable $error) {
        return ['ok' => false, 'error' => $error->getMessage()];
    }
}
