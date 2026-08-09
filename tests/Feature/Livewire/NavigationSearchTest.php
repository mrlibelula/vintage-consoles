<?php

use App\Livewire\Navigation;
use App\Models\Console;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('uses the stored game slug in search result links', function () {
    $console = Console::factory()->create([
        'short_name' => 'atari2600',
    ]);

    $title = 'E.T. the Extra-Terrestrial';
    $storedSlug = 'e-t-the-extra-terrestrial';

    // Guard: Str::slug(title) differs from the canonical DB slug for titles with periods.
    expect(Str::slug($title))->not->toBe($storedSlug);

    Game::factory()->create([
        'console_id' => $console->id,
        'title' => $title,
        'slug' => $storedSlug,
        'rating' => 0.48,
    ]);

    Livewire::test(Navigation::class)
        ->set('search', 'e.t.')
        ->assertSeeHtml('/emulator/atari2600/e-t-the-extra-terrestrial')
        ->assertDontSeeHtml('/emulator/atari2600/et-the-extra-terrestrial');
});
