<?php
// ==============================================
// config.php
// Bot & Multi-Messenger Channel Configuration
// ==============================================

// Telegram Bot API Token
define('TELEGRAM_TOKEN', 'YOUR_TELEGRAM_BOT_TOKEN');

// Numeric Telegram User ID of the Main Admin
define('MAIN_ADMIN_ID', '123456789');

// Telegram Channel (@username or numeric ID)
$telegram_chat_id = '@your_telegram_channel';

// Bale Messenger Settings
$bale_token = 'YOUR_BALE_BOT_TOKEN';
$bale_chat_id = '@your_bale_channel';

// Eitaa Messenger Settings
$eitaa_token = 'YOUR_EITAA_TOKEN';
$eitaa_chat_id = 'YOUR_EITAA_CHANNEL_ID';

// Rubika Messenger Settings
$rubika_token = 'YOUR_RUBIKA_BOT_TOKEN';
$rubika_chat_id = 'YOUR_RUBIKA_CHANNEL_GUID';

// Optional: Whitelisted mentions that should not be removed from text
$allowed_mentions = [
    // '@YourChannel',
];
?>
