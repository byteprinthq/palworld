<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

final class OverviewController extends Controller
{
    use Guards;

    public function here(Request $request, Server $server): JsonResponse
    {
        return new JsonResponse(['fits' => Place::fits($server)]);
    }

    public function overview(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $user = $request->user();
        $details = (array) json_decode((string) json_encode(Daemon::server($server)->details()), true);
        $state = (string) ($details['state'] ?? 'offline');
        $reads = $user->can('file.read', $server) && $user->can('file.read-content', $server);
        $data = ['state' => $state, 'reads' => $reads, 'memory' => ['now' => (int) round(((int) ($details['utilization']['memory_bytes'] ?? 0)) / 1_048_576), 'limit' => (int) $server->memory],
            'up' => (int) (((int) ($details['utilization']['uptime'] ?? 0)) / 1000), 'way' => Door::set($server) ? 'door' : (preg_match('/\brcon\b/', $server->startup) === 1 ? 'console' : null),
            'job' => self::job($server), 'event' => self::event($server), 'next' => Plan::of($server)->next_at, 'look' => null, 'problems' => [], 'version' => null, 'name' => null, 'most' => null, 'lobby' => $place->bound->given('publiclobby'), 'address' => $server->allocation === null ? null : ($server->allocation->ip_alias ?: $server->allocation->ip).':'.$server->allocation->port];
        if ($reads) {
            $sheet = new Sheet($place);
            $look = $state === 'running' && Door::set($server) ? rescue(fn (): ?array => new Game($place, new Console($server))->look(), report: false) : null;
            Installed::saw($place, $look['version'] ?? null);
            $data['version'] = Installed::of($place)['version'];
            $data['look'] = $look === null ? null : ['players' => $user->can('ext.palworld.players', $server) ? $look['players'] : [], 'count' => count($look['players'])] + $look;
            $data['name'] = $sheet->plain('ServerName') ?: null;
            $data['most'] = (int) $sheet->plain('ServerPlayerMaxNum') ?: null;
            $data['problems'] = Checks::find($place, $sheet, $state, $look, $data['version']);
        }

        return new JsonResponse($data);
    }

    public static function job(Server $server): ?array
    {
        // The one at work, or the last one of the last hour, so that nobody misses how it ended.
        return (Job::running($server) ?? Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed', 'cancelled'])->where('updated_at', '>', now()->subHour())->latest('updated_at')->first())?->shown();
    }

    /** @return array{values: list<string>, until: string|null, name: string}|null */
    public static function event(Server $server): ?array
    {
        $end = Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->whereIn('status', ['waiting', 'running'])->oldest('due_at')->first();

        return $end === null ? null : ['values' => array_keys($end->data['do'][0]['only'] ?? []), 'until' => $end->due_at?->toAtomString(), 'name' => (string) ($end->data['about']['name'] ?? '')];
    }

    /** Asked every few seconds while something happens: only our own table. */
    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse(['job' => self::job($server)]);
    }

    public function say(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', 'control.console');
        $text = Say::clean((string) $request->validate(['text' => ['required', 'string', 'max:200']])['text']);
        throw_if($text === '', new Refused('value', 422));
        $this->running($server, $place)->say($text);
        $this->log($server, 'say', ['text' => $text]);

        return new JsonResponse(['ok' => true]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'restart', 'control.console');
        $this->running($server, $place)->save();
        $this->log($server, 'save');

        return new JsonResponse(['ok' => true]);
    }

    private function running(Server $server, Place $place): Game
    {
        $console = new Console($server);
        throw_unless($console->state() === 'running', new Refused('offline'));

        return new Game($place, $console);
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart');
        $copy = (bool) ($request->validate(['copy' => ['nullable', 'boolean']])['copy'] ?? false);

        // A copy is a world copy, also when it comes with a restart.
        $files = $copy ? ['ext.palworld.worlds', ...self::WRITE, 'file.archive'] : [];
        $copy && $this->may($request, $server, 'worlds', ...self::WRITE, ...['file.archive']);

        return $this->change($request, $server, 'restart', 'restart', $copy ? [['type' => 'copy', 'why' => 'plan']] : [], [], $files);
    }

    public function cancel(Request $request, Server $server, int $job): JsonResponse
    {
        $this->may($request, $server, 'view');
        $job = Job::query()->where('server_id', $server->id)->findOrFail($job);
        // Whoever may start such a thing may call it off.
        abort_unless($request->user()->can('ext.palworld.'.(['settings' => 'settings', 'event' => 'settings', 'event_end' => 'settings', 'copy' => 'worlds', 'back' => 'worlds', 'choose' => 'worlds', 'take' => 'worlds', 'fresh' => 'worlds', 'connect' => 'settings', 'mods' => 'mods'][$job->kind] ?? 'restart'), $server), 403);
        Jobs::cancel($server, $job);
        $this->log($server, 'called_off');

        return new JsonResponse(['ok' => true]);
    }
}
