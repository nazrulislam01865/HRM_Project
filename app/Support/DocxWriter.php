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

    /** @var array{color?: string, logo?: ?string, logo_type?: ?string, footer?: array{left: string, center: string, right: string}} */
    private array $brand = [];

    /**
     * @param  string  $footer  closing lines after the text (the signature block)
     * @param  array  $brand  company colour and logo for the page header, and the left / centre / right page footer
     */
    public static function make(string $heading, string $title, string $html, string $footer = '', array $brand = []): string
    {
        $writer = new self;
        $writer->brand = $brand;
        $writer->heading = $heading;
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

    private string $heading = '';

    private const NS = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

    /** Page header on every page: the company logo (if any) and the heading in the company colour. */
    private function headerXml(): string
    {
        $color = ltrim($this->brand['color'] ?? '#3B6FE0', '#');
        $logo = '';
        if (! empty($this->brand['logo']) && ($size = @getimagesizefromstring($this->brand['logo']))) {
            $cy = 400000; // about 1.1 cm tall
            $cx = (int) min(2400000, round($cy * $size[0] / max(1, $size[1])));
            $logo = '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="114300"><wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="1" name="Logo"/>'
                .'<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
                .'<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="0" name="logo"/><pic:cNvPicPr/></pic:nvPicPr>'
                .'<pic:blipFill><a:blip r:embed="rIdLogo"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
                .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic>'
                .'</a:graphicData></a:graphic></wp:inline></w:drawing></w:r><w:r><w:t xml:space="preserve"> </w:t></w:r>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr '.self::NS.' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing">'
            .'<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="12" w:space="4" w:color="'.$color.'"/></w:pBdr><w:spacing w:after="0"/></w:pPr>'
            .$logo.'<w:r><w:rPr><w:b/><w:color w:val="'.$color.'"/><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">'.$this->xml($this->heading).'</w:t></w:r></w:p></w:hdr>';
    }

    /** Page footer: left, centre and right text on tab stops; {{page}} / {{pages}} become Word page fields. */
    private function footerXml(): string
    {
        $slots = $this->brand['footer'] ?? [];
        $runs = '';
        foreach (['left', 'center', 'right'] as $i => $slot) {
            if ($i > 0) {
                $runs .= '<w:r><w:tab/></w:r>';
            }
            foreach (preg_split('/(\{\{\s*pages?\s*\}\})/', (string) ($slots[$slot] ?? ''), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
                $field = trim($part, '{} ');
                $runs .= in_array($field, ['page', 'pages'], true)
                    ? '<w:fldSimple w:instr=" '.($field === 'page' ? 'PAGE' : 'NUMPAGES').' "><w:r><w:rPr><w:sz w:val="16"/><w:color w:val="64748B"/></w:rPr><w:t>1</w:t></w:r></w:fldSimple>'
                    : '<w:r><w:rPr><w:sz w:val="16"/><w:color w:val="64748B"/></w:rPr><w:t xml:space="preserve">'.$this->xml($part).'</w:t></w:r>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr '.self::NS.'>'
            .'<w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="4" w:space="4" w:color="CBD5E1"/></w:pBdr>'
            .'<w:tabs><w:tab w:val="center" w:pos="4753"/><w:tab w:val="right" w:pos="9506"/></w:tabs><w:spacing w:after="0"/></w:pPr>'
            .$runs.'</w:p></w:ftr>';
    }

    private function xml(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function package(): string
    {
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document '.self::NS.'><w:body>'
            .$this->body
            .'<w:sectPr><w:headerReference w:type="default" r:id="rIdHeader"/><w:footerReference w:type="default" r:id="rIdFooter"/>'
            .'<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1300" w:right="1200" w:bottom="1200" w:left="1200" w:header="560" w:footer="560" w:gutter="0"/></w:sectPr>'
            .'</w:body></w:document>';
        $logoType = ! empty($this->brand['logo']) ? ($this->brand['logo_type'] ?? 'png') : null;

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="22"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults></w:styles>';

        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .($logoType ? '<Default Extension="'.$logoType.'" ContentType="image/'.$logoType.'"/>' : '')
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/styles" Target="styles.xml"/>'
            .'<Relationship Id="rIdHeader" Type="'.$rel.'/header" Target="header1.xml"/><Relationship Id="rIdFooter" Type="'.$rel.'/footer" Target="footer1.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('word/styles.xml', $styles);
        $zip->addFromString('word/header1.xml', $this->headerXml());
        $zip->addFromString('word/footer1.xml', $this->footerXml());
        if ($logoType) {
            $zip->addFromString('word/media/logo.'.$logoType, $this->brand['logo']);
            $zip->addFromString('word/_rels/header1.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdLogo" Type="'.$rel.'/image" Target="media/logo.'.$logoType.'"/></Relationships>');
        }
        $zip->close();

        $bytes = file_get_contents($path);
        @unlink($path);

        return $bytes;
    }
}
