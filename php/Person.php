<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;

/**
 * Somebody who was in the game. Kept: the account, the name, the level, when. Never the address or the place in the world.
 *
 * @property string $account
 * @property string $name
 * @property int|null $level
 * @property int $minutes
 * @property int $first_at
 * @property int $last_at
 */
final class Person extends Model
{
    /** Longer nobody is remembered who does not come back. */
    private const int DAYS = 180;

    protected $table = 'palworld_people';

    protected $guarded = [];

    public $timestamps = false;

    /** @param list<array<string, mixed>> $players */
    public static function saw(Server $server, array $players): void
    {
        $now = time();
        foreach ($players as $one) {
            $person = self::query()->firstOrNew(['server_id' => $server->id, 'account' => mb_substr((string) $one['id'], 0, 90)], ['first_at' => $now, 'last_at' => 0, 'minutes' => 0, 'name' => '']);
            // Asked every minute; after a longer break only the minute itself counts.
            $person->minutes += $now - $person->last_at < 45 ? 0 : 1;
            $person->last_at = $now;
            $person->name = mb_substr((string) $one['name'], 0, 100) ?: $person->name;
            $person->level = $one['level'] ?? $person->level;
            $person->save();
        }
        random_int(0, 500) === 0 && self::query()->where('last_at', '<', $now - self::DAYS * 86_400)->limit(1000)->delete();
    }
}
