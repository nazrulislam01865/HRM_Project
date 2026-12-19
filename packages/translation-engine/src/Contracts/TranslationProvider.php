<?php

namespace Itqan\TranslationEngine\Contracts;

use Itqan\TranslationEngine\TranslationProviderException;

/**
 * A machine translator (spec 2.3). Only the queue worker calls it, never a page.
 */
interface TranslationProvider
{
    /**
     * @param  list<array{id:string,text:string,context:string,format:string}>  $items
     * @param  array<string,mixed>  $context  e.g. ['glossary' => [...]]
     * @return array{items: array<string,string>, usage: array<string,mixed>, provider: string, model: ?string}
     *
     * @throws TranslationProviderException
     */
    public function translate(array $items, string $sourceLocale, string $targetLocale, array $context = []): array;

    /** Short name saved with every result, e.g. "fake" or "openai". */
    public function name(): string;
}
