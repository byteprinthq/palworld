<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/** Once a minute for each server that is looked after: who is there, how much memory it takes, whether a restart is due. */
final class Look implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public int $tries = 1;

    public int $timeout = 50;

    public string $queue = 'standard';

    /** One per server in the queue: a queue that is behind does not fill up with the same question. */
    public int $uniqueFor = 120;

    public function __construct(private readonly int $server) {}

    public function uniqueId(): string
    {
        return (string) $this->server;
    }

    public function handle(): void
    {
        $lock = Cache::lock('palworld:minute:'.$this->server, 55);
        if (! $lock->get()) {
            return;
        }
        try {
            $plan = Plan::query()->find($this->server);
            $server = Server::query()->find($this->server);
            if ($plan === null || $server === null) {
                $plan?->delete();

                return;
            }
            if (! Place::fits($server) || ! Allowed::open($server) || $server->isSuspended() || $server->status !== null || $server->transfer !== null) {
                // What came due meanwhile is not made up for later.
                self::ahead($plan);

                return;
            }
            if (! Round::leftOut($server->node_id)) {
                self::one($plan, $server);
            }
        } catch (Throwable $problem) {
            if (isset($server) && Round::noAnswer($problem)) {
                Round::leaveOut($server->node_id);
            }
            // A node that is away is not a fault of this extension.
            logger()->info('palworld: a server could not be looked at', ['server' => $this->server, 'problem' => $problem->getMessage()]);
        } finally {
            $lock->release();
        }
    }

    public static function one(Plan $plan, Server $server): void
    {
        $details = (array) json_decode((string) json_encode(Daemon::server($server)->details()), true);
        if (($details['state'] ?? null) !== 'running') {
            self::ahead($plan);

            return;
        }
        $use = (array) ($details['utilization'] ?? []);
        $memory = (int) round(((int) ($use['memory_bytes'] ?? 0)) / 1_048_576);
        $up = (int) (((int) ($use['uptime'] ?? 0)) / 1000);
        $place = Place::of($server);
        $look = Door::set($server) ? rescue(fn () => new Game($place, new Console($server))->look(true), report: false) : null;
        if ($look !== null) {
            Person::saw($server, $look['players']);
            Installed::saw($place, $look['version']);
        }
        self::sample($plan, $memory, $look);
        if (self::restart($plan, $server)) {
            return;
        }
        self::memory($plan, $server, $place, $memory, $up);
    }

    private static function sample(Plan $plan, int $memory, ?array $look): void
    {
        $all = $plan->samples ?? [];
        $last = end($all);
        if ($memory > 0 && ($last === false || time() - $last[0] >= 290)) {
            $all[] = [time(), $memory, $look === null ? -1 : count($look['players']), $look === null || $look['fps'] === null ? -1 : (int) round($look['fps'])];
            $plan->samples = array_slice($all, -Plan::SAMPLES);
            $plan->save();
        }
    }

    private static function restart(Plan $plan, Server $server): bool
    {
        $want = $plan->restart;
        if (! ($want['on'] ?? false) || $plan->next_at === null) {
            return false;
        }
        $minutes = $want['minutes'] === [] ? [0] : $want['minutes'];
        $begin = $plan->next_at - max($minutes) * 60;
        if (time() < $begin - 30) {
            return false;
        }
        $at = $plan->next_at;
        self::ahead($plan, $at);
        if (time() > $at + 900) {
            return false;
        }
        $rights = ['ext.palworld.restart', 'control.start', 'control.stop', ...($want['copy'] ? ['ext.palworld.worlds', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.archive'] : [])];
        self::begin($plan, $server, 'planned', ['do' => $want['copy'] ? [['type' => 'copy', 'why' => 'plan']] : [], 'rights' => $rights, 'minutes' => $want['minutes'], 'message' => $want['message'], 'from' => $begin,
            'about' => ['name' => '']]);

        return true;
    }

    /** The next time after this one, also when nothing happened. */
    private static function ahead(Plan $plan, ?int $after = null): void
    {
        $want = $plan->restart;
        if ($plan->next_at !== null && ($after !== null || $plan->next_at <= time())) {
            $plan->next_at = ($want['on'] ?? false) ? Plan::next($want['times'], $want['days'], $want['zone'], max($after ?? 0, time())) : null;
            $plan->save();
        }
    }

    /** Palworld takes more and more memory the longer it runs. Before the machine ends it in the middle of something, people are warned and it starts anew. */
    private static function memory(Plan $plan, Server $server, Place $place, int $memory, int $up): void
    {
        $want = $plan->memory;
        $key = 'palworld:memory:'.$server->id;
        if (! ($want['on'] ?? false) || $memory < $want['warn']) {
            Cache::forget($key);

            return;
        }
        $seen = (array) Cache::get($key, []) + ['warned' => 0, 'over' => 0];
        if ($seen['warned'] === 0) {
            $seen['warned'] = time();
            Say::event('memory_high', $server, ['memory' => number_format($memory / 1024, 1)]);
        }
        $seen['over'] = $memory >= $want['limit'] ? $seen['over'] + 1 : 0;
        // Three looks in a row: a short peak while saving is no reason.
        if ($seen['over'] >= 3) {
            if ($up < 1800) {
                // It takes this much right after its start: a restart would help nobody and come again and again.
                $plan->note = 'limit_low';
                $plan->save();
            } else {
                $seen = ['warned' => time(), 'over' => 0];
                self::begin($plan, $server, 'memory', ['do' => [], 'rights' => ['ext.palworld.restart', 'control.start', 'control.stop'], 'minutes' => $want['minutes'], 'message' => '', 'about' => ['name' => number_format($memory / 1024, 1)]]);
            }
        }
        Cache::put($key, $seen, 3600);
    }

    /** @param array<string, mixed> $data */
    private static function begin(Plan $plan, Server $server, string $kind, array $data): void
    {
        $user = $plan->user();
        try {
            Jobs::begin($server, $user, $kind, $data);
            $plan->note = null;
            $minutes = $data['minutes'] === [] ? 0 : max($data['minutes']);
            $minutes > 0 && Say::event('restart_coming', $server, ['minutes' => $minutes]);
        } catch (Refused $problem) {
            $plan->note = $problem->getMessage();
        }
        $plan->save();
    }
}
