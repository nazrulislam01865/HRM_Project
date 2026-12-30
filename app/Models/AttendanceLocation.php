<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\IpUtils;

/** LA-15: a workplace and how attendance is recorded there. */
class AttendanceLocation extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    public const METHODS = ['web' => 'Web, from anywhere', 'network' => 'Web, office network only', 'device' => 'Attendance terminal only'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return array<int, string> */
    public static function split(?string $networks): array
    {
        return preg_split('/[\s,;]+/', (string) $networks, -1, PREG_SPLIT_NO_EMPTY);
    }

    /** Why a check-in on the web page is refused from this address, or null when it is allowed. */
    public function refusal(?string $ip): ?string
    {
        return match (true) {
            $this->method === 'device' => 'Your attendance is recorded by the terminal at your workplace, not on this page.',
            $this->method === 'network' && ! ($ip && IpUtils::checkIp($ip, self::split($this->networks))) => 'You can only check in from the office network. If that is not possible today, ask for a correction.',
            default => null,
        };
    }
}
