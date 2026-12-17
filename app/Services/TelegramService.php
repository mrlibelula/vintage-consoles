<?php

namespace App\Services;

use App\Models\Console;
use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramService
{
    /**
     * Check if the Telegram service is configured.
     *
     * @return boolean True if the Telegram service is configured, false otherwise.
     */
    public function isConfigured(): bool
    {
        if (! config('telegram.notifications_enabled')) {
            return false;
        }

        $token = (string) config('telegram.bot_token');
        $chatId = (string) config('telegram.chat_id');

        return $token !== '' && $chatId !== '';
    }

    /**
     * Send a message to the Telegram chat.
     *
     * @param string $text The message text.
     * @param string $parseMode The parse mode.
     * @return boolean True if the message was sent successfully, false otherwise.
     */
    public function sendMessage(string $text, string $parseMode = 'HTML'): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $response = Http::timeout((int) config('telegram.timeout', 5))
                ->post($this->apiUrl('sendMessage'), [
                    'chat_id' => config('telegram.chat_id'),
                    'text' => $text,
                    'parse_mode' => $parseMode,
                    'disable_web_page_preview' => true,
                ]);

            if (! $response->successful()) {
                Log::warning('Telegram sendMessage failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::warning('Telegram sendMessage exception', [
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Notify the chat message to the Telegram chat.
     *
     * @param User $sender The sender of the message.
     * @param Console $console The console of the game.
     * @param Game $game The game.
     * @param string $message The message text.
     * @return boolean True if the message was sent successfully, false otherwise.
     */
    public function notifyChatMessage(User $sender, Console $console, Game $game, string $message): bool
    {
        if ($sender->hasRole('admin')) {
            return false;
        }

        if (! $this->isConfigured()) {
            return false;
        }

        $message = trim($message);
        if ($message === '') {
            return false;
        }

        $shortName = strtolower((string) $console->short_name);
        $playUrl = route('play', [
            'console_short_name' => $shortName,
            'game_title_slug' => $game->slug,
        ]);

        $text = implode("\n", [
            '<b>Vintage Consoles - Live chat</b>',
            'Game: '.e($game->title).' ('.e(strtoupper($shortName)).')',
            'From: '.e($sender->name).' &lt;'.e($sender->email).'&gt;',
            'Message: '.e($message),
            'Link: <a href="'.e($playUrl).'">Open game</a>',
        ]);

        return $this->sendMessage($text);
    }

    /**
     * Get the API URL for the Telegram bot.
     *
     * @param string $method The method to call.
     * @return string The API URL.
     */
    private function apiUrl(string $method): string
    {
        $token = (string) config('telegram.bot_token');

        return "https://api.telegram.org/bot{$token}/{$method}";
    }
}
