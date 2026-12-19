<?php

namespace Itqan\TranslationEngine\Sources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Itqan\TranslationEngine\Attributes\Translatable;
use Itqan\TranslationEngine\Contracts\SourceProvider;
use Itqan\TranslationEngine\TranslatableField;
use ReflectionClass;

/**
 * Fields of the models listed in config('translation.models'), described by
 * their #[Translatable] attribute. The attributes are read once per process.
 */
class AttributeSourceProvider implements SourceProvider
{
    /** @var array<class-string,Translatable>|null */
    private ?array $definitions = null;

    public function types(): array
    {
        $types = [];

        foreach ($this->definitions() as $class => $definition) {
            $types[$this->typeName($class, $definition)] = $class;
        }

        return $types;
    }

    public function all(): iterable
    {
        foreach ($this->definitions() as $class => $definition) {
            $query = $class::query();

            if ($definition->scope) {
                $query->{$definition->scope}();
            }

            foreach ($query->orderBy((new $class)->getKeyName())->get() as $model) {
                yield from $this->fieldsFor($model);
            }
        }
    }

    public function fieldsFor(Model $model): array
    {
        $definition = $this->definitions()[$model::class] ?? null;

        if ($definition === null) {
            return [];
        }

        $type = $this->typeName($model::class, $definition);
        $group = $definition->group ?? $type;
        $active = $definition->active === null || (bool) $model->getAttribute($definition->active);
        $recordLabel = $this->fill($definition->label ?? (Str::headline($group).' › #{'.$model->getKeyName().'}'), $model);
        $fields = [];

        foreach ($definition->fields as $field => $options) {
            $options = is_string($options) ? ['context' => $options] : (array) $options;
            $suffix = $options['label'] ?? null;

            $fields[] = TranslatableField::make(
                $type,
                (string) $model->getKey(),
                $field,
                $this->read($model, $field),
                (string) ($options['type'] ?? 'text'),
                $options['context'] ?? null,
                $active,
                $group,
                $suffix ? $recordLabel.' › '.$suffix : $recordLabel,
            );
        }

        return $fields;
    }

    public function dependents(Model $model): iterable
    {
        return [];
    }

    public function groups(): array
    {
        $groups = [];

        foreach ($this->definitions() as $class => $definition) {
            $key = $definition->group ?? $this->typeName($class, $definition);
            $groups[$key] = [
                'label' => $definition->groupLabel ?? Str::headline($key),
                'url' => $definition->editRoute && Route::has($definition->editRoute) ? route($definition->editRoute) : null,
            ];
        }

        return $groups;
    }

    /** @return array<class-string,Translatable> */
    private function definitions(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $this->definitions = [];

        foreach ((array) config('translation.models', []) as $class) {
            $attribute = (new ReflectionClass($class))->getAttributes(Translatable::class)[0] ?? null;

            if ($attribute === null) {
                throw new InvalidArgumentException($class.' is listed in translation.models but has no #[Translatable] attribute.');
            }

            $this->definitions[$class] = $attribute->newInstance();
        }

        return $this->definitions;
    }

    private function typeName(string $class, Translatable $definition): string
    {
        return $definition->type ?? Str::snake(class_basename($class));
    }

    /** A plain value, or "column.key" inside a JSON column. Lists become one line each. */
    private function read(Model $model, string $field): string
    {
        $value = str_contains($field, '.')
            ? Arr::get((array) $model->getAttribute(Str::before($field, '.')), Str::after($field, '.'))
            : $model->getAttribute($field);

        if (is_array($value)) {
            $value = implode("\n", array_map('strval', $value));
        }

        return (string) ($value ?? '');
    }

    /** "Header menu › {label}" with the record's values. */
    private function fill(string $template, Model $model): string
    {
        return preg_replace_callback('/\{([a-z0-9_]+)\}/i', fn (array $m) => (string) $model->getAttribute($m[1]), $template) ?? $template;
    }
}
