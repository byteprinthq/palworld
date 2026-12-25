<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Palworld\ModsController;
use Palworld\MoreController;
use Palworld\OverviewController;
use Palworld\PlayersController;
use Palworld\SettingsController;
use Palworld\VersionController;
use Palworld\WorldsController;

// /api/client/servers/{server}/extensions/palworld. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [OverviewController::class, 'here']);
Route::get('/overview', [OverviewController::class, 'overview'])->middleware('throttle:60,1,palworld-overview');
Route::get('/now', [OverviewController::class, 'now']);
Route::get('/settings', [SettingsController::class, 'index']);
Route::get('/players', [PlayersController::class, 'index'])->middleware('throttle:40,1,palworld-people');
Route::get('/worlds', [WorldsController::class, 'index']);
Route::get('/worlds/link', [WorldsController::class, 'link'])->middleware('throttle:20,1,palworld-link');
Route::get('/mods', [ModsController::class, 'index']);
Route::get('/version', [VersionController::class, 'index']);
Route::get('/more', [MoreController::class, 'index']);

// The panel counts a limit without a name of its own for all extensions together: used up here, it would shut the pages of others. So each kind has its own.
Route::middleware('throttle:30,1,palworld-server')->group(function (): void {
    Route::post('/say', [OverviewController::class, 'say']);
    Route::post('/save', [OverviewController::class, 'save']);
    Route::post('/restart', [OverviewController::class, 'restart']);
    Route::delete('/jobs/{job}', [OverviewController::class, 'cancel'])->whereNumber('job');
});
Route::middleware('throttle:30,1,palworld-settings')->group(function (): void {
    Route::post('/settings', [SettingsController::class, 'save']);
    Route::post('/settings/back', [SettingsController::class, 'back']);
    Route::delete('/settings/waiting', [SettingsController::class, 'forget']);
});
Route::middleware('throttle:30,1,palworld-players')->group(function (): void {
    Route::post('/players', [PlayersController::class, 'act']);
    Route::post('/players/forget', [PlayersController::class, 'forget']);
});
Route::middleware('throttle:30,1,palworld-worlds')->group(function (): void {
    Route::post('/worlds/copy', [WorldsController::class, 'copy']);
    Route::post('/worlds/back', [WorldsController::class, 'back']);
    Route::post('/worlds/choose', [WorldsController::class, 'choose']);
    Route::post('/worlds/drop', [WorldsController::class, 'drop']);
    Route::post('/worlds/forget', [WorldsController::class, 'forget']);
    Route::post('/worlds/upload', [WorldsController::class, 'upload']);
    Route::post('/worlds/take', [WorldsController::class, 'take']);
});
Route::middleware('throttle:30,1,palworld-mods')->group(function (): void {
    Route::put('/mods', [ModsController::class, 'turn']);
    Route::post('/mods/take', [ModsController::class, 'take']);
    Route::post('/mods/drop', [ModsController::class, 'drop']);
});
Route::middleware('throttle:10,1,palworld-version')->group(function (): void {
    Route::post('/version', [VersionController::class, 'update']);
});
Route::middleware('throttle:30,1,palworld-more')->group(function (): void {
    Route::put('/more/restart', [MoreController::class, 'plan']);
    Route::put('/more/memory', [MoreController::class, 'memory']);
    Route::post('/more/event', [MoreController::class, 'event']);
    Route::post('/more/event/end', [MoreController::class, 'finish']);
    Route::post('/more/connect', [MoreController::class, 'connect']);
    Route::delete('/more/connect', [MoreController::class, 'disconnect']);
});
