<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;

final class ModsController extends Controller
{
    use Guards;

    private const array FILES = [...self::WRITE, 'file.delete', 'file.archive'];

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        $data = ['windows' => $place->windows, 'state' => (new Console($server))->state(), 'open' => Allowed::limit($server, 'mods', true) !== false, 'job' => OverviewController::job($server), 'folder' => Mods::FOLDER, 'on' => false, 'none' => $place->bound->given('NoMods'), 'mods' => [], 'arrivals' => []];
        if ($place->windows) {
            $data = ['on' => Mods::read($place->files->text(Mods::FILE) ?? '')['on'], 'mods' => (new Mods($place))->all(), 'arrivals' => (new Worlds($place))->arrivals()] + $data;
        }

        return new JsonResponse($data);
    }

    private function windows(Place $place): void
    {
        throw_unless($place->windows, new Refused('mods_linux', 422));
    }

    public function turn(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::WRITE);
        $this->windows($place);
        $data = $request->validate(['on' => ['required', 'boolean'], 'active' => ['present', 'array', 'list', 'max:200'], 'active.*' => ['string', 'max:100']]);
        $now = Mods::read($place->files->text(Mods::FILE) ?? '');
        $there = array_filter(array_column((new Mods($place))->all(), 'package'));
        foreach ($data['active'] as $one) {
            throw_unless(in_array($one, $there, true) || in_array($one, $now['active'], true), new Refused('gone', 404));
        }
        // Without more mods allowed, only fewer of them.
        throw_if(Allowed::limit($server, 'mods', true) === false && array_diff($data['active'], $now['active']) !== [], new Refused('plan', 403));

        return $this->change($request, $server, 'mods', 'mods', [['type' => 'mods', 'on' => (bool) $data['on'], 'active' => array_values(array_unique($data['active']))]], ['count' => count($data['active'])]);
    }

    /** Unpacks an archive that was uploaded into the folder of the mods. It does nothing until it is switched on. */
    public function take(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::FILES);
        $this->windows($place);
        throw_if(Allowed::limit($server, 'mods', true) === false, new Refused('plan', 403));
        $file = (string) $request->validate(['file' => ['required', 'string', 'max:220']])['file'];
        throw_unless(Worlds::archive($file) && $place->files->has(Worlds::ARRIVALS."/$file"), new Refused('gone', 404));
        $name = mb_substr(trim((string) preg_replace(['/\.(zip|tar\.gz|tgz|tar)$/i', '/[^\w-]+/'], ['', '-'], $file), '-') ?: 'mod', 0, 60);
        $this->alone($server, function () use ($place, $file, $name): void {
            $files = $place->files;
            $folder = Worlds::UNPACKED.'/mod-'.bin2hex(random_bytes(4));
            Entries::check($files, Worlds::ARRIVALS."/$file", Worlds::room($place->server));
            $files->folder($folder);
            try {
                try {
                    throw_unless($files->unpack(Worlds::ARRIVALS."/$file", $folder, 50), new Refused('archive'));
                } catch (DaemonConnectionException $problem) {
                    throw ServerFiles::refused($problem) ? new Refused('archive') : $problem;
                }
                $from = $this->info($files, $folder) ?? throw new Refused('no_mod');
                $files->folder(Mods::FOLDER);
                throw_if($files->has(Mods::FOLDER."/$name"), new Refused('there', 409, ['name' => $name]));
                $files->move([['from' => $from, 'to' => Mods::FOLDER."/$name"]]);
            } finally {
                $files->has($folder) && $files->remove($folder);
            }
            $files->remove(Worlds::ARRIVALS."/$file");
        });
        $this->log($server, 'mod_taken', ['name' => $name]);

        return new JsonResponse(['ok' => true]);
    }

    private function info(ServerFiles $files, string $folder, int $deep = 3): ?string
    {
        $in = $files->in($folder);
        if (isset($in['Info.json'])) {
            return $folder;
        }
        foreach ($deep > 0 ? $in : [] as $name => $entry) {
            $below = $entry['folder'] ? $this->info($files, "$folder/$name", $deep - 1) : null;
            if ($below !== null) {
                return $below;
            }
        }

        return null;
    }

    public function drop(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::FILES);
        $this->windows($place);
        $folder = (string) $request->validate(['folder' => ['required', 'string', 'max:200']])['folder'];
        $this->alone($server, function () use ($place, $folder): void {
            $mod = array_find((new Mods($place))->all(), fn (array $one): bool => $one['folder'] === $folder) ?? throw new Refused('gone', 404);
            throw_if($mod['on'], new Refused('mod_on'));
            $place->files->remove(Mods::FOLDER."/$folder");
        });
        $this->log($server, 'mod_dropped', ['name' => $folder]);

        return new JsonResponse(['ok' => true]);
    }
}
