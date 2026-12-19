<?php

namespace Itqan\TranslationEngine;

use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Itqan\TranslationEngine\Contracts\SourceProvider;
use Itqan\TranslationEngine\Sources\AttributeSourceProvider;
use Itqan\TranslationEngine\Sources\PageTextProvider;

/**
 * Every translatable field of the project, from the source providers the
 * project configured (config/translation.php: models, sources, page_text).
 * The engine itself knows no project model, table or page.
 */
class TranslationRegistry
{
    /** Fixed wording of the page templates: no record, the key is "group.name". */
    public const TYPE_PAGE_TEXT = PageTextProvider::TYPE;

    public const PAGE_TEXT_GROUP = PageTextProvider::GROUP;

    /** @var list<SourceProvider>|null */
    private ?array $providers = null;

    /** @var array<string,class-string>|null */
    private ?array $types = null;

    private ?array $groups = null;

    public function __construct(private readonly Container $container) {}

    /** @return list<SourceProvider> */
    public function providers(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }

        $providers = [$this->container->make(AttributeSourceProvider::class)];

        foreach ((array) config('translation.sources', []) as $class) {
            $provider = $this->container->make($class);

            if (! $provider instanceof SourceProvider) {
                throw new InvalidArgumentException($class.' (translation.sources) must implement '.SourceProvider::class.'.');
            }

            $providers[] = $provider;
        }

        $providers[] = $this->container->make(PageTextProvider::class);

        return $this->providers = $providers;
    }

    /** @return array<string,class-string> subject type => model class, for every watched model */
    public function types(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $types = [];

        foreach ($this->providers() as $provider) {
            foreach ($provider->types() as $type => $class) {
                if (isset($types[$type]) && $types[$type] !== $class) {
                    throw new InvalidArgumentException('Two translation sources use the subject type "'.$type.'".');
                }

                $types[$type] = $class;
            }
        }

        return $this->types = $types;
    }

    public function typeOf(Model $model): ?string
    {
        $type = array_search($model::class, $this->types(), true);

        return $type === false ? null : $type;
    }

    /** @return list<TranslatableField> every registered field of the project */
    public function all(): array
    {
        $fields = [];

        foreach ($this->providers() as $provider) {
            foreach ($provider->all() as $field) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /** @return list<TranslatableField> the fixed wording of the page templates */
    public function pageTextFields(): array
    {
        return array_values([...$this->container->make(PageTextProvider::class)->all()]);
    }

    /** @return list<TranslatableField> the registered fields of one record */
    public function fieldsFor(Model $model): array
    {
        foreach ($this->providers() as $provider) {
            if (in_array($model::class, $provider->types(), true)) {
                return $provider->fieldsFor($model);
            }
        }

        return [];
    }

    /** @return list<Model> records whose fields change with this one */
    public function dependents(Model $model): array
    {
        foreach ($this->providers() as $provider) {
            if (in_array($model::class, $provider->types(), true)) {
                return array_values([...$provider->dependents($model)]);
            }
        }

        return [];
    }

    /** @return array<string,array{label:string,url:?string}> group key => readable name and edit page */
    public function groups(): array
    {
        if ($this->groups !== null) {
            return $this->groups;
        }

        $groups = [];

        foreach ($this->providers() as $provider) {
            $groups += $provider->groups();
        }

        return $this->groups = $groups;
    }
}
