<?php

namespace Itqan\TranslationEngine;

/**
 * The English fields whose words changed during this request, so the admin can
 * be told what happened to their translations after saving. One per request.
 */
class TranslationChangeLog
{
    /** @var array<int,true> */
    private array $sourceIds = [];

    public function add(int $sourceId): void
    {
        $this->sourceIds[$sourceId] = true;
    }

    public function clear(): void
    {
        $this->sourceIds = [];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_keys($this->sourceIds);
    }
}
