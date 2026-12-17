<?php

use App\Livewire\About;
use App\Livewire\Dashboard;
use App\Livewire\DosPlayer;
use App\Livewire\Genres;
use App\Livewire\JsPlayer;
use App\Livewire\Play;
use App\Livewire\Publishers;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\EmulatorControlSettingController;
use App\Http\Controllers\EmulatorSaveStateController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\YoutubeVideoProgressController;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// oauth2
Route::get('/login/google', [LoginController::class, 'redirectToGoogle'])->name('login.google');
Route::get('/login/google/redirect', [LoginController::class, 'handleGoogleCallback'])->name('login.google.callback');

// Debugging route to understand authentication state in production
Route::get('/debug-auth', function () {
    if (!app()->environment('production')) {
        return 'This route only works in production';
    }
    
    return response()->json([
        'authenticated' => auth()->check(),
        'user_id' => auth()->id(),
        'session_id' => session()->getId(),
        'session_data' => session()->all(),
        'app_url' => config('app.url'),
        'request_url' => request()->fullUrl(),
        'is_secure' => request()->isSecure(),
        'headers' => request()->headers->all(),
        'server_https' => $_SERVER['HTTPS'] ?? 'not set',
        'server_port' => $_SERVER['SERVER_PORT'] ?? 'not set',
    ]);
})->name('debug.auth');


// Route::get('/', function () {
//     return view('landing');
// });

Route::middleware(['auth'])->group(function () {
    Route::get('/my/saves', App\Livewire\MySaves::class)->name('my-saves');
});

Route::middleware(['auth'])->prefix('player-data')->name('player-data.')->group(function () {
    Route::get('/save-states', [EmulatorSaveStateController::class, 'index'])->name('save-states.index');
    Route::post('/save-states', [EmulatorSaveStateController::class, 'store'])->name('save-states.store');
    Route::patch('/save-states/{saveState}', [EmulatorSaveStateController::class, 'update'])->name('save-states.update');
    Route::delete('/save-states/{saveState}', [EmulatorSaveStateController::class, 'destroy'])->name('save-states.destroy');
    Route::get('/save-states/{saveState}/download', [EmulatorSaveStateController::class, 'download'])->name('save-states.download');
    Route::post('/save-states/{saveState}/restore-backup', [EmulatorSaveStateController::class, 'restoreBackup'])->name('save-states.restore-backup');

    Route::get('/control-settings', [EmulatorControlSettingController::class, 'show'])->name('control-settings.show');
    Route::put('/control-settings', [EmulatorControlSettingController::class, 'store'])->name('control-settings.store');

    Route::get('/youtube-progress/{game}', [YoutubeVideoProgressController::class, 'index'])
        ->name('youtube-progress.index');
    Route::put('/youtube-progress/{game}', [YoutubeVideoProgressController::class, 'upsert'])
        ->name('youtube-progress.upsert');
});

Route::get('/dashboard/{console_short_name?}', Dashboard::class)
    ->where('console_short_name', '(?i:nes|snes|arcade|atari2600|pc)')
    ->name('dashboard');
Route::get('/emulator/{console_short_name}/{game_title_slug}', Play::class)->name('play');
Route::get('/player/{enc_json_game}/{console_short_name}', JsPlayer::class)->middleware('cross-origin-isolation')->name('player');
Route::get('/dosplayer/{enc_json_game}/{console_short_name}', DosPlayer::class)->middleware('cross-origin-isolation')->name('dosplayer');
Route::get('/games/genres/{genre_name?}', Genres::class)->name('genres');
Route::get('/games/publishers/{publisher_name?}', Publishers::class)->name('publishers');
Route::get('/creator/about', About::class)->name('about');

// Game file serving route - accessible to all users without session/web middleware
Route::get('/games/serve/{console}/{filename}', function ($console, $filename) {
    $gamePath = storage_path("data/games/{$console}/{$filename}");
    
    if (!file_exists($gamePath)) {
        abort(404, 'Game file not found');
    }
    
    // Get the file's MIME type
    $mimeType = mime_content_type($gamePath);
    
    // If we can't determine the MIME type, use application/octet-stream
    if (!$mimeType) {
        $mimeType = 'application/octet-stream';
    }
    
    // Return the file with appropriate headers.
    // Cross-Origin-Resource-Policy: cross-origin lets COEP (credentialless/require-corp)
    // pages load this same-origin resource without issues.
    return response()->file($gamePath, [
        'Content-Type'                 => $mimeType,
        'Cache-Control'                => 'public, max-age=31536000',
        'Cross-Origin-Resource-Policy' => 'cross-origin',
    ]);
})->withoutMiddleware(['web'])->name('game.serve');

Route::middleware(['throttle:60,1'])->prefix('play-telemetry')->name('play-telemetry.')->group(function () {
    Route::post('/sessions', [App\Http\Controllers\GamePlayTelemetryController::class, 'store'])
        ->name('sessions.store');
    Route::post('/sessions/{playToken}/heartbeat', [App\Http\Controllers\GamePlayTelemetryController::class, 'heartbeat'])
        ->name('sessions.heartbeat');
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    // Admin routes - protected by admin middleware
    Route::middleware(['admin'])->group(function () {
        Route::get('/admin', App\Livewire\Admin\AdminMenu::class)->name('admin.index');
        Route::get('/admin/games', App\Livewire\Admin\GameManager::class)->name('admin.games');
        Route::get('/admin/users', App\Livewire\Admin\UserManager::class)->name('admin.users');
        Route::get('/admin/fonts', App\Livewire\Admin\FontManager::class)->name('admin.fonts');
        Route::get('/admin/backup', App\Livewire\Admin\BackupManager::class)->name('admin.backup');
        Route::get('/admin/visitors', App\Livewire\Admin\VisitorAudit::class)->name('admin.visitors');
        Route::get('/admin/chats', App\Livewire\Admin\ChatAudit::class)->name('admin.chats');
        Route::get('/admin/plays', App\Livewire\Admin\PlayAudit::class)->name('admin.plays');
    });
});

Route::get('/{console_short_name?}', Dashboard::class)
    ->where('console_short_name', '(?i:nes|snes|arcade|atari2600|pc)')
    ->name('home');
