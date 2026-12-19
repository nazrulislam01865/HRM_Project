<?php

namespace Itqan\TranslationEngine\Providers;

use Itqan\TranslationEngine\Contracts\TranslationProvider;
use Itqan\TranslationEngine\LanguageCatalogue;
use Itqan\TranslationEngine\Languages;
use Itqan\TranslationEngine\Models\Language;

/**
 * Free stand-in translator for trying the workflow. It does not translate:
 * it puts a marker such as "[বাংলা ডেমো]" in front of the English, so demo
 * text can never be mistaken for a real translation. Its results are saved
 * with provider "fake" and are never reused once a real translator is on.
 */
class FakeTranslationProvider implements TranslationProvider
{
    /** The demo marker of every language of the project. */
    public static function markers(): array
    {
        $catalogue = app(LanguageCatalogue::class);

        return Language::query()->get(['code', 'native_name'])
            ->map(fn ($language) => $catalogue->demoMarker($language->code, $language->native_name))->unique()->values()->all();
    }

    public function name(): string
    {
        return 'fake';
    }

    public function translate(array $items, string $sourceLocale, string $targetLocale, array $context = []): array
    {
        $marker = app(LanguageCatalogue::class)->demoMarker($targetLocale, app(Languages::class)->find($targetLocale)?->native_name);
        $out = [];

        foreach ($items as $item) {
            $out[$item['id']] = match ($item['format']) {
                'lines' => $this->eachLine($item['text'], function (string $line) use ($marker): string {
                    // a story line keeps its mark ("## ", "- ", "1. ", "> ") first
                    return preg_match('/^(#{2,3} |- |> |\d+\. )(.*)$/su', $line, $m)
                        ? $m[1].$marker.' '.$m[2]
                        : $marker.' '.$line;
                }),
                'pairs' => $this->eachLine($item['text'], fn (string $line) => implode(' | ', array_map(
                    fn (string $part) => $marker.' '.trim($part),
                    explode('|', $line)
                ))),
                default => $marker.' '.$item['text'],
            };
        }

        return [
            'items' => $out,
            'usage' => ['items' => count($items), 'characters' => array_sum(array_map(fn ($i) => mb_strlen($i['text']), $items))],
            'provider' => $this->name(),
            'model' => null,
        ];
    }

    private function eachLine(string $text, callable $map): string
    {
        return implode("\n", array_map(
            fn (string $line) => trim($line) === '' ? $line : $map($line),
            explode("\n", $text)
        ));
    }
}
