<?php

namespace Itqan\TranslationEngine\Contracts;

use Illuminate\Database\Eloquent\Model;
use Itqan\TranslationEngine\TranslatableField;

/**
 * Tells the engine which source-language fields a project has and what they
 * say. The engine never names a project's models or tables itself: a project
 * lists its providers in config('translation.sources').
 *
 * Build fields with TranslatableField::make(), which sets the format, the
 * context and whether the text has words worth translating.
 */
interface SourceProvider
{
    /**
     * Subject type => model class, for the records this provider describes.
     * The engine watches their saves and deletes. A subject type is a short,
     * stable name saved with every source (never change it once used).
     *
     * @return array<string,class-string<Model>>
     */
    public function types(): array;

    /** @return iterable<TranslatableField> every field this provider knows right now */
    public function all(): iterable;

    /** @return list<TranslatableField> the fields of one record of a type it describes */
    public function fieldsFor(Model $model): array;

    /**
     * Records whose fields change with this one (for example, hiding a section
     * hides the words of its items). Usually none.
     *
     * @return iterable<Model>
     */
    public function dependents(Model $model): iterable;

    /**
     * Readable names of the groups this provider uses, and the admin page where
     * their source text is edited (for "Back to …" links). URL may be null.
     * An optional list_label is used in the admin's filter list instead of label.
     *
     * @return array<string,array{label:string,url:?string,list_label?:string}>
     */
    public function groups(): array;
}
