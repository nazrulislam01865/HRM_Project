<?php

namespace App\Support;

use Attribute;

/**
 * Put on a public Livewire method: the call is refused (403) unless the signed-in user
 * holds at least one of the given permission keys. Checked in AppServiceProvider.
 */
#[Attribute(Attribute::TARGET_METHOD)]
class RequiresPermission
{
    /** @var array<int, string> */
    public array $keys;

    public function __construct(string ...$keys)
    {
        $this->keys = $keys;
    }
}
