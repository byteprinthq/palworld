<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Support\Facades\Cache;

/**
 * What the running game says and what it can be told. First through its interface (Door); without that through the console, where the usual eggs
 * hand every line to RCON. RCON is on its way out: its maker says it will stop working, and it cuts a message at the first space.
 */
final readonly class Game
{
    /** An account as the game writes it: steam_7656..., gdk_2535..., ps5_... Whatever kind comes next has the same shape. */
    public const string ACCOUNT = '/^[a-z][a-z0-9]{1,15}_[0-9A-Za-z-]{1,64}$/D';

    private Door $door;

    public function __construct(private Place $place, private Console $console)
    {
        $this->door = new Door($place);
    }

    /**
     * @return array{way: string, version: ?string, name: ?string, fps: ?float, days: ?int, bases: ?int, most: ?int, uptime: ?int, players: list<array<string, mixed>>}|null null: the game does not answer
     */
    public function look(bool $new = false): ?array
    {
        $key = 'palworld:look:'.$this->place->server->id;
        $known = $new ? null : Cache::get($key);
        if (is_array($known)) {
            return $known;
        }
        $answers = $this->door->ask(['info' => ['info'], 'metrics' => ['metrics'], 'players' => ['players']]);
        $found = $answers === null ? $this->rcon() : self::understand($answers);
        $found === null || Cache::put($key, $found, 5);

        return $found;
    }

    /** The answers are nonsense until shown otherwise: only what has the right shape is taken. @param array<string, array{status: int, body: string}> $answers */
    public static function understand(array $answers): ?array
    {
        if (($answers['info']['status'] ?? 0) === 401) {
            throw new Refused('password');
        }
        $read = function (string $name) use ($answers): array {
            $found = ($answers[$name]['status'] ?? 0) === 200 ? json_decode($answers[$name]['body'], true, 16) : null;

            return is_array($found) ? $found : [];
        };
        [$info, $metrics, $players] = [$read('info'), $read('metrics'), $read('players')];
        if ($info === [] && $metrics === []) {
            return null;
        }
        $number = fn (mixed $value): int|float|null => is_int($value) || (is_float($value) && is_finite($value)) ? $value : null;
        $text = fn (mixed $value, int $most): ?string => is_string($value) ? mb_substr((string) preg_replace('/[\p{Cc}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', '', $value), 0, $most) : null;
        $all = [];
        foreach (is_array($players['players'] ?? null) ? array_slice($players['players'], 0, 300) : [] as $one) {
            $id = is_array($one) ? ($one['userId'] ?? null) : null;
            if (! is_string($id) || preg_match(self::ACCOUNT, $id) !== 1) {
                continue;
            }
            // The address of a person is neither kept nor shown.
            $all[$id] = ['id' => $id, 'name' => $text($one['name'] ?? null, 100) ?? '', 'account' => $text($one['accountName'] ?? null, 100), 'level' => $number($one['level'] ?? null), 'ping' => ($ping = $number($one['ping'] ?? null)) === null ? null : (int) round($ping),
                'built' => $number($one['building_count'] ?? null)];
        }
        $fps = $number($metrics['serverfps'] ?? null);
        $whole = fn (string $key): ?int => ($found = $number($metrics[$key] ?? null)) === null || $found < 0 ? null : (int) $found;

        return ['way' => 'door', 'version' => $text($info['version'] ?? null, 40), 'name' => $text($info['servername'] ?? null, 200), 'fps' => $fps === null || $fps <= 0 ? null : (float) $fps, 'days' => $whole('days'),
            'bases' => $whole('basecampnum'), 'most' => $whole('maxplayernum'), 'uptime' => $whole('uptime'), 'players' => array_values($all)];
    }

    private function rcon(): ?array
    {
        // Without the egg's helper a line in the console reaches nobody.
        if (! $this->talks()) {
            return null;
        }
        $players = $this->console->ask('ShowPlayers', self::listed(...), 4);

        return $players === null ? null : ['way' => 'console', 'version' => null, 'name' => null, 'fps' => null, 'days' => null, 'bases' => null, 'most' => null, 'uptime' => null, 'players' => $players];
    }

    public function talks(): bool
    {
        return preg_match('/\brcon\b/', $this->place->server->startup) === 1;
    }

    /** "name,playeruid,steamid" and one line for each. @param list<string> $lines @return list<array<string, mixed>>|null */
    public static function listed(array $lines): ?array
    {
        $at = array_find_key($lines, fn (string $line): bool => stripos($line, 'name,playeruid,steamid') !== false);
        if ($at === null) {
            return null;
        }
        $all = [];
        foreach (array_slice($lines, $at + 1) as $line) {
            // A name may hold commas itself, so the line is read from its end.
            if (preg_match('/^(.*),([0-9A-Fa-f]{8,32}),([a-z][a-z0-9]*_[0-9A-Za-z-]+|\d{17})\s*$/uD', $line, $part) === 1) {
                $id = ctype_digit($part[3]) ? "steam_$part[3]" : $part[3];
                $all[] = ['id' => $id, 'name' => mb_substr($part[1], 0, 100), 'account' => null, 'level' => null, 'ping' => null, 'built' => null];
            }
        }

        return $all;
    }

    /** @param array<string, mixed> $body */
    private function tell(string $address, array $body, string $command): void
    {
        // Whoever was sent away is gone from the list at once.
        Cache::forget('palworld:look:'.$this->place->server->id);
        $answer = $this->door->ask([$address => [$address, $body]], 25)[$address] ?? null;
        if ($answer === null) {
            throw_unless($this->talks(), new Refused(Door::set($this->place->server) ? 'no_answer' : 'not_connected'));
            $this->console->tell($command);

            return;
        }
        throw_if($answer['status'] === 401, new Refused('password'));
        throw_unless($answer['status'] === 200, new Refused('refused_by_game'));
    }

    public function say(string $text): void
    {
        // RCON takes one word only, and nothing beyond simple letters.
        $this->tell('announce', ['message' => $text], 'Broadcast '.(preg_replace(['/\s+/', '/[^\x21-\x7e]/'], ['_', ''], $text) ?: '...'));
    }

    public function save(): void
    {
        $this->tell('save', [], 'Save');
    }

    public function kick(string $id, string $text): void
    {
        $this->tell('kick', ['userid' => $id, 'message' => $text], "KickPlayer $id");
    }

    public function ban(string $id, string $text): void
    {
        $this->tell('ban', ['userid' => $id, 'message' => $text], "BanPlayer $id");
    }

    public function unban(string $id): void
    {
        $this->tell('unban', ['userid' => $id], "UnBanPlayer $id");
    }

    /** When the egg's own stop does nothing any more, because it goes through RCON. The panel has to be told to stop first, or the node takes it for a crash. */
    public function leave(string $text): void
    {
        $this->door->ask(['shutdown' => ['shutdown', ['waittime' => 1, 'message' => $text]]]);
    }
}
