<?php

declare(strict_types=1);

namespace Palworld;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * What is looked after on a server by itself: restarts at fixed times and the memory.
 *
 * @property int $server_id
 * @property int|null $user_id
 * @property bool $watched
 * @property array{on: bool, times: list<string>, days: list<int>, zone: string, minutes: list<int>, message: string, copy: bool}|null $restart
 * @property array{on: bool, warn: int, limit: int, minutes: list<int>}|null $memory
 * @property int|null $next_at
 * @property string|null $note
 * @property list<array{int, int, int, int}>|null $samples time, megabytes, players, frames
 */
final class Plan extends Model
{
    /** One every five minutes for two days. */
    public const int SAMPLES = 576;

    protected $table = 'palworld_plans';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['watched' => 'boolean', 'restart' => 'array', 'memory' => 'array', 'samples' => 'array', 'next_at' => 'integer'];

    public static function of(Server $server): self
    {
        return self::query()->find($server->id) ?? new self(['server_id' => $server->id, 'watched' => true]);
    }

    public function user(): ?User
    {
        return $this->user_id === null ? null : User::query()->find($this->user_id);
    }

    /**
     * The next of these times after $after. Read in the zone of the person, so that it stays five in the morning when the clocks change.
     *
     * @param  list<string>  $times  "05:00"
     * @param  list<int>  $days  1 Monday to 7 Sunday
     */
    public static function next(array $times, array $days, string $zone, int $after): ?int
    {
        $home = new DateTimeZone($zone);
        $day = (new DateTimeImmutable("@$after"))->setTimezone($home)->setTime(0, 0);
        sort($times);
        for ($more = 0; $more <= 8; $more++) {
            $one = $day->modify("+$more day");
            if (! in_array((int) $one->format('N'), $days, true)) {
                continue;
            }
            foreach ($times as $time) {
                [$hour, $minute] = array_map(intval(...), explode(':', $time));
                $at = $one->setTime($hour, $minute)->getTimestamp();
                if ($at > $after) {
                    return $at;
                }
            }
        }

        return null;
    }
}
