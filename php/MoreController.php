<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** Events, planned restarts, the memory, and the way to the game. */
final class MoreController extends Controller
{
    use Guards;

    public static function open(): bool
    {
        return (bool) (new ExtensionSettings('palworld')->get('connect') ?? true);
    }

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $user = $request->user();
        $plan = Plan::of($server);
        $reads = $user->can('file.read', $server) && $user->can('file.read-content', $server);
        $rows = [];
        if ($reads && $user->can('ext.palworld.settings', $server)) {
            $all = array_column((new Sheet($place))->rows($user), null, 'id');
            $rows = array_values(array_intersect_key($all, array_flip(Facts::EVENT)));
        }

        return new JsonResponse(['state' => (new Console($server))->state(), 'connected' => Door::set($server), 'ready' => $reads ? Door::ready(new Sheet($place)) : null, 'connects' => $user->can('startup.update', $server) && ($user->root_admin || (self::open() && $user->can('ext.palworld.settings', $server))), 'restart' => $plan->restart, 'memory' => $plan->memory,
            'next' => $plan->next_at, 'note' => $plan->note, 'samples' => $plan->samples ?? [], 'limit' => (int) $server->memory, 'rows' => $rows, 'open' => Allowed::limit($server, 'events', true) !== false, 'job' => OverviewController::job($server), 'event' => OverviewController::event($server),
            'events' => Job::query()->where('server_id', $server->id)->whereIn('kind', ['event', 'event_end'])->where('status', 'waiting')->orderBy('due_at')->limit(10)->get()->map(fn (Job $job): array => $job->shown() + ['until' => $job->data['until'] ?? null, 'weekly' => $job->data['weekly'] ?? false])->all(),
            'done' => Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed', 'cancelled'])->latest('id')->limit(12)->get()->map(fn (Job $job): array => $job->shown())->all()]);
    }

    public function plan(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::POWER);
        $data = $request->validate([
            'on' => ['required', 'boolean'], 'times' => ['required_if:on,true', 'array', 'list', 'max:12'], 'times.*' => ['string', 'distinct', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/D'],
            'days' => ['required_if:on,true', 'array', 'list', 'max:7'], 'days.*' => ['integer', 'distinct', 'between:1,7'], 'zone' => ['required_if:on,true', 'string', 'timezone:all'],
            'minutes' => ['present', 'array', 'list', 'max:6'], 'minutes.*' => ['integer', 'distinct', 'in:1,2,5,10,15,30,60'], 'message' => ['nullable', 'string', 'max:200'], 'copy' => ['required', 'boolean'],
        ]);
        throw_if($data['on'] && (($data['times'] ?? []) === [] || ($data['days'] ?? []) === []), new Refused('no_time', 422));
        $data['copy'] && $this->may($request, $server, 'worlds', ...self::WRITE, ...['file.archive']);
        $plan = Plan::of($server);
        $want = ['on' => (bool) $data['on'], 'times' => $data['times'] ?? [], 'days' => array_map(intval(...), $data['days'] ?? []), 'zone' => $data['zone'] ?? 'UTC', 'minutes' => self::minutes($data['minutes']), 'message' => Say::clean((string) ($data['message'] ?? '')), 'copy' => (bool) $data['copy']];
        // Not at once, when the time comes so soon that nobody could be warned.
        $plan->fill(['user_id' => $request->user()->id, 'watched' => true, 'restart' => $want, 'note' => null, 'next_at' => $want['on'] ? Plan::next($want['times'], $want['days'], $want['zone'], time() + ($want['minutes'][0] ?? 0) * 60) : null])->save();
        $this->log($server, $want['on'] ? 'plan' : 'plan_off', ['times' => implode(', ', $want['times'])]);

        return new JsonResponse(['next' => $plan->next_at]);
    }

    public function memory(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::POWER);
        $most = $server->memory > 0 ? (int) $server->memory : 1_048_576;
        $data = $request->validate(['on' => ['required', 'boolean'], 'warn' => ['required', 'integer', 'min:512', 'lte:limit'], 'limit' => ['required', 'integer', 'min:1024', "max:$most"], 'minutes' => ['present', 'array', 'list', 'max:6'], 'minutes.*' => ['integer', 'distinct', 'in:1,2,5,10,15,30,60']]);
        Plan::of($server)->fill(['user_id' => $request->user()->id, 'watched' => true, 'note' => null, 'memory' => ['on' => (bool) $data['on'], 'warn' => (int) $data['warn'], 'limit' => (int) $data['limit'], 'minutes' => self::minutes($data['minutes'])]])->save();
        $this->log($server, $data['on'] ? 'memory_on' : 'memory_off', ['limit' => number_format($data['limit'] / 1024, 1)]);

        return new JsonResponse(['ok' => true]);
    }

    public function event(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE, ...self::POWER);
        throw_if(Allowed::limit($server, 'events', true) === false, new Refused('plan', 403));
        // Two at once would each put the other's values back.
        throw_if(Job::query()->where('server_id', $server->id)->whereIn('kind', ['event', 'event_end'])->whereIn('status', ['waiting', 'running'])->exists(), new Refused('event_there'));
        $data = $request->validate(['name' => ['nullable', 'string', 'max:60'], 'begin' => ['nullable', 'integer'], 'hours' => ['required', 'integer', 'between:1,336'], 'weekly' => ['nullable', 'boolean'], 'values' => ['required', 'array', 'max:20'],
            'minutes' => ['present', 'array', 'list', 'max:6'], 'minutes.*' => ['integer', 'distinct', 'in:1,2,5,10,15,30,60']]);
        $sheet = new Sheet($place);
        $values = [];
        foreach ($data['values'] as $id => $value) {
            throw_unless(in_array($id, Facts::EVENT, true), new Refused('unknown', 422, ['name' => (string) $id]));
            $raw = $sheet->turn($id, $value);
            Options::same($raw, $sheet->raw($id)) || $values[$id] = $raw;
        }
        throw_if($values === [], new Refused('nothing', 422));
        $sheet->plan($values, $request->user());
        $weekly = (bool) ($data['weekly'] ?? false);
        throw_if($weekly && $data['hours'] > 160, new Refused('too_long', 422));
        $begin = max(time(), (int) ($data['begin'] ?? 0));
        throw_if($begin > time() + 60 * 86_400, new Refused('too_far', 422));
        $name = Say::clean((string) ($data['name'] ?? ''));
        $work = ['do' => [['type' => 'settings', 'values' => $values]], 'rights' => ['ext.palworld.settings', ...self::WRITE, ...self::POWER], 'minutes' => self::minutes($data['minutes']), 'message' => '', 'weekly' => $weekly, 'begin' => $begin, 'until' => $begin + $data['hours'] * 3600,
            'about' => ['name' => $name, 'values' => $sheet->display($values), 'hours' => (int) $data['hours']]];
        if ($begin > time() + 60) {
            Jobs::later($server, $request->user(), 'event', now()->setTimestamp($begin), $work);
        } else {
            Jobs::begin($server, $request->user(), 'event', $work);
        }
        $this->log($server, 'event_planned', ['name' => $name]);

        return new JsonResponse(['ok' => true]);
    }

    /** The values go back now and not later. */
    public function finish(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings', ...self::WRITE, ...self::POWER);
        $done = Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->where('status', 'waiting')->update(['due_at' => now()]);
        throw_if($done === 0, new Refused('gone', 404));
        Jobs::tick();

        return new JsonResponse(['ok' => true]);
    }

    /** Lets the panel talk to the running game: the interface on, our script beside the start command. */
    public function connect(Request $request, Server $server): JsonResponse
    {
        // Connecting changes the start command.
        $place = $this->may($request, $server, 'settings', ...self::WRITE, ...['startup.update']);
        abort_unless($request->user()->root_admin || self::open(), 403);
        $sheet = new Sheet($place);
        throw_if($sheet->empty(), new Refused('never_started'));
        $values = $sheet->raw('RESTAPIEnabled') === 'True' ? [] : ['RESTAPIEnabled' => 'True'];
        if ($sheet->plain('AdminPassword') === '') {
            $values['AdminPassword'] = '"'.bin2hex(random_bytes(12)).'"';
        }
        $sheet->plan($values, $request->user());
        $this->alone($server, fn () => new Door($place)->open($request->user()));
        $server->refresh();
        $plan = Plan::of($server);
        $plan->exists || $plan->fill(['user_id' => $request->user()->id])->save();
        $this->log($server, 'connected');
        if ((new Console($server))->state() === 'offline') {
            $values === [] || $this->alone($server, fn () => new Sheet(Place::of($server))->write($values, $request->user()));

            return new JsonResponse(['job' => null]);
        }
        // Without a restart now, it waits for the next one: our script puts the values in place then.
        if (! is_array($request->input('restart'))) {
            $values === [] || $this->alone($server, fn () => new Sheet(Place::of($server))->write($values, $request->user(), true));

            return new JsonResponse(['job' => null]);
        }

        return $this->change($request, $server, 'settings', 'connect', $values === [] ? [] : [['type' => 'settings', 'values' => $values]]);
    }

    public function disconnect(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE, ...['file.delete', 'startup.update']);
        abort_unless($request->user()->root_admin || self::open(), 403);
        $this->alone($server, fn () => new Door($place)->close());
        $this->log($server, 'disconnected');

        return new JsonResponse(['ok' => true]);
    }
}
