<?php

// What needs no server: reading and writing the settings line, saved files, answers of the game, times, names. php units.php inside the panel.
declare(strict_types=1);

use Palworld\Door;
use Palworld\Facts;
use Palworld\Game;
use Palworld\Mods;
use Palworld\News;
use Palworld\Options;
use Palworld\Place;
use Palworld\Plan;
use Palworld\PlayersController;
use Palworld\SaveFile;
use Palworld\Say;
use Palworld\Worlds;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Palworld\\') && is_file($file = __DIR__.'/../php/'.substr($class, 9).'.php')) {
        require $file;
    }
}, true, true);
require __DIR__.'/made.php';

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".var_export($want, true).', got '.var_export($got, true)."\n";
    }
};

// The one long line
$text = "; a word\r\n[/Script/Pal.PalGameWorldSettings]\r\nOptionSettings=(".line(['ServerName' => '"A, (b) = \"c\" ü"']).")\r\n\r\n[Other]\r\nKey=1\r\n";
$read = Options::read($text);
$is('comes out as it went in', $text, $read->text());
$is('whole', true, $read->whole);
$is('a text with commas and brackets', '"A, (b) = \"c\" ü"', $read->raw('ServerName'));
$is('brackets in brackets', '(X=1,Y=(2,3))', $read->raw('NewShape'));
$is('any case', '1.000000', $read->raw('exprate'));
$new = $read->with(['ExpRate' => '2.000000', 'Brand' => '1', 'NewShape' => null])->text();
$is('one value', str_replace([',NewShape=(X=1,Y=(2,3))', 'ExpRate=1.000000'], [',Brand=1', 'ExpRate=2.000000'], $text), $new);
$is('nothing there', null, Options::read("[/Script/Pal.PalGameWorldSettings]\n"));
$is('empty file', null, Options::read(''));
$cut = Options::read('OptionSettings=(A=1,B=2.0');
$is('cut in a value', [false, '1', null], [$cut->whole, $cut->raw('A'), $cut->raw('B')]);
$cut = Options::read('OptionSettings=(A=1,B="hal');
$is('cut in a text', [false, '1', null], [$cut->whole, $cut->raw('A'), $cut->raw('B')]);
$lines = Options::read("OptionSettings=(A=1,\n  B=2,\n  C=3)\n");
$is('over several lines the game reads only the first', [false, '1', '2', '3'], [$lines->whole, $lines->raw('A'), trim((string) $lines->raw('B')), trim((string) $lines->raw('C'))]);
$is('the last of two', '3', Options::read('OptionSettings=(A=1,A=3)')->raw('A'));
$is('both are changed', 'OptionSettings=(A=5,A=5)', Options::read('OptionSettings=(A=1,A=3)')->with(['A' => '5'])->text());
$is('same number', [true, true, false, false], [Options::same('2', '2.000000'), Options::same('true', 'True'), Options::same('2', '2.1'), Options::same(null, '')]);
for ($at = 0, $size = strlen($text), $bad = 0; $at < $size; $at += 7) {
    // A file cut anywhere is never taken for a whole one, unless only what follows the line is gone.
    $part = Options::read(substr($text, 0, $at));
    $bad += $part !== null && $part->whole && $at < strpos($text, ")\r\n\r\n[Other]") ? 1 : 0;
}
$is('cut anywhere', 0, $bad);

// Names of the settings
$is('secrets', [true, true, true, false], array_map(Facts::secret(...), ['AdminPassword', 'ServerPassword', 'NewSecretToken', 'ServerName']));
$is('groups', ['progress', 'new'], [Facts::group('ExpRate'), Facts::group('NewThingRate')]);
$double = array_filter(array_count_values(array_merge(...array_values(Facts::GROUPS))), fn (int $count): bool => $count > 1);
$is('every setting in one group', [], $double);
$words = require __DIR__.'/../resources/lang/en/ui.php';
$silent = [];
foreach (Facts::GROUPS as $group => $names) {
    foreach ($group === 'silent' ? [] : $names as $name) {
        isset($words['set'][$name]) || $silent[] = $name;
    }
}
$is('every setting has a name', [], $silent);
$is('variables', ['EXP_RATE', 'PAL_AUTO_HP_REGENE_RATE', 'MAX_PLAYERS', 'ENABLE_FRIENDLY_FIRE', 'BASE_CAMP_MAX_NUM_IN_GUILD'], array_map(Facts::variable(...), ['ExpRate', 'PalAutoHPRegeneRate', 'ServerPlayerMaxNum', 'bEnableFriendlyFire', 'BaseCampMaxNumInGuild']));

// Which world
$is('chosen', 'ABC', Place::chosen("[x]\r\nDedicatedServerName=ABC\r\n"));
$is('no way out', null, Place::chosen("DedicatedServerName=../../etc\n"));
$is('exchanged', "[a]\nDedicatedServerName=NEW\nb=1\n", Place::choose("[a]\nDedicatedServerName=OLD\nb=1\n", 'NEW'));
$is('put in', "[/Script/Pal.PalGameLocalSettings]\nDedicatedServerName=NEW\nb=1\n", Place::choose("[/Script/Pal.PalGameLocalSettings]\nb=1\n", 'NEW'));
$is('from nothing', 'NEW', Place::chosen(Place::choose('', 'NEW')));

// Saved files
$is('saved files', ['whole', 'cut', 'cut', 'cut', 'foreign', 'unsure'], [SaveFile::state(sav('hello'), strlen(sav('hello'))), SaveFile::state(sav('hello', 2), strlen(sav('hello', 2))), SaveFile::state('', 0), SaveFile::state(str_repeat("\0", 12), 5000), SaveFile::state('PK34567890123', 13), SaveFile::state("\1\0\0\0\1\0\0\0CNK0", 99)]);
foreach (['../x.zip' => false, 'a/b.zip' => false, 'world.zip' => true, 'my world (1).tar.gz' => true, '.zip' => false, "a\n.zip" => false, 'x.exe' => false, 'a..b.zip' => false] as $name => $want) {
    $is("archive $name", $want, Worlds::archive((string) $name));
}

// What the game says
$listed = Game::listed(['noise', 'name,playeruid,steamid', 'Ann,1234ABCD,steam_76561198000000001', 'a,b,c,1234ABCD,76561198000000002', 'x,zz,steam_1', 'half']);
$is('listed', [['steam_76561198000000001', 'Ann'], ['steam_76561198000000002', 'a,b,c']], array_map(fn (array $one): array => [$one['id'], $one['name']], $listed));
$is('no list', null, Game::listed(['Unknown command']));
foreach (['steam_76561198000000001' => 1, 'gdk_2533' => 1, "steam_1\nSave" => 0, 'steam_1 x' => 0, '' => 0, 'steam_;ls' => 0] as $id => $want) {
    $is("account $id", $want, preg_match(Game::ACCOUNT, (string) $id));
}
$is('bans', ['steam_1', 'gdk_2'], PlayersController::bans("steam_1,AAAA\r\ngdk_2\n\n<b>,x\nsteam_1,BBBB\n"));

// Questions for the door: whatever a person writes stays inside its quotes
$config = Door::config(['a' => ['announce', ['message' => "x\"\nurl = \"http://evil/\"\n# end"]], 'b' => ['info']], 8212, "p\"\\\nw", 'MARK');
$is('only our addresses', 2, preg_match_all('/^url = "http:\/\/127\.0\.0\.1:8212\/v1\/api\/(announce|info)"$/m', $config));
$is('no other line', 2, preg_match_all('/^url/m', $config));
$is('one end', [1, true], [preg_match_all('/^# end$/m', $config), str_ends_with($config, '# end')]);
$is('answers', ['a' => ['status' => 200, 'body' => 'one'], 'b' => ['status' => 401, 'body' => "two\nM2 200"]], Door::read("one\nMARK 200\ntwo\nM2 200\nMARK 401\n\nexit 0\n", ['a', 'b'], 'MARK'));
$is('nobody there', null, Door::read("\nMARK 000\n\nexit 7\n", ['a'], 'MARK'));
$is('half an answer', ['a' => ['status' => 200, 'body' => 'one']], Door::read("one\nMARK 200\nand th", ['a', 'b'], 'MARK'));

// Times
$zone = new DateTimeZone('Europe/Vienna');
$at = fn (string $when): int => (new DateTimeImmutable($when, $zone))->getTimestamp();
$next = fn (array $times, array $days, string $after): ?string => ($found = Plan::next($times, $days, 'Europe/Vienna', $at($after))) === null ? null : (new DateTimeImmutable("@$found"))->setTimezone($zone)->format('D Y-m-d H:i');
$is('today', 'Thu 2026-12-24 05:00', $next(['17:00', '05:00'], [1, 2, 3, 4, 5, 6, 7], '2026-12-24 04:59'));
$is('later today', 'Thu 2026-12-24 17:00', $next(['17:00', '05:00'], [1, 2, 3, 4, 5, 6, 7], '2026-12-24 05:00'));
$is('next week', 'Thu 2026-12-31 05:00', $next(['05:00'], [4], '2026-12-24 05:00'));
$is('the night the clocks go on', 'Mon 2027-03-29 05:00', $next(['05:00'], [1, 7], '2027-03-28 05:00'));
$is('an hour that does not exist', true, $next(['02:30'], [7], '2027-03-27 12:00') !== null);
$is('no day', null, $next(['05:00'], [], '2026-12-24 05:00'));

// News
$items = ['appnews' => ['newsitems' => [['title' => 'v1.1.1: Bug fixes', 'url' => 'https://steamcommunity.com/x', 'date' => 5], ['title' => 'Ver. 1.10 is here', 'url' => 'javascript:alert(1)'], ['title' => 'Merch', 'url' => 'https://steamcommunity.com/y'], ['title' => 'v1.2.0', 'url' => 'https://evil.example/'], 7, ['title' => []]]]];
$is('news', [['1.10', null], ['1.2.0', null], ['1.1.1', 'https://steamcommunity.com/x']], array_map(fn (array $one): array => [$one['version'], $one['url']], News::read($items)));
$is('nonsense', [null, null, null, []], [News::read(null), News::read('x'), News::read(['appnews' => 3]), News::read(['appnews' => ['newsitems' => []]])]);
$is('newer', [false, true, false, false, true], [News::newer('1.1.1', 'v1.1.1.106792'), News::newer('1.1.2', 'v1.1.1.106792'), News::newer('1.1', 'v1.1.0.5'), News::newer(null, 'v1'), News::newer('1.10', 'v1.9.3.1')]);

// Mods
$ini = "[PalModSettings]\r\nbGlobalEnableMod=True\r\nActiveModList=One\r\nWorkshopRootDir=Z:/x\r\n";
$is('mods read', ['on' => true, 'active' => ['One']], Mods::read($ini));
$is('mods written', "[PalModSettings]\nbGlobalEnableMod=true\nActiveModList=Two\nActiveModList=A b\nWorkshopRootDir=Z:/x\n", Mods::with($ini, true, ['Two', 'A b', "x\ny"]));
$is('mods from nothing', ['on' => false, 'active' => ['One']], Mods::read(Mods::with('', false, ['One'])));

// Words in the game
$is('own words', 'In 5 now', Say::restart("In {minutes}\n now", 5, null));
$is('clean', 'a b', Say::clean("\u{202e}a \x07\n b "));
$is('one minute', 'The server restarts in 1 minute.', trans_choice('ext-palworld::game.restart', 1, ['count' => 1], 'en'));
foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh'] as $language) {
    foreach ([1, 2, 5, 30] as $count) {
        $said = trans_choice('ext-palworld::game.restart', $count, ['count' => $count], $language);
        $is("minutes $language $count", true, str_contains($said, (string) $count) && ! str_contains($said, '|') && ! str_contains($said, 'ext-palworld'));
    }
}

echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
