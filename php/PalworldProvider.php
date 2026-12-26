<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class PalworldProvider extends ExtensionProvider
{
    public function boot(): void
    {
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-palworld::settings.$key");
        $this->registerPermissions($say('rights'), array_combine(
            $all = ['view', 'settings', 'players', 'worlds', 'mods', 'restart'],
            array_map(fn (string $right): string => $say("right_$right"), $all),
        ));
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('eggs', 'eggs', [])->list(['max:191'], 100)->label($say('eggs'))->help($say('eggs_help')),
            Setting::make('connect', 'connect', true, ['boolean'])->field('toggle')->label($say('connect'))->help($say('connect_help')),
            Setting::make('news', 'news', true, ['boolean'])->field('toggle')->label($say('news'))->help($say('news_help')),
            Setting::make('copies', 'copies', 10, ['integer', 'between:1,100'])->field('number')->label($say('copies'))->help($say('copies_help')),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), fn (User $user, Server $server): array => ['fits' => $user->can('ext.palworld.view', $server) && Place::fits($server)]);
        $this->registerSchedule(function (Schedule $schedule): void {
            // Only when there is something: a panel that does not use it runs nothing.
            $schedule->call(Watch::tick(...))->everyMinute()->name('palworld:watch')->withoutOverlapping(5)->when(Watch::waits(...));
        });
        // The panel deletes our files before it says "removed": what clears up must need none of our classes.
        Event::listen(static function (ExtensionRemoved $event): void {
            if ($event->identifier !== 'palworld') {
                return;
            }
            foreach (['jobs', 'plans', 'people'] as $table) {
                Schema::dropIfExists("palworld_$table");
            }
            DB::table('migrations')->where('migration', '2026_12_24_230000_create_palworld_tables')->delete();
        });
    }
}
