<?php

namespace Itqan\TranslationEngine\Attributes;

use Attribute;

/**
 * Marks an Eloquent model whose fields are translated. List the model in
 * config('translation.models').
 *
 *   #[Translatable(
 *       type: 'menu_item',                 // stable name saved with each source
 *       group: 'header_menu',              // where it sits, for the admin
 *       fields: ['label' => 'navigation_label', 'settings.note' => ['context' => 'body_text', 'label' => 'Note']],
 *       label: 'Header menu › {label}',    // {attribute} is replaced from the record
 *       active: 'is_active',               // boolean attribute; inactive records are not translated
 *       scope: 'published',                // optional local scope for "all records"
 *   )]
 *
 * A field is an attribute name, or "column.key" for a value inside a JSON
 * column. Its value is a context hint for the translator (string), or an
 * array with 'context', 'label' (added after the record label) and 'type'
 * (text, textarea, html, lines).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Translatable
{
    /** @param array<string,string|array{context?:string,label?:?string,type?:string}> $fields */
    public function __construct(
        public readonly array $fields,
        public readonly ?string $type = null,
        public readonly ?string $group = null,
        public readonly ?string $label = null,
        public readonly ?string $active = null,
        public readonly ?string $scope = null,
        public readonly ?string $groupLabel = null,
        public readonly ?string $editRoute = null,
    ) {}
}
