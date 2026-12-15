<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use ZipArchive;

/**
 * Builds a minimal Word (.docx) file from the cleaned template HTML: paragraphs, headings,
 * bold / italic / underline, alignment, lists and simple tables. No extra library needed.
 */
class DocxWriter
{
    private string $body = '';

    public static function make(string $heading, string $title, string $html, string $footer = ''): string
    {
        $writer = new self;
        $writer->paragraph([['text' => $heading, 'b' => true, 'color' => '3B6FE0', 'size' => 20]], null, true);
        $writer->paragraph([['text' => $title, 'b' => true, 'size' => 32]]);
        $writer->html($html);
        if ($footer !== '') {
            $writer->paragraph([['text' => '']]);
            foreach (explode("\n", $footer) as $line) {
                $writer->paragraph([['text' => $line, 'size' => 20, 'color' => '475569']]);
            }
        }

        return $writer->package();
    }

    private function html(string $html): void
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div id="__root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $dom->getElementById('__root');
        if ($root) {
            $this->blocks($root);
        }
    }

    /** Walk block-level content; loose inline content between blocks becomes its own paragraph. */
    private function blocks(DOMNode $parent, ?string $listMark = null): void
    {
        $inline = [];
        $flush = function () use (&$inline) {
            if ($inline && trim(implode('', array_column($inline, 'text'))) !== '' || array_filter($inline, fn ($r) => $r['br'] ?? false)) {
                $this->paragraph($inline);
            }
            $inline = [];
        };

        $number = 0;
        foreach ($parent->childNodes as $node) {
            $tag = $node instanceof DOMElement ? strtolower($node->tagName) : null;

            if (in_array($tag, ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'blockquote', 'pre'], true)) {
                $flush();
                if ($this->hasBlockChildren($node)) {
                    $this->blocks($node);

                    continue;
                }
                $size = ['h1' => 32, 'h2' => 28, 'h3' => 26, 'h4' => 24][$tag] ?? null;
                $runs = $this->runs($node, ['b' => $size !== null, 'size' => $size]);
                $this->paragraph($runs ?: [['text' => '']], $this->align($node));
            } elseif ($tag === 'ul' || $tag === 'ol') {
                $flush();
                $number = 0;
                foreach ($node->childNodes as $li) {
                    if ($li instanceof DOMElement && strtolower($li->tagName) === 'li') {
                        $number++;
                        $mark = $tag === 'ol' ? $number.'. ' : '• ';
                        $this->paragraph(array_merge([['text' => $mark]], $this->runs($li)), null, false, 360);
                    }
                }
            } elseif ($tag === 'table') {
                $flush();
                $this->table($node);
            } elseif ($tag === 'hr') {
                $flush();
                $this->paragraph([['text' => '']], null, true);
            } else {
                $inline = array_merge($inline, $this->runs($node instanceof DOMElement ? $node : $node, [], $node));
            }
        }
        $flush();
    }

    private function hasBlockChildren(DOMNode $node): bool
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['p', 'div', 'ul', 'ol', 'table', 'h1', 'h2', 'h3', 'h4'], true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, array<string, mixed>> runs of text with formatting */
    private function runs(DOMNode $node, array $format = [], ?DOMNode $single = null): array
    {
        $nodes = $single ? [$single] : iterator_to_array($node->childNodes);
        $runs = [];
        foreach ($nodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text = preg_replace('/\s+/u', ' ', $child->textContent);
                if ($text !== '') {
                    $runs[] = $format + ['text' => $text];
                }
            } elseif ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if ($tag === 'br') {
                    $runs[] = ['text' => '', 'br' => true];

                    continue;
                }
                $f = $format;
                if (in_array($tag, ['b', 'strong', 'th'], true)) {
                    $f['b'] = true;
                }
                if (in_array($tag, ['i', 'em'], true)) {
                    $f['i'] = true;
                }
                if ($tag === 'u') {
                    $f['u'] = true;
                }
                if ($tag === 'code') {
                    $f['mono'] = true;
                }
                $runs = array_merge($runs, $this->runs($child, $f));
            }
        }

        return $runs;
    }

    private function align(DOMNode $node): ?string
    {
        if ($node instanceof DOMElement && preg_match('/text-align:\s*(left|right|center|justify)/', $node->getAttribute('style'), $m)) {
            return $m[1] === 'justify' ? 'both' : $m[1];
        }

        return null;
    }

    private function paragraph(array $runs, ?string $align = null, bool $rule = false, int $indent = 0): void
    {
        $props = '';
        if ($align) {
            $props .= '<w:jc w:val="'.$align.'"/>';
        }
        if ($indent) {
            $props .= '<w:ind w:left="'.$indent.'"/>';
        }
        if ($rule) {
            $props .= '<w:pBdr><w:bottom w:val="single" w:sz="8" w:space="4" w:color="CBD5E1"/></w:pBdr>';
        }
        $xml = '<w:p>'.($props ? '<w:pPr>'.$props.'</w:pPr>' : '');
        foreach ($runs as $run) {
            if ($run['br'] ?? false) {
                $xml .= '<w:r><w:br/></w:r>';

                continue;
            }
            $rPr = '';
            $rPr .= ($run['b'] ?? false) ? '<w:b/>' : '';
            $rPr .= ($run['i'] ?? false) ? '<w:i/>' : '';
            $rPr .= ($run['u'] ?? false) ? '<w:u w:val="single"/>' : '';
            $rPr .= ($run['mono'] ?? false) ? '<w:rFonts w:ascii="Consolas" w:hAnsi="Consolas"/>' : '';
            $rPr .= isset($run['color']) ? '<w:color w:val="'.$run['color'].'"/>' : '';
            $rPr .= ($run['size'] ?? null) ? '<w:sz w:val="'.$run['size'].'"/>' : '';
            $xml .= '<w:r>'.($rPr ? '<w:rPr>'.$rPr.'</w:rPr>' : '').'<w:t xml:space="preserve">'.htmlspecialchars($run['text'], ENT_XML1).'</w:t></w:r>';
        }
        $this->body .= $xml.'</w:p>';
    }

    private function table(DOMElement $table): void
    {
        $rows = [];
        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array(strtolower($cell->tagName), ['td', 'th'], true)) {
                    $cells[] = $this->runs($cell, strtolower($cell->tagName) === 'th' ? ['b' => true] : []);
                }
            }
            $rows[] = $cells;
        }
        if (! $rows) {
            return;
        }

        $border = '<w:top w:val="single" w:sz="4" w:color="94A3B8"/><w:left w:val="single" w:sz="4" w:color="94A3B8"/><w:bottom w:val="single" w:sz="4" w:color="94A3B8"/><w:right w:val="single" w:sz="4" w:color="94A3B8"/><w:insideH w:val="single" w:sz="4" w:color="94A3B8"/><w:insideV w:val="single" w:sz="4" w:color="94A3B8"/>';
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>'.$border.'</w:tblBorders></w:tblPr>';
        foreach ($rows as $cells) {
            $xml .= '<w:tr>';
            foreach ($cells as $runs) {
                $saved = $this->body;
                $this->body = '';
                $this->paragraph($runs ?: [['text' => '']]);
                $xml .= '<w:tc>'.$this->body.'</w:tc>';
                $this->body = $saved;
            }
            $xml .= '</w:tr>';
        }
        $this->body .= $xml.'</w:tbl><w:p/>';
    }

    private function package(): string
    {
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .$this->body
            .'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1200" w:right="1200" w:bottom="1200" w:left="1200" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr>'
            .'</w:body></w:document>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="22"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults></w:styles>';

        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('word/styles.xml', $styles);
        $zip->close();

        $bytes = file_get_contents($path);
        @unlink($path);

        return $bytes;
    }
}
