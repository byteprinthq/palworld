<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

final class VersionController extends Controller
{
    use Guards;

    private static function may_turn(?EggVariable $variable, User $user, Server $server): bool
    {
        return $variable !== null && $user->can('startup.update', $server) && ($user->root_admin || $variable->user_editable);
    }

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view', ...self::READ);
        $now = Installed::of($place);
        $all = News::all();
        $auto = $place->bound->said('AUTO_UPDATE');

        return new JsonResponse(['state' => (new Console($server))->state(), 'now' => $now, 'newest' => $all[0]['version'] ?? null, 'newer' => News::newer($all[0]['version'] ?? null, $now['version']), 'all' => $all === null ? null : array_slice($all, 0, 8), 'asks' => News::on(),
            // Null: the egg has no such switch, and nobody can tell from here whether it updates.
            'auto' => $auto === null ? null : in_array($auto, ['', '1'], true), 'turns' => self::may_turn($place->bound->named('AUTO_UPDATE'), $request->user(), $server), 'branch' => $place->bound->said('SRCDS_BETAID') ?: null, 'job' => OverviewController::job($server)]);
    }

    /** The egg brings the newest version at every start, so an update is a restart, with a copy of the world before it. */
    public function update(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'restart', ...self::WRITE);
        $auto = $place->bound->said('AUTO_UPDATE');
        throw_if($auto === null, new Refused('no_auto'));
        $do = [['type' => 'copy', 'why' => 'update']];
        if (! in_array($auto, ['', '1'], true)) {
            abort_unless(self::may_turn($place->bound->named('AUTO_UPDATE'), $request->user(), $server), 403);
            $do[] = ['type' => 'variable', 'name' => 'AUTO_UPDATE', 'value' => '1'];
        }

        return $this->change($request, $server, 'restart', 'update', $do, [], [...self::WRITE, 'file.archive'], ['start' => true]);
    }
}
