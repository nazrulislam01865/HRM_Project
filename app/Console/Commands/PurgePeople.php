<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeRemoval;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes every trace of the people whose name or email contains one of the given words: their employee records,
 * logins, files and emails are deleted, and wherever else the names appear (audit log, other people's documents
 * and notifications) they are replaced with "Former employee". Shows what it found and asks before changing anything.
 */
class PurgePeople extends Command
{
    protected $signature = 'hrm:purge-people {names* : Words to look for in names and emails} {--dry-run : Only show what would change} {--force : Do not ask for confirmation}';

    protected $description = 'Permanently remove people by name, and replace their names everywhere else';

    public const REPLACEMENT = 'Former employee';

    /** Framework tables, and wording that belongs to the code (hrm:translations-seed keeps it current). */
    private const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches', 'password_reset_tokens', 'languages'];

    public function handle(EmployeeRemoval $removal): int
    {
        $names = array_values(array_unique(array_filter(array_map('trim', $this->argument('names')), fn ($n) => mb_strlen($n) >= 3)));
        if (! $names) {
            $this->error('Give at least one name of three letters or more.');

            return self::FAILURE;
        }

        $like = function ($query, array $columns) use ($names) {
            foreach ($names as $name) {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'ilike', '%'.addcslashes($name, '%_\\').'%');
                }
            }
        };
        $employees = Employee::withoutGlobalScopes()->where(fn ($q) => $like($q, ['display_name', 'first_name', 'last_name', 'work_email']))->get();
        $users = User::where(fn ($q) => $like($q, ['name', 'email']))->orWhereIn('id', $employees->pluck('user_id')->filter())->get();
        // A matching login brings its employee record along, whatever that record is called.
        $employees = $employees->merge(Employee::withoutGlobalScopes()->whereIn('user_id', $users->pluck('id'))->get())->unique('id')->values();

        $terms = $this->terms($employees, $users);
        $pattern = $this->pattern($terms, $names);

        $this->line('Employees to delete: '.$employees->count());
        $employees->each(fn ($e) => $this->line("  {$e->employee_code}  {$e->display_name}  <{$e->work_email}>"));
        $this->line('Logins to delete: '.$users->count());
        $users->each(fn ($u) => $this->line("  {$u->name}  <{$u->email}>  ".($u->role?->name ?? 'no role')));
        $this->line('Other places the names appear now (some go with the records above, the rest are replaced with "'.self::REPLACEMENT.'"):');
        foreach ($this->scan($pattern) as $where => $count) {
            $this->line("  {$where}: {$count}");
        }

        // Never lock a company out.
        foreach (Company::whereIn('id', $users->pluck('company_id')->filter()->unique())->get() as $company) {
            $admins = User::superAdmins($company->id);
            if ($admins->isNotEmpty() && $admins->whereNotIn('id', $users->pluck('id'))->isEmpty()) {
                $this->error("This would remove the last Super Admin of {$company->name}. Create another one first (hrm:review-accounts or hrm:add-user).");

                return self::FAILURE;
            }
        }

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing was changed.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('Delete these people for good? This cannot be undone. Back up the database first.')) {
            $this->line('Nothing was changed.');

            return self::SUCCESS;
        }

        $companies = $employees->pluck('company_id')->merge($users->pluck('company_id'))->filter()->unique();
        foreach ($employees as $employee) {
            $removal->delete($employee);
        }
        DB::transaction(function () use ($users, $removal, $pattern, $terms, $companies) {
            foreach ($users as $user) {
                $removal->deleteUser($user->id);
            }
            // Emails to private addresses that were never a work email or a login.
            foreach (array_filter($terms, fn ($t) => str_contains($t, '@')) as $email) {
                DB::table('sent_emails')->whereRaw('lower(to_address) = ?', [mb_strtolower($email)])->delete();
            }
            DB::table('cache')->whereRaw('key ~* ?', [$this->sqlPattern($pattern)])->delete();
            $this->replace($pattern);
            foreach ($companies as $companyId) {
                AuditLog::withoutGlobalScopes()->create(['company_id' => $companyId, 'actor_name' => 'Server command', 'event' => 'Personal data removed',
                    'record_type' => 'Employee', 'record_label' => null, 'changes' => ['logins removed' => $users->where('company_id', $companyId)->count()]]);
            }
        });

        $left = $this->scan($pattern);
        foreach ($left as $where => $count) {
            $this->warn("Still found in {$where}: {$count}. Check it by hand.");
        }
        $this->info('Done. '.$employees->count().' employee(s) and '.$users->count().' login(s) removed.'.($left ? '' : ' The names no longer appear in the database.'));
        $this->line('Text inside uploaded files (PDF, Word, images) and server log files is not checked.');

        return $left ? self::FAILURE : self::SUCCESS;
    }

    /** Full names, emails and phone numbers of the people, longest first. @return array<int, string> */
    private function terms(Collection $employees, Collection $users): array
    {
        $terms = [...$users->pluck('name'), ...$users->pluck('email')];
        foreach ($employees as $e) {
            $data = $e->profile()->withoutGlobalScopes()->first()?->data ?? [];
            array_push($terms, $e->display_name, $e->work_email, trim($e->first_name.' '.$e->last_name), $data['full_legal_name'] ?? null, $data['personal_email'] ?? null);
            // A phone number counts only when nobody who stays uses it too (an office line, a placeholder).
            foreach (array_filter([$e->work_phone, $data['personal_phone'] ?? null]) as $phone) {
                $digits = preg_replace('/\D/', '', $phone);
                $shared = strlen($digits) < 10 ? collect() : Employee::withoutGlobalScopes()->whereNotIn('id', $employees->pluck('id'))
                    ->whereRaw("right(regexp_replace(coalesce(work_phone, ''), '\\D', '', 'g'), 10) = ?", [substr($digits, -10)])->pluck('employee_code');
                if ($shared->isNotEmpty()) {
                    $this->warn("The phone number {$phone} is also on {$shared->implode(', ')} and is left there. Change it by hand if it is private.");
                } elseif (strlen($digits) >= 10) {
                    $terms[] = $phone;
                }
            }
        }

        return collect($terms)->map(fn ($t) => trim((string) $t))->filter(fn ($t) => mb_strlen($t) >= 6)
            ->unique()->sortByDesc(fn ($t) => mb_strlen($t))->values()->all();
    }

    /** Full terms first (also as they look in a link), then any word or email that contains one of the names. */
    private function pattern(array $terms, array $names): string
    {
        $quote = fn (string $s) => preg_quote($s, '/');
        $parts = collect($terms)->flatMap(fn ($t) => [$t, rawurlencode($t), urlencode($t)])->unique()->map($quote);
        $names = implode('|', array_map($quote, $names));

        return $parts->push("[A-Za-z0-9._+-]*(?:{$names})[A-Za-z0-9._+-]*(?:@[A-Za-z0-9.-]+)?")->implode('|');
    }

    /** PostgreSQL reads the same expression; only the "\/" escape is PHP's own. */
    private function sqlPattern(string $pattern): string
    {
        return str_replace('\\/', '/', $pattern);
    }

    /** @return array<string, array<int, string>> table => text columns */
    private function columns(): array
    {
        $rows = DB::select("select c.table_name, c.column_name from information_schema.columns c
            join information_schema.tables t on t.table_name = c.table_name and t.table_schema = c.table_schema
            where c.table_schema = current_schema() and t.table_type = 'BASE TABLE'
            and c.data_type in ('text', 'character varying', 'json', 'jsonb') order by 1, 2");

        return collect($rows)->reject(fn ($r) => in_array($r->table_name, self::SKIP, true) || str_ends_with($r->column_name, 'password')
                || str_ends_with($r->column_name, '_path') || $r->column_name === 'remember_token')
            ->filter(fn ($r) => Schema::hasColumn($r->table_name, 'id'))
            ->groupBy('table_name')->map(fn ($g) => $g->pluck('column_name')->all())->all();
    }

    /** @return array<string, int> "table.column" => rows that contain a name */
    private function scan(string $pattern): array
    {
        $found = [];
        foreach ($this->columns() as $table => $columns) {
            foreach ($columns as $column) {
                if ($count = DB::table($table)->whereRaw("\"{$column}\"::text ~* ?", [$this->sqlPattern($pattern)])->count()) {
                    $found["{$table}.{$column}"] = $count;
                }
            }
        }

        return $found;
    }

    private function replace(string $pattern): void
    {
        foreach ($this->columns() as $table => $columns) {
            // Screen wording that is no longer in the code: remove the row, its key would otherwise keep the name.
            if ($table === 'translation_sources') {
                $this->dropStaleWording($pattern);

                continue;
            }
            foreach ($columns as $column) {
                foreach (DB::table($table)->whereRaw("\"{$column}\"::text ~* ?", [$this->sqlPattern($pattern)])->get(['id', $column]) as $row) {
                    DB::table($table)->where('id', $row->id)->update([$column => $this->clean($row->{$column}, $pattern)]);
                }
            }
        }
    }

    /** JSON is replaced value by value, so file paths and the structure stay as they are. */
    private function clean(string $value, string $pattern): string
    {
        $swap = fn (string $s) => preg_replace('/'.$pattern.'/iu', self::REPLACEMENT, $s) ?? $s;
        $json = in_array($value[0] ?? '', ['{', '['], true) ? json_decode($value, true) : null;
        if (! is_array($json)) {
            return $swap($value);
        }
        array_walk_recursive($json, function (&$v, $key) use ($swap) {
            if (is_string($v) && $key !== 'path') {
                $v = $swap($v);
            }
        });

        return json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function dropStaleWording(string $pattern): void
    {
        $sql = $this->sqlPattern($pattern);
        $ids = DB::table('translation_sources')->where(fn ($q) => $q->whereRaw('source_text ~* ?', [$sql])->orWhereRaw('source_key ~* ?', [$sql]))->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $translations = DB::table('translations')->whereIn('source_id', $ids)->pluck('id');
        if (Schema::hasColumn('translation_revisions', 'translation_id')) {
            DB::table('translation_revisions')->whereIn('translation_id', $translations)->delete();
        }
        foreach (['translation_suggestions', 'translation_requests', 'translations'] as $table) {
            DB::table($table)->whereIn('source_id', $ids)->delete();
        }
        DB::table('translation_sources')->whereIn('id', $ids)->delete();
    }
}
