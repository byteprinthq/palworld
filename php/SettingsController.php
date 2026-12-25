<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class SettingsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::READ);
        $sheet = new Sheet($place);
        $presets = [];
        foreach (['relaxed', 'normal', 'hard', 'light', 'pvp'] as $name) {
            $presets[$name] = (object) $sheet->display(array_filter($sheet->preset($name), fn (string $id): bool => $place->bound->open($id, $request->user()), ARRAY_FILTER_USE_KEY));
        }

        return new JsonResponse(['state' => (new Console($server))->state(), 'rows' => $sheet->rows($request->user()), 'trouble' => $sheet->trouble, 'empty' => $sheet->empty(), 'waiting' => $sheet->waiting, 'later' => Door::set($server),
            'presets' => $presets, 'before' => Sheet::copies($place->files), 'job' => OverviewController::job($server), 'event' => OverviewController::event($server), 'helper' => $place->bound->helper(), 'folder' => $place->ini()]);
    }

    /** @return array<string, string> */
    private function raws(Sheet $sheet, mixed $sent): array
    {
        throw_unless(is_array($sent) && count($sent) <= 500, new Refused('value', 422));
        $raws = [];
        foreach ($sent as $id => $value) {
            $raws[(string) $id] = $sheet->turn((string) $id, $value);
        }

        return $raws;
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $sheet = new Sheet($place);
        $raws = $this->raws($sheet, $request->input('values'));

        return $this->put($request, $server, $place, $sheet, $raws);
    }

    /** The settings as they were before one of the last changes. */
    public function back(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $id = (string) $request->validate(['id' => ['required', 'string', 'max:40']])['id'];
        $sheet = new Sheet($place);
        $raws = $sheet->back($id);
        if ($request->boolean('look')) {
            return new JsonResponse(['changes' => (object) $sheet->display($raws)]);
        }
        throw_if($raws === [], new Refused('nothing'));

        return $this->put($request, $server, $place, $sheet, $raws);
    }

    /** @param array<string, string> $raws */
    private function put(Request $request, Server $server, Place $place, Sheet $sheet, array $raws): JsonResponse
    {
        // Everything is tried before anybody is warned or anything is stopped.
        $sheet->plan($raws, $request->user());
        $about = ['name' => implode(', ', array_slice(array_keys($raws), 0, 8)), 'count' => count($raws)];
        if ($request->input('later') === true && (new Console($server))->state() !== 'offline') {
            throw_unless(Door::set($server), new Refused('not_connected'));
            $this->alone($server, fn () => new Sheet($place)->write($raws, $request->user(), true));
            $this->log($server, 'settings_later', $about);

            return new JsonResponse(['job' => null]);
        }

        return $this->change($request, $server, 'settings', 'settings', [['type' => 'settings', 'values' => $raws]], $about);
    }

    /** What waits for the next start is thrown away. */
    public function forget(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $this->alone($server, function () use ($place): void {
            $place->files->has($place->next()) && $place->files->remove($place->next());
        });
        $this->log($server, 'settings_forgot');

        return new JsonResponse(['ok' => true]);
    }
}
