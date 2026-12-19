<?php

namespace Itqan\TranslationEngine\Providers;

use Illuminate\Http\Client\Response;
use Itqan\ApiGateway\ApiCallException;
use Itqan\ApiGateway\ApiClient;
use Itqan\TranslationEngine\Contracts\TranslationProvider;
use Itqan\TranslationEngine\Languages;
use Itqan\TranslationEngine\TranslationProviderException;
use Itqan\TranslationEngine\TranslatorStatus;

/**
 * The real translator: OpenAI's Chat Completions API (model from
 * TRANSLATION_API_MODEL, e.g. gpt-6-luna).
 *
 * Only the English website text, its kind (heading, button...) and the
 * glossary are sent: never visitor data, emails or keys. The call goes
 * through ApiClient, which adds the time limits, retries, logging, budget,
 * circuit breaker and alerts required by the API standard. The answer is
 * checked here (complete, valid JSON, every item back) and then again by
 * TranslationValidator before anything is saved.
 */
class OpenAiTranslationProvider implements TranslationProvider
{
    /**
     * @param  string  $slot  "primary" (config translation.api, OpenAI) or "fallback"
     *                        (config translation.fallback: any AI with an OpenAI-style Chat Completions
     *                        API, used only when the primary one is down). Same request, same checks.
     */
    public function __construct(private readonly ApiClient $client, private readonly string $slot = 'primary') {}

    /** The backup translator: same code, its own settings, key and API health record. */
    public static function fallback(): self
    {
        return new self(app(ApiClient::class), 'fallback');
    }

    public function name(): string
    {
        return $this->slot === 'fallback'
            ? (trim((string) config('translation.fallback.name')) ?: 'fallback')
            : 'openai';
    }

    /** Setting of this slot: key, url or model. */
    private function setting(string $name): string
    {
        return (string) config(($this->slot === 'fallback' ? 'translation.fallback.' : 'translation.api.').$name);
    }

    private function integrationKey(): string
    {
        return $this->slot === 'fallback' ? TranslatorStatus::FALLBACK : TranslatorStatus::MAIN;
    }

    private function envPrefix(): string
    {
        return $this->slot === 'fallback' ? 'TRANSLATION_FALLBACK_API_' : 'TRANSLATION_API_';
    }

    public function translate(array $items, string $sourceLocale, string $targetLocale, array $context = []): array
    {
        $model = $this->setting('model');

        if ($model === '') {
            throw new TranslationProviderException($this->envPrefix().'MODEL is not set in .env.', category: ApiCallException::NOT_CONFIGURED, deferred: true, retryAfterSeconds: 3600);
        }

        $ids = array_map(fn (array $item) => (string) $item['id'], $items);
        $model = $this->modelFor($items, $model);
        $characters = array_sum(array_map(fn (array $item) => mb_strlen((string) $item['text']), $items));

        // Cost: the system message is the same for every call, every language and
        // every batch (fixed rules, then the glossary). Everything that changes is
        // in the user message after it. AI APIs bill a repeated prompt beginning
        // at a lower price (prompt caching), so this keeps the cacheable part long.
        $payload = [
            'model' => $model,
            'response_format' => $this->responseFormat(),
            'messages' => [
                ['role' => 'system', 'content' => $this->instructions((array) ($context['glossary'] ?? []))],
                ['role' => 'user', 'content' => json_encode([
                    'target_language' => app(Languages::class)->promptName($targetLocale),
                    'numbers' => $this->numbersRule($targetLocale),
                    'items' => array_map(fn (array $item) => [
                        'id' => (string) $item['id'],
                        'where' => $item['context'],
                        'format' => $item['format'],
                        'text' => $item['text'],
                    ], $items),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
        ];

        // A ceiling on the answer, from the length of the text, so a runaway answer
        // cannot cost more than the text is worth. Generous, so a normal answer is never cut.
        $perCharacter = max(0, (int) config('translation.cost.output_tokens_per_character', 3));
        if ($perCharacter > 0) {
            $payload[$this->slot === 'fallback' ? 'max_tokens' : 'max_completion_tokens'] = max(1000, $characters * $perCharacter + 200);
        }

        try {
            $result = $this->client->send($this->integrationKey(), [
                'operation' => 'translate',
                'method' => 'POST',
                'url' => $this->setting('url'),
                'token' => $this->setting('key'),
                'reference' => $context['reference'] ?? null,
                'correlation_id' => $context['correlation_id'] ?? null,
                'payload' => $payload,
                'validate' => fn (Response $response) => $this->read($response, $ids),
                'usage' => fn (Response $response) => [
                    'model' => $response->json('model'),
                    'input_tokens' => $response->json('usage.prompt_tokens'),
                    // Input tokens billed at the cached price (prompt caching).
                    'cached_input_tokens' => $response->json('usage.prompt_tokens_details.cached_tokens'),
                    'output_tokens' => $response->json('usage.completion_tokens'),
                ],
            ]);
        } catch (ApiCallException $e) {
            throw TranslationProviderException::fromApi($e);
        }

        return [
            'items' => $result['data'],
            'usage' => array_filter([
                'input_tokens' => $result['usage']['input_tokens'] ?? null,
                'cached_input_tokens' => $result['usage']['cached_input_tokens'] ?? null,
                'output_tokens' => $result['usage']['output_tokens'] ?? null,
                'attempts' => $result['attempts'],
                'correlation_id' => $result['correlation_id'],
            ], fn ($v) => $v !== null),
            'provider' => $this->name(),
            'model' => $result['usage']['model'] ?? $model,
        ];
    }

    /**
     * Checks the key and the model without translating anything and without
     * cost (standard item 26): asks OpenAI for the model's details.
     *
     * @return array{ok:bool,message:string,correlation_id:?string}
     */
    public function testConnection(): array
    {
        $model = $this->setting('model');

        if ($model === '') {
            return ['ok' => false, 'message' => $this->envPrefix().'MODEL is not set in .env.', 'correlation_id' => null];
        }

        $base = preg_replace('~/chat/completions/?$~', '', $this->setting('url'));

        try {
            $result = $this->client->send($this->integrationKey(), [
                'operation' => 'test_connection',
                'method' => 'GET',
                'url' => rtrim((string) $base, '/').'/models/'.rawurlencode($model),
                'token' => $this->setting('key'),
                'guard' => false,
                'retry' => false,
                'validate' => function (Response $response) {
                    if ($response->json('id') === null) {
                        throw new ApiCallException('The answer did not describe the model.', ApiCallException::INVALID_RESPONSE);
                    }

                    return $response->json('id');
                },
                'usage' => fn () => ['model' => $model],
            ]);
        } catch (ApiCallException $e) {
            return ['ok' => false, 'message' => ApiCallException::label($e->category).'. '.$e->getMessage(), 'correlation_id' => $e->correlationId];
        }

        return ['ok' => true, 'message' => 'Connected. The key works and the model "'.$result['data'].'" is available. Nothing was translated and nothing was charged.', 'correlation_id' => $result['correlation_id']];
    }

    /**
     * Reads and checks the answer: finished (not cut off or refused), valid
     * JSON, and exactly the requested items, each with text.
     *
     * @param  list<string>  $ids
     * @return array<string,string>
     */
    private function read(Response $response, array $ids): array
    {
        $choice = $response->json('choices.0');

        if (! is_array($choice)) {
            throw new ApiCallException('The answer had no translation in it.', ApiCallException::INVALID_RESPONSE);
        }

        if (! empty($choice['message']['refusal'])) {
            throw new ApiCallException('The translator refused: '.ApiClient::clean((string) $choice['message']['refusal']), ApiCallException::INVALID_RESPONSE);
        }

        $finish = $choice['finish_reason'] ?? null;

        if ($finish !== null && $finish !== 'stop') {
            throw new ApiCallException('The answer was not finished ('.$finish.'), so it was not used.', ApiCallException::INVALID_RESPONSE);
        }

        $decoded = json_decode((string) ($choice['message']['content'] ?? ''), true);
        $list = is_array($decoded) ? ($decoded['translations'] ?? null) : null;

        if (! is_array($list)) {
            throw new ApiCallException('The answer was not in the agreed JSON form.', ApiCallException::INVALID_RESPONSE);
        }

        $out = [];

        foreach ($list as $entry) {
            $id = is_array($entry) ? (string) ($entry['id'] ?? '') : '';
            $text = is_array($entry) ? ($entry['text'] ?? null) : null;

            if (! in_array($id, $ids, true) || ! is_string($text) || trim($text) === '' || isset($out[$id])) {
                throw new ApiCallException('The answer had a missing, empty, repeated or unknown item.', ApiCallException::INVALID_RESPONSE);
            }

            $out[$id] = $text;
        }

        if (count($out) !== count($ids)) {
            throw new ApiCallException('The answer did not include every item ('.count($out).' of '.count($ids).').', ApiCallException::INVALID_RESPONSE);
        }

        return $out;
    }

    /**
     * The fixed instructions: identical for every call while the glossary is
     * the same, so the API can bill them at its cached price. Nothing about
     * the target language is in here (it is in the user message).
     *
     * @param  list<string>  $glossary
     */
    private function instructions(array $glossary): string
    {
        $about = trim((string) config('translation.prompt.about')) ?: 'a website';
        $source = app(Languages::class)->find(Languages::source())?->promptName() ?? Languages::source();
        $keep = $glossary !== [] ? implode(', ', $glossary) : 'none';

        return <<<TXT
        You translate {$about} from {$source} into the language named in "target_language".

        Rules:
        1. Write natural, clear, professional text in the target language for business readers. Keep the meaning and tone; do not translate word for word, and do not add or leave out information.
        2. Never translate or transliterate these glossary words; copy them exactly as written, in Latin letters: {$keep}. Also keep company, product and people's names, email addresses, web addresses and symbols such as %, +, ® and © as they are. Write numbers as "numbers" says.
        3. HTML: keep every tag (for example <br>, <em>, <strong>) exactly as written and in the same order. Translate only the words between tags.
        4. "where" tells you where the text is shown. Button labels, menu items and tags must stay short.
        5. Format "lines": the same number of lines, each line translated on its own line; a line that starts with a mark ("## ", "### ", "- ", "1. " or "> ") keeps that mark at the start. Inside a line keep tags such as <strong>, <em>, <u> and <a href="..."> (do not change the href). Format "pairs": every line is "heading | text"; keep " | " between them and the same number of lines. Format "text" and "html": one piece of text.
        6. Do not add notes, quotes or explanations.

        Answer only with a JSON object of this form, with one entry for each item you were given:
        {"translations": [{"id": "the item id", "text": "the translation"}]}
        TXT;
    }

    /** How numbers are written in the target language. */
    private function numbersRule(string $targetLocale): string
    {
        $digits = app(Languages::class)->digits($targetLocale);

        return $digits !== null
            ? 'with the language\'s own digits ('.implode('', $digits).'), except inside names, codes, web and email addresses'
            : 'with the digits 0-9';
    }

    /**
     * Strict JSON Schema for the answer (structured outputs) on the main
     * translator: the answer always has the agreed form, so no call is wasted
     * on an answer that cannot be read. The backup (any OpenAI-style API) gets
     * plain JSON mode, which every such API supports.
     *
     * @return array<string,mixed>
     */
    private function responseFormat(): array
    {
        if ($this->slot === 'fallback' || ! config('translation.api.structured_output', true)) {
            return ['type' => 'json_object'];
        }

        return [
            'type' => 'json_schema',
            'json_schema' => [
                'name' => 'translations',
                'strict' => true,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['translations'],
                    'properties' => [
                        'translations' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'text'],
                                'properties' => ['id' => ['type' => 'string'], 'text' => ['type' => 'string']],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Short texts (labels, buttons, menu items) go to the small, cheaper model
     * when one is set (TRANSLATION_API_SMALL_MODEL); everything else to the main one.
     *
     * @param  list<array{text:string}>  $items
     */
    private function modelFor(array $items, string $model): string
    {
        $small = $this->slot === 'primary' ? trim((string) config('translation.api.small_model')) : '';
        $limit = (int) config('translation.cost.small_text_characters', 120);

        if ($small === '' || $limit <= 0) {
            return $model;
        }

        foreach ($items as $item) {
            if (mb_strlen((string) $item['text']) > $limit || ($item['format'] ?? 'text') === 'html') {
                return $model;
            }
        }

        return $small;
    }
}
