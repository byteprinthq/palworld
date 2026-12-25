<?php

// The extension on a real panel and node with a pretended game (game.py): tests/run.sh <panel>
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Palworld\Door;
use Palworld\Job;
use Palworld\Jobs;
use Palworld\Look;
use Palworld\Person;
use Palworld\Place;
use Palworld\Plan;
use Palworld\Worlds;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require __DIR__.'/setup.php';
const INI = 'Pal/Saved/Config/LinuxServer/PalWorldSettings.ini';
const USER = 'Pal/Saved/Config/LinuxServer/GameUserSettings.ini';
$text = fn (string $path): string => (string) rescue(fn () => $files->getContent('/'.$path), '', false);
$place = fn (): Place => Place::of($server->fresh());
$row = function (string $id) use ($json): array {
    return collect($json('rows'))->firstWhere('id', $id) ?? [];
};
try {
    // Who gets in, on every route. A viewer has only "view" and may list files.
    $stamp = '2026-01-01_00-00-00-abcd';
    $routes = [['GET', '/here', [], 200], ['GET', '/overview', [], 200], ['GET', '/now', [], 200], ['GET', '/more', [], 200], ['GET', '/settings', [], 403], ['GET', '/players', [], 403], ['GET', '/worlds', [], 403], ['GET', '/worlds/link', ['copy' => $stamp], 403], ['GET', '/mods', [], 403], ['GET', '/version', [], 403],
        ['POST', '/say', ['text' => 'x'], 403], ['POST', '/save', [], 403], ['POST', '/restart', [], 403], ['POST', '/settings', ['values' => ['ExpRate' => 9]], 403], ['POST', '/settings/back', ['id' => $stamp], 403], ['DELETE', '/settings/waiting', [], 403],
        ['POST', '/players', ['act' => 'ban', 'id' => 'steam_1'], 403], ['POST', '/players/forget', ['id' => 'steam_1'], 403], ['POST', '/worlds/copy', [], 403], ['POST', '/worlds/back', ['copy' => $stamp], 403], ['POST', '/worlds/choose', [], 403], ['POST', '/worlds/drop', ['world' => 'A'], 403], ['POST', '/worlds/forget', ['copy' => $stamp], 403],
        ['POST', '/worlds/upload', [], 403], ['POST', '/worlds/upload', ['mod' => true], 403], ['POST', '/worlds/take', ['file' => 'a.zip'], 403], ['PUT', '/mods', ['on' => true, 'active' => []], 403], ['POST', '/mods/take', ['file' => 'a.zip'], 403], ['POST', '/mods/drop', ['folder' => 'a'], 403], ['POST', '/version', [], 403],
        ['PUT', '/more/restart', ['on' => false, 'minutes' => [], 'copy' => false], 403], ['PUT', '/more/memory', ['on' => false, 'warn' => 1, 'limit' => 1, 'minutes' => []], 403], ['POST', '/more/event', [], 403], ['POST', '/more/event/end', [], 403], ['POST', '/more/connect', [], 403], ['DELETE', '/more/connect', [], 403]];
    foreach ($routes as [$method, $path, $body, $want]) {
        $is("viewer $method $path", $want, $ask($viewer, $method, $path, $body));
        $is("stranger $method $path", 404, $ask($stranger, $method, $path, $body));
        $is("nobody $method $path", 401, $ask(null, $method, $path, $body));
        if ($want === 403) {
            \Plans\Plans::$open = false;
            $is("closed $method $path", 403, $ask($full, $method, $path, $body));
            \Plans\Plans::$open = true;
        }
    }

    // Never started: only the game's own file is there
    $is('first look', [200, 'offline', true], [$ask($full, 'GET', '/overview'), $json('state'), in_array('never_started', array_column($json('problems'), 'word'), true)]);
    $is('settings from the defaults', [200, 'missing', 1], [$ask($full, 'GET', '/settings'), $json('trouble'), $row('ExpRate')['value'] ?? null]);
    $is('secrets stay here', [null, false, null, true], [$row('AdminPassword')['value'], $row('AdminPassword')['set'], $row('NewSecretToken')['value'], $row('NewSecretToken')['set']]);
    $is('new settings', ['new', 'number', 2.5], [$row('NewThingRate')['group'], $row('NewThingRate')['kind'], $row('NewThingRate')['value']]);
    $is('what the start command decides', [16, true], [$row('ServerPlayerMaxNum')['value'], $row('ServerPlayerMaxNum')['open']]);
    $is('for whom the start is closed', [200, false], [$ask($some, 'GET', '/settings'), $row('ServerPlayerMaxNum')['open']]);
    $is('no password reaches the browser', false, str_contains((string) $last->getContent(), 'abc"'));

    // Changing with the server off
    $is('save', [200, 'done'], [$ask($full, 'POST', '/settings', ['values' => ['ExpRate' => 2, 'ServerName' => 'Ünï, (one) ❤ $(id) `x`', 'AdminPassword' => 'pal,(x)"' === '' ? '' : 'pal,(x)y', 'NewThingRate' => 3.5]]), $json('job.status') === 'running' ? 'done' : $json('job.status')]);
    $work();
    $now = \Palworld\Options::read($text(INI));
    $is('written', ['2.000000', '"Ünï, (one) ❤ $(id) `x`"', '"pal,(x)y"', '3.500000', '(X=1,Y=(2,3))'], array_map($now->raw(...), ['ExpRate', 'ServerName', 'AdminPassword', 'NewThingRate', 'NewShape']));
    foreach ([['ExpRate' => 'x'], ['ExpRate' => -1], ['ExpRate' => 1e300], ['ExpRate' => [1]], ['bIsPvP' => 'yes'], ['ServerName' => "a\nRCONEnabled=True"], ['ServerName' => 'a"b'], ['ServerName' => 'a\\'], ['DeathPenalty' => 'Everything'], ['CrossplayPlatforms' => []], ['CrossplayPlatforms' => ['Steam),A=(']], ['NewShape' => '1,ExpRate=99'], ['NewShape' => '(1'],
        ['PublicPort' => 70000], ['BaseCampWorkerMaxNum' => 2.5], ['Unheard' => 1], ['DenyTechnologyList' => ['a"b']]] as $bad) {
        $is('refused '.json_encode($bad), 422, $ask($full, 'POST', '/settings', ['values' => $bad]));
    }
    $is('nothing of that was written', $now->text(), $text(INI));
    $is('no values', [422, 'value'], [$ask($full, 'POST', '/settings', ['values' => 'x']), $json('stop')]);
    $is('through the variable', 200, $ask($full, 'POST', '/settings', ['values' => ['ServerPlayerMaxNum' => 8]]));
    $work();
    $is('the variable has it', ['8', '8'], [ServerVariable::query()->where('server_id', $server->id)->whereRelation('variable', 'env_variable', 'MAX_PLAYERS')->value('variable_value'), \Palworld\Options::read($text(INI))->raw('ServerPlayerMaxNum')]);
    $is('the rule of the egg', [422, 'variable'], [$ask($full, 'POST', '/settings', ['values' => ['ServerPlayerMaxNum' => 30]]), $json('stop')]);
    $is('closed value', [403, 'fixed'], [$ask($some, 'POST', '/settings', ['values' => ['ServerPlayerMaxNum' => 9]]), $json('stop')]);

    // Ready sets and the way back
    $ask($full, 'GET', '/settings');
    $is('a ready set shows only what changes', [true, false, false], [isset($json('presets.hard')['DeathPenalty']), isset($json('presets.hard')['ServerName']), isset($json('presets.normal')['DeathPenalty'])]);
    $is('normal puts the rate back', 1, $json('presets.normal.ExpRate'));
    $before = $json('before');
    $is('three earlier states', true, count($before) >= 1);
    $is('look at one', [200, true], [$ask($full, 'POST', '/settings/back', ['id' => $before[0]['id'], 'look' => true]), is_array($json('changes'))]);
    $is('no way out', 404, $ask($full, 'POST', '/settings/back', ['id' => '../../../etc/passwd']));

    // A file that was cut, by a full disk or a hand
    $good = $text(INI);
    $files->putContent('/'.INI, substr($good, 0, 420));
    $is('cut file is seen', [200, true], [$ask($full, 'GET', '/overview'), in_array('settings_cut', array_column($json('problems'), 'word'), true)]);
    $is('mended by saving', 200, $ask($full, 'POST', '/settings', ['values' => ['PalCaptureRate' => 1.5]]));
    $work();
    $now = \Palworld\Options::read($text(INI));
    $is('whole again', [true, '1.500000', '2.000000', '15'], [$now->whole, $now->raw('PalCaptureRate'), $now->raw('ExpRate'), $now->raw('BaseCampWorkerMaxNum')]);
    $files->putContent('/'.INI, '');
    $is('empty file', [200, 'empty', 1], [$ask($full, 'GET', '/settings'), $json('trouble'), $row('ExpRate')['value']]);
    $files->putContent('/'.INI, $good);

    // A disk that is full: the file that counts is never half
    $files->putContent('/ballast', str_repeat('x', 3_000_000));
    $server->forceFill(['disk' => 1])->save();
    retry(8, fn () => Daemon::server($server->fresh())->sync(), 3000);
    $stop = null;
    $until(function () use ($ask, $full, $json, &$stop, $work): bool {
        $ask($full, 'POST', '/settings', ['values' => ['PalSpawnNumRate' => 1.2]]);
        $stop = $json('stop') ?? $work()?->note;

        return $stop === 'full';
    }, 60);
    $is('full disk', ['full', false], [$stop, $place()->files->has(INI.'.new')]);
    $now = \Palworld\Options::read($text(INI));
    $is('the settings are whole', [true, '15'], [$now?->whole, $now?->raw('BaseCampWorkerMaxNum')]);
    $server->forceFill(['disk' => 500])->save();
    retry(8, fn () => Daemon::server($server->fresh())->sync(), 3000);
    $files->deleteFiles('/', ['ballast']);
    $until(fn (): bool => rescue(fn (): bool => $files->putContent('/room', 'x') !== null, false, false), 40);

    // Starting: connected first, so that the page can speak with the game
    $is('nobody but who may', 403, $ask($viewer, 'POST', '/more/connect'));
    $is('connect', 200, $ask($full, 'POST', '/more/connect'));
    $work();
    $server = $server->fresh();
    $is('in front of the start command', [true, 'True'], [Door::set($server), \Palworld\Options::read($text(INI))->raw('RESTAPIEnabled')]);
    $is('the rest of it stays', true, str_ends_with($server->startup, $egg->startup));
    $is('twice', true, in_array($ask($full, 'POST', '/more/connect'), [200, 409], true));
    $work();
    $is('once only', 1, substr_count($server->fresh()->startup, 'door.sh ] && bash'));
    foreach ([['POST', '/say', ['text' => 'x']], ['POST', '/save', []], ['POST', '/players', ['act' => 'kick', 'id' => 'steam_1']]] as [$method, $path, $body]) {
        $is("off: $path", [409, 'offline'], [$ask($full, $method, $path, $body), $json('stop')]);
    }
    $power('start');
    $is('runs', 'running', $state());

    // Players with names that want to be something else
    $evil = "<script>alert(1)</script>\u{202e}\n\", \"userId\": \"steam_9";
    $files->putContent('/players.json', json_encode([['name' => 'Ann', 'accountName' => 'ann', 'userId' => 'steam_76561198000000001', 'ip' => '10.9.8.7', 'level' => 12, 'ping' => 23.7, 'building_count' => 4], ['name' => $evil, 'userId' => 'gdk_2533', 'level' => 'x', 'ping' => []], ['name' => 'no id'], 'nonsense', ['userId' => "steam_1\nx", 'name' => 'bad']]));
    $is('the door opens', true, $until(fn (): bool => $ask($full, 'GET', '/players') === 200 && $json('players') !== null, 30));
    $is('players', [2, 'Ann', 12, 24, null], [count($json('players')), $json('players.0.name'), $json('players.0.level'), $json('players.0.ping'), $json('players.1.level')]);
    $is('no address of a person', false, str_contains((string) $last->getContent(), '10.9.8.7'));
    $is('no hidden signs', false, str_contains((string) $json('players.1.name'), "\u{202e}"));
    $is('nothing left lying with the password', [], array_filter(array_column($files->getDirectory('/.palworld/door'), 'name')));
    $is('overview', [200, 'running', 'v1.1.1.106792', 2, 60, 3], [$ask($full, 'GET', '/overview'), $json('state'), $json('version'), $json('look.count'), (int) $json('look.fps'), $json('look.days')]);
    $is('a viewer without the right to files learns less', [200, null], [$ask($viewer, 'GET', '/overview'), $json('look')]);
    $is('say', 200, $ask($full, 'POST', '/say', ['text' => "Hello \"you\"\n@curl: مرحبا $(id)"]));
    $is('arrives whole', true, in_array('announce '.json_encode(['message' => 'Hello "you" @curl: مرحبا $(id)'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), array_map(fn (string $line): string => str_replace('": "', '":"', $line), $told()), true) || str_contains(implode("\n", $told()), 'Hello \"you\" @curl: مرحبا $(id)'));
    $is('only blanks', 422, $ask($full, 'POST', '/say', ['text' => "\u{200b} \n"]));
    $is('save', 200, $ask($full, 'POST', '/save'));
    $is('kick somebody who is gone', [409, 'refused_by_game'], [$ask($full, 'POST', '/players', ['act' => 'kick', 'id' => 'steam_404']), $json('stop')]);
    $is('an id with more in it', 422, $ask($full, 'POST', '/players', ['act' => 'kick', 'id' => "steam_1\nShutdown"]));
    $is('kick', 200, $ask($full, 'POST', '/players', ['act' => 'kick', 'id' => 'gdk_2533', 'message' => 'bye']));
    $is('ban', 200, $ask($full, 'POST', '/players', ['act' => 'ban', 'id' => 'steam_76561198000000001']));
    $is('banned', [200, ['steam_76561198000000001'], []], [$ask($full, 'GET', '/players'), array_column($json('bans'), 'id'), $json('players')]);
    $is('unban', 200, $ask($full, 'POST', '/players', ['act' => 'unban', 'id' => 'steam_76561198000000001']));
    $is('gone from the list', [200, []], [$ask($full, 'GET', '/players'), $json('bans')]);
    // The minute job keeps who was here
    $files->putContent('/players.json', json_encode([['name' => 'Ann', 'userId' => 'steam_76561198000000001', 'level' => 12]]));
    Plan::of($server)->save();
    (new Look($server->id))->handle();
    $files->putContent('/players.json', '[]');
    $is('people before', true, $until(fn (): bool => $ask($full, 'GET', '/players') === 200 && $json('players') === [], 30) && in_array('Ann', array_column($json('before'), 'name'), true));
    // By name: the minute job of a living panel may have seen the other one in the meantime.
    $is('forget', [200, []], [$ask($full, 'POST', '/players/forget', ['id' => 'steam_76561198000000001']), array_values(array_diff(Person::query()->where('server_id', $server->id)->pluck('account')->all(), ['gdk_2533']))]);
    // Nonsense from the interface
    foreach (['<html>', '[]', '{"players":"x","version":{"a":1},"serverfps":"NaN"}', '{"players":[[[]]]}', str_repeat('[', 5000), "\xff\xfe\0"] as $junk) {
        $files->putContent('/nonsense', $junk);
        $is('nonsense '.substr($junk, 0, 9), [200, 200], [$ask($full, 'GET', '/overview'), $ask($full, 'GET', '/players')]);
    }
    $files->deleteFiles('/', ['nonsense']);

    // Settings while it runs
    $is('has to be asked', [409, 'restart_needed'], [$ask($full, 'POST', '/settings', ['values' => ['ExpRate' => 4]]), $json('stop')]);
    $is('for the next start', [200, null], [$ask($full, 'POST', '/settings', ['values' => ['ExpRate' => 4], 'later' => true]), $json('job')]);
    $is('it waits', [200, true, 4], [$ask($full, 'GET', '/settings'), $json('waiting'), $row('ExpRate')['value']]);
    $is('more of it', 200, $ask($full, 'POST', '/settings', ['values' => ['PalSpawnNumRate' => 0.8], 'later' => true]));
    $power('stop');
    $is('the game wrote its own', '2.000000', \Palworld\Options::read($text(INI))->raw('ExpRate'));
    $power('start');
    $now = \Palworld\Options::read($text(INI));
    $is('in place at the start', ['4.000000', '0.800000', true], [$now->raw('ExpRate'), $now->raw('PalSpawnNumRate'), str_contains(implode("\n", $told()), 'started 4.000000')]);
    $is('nothing waits any more', [200, false], [$ask($full, 'GET', '/settings'), $json('waiting')]);
    $is('thrown away', [200, 200, false], [$ask($full, 'POST', '/settings', ['values' => ['ExpRate' => 7], 'later' => true]), $ask($full, 'DELETE', '/settings/waiting'), $place()->files->has($place()->next())]);

    // With a restart, while people play
    $files->putContent('/players.json', json_encode([['name' => 'Ann', 'userId' => 'steam_76561198000000001', 'level' => 12]]));
    $is('settings with a restart', [200, 'settings'], [$ask($full, 'POST', '/settings', ['values' => ['ExpRate' => 5], 'restart' => ['minutes' => [1], 'message' => 'Back in {minutes}']]), $json('job.kind')]);
    $is('a second one has to wait', [409, 'working'], [$ask($some, 'POST', '/settings', ['values' => ['ExpRate' => 6], 'restart' => ['minutes' => []]]), $json('stop')]);
    $id = $ask($full, 'GET', '/now') === 200 ? $json('job.id') : 0;
    $job = Job::query()->find($id);
    (new Palworld\Work($job->id, $job->tick))->handle(app(Palworld\Steps::class));
    $is('warned', true, $until(fn (): bool => str_contains(implode("\n", $told()), 'Back in 1'), 10));
    $is('a viewer cannot call it off', 403, $ask($viewer, 'DELETE', "/jobs/$id"));
    $is('call off', 200, $ask($full, 'DELETE', "/jobs/$id"));
    $is('people hear it', true, str_contains(implode("\n", $told()), 'called off'));
    $is('still as it was', ['running', '4.000000'], [$state(), \Palworld\Options::read($text(INI))->raw('ExpRate')]);
    $ask($full, 'POST', '/settings', ['values' => ['ExpRate' => 5], 'restart' => ['minutes' => []]]);
    $is('done', ['done', null], [($job = $work())?->status, $job?->note]);
    $is('runs with it', [true, '5.000000'], [$until(fn (): bool => $state() === 'running', 30), \Palworld\Options::read($text(INI))->raw('ExpRate')]);
    $is('saved before the stop', true, str_contains(implode("\n", $told()), 'save {}'));

    // The egg's own stop is deaf (RCON is gone one day): the game is asked itself, and never killed
    $files->putContent('/players.json', '[]');
    $files->putContent('/deaf', '1');
    $ask($full, 'POST', '/restart', ['restart' => ['minutes' => [5]]]);
    $is('nobody plays, so nobody waits', ['done', 'restart'], [($job = $work())?->status, $job?->kind]);
    $is('asked itself', true, str_contains(implode("\n", $told()), 'shutdown {'));
    $files->deleteFiles('/', ['deaf']);
    $until(fn (): bool => $state() === 'running', 30);

    // Worlds
    $world = $place()->world();
    $is('worlds', [200, $world, true, 1, 'whole'], [$ask($full, 'GET', '/worlds'), $json('worlds.0.id'), $json('worlds.0.loaded'), $json('worlds.0.people'), $json('worlds.0.state')]);
    $first = $text(Place::WORLDS."/$world/Level.sav");
    $is('copy', 200, $ask($full, 'POST', '/worlds/copy'));
    $is('copied while it runs', ['done', null, 'running'], [($job = $work())?->status, $job?->note, $state()]);
    $first = $text(Place::WORLDS."/$world/Level.sav");
    $ask($full, 'GET', '/worlds');
    $copy = $json('copies.0.id');
    $is('one copy', ['hand', $world], [$json('copies.0.why'), $json('copies.0.world')]);
    $is('to take home', [200, true], [$ask($full, 'GET', '/worlds/link', ['copy' => $copy]), str_contains((string) $json('url'), 'token=')]);
    $is('no other file', 404, $ask($full, 'GET', '/worlds/link', ['copy' => '../settings']));
    \Plans\Plans::$limits = ['copies' => 1];
    $is('as many as the plan allows', [403, 'most_copies'], [$ask($full, 'POST', '/worlds/copy'), $json('stop')]);
    \Plans\Plans::$limits = [];
    $is('not under a running game', [409, 'restart_needed'], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), $json('stop')]);
    $is('not the loaded one', [409, 'loaded'], [$ask($full, 'POST', '/worlds/drop', ['world' => $world]), $json('stop')]);
    $ask($full, 'POST', '/save');
    $is('it went on', false, $first === $text(Place::WORLDS."/$world/Level.sav"));
    $ask($full, 'POST', '/worlds/back', ['copy' => $copy, 'restart' => ['minutes' => []]]);
    // Looked at between the change and the next start, for the game saves again at once.
    $seen = null;
    for ($turn = 0; $turn < 90 && ($job = Job::query()->where('server_id', $server->id)->where('status', 'running')->first()) !== null; $turn++) {
        if ($job->step === 'start' && $seen === null) {
            $seen = $text(Place::WORLDS."/$world/Level.sav");
        }
        (new Palworld\Work($job->id, $job->tick))->handle(app(Palworld\Steps::class));
        usleep(600_000);
    }
    $is('the world of the copy', true, $seen === $first);
    $is('what was there became a copy', [200, true], [$ask($full, 'GET', '/worlds'), in_array('back', array_column($json('copies'), 'why'), true)]);
    $until(fn (): bool => $state() === 'running', 30);
    $power('stop');
    $ask($full, 'GET', '/worlds');
    $aside = collect($json('copies'))->firstWhere('why', 'back')['id'];
    $is('and that way back', [200, 'done'], [$ask($full, 'POST', '/worlds/back', ['copy' => $aside]), $work()?->status]);
    $ask($full, 'GET', '/worlds');
    $own = $json('worlds.0.own');
    $is('own backups of the game', true, count($own) >= 1);
    $want = $text(Place::WORLDS."/$world/backup/world/{$own[0]['id']}/Level.sav");
    $is('one of them', [200, 'done', true], [$ask($full, 'POST', '/worlds/back', ['own' => $own[0]['id'], 'world' => $world]), $work()?->status, $want !== '' && $want === $text(Place::WORLDS."/$world/Level.sav")]);
    $is('no way out of the worlds', [404, 404, 404], [$ask($full, 'POST', '/worlds/drop', ['world' => '../..']), $ask($full, 'POST', '/worlds/copy', ['world' => '..']), $ask($full, 'POST', '/worlds/choose', ['world' => '../x'])]);
    // A new world, and back to the old one
    $is('new world', [200, 'done'], [$ask($full, 'POST', '/worlds/choose'), $work()?->status]);
    $fresh = $place()->world();
    $power('start');
    $is('the game made it', [true, true, true], [$fresh !== $world, $place()->files->has(Place::WORLDS."/$fresh/Level.sav"), $place()->files->has(Place::WORLDS."/$world/Level.sav")]);
    $power('stop');
    $is('back to the old one', [200, 'done', $world], [$ask($full, 'POST', '/worlds/choose', ['world' => $world]), $work()?->status, $place()->world()]);
    $ask($full, 'POST', '/worlds/choose', ['world' => $fresh]);
    $work();
    $is('a copy of the other world brings that world back into play', [200, 'done', $world, true], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), $work()?->status, $place()->world(), $place()->files->has(Place::WORLDS."/$fresh/Level.sav")]);
    $is('the new one goes', [200, false], [$ask($full, 'POST', '/worlds/drop', ['world' => $fresh]), $place()->files->has(Place::WORLDS."/$fresh")]);
    // From elsewhere: a game with friends, in a folder in a folder
    $id = str_repeat('B', 32);
    $files->createDirectory('arrivals', '/.palworld');
    $files->putContent('/.palworld/arrivals/my world.tar', tar(["saves/$id/Level.sav" => sav('far'), "saves/$id/LevelMeta.sav" => sav('m'), "saves/$id/WorldOption.sav" => sav('o'), "saves/$id/Players/00000000000000000000000000000001.sav" => sav('h'), "saves/$id/backup/world/2026.01.01-00.00.00/Level.sav" => sav('old')]));
    $is('arrived', [200, 'my world.tar'], [$ask($full, 'GET', '/worlds'), $json('arrivals.0.name')]);
    $is('take in', 200, $ask($full, 'POST', '/worlds/take', ['file' => 'my world.tar', 'choose' => true]));
    $job = $work();
    $is('taken', ['done', true, true, $id], [$job?->status, $job->data['about']['rules'] ?? null, $job->data['about']['host'] ?? null, $place()->world()]);
    $is('without its rules', [true, false], [$place()->files->has(Place::WORLDS."/$id/Level.sav"), $place()->files->has(Place::WORLDS."/$id/WorldOption.sav")]);
    $is('a second time beside it', [200, 'done', 3], [$ask($full, 'POST', '/worlds/take', ['file' => 'my world.tar']), $work()?->status, $ask($full, 'GET', '/worlds') === 200 ? count($json('worlds')) : 0]);
    foreach (['cut.tar' => [tar(['w/Level.sav' => sav('hello', 3)]), 'world_cut'], 'none.tar' => [tar(['readme.txt' => 'hi']), 'no_world_in'], 'no.zip' => ['this is no archive', 'archive']] as $name => [$content, $want]) {
        $files->putContent("/.palworld/arrivals/$name", $content);
        $ask($full, 'POST', '/worlds/take', ['file' => $name]);
        $job = $work();
        $is("refused $name", ['failed', $want === 'archive' ? true : $want], [$job?->status, $want === 'archive' ? in_array($job?->note, ['archive', 'no_world_in'], true) : $job?->note]);
    }
    $is('nothing left unpacked', [], array_keys($place()->files->in(Worlds::UNPACKED)));
    $is('another folder', 404, $ask($full, 'POST', '/worlds/take', ['file' => '../../x.zip']));
    $is('upload address', [200, true], [$ask($full, 'POST', '/worlds/upload', ['name' => 'a.zip', 'size' => 10]), str_contains((string) $last->getContent(), 'token=')]);
    // A broken world is not copied over good ones
    $files->putContent('/'.Place::WORLDS."/$id/Level.sav", sav('hello', 3));
    $ask($full, 'POST', '/worlds/copy');
    $is('broken world', ['failed', 'world_cut'], [($job = $work())?->status, $job?->note]);
    $is('said on the first page', true, $ask($full, 'GET', '/overview') === 200 && in_array('world_cut', array_column($json('problems'), 'word'), true));
    $ask($full, 'POST', '/worlds/choose', ['world' => $world]);
    $work();

    // Mods belong to the Windows program
    $is('mods', [200, false], [$ask($full, 'GET', '/mods'), $json('windows') ?? false]);
    $is('no mods on Linux', [422, 'mods_linux'], [$ask($full, 'PUT', '/mods', ['on' => true, 'active' => []]), $json('stop')]);
    $line = $server->startup;
    $server->forceFill(['startup' => $line.' PalServer-Win64-Shipping-Cmd.exe'])->save();
    $files->putContent('/.palworld/arrivals/Better Chests.tar', tar(['x/Info.json' => '{"ModName":"Better <b>Chests</b>","PackageName":"BetterChests","Version":"1.2","InstallRule":[{"Type":"Lua","IsServer":true}]}', 'x/Scripts/main.lua' => '--']));
    $is('take a mod', [200, 200], [$ask($full, 'POST', '/mods/take', ['file' => 'Better Chests.tar']), $ask($full, 'GET', '/mods')]);
    $is('there', ['BetterChests', true, false], [$json('mods.0.package'), $json('mods.0.server'), $json('mods.0.on')]);
    \Plans\Plans::$limits = ['mods' => false];
    $is('not in the plan', [403, 'plan'], [$ask($full, 'PUT', '/mods', ['on' => true, 'active' => ['BetterChests']]), $json('stop')]);
    \Plans\Plans::$limits = [];
    $is('on', 200, $ask($full, 'PUT', '/mods', ['on' => true, 'active' => ['BetterChests']]));
    $work();
    $is('in the file', "[PalModSettings]\nbGlobalEnableMod=true\nActiveModList=BetterChests\n", $text('Mods/PalModSettings.ini'));
    $folder = $ask($full, 'GET', '/mods') === 200 ? $json('mods.0.folder') : '';
    $is('not while it is on', [409, 'mod_on'], [$ask($full, 'POST', '/mods/drop', ['folder' => $folder]), $json('stop')]);
    $is('one nobody has', 404, $ask($full, 'PUT', '/mods', ['on' => true, 'active' => ['Other']]));
    $ask($full, 'PUT', '/mods', ['on' => false, 'active' => []]);
    $work();
    $is('drop', [200, 404], [$ask($full, 'POST', '/mods/drop', ['folder' => $folder]), $ask($full, 'POST', '/mods/drop', ['folder' => '..'])]);
    $server->forceFill(['startup' => $line])->save();

    // Update: a copy, the switch of the egg, a start
    $is('version', [200, false, true], [$ask($full, 'GET', '/version'), $json('auto'), $json('turns')]);
    $is('who may not turn the switch', 403, $ask($some, 'POST', '/version'));
    $is('update', [200, 'done'], [$ask($full, 'POST', '/version'), $work()?->status]);
    $is('switch on, copied, started', ['1', true, true], [ServerVariable::query()->where('server_id', $server->id)->whereRelation('variable', 'env_variable', 'AUTO_UPDATE')->value('variable_value'), $ask($full, 'GET', '/worlds') === 200 && in_array('update', array_column($json('copies'), 'why'), true), $until(fn (): bool => $state() === 'running', 30)]);

    // Planned restarts
    foreach ([['times' => ['25:00']], ['times' => []], ['days' => [8]], ['zone' => 'Mars/One'], ['minutes' => [7]]] as $bad) {
        $is('plan '.json_encode($bad), 422, $ask($full, 'PUT', '/more/restart', $bad + ['on' => true, 'times' => ['05:00'], 'days' => [1], 'zone' => 'UTC', 'minutes' => [], 'copy' => false]));
    }
    $is('plan', [200, true], [$ask($full, 'PUT', '/more/restart', ['on' => true, 'times' => ['05:00', '17:00'], 'days' => [1, 2, 3, 4, 5, 6, 7], 'zone' => 'Europe/Vienna', 'minutes' => [1], 'copy' => true]), $json('next') > time()]);
    Plan::query()->where('server_id', $server->id)->update(['next_at' => time() + 20]);
    (new Look($server->id))->handle();
    $job = Job::query()->where('server_id', $server->id)->latest('id')->first();
    $is('it begins by itself', ['planned', true, true], [$job->kind, Plan::of($server)->next_at > time() + 60, in_array('person restart_coming', \ZrzurBot\Hand::$told, true)]);
    $is('to its end', ['done', true], [($job = $work())?->status, $ask($full, 'GET', '/worlds') === 200 && in_array('plan', array_column($json('copies'), 'why'), true)]);
    $until(fn (): bool => $state() === 'running', 30);
    // Somebody who lost the right does not restart servers any more
    $sub = Subuser::query()->where('user_id', $full->id)->where('server_id', $server->id)->first();
    $rights = $sub->permissions;
    $sub->update(['permissions' => ['websocket.connect']]);
    Plan::query()->where('server_id', $server->id)->update(['next_at' => time() + 5]);
    (new Look($server->id))->handle();
    $job = $work(30);
    $is('without the right', ['failed', 'rights', 'running'], [$job?->status, $job?->note, $state()]);
    $sub->update(['permissions' => $rights]);

    // Memory
    $is('memory asks for sense', 422, $ask($full, 'PUT', '/more/memory', ['on' => true, 'warn' => 900, 'limit' => 1024, 'minutes' => []]));
    $plan = Plan::of($server);
    $plan->fill(['user_id' => $full->id, 'watched' => true, 'restart' => null, 'next_at' => null, 'memory' => ['on' => true, 'warn' => 1, 'limit' => 2, 'minutes' => []]])->save();
    \ZrzurBot\Hand::$told = [];
    foreach ([1, 2, 3] as $minute) {
        (new Look($server->id))->handle();
    }
    $is('told once, and no restart right after the start', [1, 'limit_low'], [count(array_keys(\ZrzurBot\Hand::$told, 'person memory_high', true)), Plan::of($server)->note]);
    $is('no job', null, Job::running($server));
    $is('samples', true, count(Plan::of($server)->samples ?? []) >= 1);
    Plan::of($server)->fill(['memory' => null, 'watched' => false])->save();
    Cache::forget('palworld:memory:'.$server->id);

    // An event with other rates, and what somebody changes meanwhile
    $event = ['name' => 'Double <b>', 'values' => ['ExpRate' => 10, 'PalCaptureRate' => 2], 'hours' => 2, 'weekly' => false, 'minutes' => [], 'at' => null];
    $is('event without rights', 403, $ask($viewer, 'POST', '/more/event', $event));
    $is('only rates', 422, $ask($full, 'POST', '/more/event', ['values' => ['ServerName' => 'x']] + $event));
    \Plans\Plans::$limits = ['events' => false];
    $is('no events in the plan', [403, 'plan'], [$ask($full, 'POST', '/more/event', $event), $json('stop')]);
    \Plans\Plans::$limits = [];
    $status = $ask($full, 'POST', '/more/event', $event);
    $is('event', 200, $status);
    $status === 200 || print(substr((string) $last->getContent(), 0, 400)."\n");
    Jobs::tick();
    $is('begun', ['done', 'event'], [($job = $work())?->status, $job?->kind]);
    $until(fn (): bool => $state() === 'running', 30);
    $is('its rates', ['10.000000', '2.000000'], array_map(\Palworld\Options::read($text(INI))->raw(...), ['ExpRate', 'PalCaptureRate']));
    $is('said', [200, 'Double <b>'], [$ask($full, 'GET', '/overview'), $json('event.name')]);
    $is('one at a time', [409, 'event_there'], [$ask($full, 'POST', '/more/event', $event), $json('stop')]);
    $ask($full, 'POST', '/settings', ['values' => ['PalCaptureRate' => 3], 'restart' => ['minutes' => []]]);
    $work();
    $until(fn (): bool => $state() === 'running', 30);
    \Plans\Plans::$open = false;
    Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->update(['due_at' => now()->subMinute()]);
    Jobs::tick();
    $is('ended, also when closed meanwhile', ['done', 'event_end'], [($job = $work())?->status, $job?->kind]);
    \Plans\Plans::$open = true;
    $until(fn (): bool => $state() === 'running', 30);
    $is('back, but not what somebody changed', ['5.000000', '3.000000'], array_map(\Palworld\Options::read($text(INI))->raw(...), ['ExpRate', 'PalCaptureRate']));
    $is('nothing planned any more', [200, null, []], [$ask($full, 'GET', '/more'), $json('event'), $json('events')]);

    // What the second tester found
    $perms = function (User $user, array $without) use (&$server): array {
        $sub = Subuser::query()->where('user_id', $user->id)->where('server_id', $server->id)->firstOrFail();
        $had = $sub->permissions;
        $sub->update(['permissions' => array_values(array_diff($had, $without))]);

        return $had;
    };
    $give = fn (User $user, array $all) => Subuser::query()->where('user_id', $user->id)->where('server_id', $server->id)->firstOrFail()->update(['permissions' => $all]);
    $until(fn (): bool => $state() === 'running', 30);

    // An empty text field reaches the panel as "nothing" at all
    $ask($full, 'POST', '/settings', ['values' => ['ServerPassword' => 'join', 'ServerDescription' => 'hello'], 'later' => true]);
    $is('a password can be taken away', [200, 200, false, ''], [$ask($full, 'POST', '/settings', ['values' => ['ServerPassword' => '', 'ServerDescription' => ''], 'later' => true]), $ask($full, 'GET', '/settings'), $row('ServerPassword')['set'], $row('ServerDescription')['value']]);
    $ask($full, 'DELETE', '/settings/waiting');

    // The rights of the panel come before anything that was sent
    $had = $perms($some, ['control.stop', 'control.start']);
    $is('without the right to switch', [403, 403, 403, 403, 403], [$ask($some, 'POST', '/settings', ['values' => ['ExpRate' => 3], 'restart' => ['minutes' => [7]]]), $ask($some, 'POST', '/settings', ['values' => ['ExpRate' => 3]]),
        $ask($some, 'POST', '/restart', ['restart' => ['minutes' => [7]]]), $ask($some, 'POST', '/restart'), $ask($some, 'POST', '/worlds/choose', ['restart' => ['minutes' => 'x']])]);
    $give($some, $had);

    // The start command is changed by connecting: that takes the right for it
    $is('connect without the right to the start command', [403, 403, false], [$ask($some, 'DELETE', '/more/connect'), $ask($some, 'POST', '/more/connect'), $ask($some, 'GET', '/more') === 200 ? $json('connects') : null]);
    $is('still connected', true, Door::set($server->fresh()));

    // Who may make a new world may call it off again
    $files->putContent('/players.json', json_encode([['name' => 'Ann', 'userId' => 'steam_76561198000000001', 'level' => 12]]));
    $had = $perms($some, ['ext.palworld.restart']);
    $ask($some, 'POST', '/worlds/choose', ['restart' => ['minutes' => [5]]]);
    $id = $json('job.id') ?? 0;
    $is('a new world is called off by who asked for it', 200, $ask($some, 'DELETE', "/jobs/$id"));
    $give($some, $had);
    Job::query()->where('server_id', $server->id)->where('status', 'running')->update(['status' => 'cancelled']);
    $files->putContent('/players.json', '[]');

    // A copy that comes with a restart is a world copy
    $had = $perms($some, ['ext.palworld.worlds']);
    $is('no copy by way of a restart', 403, $ask($some, 'POST', '/restart', ['copy' => true, 'restart' => ['minutes' => []]]));
    $give($some, $had);
    $work();
    $until(fn (): bool => $state() === 'running', 30);
    $ask($full, 'PUT', '/more/restart', ['on' => true, 'times' => ['05:00'], 'days' => [1, 2, 3, 4, 5, 6, 7], 'zone' => 'UTC', 'minutes' => [], 'copy' => true]);
    $had = $perms($full, ['ext.palworld.worlds']);
    Plan::query()->where('server_id', $server->id)->update(['next_at' => time() + 5]);
    (new Look($server->id))->handle();
    $job = $work(60);
    $is('a planned copy asks for the right again', ['failed', 'rights'], [$job?->status, $job?->note]);
    $give($full, $had);
    $ask($full, 'PUT', '/more/restart', ['on' => false, 'minutes' => [], 'copy' => false]);
    $until(fn (): bool => $state() === 'running', 30);

    // The end of an event does not hang on the person who began it
    $event = ['name' => 'Weekend', 'values' => ['ExpRate' => 8], 'hours' => 2, 'weekly' => false, 'minutes' => []];
    $ask($full, 'POST', '/more/event', $event);
    Jobs::tick();
    $is('begun again', 'done', $work()?->status);
    $until(fn (): bool => $state() === 'running', 30);
    $had = $perms($full, array_values(array_diff(Subuser::query()->where('user_id', $full->id)->where('server_id', $server->id)->value('permissions'), ['websocket.connect'])));
    Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->where('status', 'waiting')->update(['due_at' => now()->subMinute()]);
    Jobs::tick();
    $job = $work();
    $is('its rates go back although that person is gone', ['done', 'event_end', '5.000000'], [$job?->status, $job?->kind, \Palworld\Options::read($text(INI))->raw('ExpRate')]);
    $give($full, $had);
    Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->whereIn('status', ['waiting', 'running'])->delete();
    $until(fn (): bool => $state() === 'running', 30);

    // What Zrzur Bot says leads to the page of this server
    $is('the link of a message', url("/server/{$server->uuidShort}/palworld"), array_values(array_filter(\ZrzurBot\Hand::$links))[0] ?? null);

    // The plan is asked again when a planned event begins
    $ask($full, 'POST', '/more/event', ['begin' => time() + 3600] + $event);
    \Plans\Plans::$limits = ['events' => false];
    Job::query()->where('server_id', $server->id)->where('kind', 'event')->where('status', 'waiting')->update(['due_at' => now()->subMinute()]);
    Jobs::tick();
    $job = $work();
    $is('no event once the plan has none', ['failed', 'plan', '5.000000'], [$job?->status, $job?->note, \Palworld\Options::read($text(INI))->raw('ExpRate')]);
    \Plans\Plans::$limits = [];
    Job::query()->where('server_id', $server->id)->whereIn('kind', ['event', 'event_end'])->whereIn('status', ['waiting', 'running'])->delete();

    // One week that did not work does not end a weekly event
    $ask($full, 'POST', '/more/event', ['begin' => time() + 3600, 'weekly' => true] + $event);
    $late = Job::query()->where('server_id', $server->id)->where('kind', 'event')->where('status', 'waiting')->first();
    $late?->update(['due_at' => now()->subMinute(), 'data' => ['begin' => time() - 7200, 'until' => time() - 60] + $late->data]);
    Jobs::tick();
    $work();
    $job = $late?->fresh();
    $next = Job::query()->where('server_id', $server->id)->where('kind', 'event')->where('status', 'waiting')->first();
    $is('the next week is still there', ['failed', 'over', true], [$job?->status, $job?->note, $next !== null && $next->due_at->isFuture()]);
    Job::query()->where('server_id', $server->id)->whereIn('kind', ['event', 'event_end'])->whereIn('status', ['waiting', 'running'])->delete();
    $until(fn (): bool => $state() === 'running', 30);

    // Archives that are none, that are cut, or that write beside the folder they are unpacked into
    $files->createDirectory('arrivals', '/.palworld');
    $evil = tar(['w/Level.sav' => sav('x'), '../../../escaped.txt' => 'y']);
    $broken = ['junk.zip' => 'not an archive', 'cut.tar.gz' => substr((string) gzencode(tar(['w/Level.sav' => sav(random_bytes(200_000))])), 0, 90_000), 'climbs.tar' => $evil, 'climbs.tar.gz' => (string) gzencode($evil)];
    $zip = tempnam(sys_get_temp_dir(), 'palx');
    $made = new ZipArchive;
    $made->open($zip, ZipArchive::OVERWRITE);
    $made->addFromString('w/Level.sav', sav('x'));
    $made->addFromString('../../../escaped.txt', 'y');
    $made->close();
    $broken['climbs.zip'] = (string) file_get_contents($zip);
    unlink($zip);
    foreach ($broken as $name => $bytes) {
        $files->putContent("/.palworld/arrivals/$name", $bytes);
        $ask($full, 'POST', '/worlds/take', ['file' => $name]);
        $job = $work(30);
        $is("refused $name", ['failed', 'archive', false], [$job?->status, $job?->note, $place()->files->has('escaped.txt')]);
        Job::query()->where('server_id', $server->id)->where('status', 'running')->update(['status' => 'cancelled']);
    }
    $line = $server->fresh()->startup;
    $server->forceFill(['startup' => $line.' PalServer-Win64-Shipping-Cmd.exe'])->save();
    $is('a mod that climbs out', [409, 'archive', false], [$ask($full, 'POST', '/mods/take', ['file' => 'climbs.zip']), $json('stop'), $place()->files->has('escaped.txt')]);
    $is('a mod that is none', [409, 'archive'], [$ask($full, 'POST', '/mods/take', ['file' => 'junk.zip']), $json('stop')]);
    $server->forceFill(['startup' => $line])->save();
    $ok = tempnam(sys_get_temp_dir(), 'palx');
    $made->open($ok, ZipArchive::OVERWRITE);
    $made->addFromString('w/Level.sav', sav('zipped'));
    $made->close();
    $files->putContent('/.palworld/arrivals/fine.zip', (string) file_get_contents($ok));
    unlink($ok);
    $files->putContent('/.palworld/arrivals/fine.tar.gz', (string) gzencode(tar(['w/Level.sav' => sav('packed')])));
    foreach (['fine.zip', 'fine.tar.gz'] as $name) {
        $ask($full, 'POST', '/worlds/take', ['file' => $name]);
        $is("taken $name", 'done', $work(60)?->status);
    }

    // The node fails once while it packs: asked again, not waited for
    $failed = 0;
    Illuminate\Support\Facades\Http::fake(function ($request) use (&$failed) {
        return str_ends_with($request->url(), '/files/compress') && $failed++ === 0 ? Illuminate\Support\Facades\Http::response(['error' => 'no'], 500) : null;
    });
    $ask($full, 'POST', '/worlds/copy');
    $job = $work(60);
    $is('copied at the second try', ['done', null, true], [$job?->status, $job?->note, $failed >= 2]);
    Job::query()->where('server_id', $server->id)->where('status', 'running')->update(['status' => 'cancelled']);

    // One limit used up leaves everything else open, here and in other extensions
    $kept = $waits;
    $waits = 99;
    for ($turn = 0, $got = 0; $turn < 14 && $got !== 429; $turn++) {
        $got = $ask($viewer, 'POST', '/version');
    }
    $is('used up', 429, $got);
    $is('the others are open', [200, 403, 403, 403, 403, 403, 403], [$ask($viewer, 'GET', '/overview'), $ask($viewer, 'POST', '/say', ['text' => 'x']), $ask($viewer, 'POST', '/settings'), $ask($viewer, 'POST', '/players'), $ask($viewer, 'POST', '/worlds/copy'), $ask($viewer, 'PUT', '/mods'), $ask($viewer, 'POST', '/more/connect')]);
    $is('no limit without a name', 0, preg_match_all("/throttle:\d+,\d+'/", (string) file_get_contents(__DIR__.'/../routes/server.php')));
    $waits = $kept;

    // Two at once, files that are missing, another game
    $lock = Cache::lock('palworld:job:'.$server->id, 20);
    $lock->get();
    $is('pressed twice', [409, 'working'], [$ask($full, 'POST', '/worlds/forget', ['copy' => $copy]), $json('stop')]);
    $lock->release();
    $is('a copy goes', [200, 404], [$ask($full, 'POST', '/worlds/forget', ['copy' => $copy]), $ask($full, 'POST', '/worlds/forget', ['copy' => $copy])]);
    $is('disconnect', 200, $ask($full, 'DELETE', '/more/connect'));
    $server = $server->fresh();
    $is('the start command is as before', [$egg->startup, false], [$server->startup, $place()->files->has(Door::SCRIPT)]);
    $is('later needs the helper', [409, 'not_connected'], [$ask($full, 'POST', '/settings', ['values' => ['ExpRate' => 1], 'later' => true]), $json('stop')]);
    $power('stop');
    $files->deleteFiles('/', ['Pal', 'DefaultPalWorldSettings.ini', '.palworld']);
    foreach (['/overview', '/settings', '/players', '/worlds', '/mods', '/version', '/more'] as $path) {
        $is("nothing there $path", 200, $ask($full, 'GET', $path));
    }
    $is('nothing to change', [422, 'unknown'], [$ask($full, 'POST', '/settings', ['values' => ['ExpRate' => 1]]), $json('stop')]);
    $server->forceFill(['startup' => './other'])->save();
    $egg->forceFill(['name' => 'palx other'])->save();
    $is('another game', [[200, false], [404, 'game']], [[$ask($full, 'GET', '/here'), $json('fits')], [$ask($full, 'GET', '/overview'), $json('stop')]]);
    $egg->forceFill(['name' => 'Palworld test egg'])->save();
} catch (Throwable $problem) {
    $wrong++;
    echo $problem, "\n";
}
if (($argv[1] ?? '') !== 'keep') {
    $clean();
}
echo $wrong === 0 ? "All $asked right.\n" : "$wrong of $asked wrong.\n";
exit($wrong === 0 ? 0 : 1);
