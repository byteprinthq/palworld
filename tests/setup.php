<?php

// A server and an egg of our own on the real panel and a real node, for panel.php. The server is game.py, which only pretends to be the game.
// Whatever begins with palx-, "Palworld test" and the settings of this extension are ours and go away at the end.
declare(strict_types=1);

namespace Plans {
    /** A stand-in for the extension Plans: what the test sets, else open and the default of plans.json. */
    final class Plans
    {
        public static bool $open = true;

        /** @var array<string, mixed> */
        public static array $limits = [];

        public static function open(string $extension, mixed $server): bool
        {
            return self::$open;
        }

        public static function limit(string $extension, mixed $server, string $key): mixed
        {
            return self::$limits[$key] ?? ($key === 'copies' ? 0 : true);
        }
    }
}

namespace ZrzurBot {
    /** A stand-in for Zrzur Bot: it only writes down what it was told. */
    final class Hand
    {
        /** @var list<string> */
        public static array $told = [];

        /** @var list<?string> */
        public static array $links = [];

        public static function event(string $extension, string $kind, mixed $server, array $facts, ?string $url = null): bool
        {
            self::$told[] = "event $kind";
            self::$links[] = $url;

            return true;
        }

        public static function person(string $extension, mixed $user, string $kind, array $words, ?string $url = null, array $actions = []): bool
        {
            self::$told[] = "person $kind";

            return true;
        }
    }
}

namespace {
    use Illuminate\Contracts\Http\Kernel;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Str;
    use Pterodactyl\Contracts\Servers\CreatesServers;
    use Pterodactyl\Contracts\Servers\DeletesServers;
    use Pterodactyl\Facades\Daemon;
    use Pterodactyl\Models\Allocation;
    use Pterodactyl\Models\Egg;
    use Pterodactyl\Models\EggVariable;
    use Pterodactyl\Models\Node;
    use Pterodactyl\Models\Server;
    use Pterodactyl\Models\Subuser;
    use Pterodactyl\Models\User;

    require '/app/vendor/autoload.php';
    require __DIR__.'/own.php';
    $app = require '/app/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $own = getenv('PALWORLDX') ?: null;
    // Without these a failure outside the tests' own catch ends with code 0, and a panel without a request cannot write the
    // link of the mail that making a subuser sends.
    set_exception_handler(function (Throwable $problem): void {
        echo $problem, "\n";
        exit(1);
    });
    $app->instance('request', Request::create((string) config('app.url')));
    Illuminate\Support\Facades\Notification::fake();
    $app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
    {
        public function handle($request, $next)
        {
            return $next($request);
        }
    });

    // The panel's own worker runs the installed code: here nothing is handed to it, and $work does the jobs.
    config(['queue.default' => 'nothing', 'queue.connections.nothing' => ['driver' => 'null']]);
    // Every step of a job, here in this process, with the waiting between them cut short.
    $work = function (int $seconds = 400) use (&$server): ?Palworld\Job {
        for ($end = time() + $seconds; time() < $end; usleep(700_000)) {
            $job = Palworld\Job::query()->where('server_id', $server->id)->where('status', 'running')->first();
            if ($job === null) {
                break;
            }
            (new Palworld\Work($job->id, $job->tick))->handle(app(Palworld\Steps::class));
        }

        return Palworld\Job::query()->where('server_id', $server->id)->latest('updated_at')->latest('id')->first();
    };

    $wrong = $asked = 0;
    $is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
        $asked++;
        if ($want !== $got) {
            $wrong++;
            echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
        }
    };
    $last = null;
    $waits = 0;
    $ask = function (?User $user, string $method, string $path, array $body = []) use ($app, $kernel, &$last, &$server, &$ask, &$waits): int {
        $app->forgetScopedInstances();
        $request = Request::create("/api/client/servers/$server->uuid/extensions/palworld$path", $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : json_encode($body, JSON_PRESERVE_ZERO_FRACTION));
        $app->instance('request', $request);
        $app['auth']->forgetGuards();
        if ($user) {
            $app['auth']->guard('web')->setUser($user->fresh());
        }
        $last = $kernel->handle($request);
        // The limit of the panel stays as it is: we wait as long as it says.
        if ($last->getStatusCode() === 429 && $waits < 8) {
            $waits++;
            $pause = min(61, max(1, (int) $last->headers->get('Retry-After', '60')));
            echo "waited {$pause} s for the request limit ($path)\n";
            sleep($pause + 1);

            return $ask($user, $method, $path, $body);
        }
        if ($last->getStatusCode() >= 500) {
            echo "$path: ", substr((string) $last->getContent(), 0, 900), "\n";
        }

        return $last->getStatusCode();
    };
    $json = function (?string $key = null) use (&$last): mixed {
        return data_get(json_decode((string) $last->getContent(), true), $key);
    };
    $until = function (callable $good, int $seconds = 40): bool {
        for ($end = time() + $seconds; time() < $end; usleep(500_000)) {
            if ($good()) {
                return true;
            }
        }

        return false;
    };

    $clean = function (): void {
        foreach (Server::query()->where('name', 'Palworld test')->get() as $old) {
            app(DeletesServers::class)->withForce()->delete($old);
        }
        $egg = Egg::query()->where('name', 'Palworld test egg')->first();
        if ($egg !== null) {
            EggVariable::query()->where('egg_id', $egg->id)->delete();
            $egg->delete();
        }
        User::query()->where('username', 'like', 'palx-%')->delete();
        Allocation::query()->where('ip_alias', 'palx-test')->delete();
    };
    if (($argv[1] ?? '') === 'clean') {
        $clean();
        exit("Cleaned.\n");
    }
    $clean();

    $admin = User::query()->where('username', 'admin')->firstOrFail();
    $person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "palx-$name", 'email' => "palx-$name@example.test", 'name_first' => 'Palworld', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
    [$owner, $full, $some, $viewer, $stranger] = [$person('owner'), $person('full'), $person('some'), $person('viewer'), $person('stranger')];
    $egg = Egg::query()->where('name', 'Test game')->firstOrFail()->replicate();
    $egg->forceFill(['uuid' => (string) Str::uuid(), 'name' => 'Palworld test egg', 'description' => 'A pretended server of the game.', 'docker_images' => ['Test' => '~byteprint-palworld-test:1'],
        'startup' => 'python game.py ./PalServer.sh -port={{SERVER_PORT}} -publicport={{SERVER_PORT}} -players={{MAX_PLAYERS}} -useperfthreads', 'script_install' => "#!/bin/bash\n",
        'config_startup' => '{"done": "Running Palworld dedicated server on"}', 'config_stop' => 'stop'])->save();
    foreach (['MAX_PLAYERS' => ['16', 'required|integer|between:1,20'], 'AUTO_UPDATE' => ['1', 'required|boolean']] as $name => [$default, $rules]) {
        EggVariable::query()->forceCreate(['egg_id' => $egg->id, 'name' => $name, 'description' => '', 'env_variable' => $name, 'default_value' => $default, 'user_viewable' => true, 'user_editable' => true, 'rules' => $rules]);
    }
    // The panels here share one Docker: a port of its own for each, or the second server does not start.
    $spot = Allocation::query()->forceCreate(['node_id' => Server::query()->where('name', 'Survival')->value('node_id') ?? Node::query()->value('id'), 'ip' => '127.0.0.1', 'ip_alias' => 'palx-test', 'port' => 48300 + crc32((string) config('app.url')) % 300]);
    $server = app(CreatesServers::class)->create(['name' => 'Palworld test', 'description' => '', 'owner_id' => $owner->id, 'egg_id' => $egg->id, 'image' => '~byteprint-palworld-test:1', 'startup' => $egg->startup,
        'environment' => ['MAX_PLAYERS' => '16', 'AUTO_UPDATE' => '0'], 'memory' => 256, 'swap' => 0, 'disk' => 500, 'io' => 500, 'cpu' => 100, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0, 'allocation_id' => $spot->id]);
    $until(fn (): bool => $server->fresh()->status === null, 90);
    $server = $server->fresh();
    $is('installed', null, $server->status);
    $files = Daemon::server($server)->files();
    require __DIR__.'/made.php';
    $files->putContent('/game.py', (string) file_get_contents(__DIR__.'/game.py'));
    $files->putContent('/DefaultPalWorldSettings.ini', defaults());
    $state = fn (): string => (string) (json_decode((string) json_encode(Daemon::server($server)->details()), true)['state'] ?? '');
    $power = function (string $signal) use (&$server, $state, $until): void {
        // The node drops a signal that comes while the one before is still being carried out, which a busy computer makes long.
        for ($try = 0; $try < 4; $try++) {
            Daemon::server($server)->power($signal);
            if ($until(fn (): bool => $state() === ($signal === 'start' ? 'running' : 'offline'), 20)) {
                return;
            }
        }
    };
    $told = fn (): array => explode("\n", trim((string) rescue(fn () => $files->getContent('/told.txt'), '', false)));
    // Every right a helper can have here. "some" lacks only the panel's right for the values of the start.
    $all = ['startup.read', 'startup.update', 'control.console', 'control.start', 'control.stop', 'control.restart', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete', 'file.archive', ...array_map(fn ($r) => "ext.palworld.$r", ['view', 'settings', 'players', 'worlds', 'mods', 'restart'])];
    foreach ([[$full, $all], [$some, array_values(array_diff($all, ['startup.update']))], [$viewer, ['file.read', 'ext.palworld.view']]] as [$user, $rights]) {
        Subuser::query()->forceCreate(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', ...$rights]]);
    }
}
