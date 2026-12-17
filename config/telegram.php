<?php

return [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'chat_id' => env('TELEGRAM_CHAT_ID'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'notifications_enabled' => env('TELEGRAM_NOTIFICATIONS_ENABLED', true),
    'timeout' => (int) env('TELEGRAM_TIMEOUT', 5),
];
