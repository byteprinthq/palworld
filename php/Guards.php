<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Activity\ActivityLogService;

/** What every route needs: is this our game, may this person do it, one change at a time, a line in the activity log. */
trait Guards
{
    private const array READ = ['file.read', 'file.read-content'];

    private const array WRITE = ['file.read', 'file.read-content', 'file.create', 'file.update'];

    private const array POWER = ['control.stop', 'control.start'];

    private function may(Request $request, Server $server, string $ours, string ...$panel): Place
    {
        // Plans refuses the addresses of a closed extension by itself; this is asked once more, so that nothing here hangs on it alone.
        abort_unless(Allowed::open($server), 403);
        foreach (["ext.palworld.$ours", ...$panel] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }

        return Place::of($server);
    }

    /** @param array<string, mixed> $about */
    private function log(Server $server, string $what, array $about = []): void
    {
        app(ActivityLogService::class)->event("server:palworld.$what")->subject($server)->property($about)->log();
    }

    /** One change to the files of a server at a time, and none while a job is at work on them. */
    private function alone(Server $server, \Closure $work): mixed
    {
        return Refused::locked('palworld:job:'.$server->id, 60, 5, function () use ($server, $work): mixed {
            throw_if(Job::running($server) !== null, new Refused('working'));

            return $work();
        });
    }

    /** @return list<int> the largest first */
    private static function minutes(mixed $sent): array
    {
        $minutes = is_array($sent) ? array_values(array_unique(array_map(intval(...), $sent))) : [];
        rsort($minutes);

        return $minutes;
    }

    /**
     * Something that needs the game to be off. A server that is off is changed right away; one that runs is warned, stopped, changed and started, if
     * the person said so.
     *
     * @param  list<array<string, mixed>>  $do
     * @param  array<string, mixed>  $about
     * @param  list<string>  $files
     */
    private function change(Request $request, Server $server, string $ours, string $kind, array $do, array $about = [], array $files = self::WRITE, array $more = []): JsonResponse
    {
        $running = (new Console($server))->state() !== 'offline';
        // Who may not is told so before anything of what was sent is looked at.
        $rights = ["ext.palworld.$ours", ...$files, ...($running ? self::POWER : [])];
        foreach ($rights as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        $sent = $request->validate(['restart' => ['nullable', 'array'], 'restart.minutes' => ['nullable', 'array', 'list', 'max:6'], 'restart.minutes.*' => ['integer', 'distinct', 'in:1,2,5,10,15,30,60'], 'restart.message' => ['nullable', 'string', 'max:200']]);
        throw_if($running && ! is_array($sent['restart'] ?? null), new Refused('restart_needed'));
        $job = Jobs::begin($server, $request->user(), $kind, $more + ['do' => $do, 'rights' => $rights, 'about' => $about, 'minutes' => self::minutes($sent['restart']['minutes'] ?? []), 'message' => Say::clean((string) ($sent['restart']['message'] ?? ''))]);
        // Done in this request and it did not work: said at once.
        throw_if($job->status === 'failed', new Refused($job->note ?? 'trouble'));

        return new JsonResponse(['job' => $job->shown()]);
    }
}
