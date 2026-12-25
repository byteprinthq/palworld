<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class WorldsController extends Controller
{
    use Guards, Hands;

    private const array FILES = [...self::WRITE, 'file.delete', 'file.archive'];

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $worlds = new Worlds($place);

        return new JsonResponse(['state' => (new Console($server))->state(), 'worlds' => $worlds->all(), 'copies' => $worlds->copies(), 'arrivals' => $worlds->arrivals(), 'job' => OverviewController::job($server), 'most' => (int) Allowed::limit($server, 'copies', 0), 'folder' => Worlds::ARRIVALS]);
    }

    public function copy(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $world = $request->validate(['world' => ['nullable', 'string', 'max:64']])['world'] ?? $place->world() ?? throw new Refused('no_world', 404);
        Worlds::path($world);
        $most = (int) Allowed::limit($server, 'copies', 0);
        throw_if($most > 0 && count(array_filter((new Worlds($place))->copies(), fn (array $copy): bool => $copy['why'] === 'hand')) >= $most, new Refused('most_copies', 403, ['most' => $most]));
        $loaded = $world === $place->world();
        $job = Jobs::begin($server, $request->user(), 'copy', ['off' => false, 'do' => [['type' => 'copy', 'world' => $world, 'why' => 'hand']], 'rights' => ['ext.palworld.worlds', ...self::FILES], 'about' => ['world' => $world], 'quiet' => ! $loaded]);

        return new JsonResponse(['job' => $job->shown()]);
    }

    public function back(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $data = $request->validate(['copy' => ['required_without:own', 'string', 'max:40'], 'own' => ['required_without:copy', 'string', 'max:19'], 'world' => ['required_with:own', 'string', 'max:64']]);
        if (isset($data['copy'])) {
            $note = (new Worlds($place))->note($data['copy']) ?? throw new Refused('gone', 404);

            $do = [['type' => 'back', 'copy' => $data['copy']]];
            // Of a world that is not played: it is the one played afterwards, for that is what "put back" says.
            if ($note['world'] !== $place->world()) {
                $do[] = ['type' => 'choose', 'world' => $note['world']];
            }

            return $this->change($request, $server, 'worlds', 'back', $do, ['world' => $note['world'], 'when' => $note['at']], self::FILES);
        }
        Worlds::path($data['world']);

        return $this->change($request, $server, 'worlds', 'back', [['type' => 'own', 'world' => $data['world'], 'own' => $data['own']]], ['world' => $data['world']], self::FILES);
    }

    /** Another world that is there, or a new one, which the game makes when it starts. */
    public function choose(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $world = $request->validate(['world' => ['nullable', 'string', 'max:64']])['world'] ?? null;
        throw_if($world !== null && ! $place->files->has(Worlds::path($world).'/Level.sav'), new Refused('gone', 404));
        throw_if($world !== null && $world === $place->world(), new Refused('loaded'));

        return $this->change($request, $server, 'worlds', $world === null ? 'fresh' : 'choose', [['type' => 'choose', 'world' => $world ?? Worlds::fresh()]], ['world' => $world ?? '']);
    }

    /** A world that is not loaded goes away for good. */
    public function drop(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $world = (string) $request->validate(['world' => ['required', 'string', 'max:64']])['world'];
        $this->alone($server, function () use ($place, $world): void {
            $path = Worlds::path($world);
            throw_unless($place->files->has($path), new Refused('gone', 404));
            throw_if($world === $place->world(), new Refused('loaded'));
            $place->files->remove($path);
        });
        $this->log($server, 'world_dropped', ['name' => $world]);

        return new JsonResponse(['ok' => true]);
    }

    public function link(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $copy = (string) $request->validate(['copy' => ['required', 'string', 'max:40']])['copy'];
        throw_unless(((new Worlds($place))->note($copy)['packed'] ?? false) && $place->files->has(Worlds::COPIES."/$copy/world.tar.gz"), new Refused('gone', 404));

        return new JsonResponse(['url' => $this->download($request, $server, Worlds::COPIES."/$copy/world.tar.gz")]);
    }

    public function forget(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $data = $request->validate(['copy' => ['required_without:arrival', 'string', 'regex:'.Worlds::STAMP], 'arrival' => ['required_without:copy', 'string', 'max:220']]);
        throw_if(isset($data['arrival']) && ! Worlds::archive($data['arrival']), new Refused('gone', 404));
        $path = isset($data['copy']) ? Worlds::COPIES."/{$data['copy']}" : Worlds::ARRIVALS."/{$data['arrival']}";
        $this->alone($server, function () use ($place, $path): void {
            throw_unless($place->files->has($path), new Refused('gone', 404));
            $place->files->remove($path);
        });
        $this->log($server, 'copy_dropped', ['name' => basename($path)]);

        return new JsonResponse(['ok' => true]);
    }

    public function upload(Request $request, Server $server): JsonResponse
    {
        $request->boolean('mod') ? $this->may($request, $server, 'mods', ...self::FILES) : $this->may($request, $server, 'worlds', ...self::FILES);

        return new JsonResponse($this->uploading($request, $server));
    }

    public function take(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $data = $request->validate(['file' => ['required', 'string', 'max:220'], 'choose' => ['nullable', 'boolean']]);
        throw_unless(Worlds::archive($data['file']) && $place->files->has(Worlds::ARRIVALS."/{$data['file']}"), new Refused('gone', 404));
        $do = [['type' => 'take', 'file' => $data['file'], 'choose' => (bool) ($data['choose'] ?? false)]];
        if ($do[0]['choose']) {
            return $this->change($request, $server, 'worlds', 'take', $do, ['name' => $data['file']], self::FILES);
        }
        // Beside the world that is played it can be put any time.
        $job = Jobs::begin($server, $request->user(), 'take', ['off' => false, 'quiet' => true, 'do' => $do, 'rights' => ['ext.palworld.worlds', ...self::FILES], 'about' => ['name' => $data['file']]]);

        return new JsonResponse(['job' => $job->shown()]);
    }
}
