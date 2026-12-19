<?php

namespace Itqan\TranslationEngine;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Itqan\TranslationEngine\Models\TranslationMemory;
use Throwable;

/**
 * Translation memory shared by projects of the same client (config
 * translation.memory.shared). Each project points 'connection' at the same
 * database and uses the same 'scope' name; a text translated by one project
 * is then reused by the others instead of being paid for again.
 *
 * Off by default. Only checked, real translations are shared (never demo
 * text), and an entry switched off in one project's admin is no longer
 * offered to the others. A problem with the shared database is logged and
 * never stops a translation: the project simply uses its own memory.
 */
class SharedMemory
{
    public function enabled(): bool
    {
        return (bool) config('translation.memory.shared.enabled', false)
            && $this->scope() !== ''
            && config('translation.driver') !== 'fake';
    }

    public function scope(): string
    {
        return trim((string) config('translation.memory.shared.scope', ''));
    }

    /** A shared translation for this memory key, or null. */
    public function find(string $memoryKey): ?object
    {
        if (! $this->enabled()) {
            return null;
        }

        try {
            return $this->table()
                ->where('scope', $this->scope())
                ->where('memory_key', $memoryKey)
                ->where('reusable', true)
                ->first();
        } catch (Throwable $e) {
            Log::warning('[Translation] Shared memory could not be read: '.$e::class);

            return null;
        }
    }

    /** Offers a project's checked translation to the other projects. An existing shared entry is kept. */
    public function share(TranslationMemory $entry): void
    {
        if (! $this->enabled() || $entry->origin === 'fake' || $entry->provider === 'fake' || ! $entry->reusable) {
            return;
        }

        try {
            $this->table()->insertOrIgnore([
                'scope' => $this->scope(),
                'memory_key' => $entry->memory_key,
                'source_locale' => $entry->source_locale,
                'target_locale' => $entry->target_locale,
                'format' => $entry->format,
                'source_text' => $entry->source_text,
                'value' => $entry->value,
                'provider' => $entry->provider,
                'model' => $entry->model,
                'project' => (string) config('app.name'),
                'reusable' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('[Translation] Shared memory could not be written: '.$e::class);
        }
    }

    /** An entry an admin switched off here is not offered to other projects any more. */
    public function withdraw(string $memoryKey): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $this->table()->where('scope', $this->scope())->where('memory_key', $memoryKey)
                ->update(['reusable' => false, 'updated_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('[Translation] Shared memory could not be updated: '.$e::class);
        }
    }

    /** Makes the shared table on the shared connection if it is not there yet. */
    public function install(): bool
    {
        $schema = Schema::connection($this->connection());
        $table = $this->tableName();

        if ($schema->hasTable($table)) {
            return false;
        }

        $schema->create($table, function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 60);
            $table->char('memory_key', 64);
            $table->string('source_locale', 10);
            $table->string('target_locale', 10);
            $table->string('format', 20);
            $table->longText('source_text');
            $table->longText('value');
            $table->string('provider', 40);
            $table->string('model', 120)->nullable();
            // Which project made it, for the admins.
            $table->string('project', 100)->nullable();
            $table->boolean('reusable')->default(true);
            $table->timestamps();

            $table->unique(['scope', 'memory_key']);
        });

        return true;
    }

    /** @return array{entries:int,reusable:int}|null counts for this scope, or null when it cannot be read */
    public function counts(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        try {
            $query = $this->table()->where('scope', $this->scope());

            return ['entries' => (clone $query)->count(), 'reusable' => (clone $query)->where('reusable', true)->count()];
        } catch (Throwable) {
            return null;
        }
    }

    private function table(): Builder
    {
        return DB::connection($this->connection())->table($this->tableName());
    }

    private function connection(): ?string
    {
        return config('translation.memory.shared.connection') ?: null;
    }

    private function tableName(): string
    {
        return (string) config('translation.memory.shared.table', 'translation_shared_memory');
    }
}
