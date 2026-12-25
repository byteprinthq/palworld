<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class PlayersController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players');
        $user = $request->user();
        $state = (new Console($server))->state();
        $look = null;
        $word = null;
        // The console is asked only when somebody looks: every question is a line in it.
        if ($state === 'running' && $user->can('control.console', $server)) {
            try {
                $look = new Game($place, new Console($server))->look();
            } catch (Refused $problem) {
                $word = $problem->getMessage();
            }
        }
        $here = array_column($look['players'] ?? [], 'id');
        $people = Person::query()->where('server_id', $server->id)->orderByDesc('last_at')->limit(500)->get();
        $names = $people->pluck('name', 'account')->all();
        $bans = null;
        if ($user->can('file.read', $server) && $user->can('file.read-content', $server)) {
            $bans = array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? null], self::bans($place->files->text(Place::BANS) ?? ''));
        }

        return new JsonResponse(['state' => $state, 'way' => $look['way'] ?? null, 'problem' => $word, 'connected' => Door::set($server), 'players' => $look['players'] ?? null, 'most' => $look['most'] ?? null, 'acts' => $user->can('control.console', $server), 'bans' => $bans,
            'before' => $people->reject(fn (Person $one): bool => in_array($one->account, $here, true))->map(fn (Person $one): array => ['id' => $one->account, 'name' => $one->name, 'level' => $one->level, 'minutes' => $one->minutes, 'last' => $one->last_at])->values()->all()]);
    }

    /** "steam_7656...,87333EC7..." @return list<string> */
    public static function bans(string $text): array
    {
        $all = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $id = trim(explode(',', $line)[0]);
            if (preg_match(Game::ACCOUNT, $id) === 1) {
                $all[$id] = $id;
            }
        }

        return array_values($all);
    }

    public function act(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', 'control.console');
        $data = $request->validate(['act' => ['required', 'in:kick,ban,unban'], 'id' => ['required', 'string', 'max:90', 'regex:'.Game::ACCOUNT], 'message' => ['nullable', 'string', 'max:200']]);
        $console = new Console($server);
        $game = new Game($place, $console);
        $text = Say::clean((string) ($data['message'] ?? ''));
        $state = $console->state();
        if ($data['act'] === 'unban' && $state === 'offline') {
            // The game reads the list when it starts.
            abort_unless($request->user()->can('file.update', $server) && $request->user()->can('file.read-content', $server), 403);
            $this->alone($server, function () use ($place, $data): void {
                $old = $place->files->text(Place::BANS) ?? throw new Refused('gone', 404);
                $kept = array_filter(preg_split('/\R/', $old) ?: [], fn (string $line): bool => trim(explode(',', $line)[0]) !== $data['id']);
                Sheet::put($place->files, Place::BANS, implode("\n", $kept), false);
            });
        } else {
            throw_unless($state === 'running', new Refused('offline'));
            match ($data['act']) {
                'kick' => $game->kick($data['id'], $text ?: Say::words('kicked', $request->user())),
                'ban' => $game->ban($data['id'], $text ?: Say::words('banned', $request->user())),
                'unban' => $game->unban($data['id']),
            };
        }
        $name = Person::query()->where('server_id', $server->id)->where('account', $data['id'])->value('name');
        $this->log($server, $data['act'], ['name' => $name ?: $data['id'], 'id' => $data['id']]);

        return new JsonResponse(['ok' => true]);
    }

    /** Nobody has to stay in this list who does not want to. */
    public function forget(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'players');
        $id = (string) $request->validate(['id' => ['required', 'string', 'max:90']])['id'];
        Person::query()->where('server_id', $server->id)->where('account', $id)->delete();

        return new JsonResponse(['ok' => true]);
    }
}
