<?php

namespace App\Support;

use App\Services\DocumentService;
use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Fills {{placeholders}} in a Word (.docx) file.
 *
 * Word often splits "{{employee_name}}" over several text runs, so placeholders are found per
 * paragraph: the paragraph's text is joined, filled, and written back into its first run.
 * Paragraphs without placeholders are left exactly as they were.
 */
class WordMerge
{
    private const PARTS = '#^word/(document|header\d*|footer\d*)\.xml$#';

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** @return array<int, string> placeholder keys in order of appearance */
    public static function keys(string $path): array
    {
        $text = implode("\n", array_map(fn ($xml) => implode("\n", self::paragraphs($xml)), self::parts($path)));

        return app(DocumentService::class)->keys($text);
    }

    /** Plain text of the document with the values filled in (for the on-screen preview). */
    public static function previewText(string $path, array $values): string
    {
        $paragraphs = self::paragraphs(self::parts($path)['word/document.xml'] ?? '');

        return implode("\n", array_map(fn ($p) => self::fillText($p, $values), $paragraphs));
    }

    /** A copy of the .docx with every placeholder replaced; returns the new file's bytes. */
    public static function fill(string $path, array $values): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'merge');
        copy($path, $tmp);
        $zip = new ZipArchive;
        if ($zip->open($tmp) !== true) {
            throw new RuntimeException('The Word file could not be opened.');
        }
        foreach (self::parts($path) as $name => $xml) {
            $zip->addFromString($name, self::fillXml($xml, $values));
        }
        $zip->close();
        $bytes = file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    /** @return array<string, string> part name => XML */
    private static function parts(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The Word file could not be opened.');
        }
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match(self::PARTS, $name)) {
                $parts[$name] = (string) $zip->getFromIndex($i);
            }
        }
        $zip->close();
        if (! isset($parts['word/document.xml'])) {
            throw new RuntimeException('This is not a Word (.docx) file.');
        }

        return $parts;
    }

    private static function dom(string $xml): array
    {
        $dom = new DOMDocument;
        $dom->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE);
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', self::W);

        return [$dom, $xp];
    }

    /** @return array<int, string> */
    private static function paragraphs(string $xml): array
    {
        if ($xml === '') {
            return [];
        }
        [, $xp] = self::dom($xml);
        $out = [];
        foreach ($xp->query('//w:p') as $p) {
            $out[] = implode('', array_map(fn ($t) => $t->textContent, iterator_to_array($xp->query('.//w:t', $p))));
        }

        return $out;
    }

    private static function fillText(string $text, array $values): string
    {
        $service = app(DocumentService::class);

        return preg_replace_callback('/\{\{\s*([A-Za-z0-9_ ]+?)\s*\}\}/', function ($m) use ($values, $service) {
            $key = DocumentService::normalize($m[1]);
            $value = $service->display($key, $values[$key] ?? '');

            return $value !== '' ? $value : '________';
        }, $text);
    }

    private static function fillXml(string $xml, array $values): string
    {
        [$dom, $xp] = self::dom($xml);
        foreach ($xp->query('//w:p') as $p) {
            $runs = iterator_to_array($xp->query('.//w:t', $p));
            $text = implode('', array_map(fn ($t) => $t->textContent, $runs));
            if (! $runs || ! str_contains($text, '{{')) {
                continue;
            }
            $filled = self::fillText($text, $values);
            if ($filled === $text) {
                continue;
            }
            $runs[0]->textContent = $filled;
            $runs[0]->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            foreach (array_slice($runs, 1) as $t) {
                $t->textContent = '';
            }
        }

        return $dom->saveXML();
    }
}
