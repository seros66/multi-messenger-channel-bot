<?php
// ==============================================
// bot.php - Bilingual (EN/FA) Multi-Messenger Publisher Bot
// Supported Platforms: Telegram, Bale, Eitaa, Rubika
// ==============================================

if (!file_exists(__DIR__ . '/config.php')) {
    error_log('Bot config error: config.php not found. Please fill in your tokens in config.php.');
    http_response_code(500);
    exit('Config file missing. Please rename config.example.php to config.php.');
}

require_once __DIR__ . '/config.php';

if (!defined('TELEGRAM_TOKEN') || !defined('MAIN_ADMIN_ID')) {
    error_log('Bot config error: TELEGRAM_TOKEN or MAIN_ADMIN_ID is not defined in config.php');
    http_response_code(500);
    exit('Config error');
}

// ---------- SQLite Database Connection ----------
class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        $dbFile = __DIR__ . '/bot_data.db';
        $dir = dirname($dbFile);

        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        if (!file_exists($dbFile)) {
            @touch($dbFile);
            @chmod($dbFile, 0664);
        }

        if (!is_writable($dbFile) || !is_writable($dir)) {
            error_log("Bot DB Error: file or dir not writable. db={$dbFile} dir={$dir}");
        }

        try {
            $this->pdo = new PDO("sqlite:{$dbFile}", null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 10,
            ]);
            $this->pdo->exec('PRAGMA journal_mode = WAL;');
            $this->pdo->exec('PRAGMA busy_timeout = 10000;');
            $this->pdo->exec('PRAGMA foreign_keys = ON;');
        } catch (PDOException $e) {
            error_log('Bot DB connect failed: ' . $e->getMessage() . ' path=' . $dbFile);
            throw $e;
        }

        $this->createTables();
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function createTables() {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT UNIQUE NOT NULL,
            username TEXT,
            full_name TEXT,
            role TEXT DEFAULT 'admin',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by TEXT,
            is_active INTEGER DEFAULT 1
        )");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS signatures (
            user_id TEXT PRIMARY KEY,
            signature TEXT,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS states (
            user_id TEXT PRIMARY KEY,
            state TEXT,
            data TEXT,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS user_languages (
            user_id TEXT PRIMARY KEY,
            lang TEXT DEFAULT 'fa',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS send_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_id TEXT,
            admin_name TEXT,
            message_type TEXT,
            sent_to TEXT,
            success INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $stmt = $this->pdo->prepare("INSERT OR IGNORE INTO admins (user_id, role, full_name)
                                     VALUES (?, 'main_admin', 'Main Admin')");
        $stmt->execute([(string)MAIN_ADMIN_ID]);

        $this->pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('watermark_enabled', '1')");
        $this->pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('watermark_position', 'bottom_right')");
        $this->pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('watermark_size_percent', '0.20')");
        $this->pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('album_watermark_enabled', '0')");
    }

    public function getPDO() { return $this->pdo; }

    public function getUserLanguage($userId) {
        try {
            $stmt = $this->pdo->prepare("SELECT lang FROM user_languages WHERE user_id = ?");
            $stmt->execute([(string)$userId]);
            $val = $stmt->fetchColumn();
            return ($val === 'en' || $val === 'fa') ? $val : null;
        } catch (Exception $e) {
            error_log('getUserLanguage error: ' . $e->getMessage());
            return null;
        }
    }

    public function setUserLanguage($userId, $lang) {
        $lang = ($lang === 'en') ? 'en' : 'fa';
        $stmt = $this->pdo->prepare("INSERT OR REPLACE INTO user_languages (user_id, lang, updated_at)
                                     VALUES (?, ?, CURRENT_TIMESTAMP)");
        return $stmt->execute([(string)$userId, $lang]);
    }

    public function isAdmin($userId) {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM admins WHERE user_id = ? AND is_active = 1");
            $stmt->execute([(string)$userId]);
            return $stmt->fetchColumn() > 0;
        } catch (Exception $e) {
            error_log('isAdmin error: ' . $e->getMessage());
            return false;
        }
    }

    public function isMainAdmin($userId) {
        try {
            $stmt = $this->pdo->prepare("SELECT role FROM admins WHERE user_id = ? AND is_active = 1");
            $stmt->execute([(string)$userId]);
            return $stmt->fetchColumn() === 'main_admin';
        } catch (Exception $e) {
            error_log('isMainAdmin error: ' . $e->getMessage());
            return false;
        }
    }

    public function addAdmin($userId, $username, $fullName, $createdBy) {
        $stmt = $this->pdo->prepare("SELECT role FROM admins WHERE user_id = ?");
        $stmt->execute([(string)$userId]);
        $existingRole = $stmt->fetchColumn();

        if ($existingRole !== false) {
            $stmt = $this->pdo->prepare("UPDATE admins SET username = ?, full_name = ?, is_active = 1 WHERE user_id = ?");
            return $stmt->execute([$username, $fullName, (string)$userId]);
        } else {
            $stmt = $this->pdo->prepare("INSERT INTO admins (user_id, username, full_name, created_by) VALUES (?, ?, ?, ?)");
            return $stmt->execute([(string)$userId, $username, $fullName, (string)$createdBy]);
        }
    }

    public function removeAdmin($userId) {
        $stmt = $this->pdo->prepare("UPDATE admins SET is_active = 0 WHERE user_id = ?");
        return $stmt->execute([(string)$userId]);
    }

    public function getAllAdmins() {
        try {
            $stmt = $this->pdo->query("SELECT * FROM admins WHERE is_active = 1");
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log('getAllAdmins error: ' . $e->getMessage());
            return [];
        }
    }

    public function getAdminInfo($userId) {
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM admins WHERE user_id = ? AND is_active = 1");
            $stmt->execute([(string)$userId]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Exception $e) {
            error_log('getAdminInfo error: ' . $e->getMessage());
            return null;
        }
    }

    public function getSignature($userId) {
        try {
            $stmt = $this->pdo->prepare("SELECT signature FROM signatures WHERE user_id = ?");
            $stmt->execute([(string)$userId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result && isset($result['signature']) ? (string)$result['signature'] : '';
        } catch (Exception $e) {
            error_log('getSignature error: ' . $e->getMessage());
            return '';
        }
    }

    public function saveSignature($userId, $signature) {
        $stmt = $this->pdo->prepare("INSERT OR REPLACE INTO signatures (user_id, signature) VALUES (?, ?)");
        return $stmt->execute([(string)$userId, (string)$signature]);
    }

    public function getState($userId) {
        try {
            $stmt = $this->pdo->prepare("SELECT state, data FROM states WHERE user_id = ?");
            $stmt->execute([(string)$userId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$result) return null;
            return [
                'state' => $result['state'] ?? '',
                'data'  => $result['data'] ?? null,
            ];
        } catch (Exception $e) {
            error_log('getState error: ' . $e->getMessage());
            return null;
        }
    }

    public function setState($userId, $state, $data = null) {
        $stmt = $this->pdo->prepare("INSERT OR REPLACE INTO states (user_id, state, data, updated_at)
                                     VALUES (?, ?, ?, CURRENT_TIMESTAMP)");
        return $stmt->execute([(string)$userId, (string)$state, $data]);
    }

    public function clearState($userId) {
        $stmt = $this->pdo->prepare("DELETE FROM states WHERE user_id = ?");
        return $stmt->execute([(string)$userId]);
    }

    public function getSetting($key) {
        try {
            $stmt = $this->pdo->prepare("SELECT value FROM settings WHERE key = ?");
            $stmt->execute([(string)$key]);
            $val = $stmt->fetchColumn();
            return $val === false ? null : $val;
        } catch (Exception $e) {
            error_log('getSetting error: ' . $e->getMessage());
            return null;
        }
    }

    public function setSetting($key, $value) {
        $stmt = $this->pdo->prepare("INSERT OR REPLACE INTO settings (key, value, updated_at)
                                     VALUES (?, ?, CURRENT_TIMESTAMP)");
        return $stmt->execute([(string)$key, (string)$value]);
    }

    public function logSend($adminId, $adminName, $messageType, $sentTo, $success) {
        try {
            $stmt = $this->pdo->prepare("INSERT INTO send_logs (admin_id, admin_name, message_type, sent_to, success)
                                         VALUES (?, ?, ?, ?, ?)");
            $result = $stmt->execute([(string)$adminId, (string)$adminName, (string)$messageType, (string)$sentTo, (int)$success]);

            if (rand(1, 100) === 1) {
                $this->pdo->exec("DELETE FROM send_logs WHERE created_at < datetime('now', '-90 days')");
            }

            return $result;
        } catch (Exception $e) {
            error_log('logSend error: ' . $e->getMessage());
            return false;
        }
    }
}

// ---------- Translation Helper (FA / EN) ----------
function tr($lang, $fa, $en) {
    return ($lang === 'en') ? $en : $fa;
}

// ---------- Date & Time Helpers ----------
function convertDateToTimestamp($dateStr) {
    try {
        $dt = new DateTime($dateStr);
        return $dt->getTimestamp();
    } catch (Exception $e) {
        return false;
    }
}

function formatTextWithDate($text, $dateText, $timestamp) {
    $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $dateTag = "<tg-time unix=\"{$timestamp}\" format=\"Dt\">" . htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8') . "</tg-time>";
    $escaped = str_replace(htmlspecialchars($dateText, ENT_QUOTES, 'UTF-8'), $dateTag, $escaped);
    return $escaped;
}

// ---------- Core Telegram API Wrapper ----------
function bot($method, $datas = []) {
    $url = "https://api.telegram.org/bot" . TELEGRAM_TOKEN . "/" . $method;
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $datas);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    $res = curl_exec($ch);
    if ($res === false) {
        error_log('bot curl error: ' . curl_error($ch));
        curl_close($ch);
        return null;
    }
    curl_close($ch);
    $decoded = json_decode($res, true);
    return is_array($decoded) ? $decoded : null;
}

function cleanText($text) {
    global $allowed_mentions;
    if (empty($text)) return $text;
    $text = preg_replace('/(?:https?:\/\/|ftp:\/\/|www\.)\S+/i', '', $text);
    $text = preg_replace('/[\w\-\.]+\.(?:com|ir)\b(?:\/\S*)?/i', '', $text);

    $whitelist = is_array($allowed_mentions) ? array_map('strtolower', $allowed_mentions) : [];
    $text = preg_replace_callback('/@[\w]+/u', function ($matches) use ($whitelist) {
        if (in_array(strtolower($matches[0]), $whitelist, true)) {
            return $matches[0];
        }
        return '';
    }, $text);

    return $text;
}

function safeRmdir($dir) {
    if (is_dir($dir)) {
        @rmdir($dir);
    }
}

function downloadTelegramFile($file_id) {
    $getFile = bot('getFile', ['file_id' => $file_id]);
    if (!is_array($getFile) || !isset($getFile['result']['file_path'])) return false;

    $file_path = $getFile['result']['file_path'];
    $url = "https://api.telegram.org/file/bot" . TELEGRAM_TOKEN . "/" . $file_path;

    $temp_dir = sys_get_temp_dir() . '/multi_sender_' . uniqid();
    if (!@mkdir($temp_dir, 0777, true)) return false;
    $temp_file = $temp_dir . '/' . basename($file_path);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    $file_content = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($file_content === false || $http_code !== 200) {
        safeRmdir($temp_dir);
        return false;
    }

    if (@file_put_contents($temp_file, $file_content) === false) {
        safeRmdir($temp_dir);
        return false;
    }

    return $temp_file;
}

function appendChannelMention($text) {
    global $telegram_chat_id;
    if (empty($telegram_chat_id)) return $text;
    return $text . "\n" . $telegram_chat_id;
}

// ---------- Watermark Functions ----------
function isWatermarkEnabled() {
    $db = Database::getInstance();
    return $db->getSetting('watermark_enabled') === '1';
}

function isAlbumWatermarkEnabled() {
    $db = Database::getInstance();
    return $db->getSetting('album_watermark_enabled') === '1';
}

function getWatermarkPath() {
    $db = Database::getInstance();
    $watermarkPath = $db->getSetting('watermark_path');
    if ($watermarkPath && file_exists($watermarkPath)) {
        return $watermarkPath;
    }
    return null;
}

function getWatermarkPositionSetting() {
    $db = Database::getInstance();
    $pos = $db->getSetting('watermark_position');
    if (!in_array($pos, ['bottom_right', 'bottom_left', 'top_right', 'top_left'])) {
        $pos = 'bottom_right';
    }
    return $pos;
}

function getWatermarkSizeSetting() {
    $db = Database::getInstance();
    $size = $db->getSetting('watermark_size_percent');
    if ($size === null || $size === '') return 0.20;
    $val = (float)$size;
    if ($val < 0.10) $val = 0.10;
    if ($val > 0.20) $val = 0.20;
    return $val;
}

function getWatermarkPositionLabel($pos, $lang = 'fa') {
    switch ($pos) {
        case 'bottom_left':  return tr($lang, 'پایین-چپ', 'Bottom-Left');
        case 'top_right':    return tr($lang, 'بالا-راست', 'Top-Right');
        case 'top_left':     return tr($lang, 'بالا-چپ', 'Top-Left');
        case 'bottom_right':
        default:             return tr($lang, 'پایین-راست', 'Bottom-Right');
    }
}

function addWatermarkToImage($sourcePath, $outputPath) {
    if (!isWatermarkEnabled()) return false;

    $watermarkPath = getWatermarkPath();
    if (!$watermarkPath || !file_exists($watermarkPath)) return false;

    $wmInfo = @getimagesize($watermarkPath);
    if (!$wmInfo) return false;
    if (($wmInfo['mime'] ?? '') !== 'image/png') {
        error_log('Watermark must be PNG format. Given: ' . ($wmInfo['mime'] ?? 'unknown'));
        return false;
    }

    $info = @getimagesize($sourcePath);
    if (!$info) return false;

    $mime = $info['mime'] ?? '';
    if ($mime === 'image/gif') return false;

    switch ($mime) {
        case 'image/jpeg':
            $image = @imagecreatefromjpeg($sourcePath);
            break;
        case 'image/png':
            $image = @imagecreatefrompng($sourcePath);
            break;
        case 'image/webp':
            if (function_exists('imagecreatefromwebp')) {
                $image = @imagecreatefromwebp($sourcePath);
            } else {
                return false;
            }
            break;
        default:
            return false;
    }

    if (!$image) return false;

    $width = imagesx($image);
    $height = imagesy($image);

    $logo = @imagecreatefrompng($watermarkPath);
    if (!$logo) {
        imagedestroy($image);
        return false;
    }

    imagealphablending($logo, false);
    imagesavealpha($logo, true);

    $logoWidth = imagesx($logo);
    $logoHeight = imagesy($logo);

    $sizePercent = getWatermarkSizeSetting();
    $newLogoWidth = max(1, (int)($width * $sizePercent));
    $newLogoHeight = max(1, (int)($logoHeight * $newLogoWidth / max(1, $logoWidth)));

    $scaledLogo = imagecreatetruecolor($newLogoWidth, $newLogoHeight);
    imagealphablending($scaledLogo, false);
    imagesavealpha($scaledLogo, true);
    imagecopyresampled(
        $scaledLogo, $logo,
        0, 0, 0, 0,
        $newLogoWidth, $newLogoHeight,
        $logoWidth, $logoHeight
    );
    imagedestroy($logo);
    $logo = $scaledLogo;
    $logoWidth = $newLogoWidth;
    $logoHeight = $newLogoHeight;

    $alphaPercent = 0.70;
    $minAlpha = (int)((1 - $alphaPercent) * 127);
    imagefilter($logo, IMG_FILTER_COLORIZE, 0, 0, 0, $minAlpha);

    $pos = getWatermarkPositionSetting();
    $marginX = (int)($width * 0.05);
    $marginY = (int)($height * 0.05);

    switch ($pos) {
        case 'bottom_left':
            $destX = $marginX;
            $destY = $height - $logoHeight - $marginY;
            break;
        case 'top_right':
            $destX = $width - $logoWidth - $marginX;
            $destY = $marginY;
            break;
        case 'top_left':
            $destX = $marginX;
            $destY = $marginY;
            break;
        case 'bottom_right':
        default:
            $destX = $width - $logoWidth - $marginX;
            $destY = $height - $logoHeight - $marginY;
            break;
    }

    if ($destX < 0) $destX = 0;
    if ($destY < 0) $destY = 0;
    if ($destX + $logoWidth > $width) $destX = $width - $logoWidth;
    if ($destY + $logoHeight > $height) $destY = $height - $logoHeight;

    imagealphablending($image, true);
    imagecopy(
        $image, $logo,
        $destX, $destY,
        0, 0,
        $logoWidth, $logoHeight
    );

    imagedestroy($logo);

    $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
    if ($ext === 'png') {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $ok = @imagepng($image, $outputPath, 6);
    } elseif ($ext === 'webp' && function_exists('imagewebp')) {
        $ok = @imagewebp($image, $outputPath, 92);
    } else {
        $ok = @imagejpeg($image, $outputPath, 92);
    }
    imagedestroy($image);

    return (bool)$ok;
}

// ---------- Grid Image Merging for Eitaa & Rubika ----------
function resizeImageForGrid($sourcePath, $maxWidth = 800, $maxHeight = 800) {
    $info = @getimagesize($sourcePath);
    if (!$info) return $sourcePath;

    $width = $info[0];
    $height = $info[1];
    $mime = $info['mime'];

    if ($width <= $maxWidth && $height <= $maxHeight) {
        return $sourcePath;
    }

    $ratio = min($maxWidth / $width, $maxHeight / $height);
    $newWidth = (int)($width * $ratio);
    $newHeight = (int)($height * $ratio);

    $image = null;
    switch ($mime) {
        case 'image/jpeg': $image = @imagecreatefromjpeg($sourcePath); break;
        case 'image/png': $image = @imagecreatefrompng($sourcePath); break;
        case 'image/webp': if (function_exists('imagecreatefromwebp')) $image = @imagecreatefromwebp($sourcePath); break;
    }
    if (!$image) return $sourcePath;

    $resized = imagecreatetruecolor($newWidth, $newHeight);
    if ($mime === 'image/png') {
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
    }

    imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
    imagedestroy($image);

    $tempPath = $sourcePath . '_resized.jpg';
    imagejpeg($resized, $tempPath, 85);
    imagedestroy($resized);

    return $tempPath;
}

function mergeImagesGrid($imagePaths, $outputPath, $padding = 10, $backgroundColor = [255, 255, 255]) {
    $count = count($imagePaths);
    if ($count < 2) return false;

    $columns = (int)ceil(sqrt($count));
    if ($count == 2) $columns = 2;
    if ($count == 3) $columns = 3;
    if ($count == 5) $columns = 3;
    if ($count == 6) $columns = 3;
    if ($count > 6) $columns = 3;
    $rows = (int)ceil($count / $columns);

    $images = [];
    $cellWidth = 0;
    $cellHeight = 0;

    $resizedPaths = [];
    foreach ($imagePaths as $path) {
        $resized = resizeImageForGrid($path, 800, 800);
        $resizedPaths[] = $resized;
    }

    foreach ($resizedPaths as $path) {
        $info = @getimagesize($path);
        if (!$info) continue;

        $mime = $info['mime'];
        $image = null;
        switch ($mime) {
            case 'image/jpeg': $image = @imagecreatefromjpeg($path); break;
            case 'image/png':  $image = @imagecreatefrompng($path);  break;
            case 'image/webp': if (function_exists('imagecreatefromwebp')) { $image = @imagecreatefromwebp($path); } break;
        }
        if (!$image) continue;

        $w = imagesx($image);
        $h = imagesy($image);
        if ($w > $cellWidth)  $cellWidth  = $w;
        if ($h > $cellHeight) $cellHeight = $h;

        $images[] = ['resource' => $image, 'width' => $w, 'height' => $h];
    }

    if (empty($images)) return false;

    $totalWidth  = ($cellWidth * $columns) + ($padding * ($columns + 1));
    $totalHeight = ($cellHeight * $rows)    + ($padding * ($rows + 1));

    $canvas = imagecreatetruecolor($totalWidth, $totalHeight);
    $bgColor = imagecolorallocate($canvas, $backgroundColor[0], $backgroundColor[1], $backgroundColor[2]);
    imagefill($canvas, 0, 0, $bgColor);

    foreach ($images as $index => $img) {
        $col = $index % $columns;
        $row = (int)($index / $columns);

        $destX = $padding + ($col * ($cellWidth + $padding));
        $destY = $padding + ($row * ($cellHeight + $padding));

        $offsetX = (int)(($cellWidth - $img['width']) / 2);
        $offsetY = (int)(($cellHeight - $img['height']) / 2);

        imagecopy($canvas, $img['resource'], $destX + $offsetX, $destY + $offsetY, 0, 0, $img['width'], $img['height']);
        imagedestroy($img['resource']);
    }

    $result = imagepng($canvas, $outputPath, 6);
    imagedestroy($canvas);

    foreach ($resizedPaths as $rp) {
        if (strpos($rp, '_resized') !== false && file_exists($rp)) {
            @unlink($rp);
        }
    }

    return $result;
}

// ---------- Menus ----------
function sendLanguageSelectionMenu($chat_id) {
    $keyboard = [
        [['text' => '🇮🇷 فارسی (Persian)'], ['text' => '🇬🇧 English (انگلیسی)']],
    ];

    bot('sendMessage', [
        'chat_id' => $chat_id,
        'text' => "🌐 لطفاً زبان ربات را انتخاب کنید:\nPlease select your preferred language:",
        'reply_markup' => json_encode([
            'keyboard' => $keyboard,
            'resize_keyboard' => true,
        ])
    ]);
}

function sendMainMenu($chat_id, $isMainAdmin, $lang = 'fa') {
    $keyboard = [
        [['text' => tr($lang, 'تنظیم امضای شخصی', '✍️ Set Personal Signature')]],
        [['text' => tr($lang, '📸 ارسال آلبوم عکس', '📸 Send Photo Album')]],
        [['text' => tr($lang, '🧪 حالت آزمایشی', '🧪 Test Mode')]],
        [['text' => tr($lang, '🎞 ارسال پست اسلایدی (ورق‌زن)', '🎞 Send Swipeable Slider Post')]],
        [['text' => tr($lang, '📅 ارسال پیام با تاریخ قابل کلیک', '📅 Send Clickable Date Message')]],
    ];

    if ($isMainAdmin) {
        $keyboard[] = [['text' => tr($lang, '👥 مدیریت ادمین‌ها', '👥 Manage Admins')]];
        $keyboard[] = [['text' => tr($lang, '🖼 مدیریت واترمارک', '🖼 Manage Watermark')]];
    }

    $keyboard[] = [['text' => '🌐 تغییر زبان / Change Language']];

    bot('sendMessage', [
        'chat_id' => $chat_id,
        'text' => tr($lang, "📋 منوی اصلی:\nانتخاب کنید:", "📋 Main Menu:\nChoose an option:"),
        'reply_markup' => json_encode([
            'keyboard' => $keyboard,
            'resize_keyboard' => true,
        ])
    ]);
}

function sendAdminManagementMenu($chat_id, $lang = 'fa') {
    $db = Database::getInstance();
    $admins = $db->getAllAdmins();

    $adminList = tr($lang, "👥 لیست ادمین‌ها:\n\n", "👥 Administrators List:\n\n");
    foreach ($admins as $admin) {
        $role = ($admin['role'] ?? '') === 'main_admin'
            ? tr($lang, '👑 ادمین اصلی', '👑 Main Admin')
            : tr($lang, '👤 ادمین', '👤 Admin');
        $name = $admin['full_name'] ?? '-';
        $uname = $admin['username'] ?? '';
        $adminList .= "• {$name} (@{$uname}) - {$role}\n";
        $adminList .= "  ID: " . ($admin['user_id'] ?? '-') . "\n\n";
    }

    $keyboard = [
        [['text' => tr($lang, '➕ افزودن ادمین جدید', '➕ Add New Admin')]],
        [['text' => tr($lang, '❌ حذف ادمین', '❌ Remove Admin')]],
        [['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]],
    ];

    bot('sendMessage', [
        'chat_id' => $chat_id,
        'text' => $adminList,
        'reply_markup' => json_encode([
            'keyboard' => $keyboard,
            'resize_keyboard' => true,
        ])
    ]);
}

function sendWatermarkManagementMenu($chat_id, $lang = 'fa') {
    $db = Database::getInstance();
    $watermarkPath = $db->getSetting('watermark_path');
    $watermarkEnabled = $db->getSetting('watermark_enabled') === '1';
    $albumWatermarkEnabled = $db->getSetting('album_watermark_enabled') === '1';
    $posLabel = getWatermarkPositionLabel(getWatermarkPositionSetting(), $lang);
    $sizePercent = (int)(getWatermarkSizeSetting() * 100);

    $status = tr($lang, "🖼 وضعیت واترمارک:\n\n", "🖼 Watermark Status:\n\n");
    $status .= $watermarkEnabled
        ? tr($lang, "✅ واترمارک پست‌های عادی فعال است\n", "✅ Post Watermark: Enabled\n")
        : tr($lang, "❌ واترمارک پست‌های عادی غیرفعال است\n", "❌ Post Watermark: Disabled\n");
    $status .= $albumWatermarkEnabled
        ? tr($lang, "✅ واترمارک آلبوم فعال است\n", "✅ Album Watermark: Enabled\n")
        : tr($lang, "❌ واترمارک آلبوم غیرفعال است\n", "❌ Album Watermark: Disabled\n");

    if ($watermarkPath && file_exists($watermarkPath)) {
        $status .= tr($lang, "📁 تصویر واترمارک موجود است (PNG)\n", "📁 Watermark Image: Set (PNG)\n");
    } else {
        $status .= tr($lang, "⚠️ تصویر واترمارک تنظیم نشده است\n", "⚠️ Watermark Image: Not Set\n");
    }

    $status .= tr($lang, "\n🎨 تنظیمات فعلی:\n", "\n🎨 Current Settings:\n");
    $status .= tr($lang, "• اندازه: {$sizePercent}٪\n", "• Size: {$sizePercent}%\n");
    $status .= tr($lang, "• شفافیت: ۷۰٪ (شیشه‌ای)\n", "• Opacity: 70%\n");
    $status .= tr($lang, "• موقعیت: {$posLabel}\n", "• Position: {$posLabel}\n");

    $keyboard = [];
    if ($watermarkEnabled) {
        $keyboard[] = [['text' => tr($lang, '🔴 خاموش کردن واترمارک پست', '🔴 Disable Post Watermark')]];
    } else {
        $keyboard[] = [['text' => tr($lang, '🟢 روشن کردن واترمارک پست', '🟢 Enable Post Watermark')]];
    }
    if ($albumWatermarkEnabled) {
        $keyboard[] = [['text' => tr($lang, '🔴 خاموش کردن واترمارک آلبوم', '🔴 Disable Album Watermark')]];
    } else {
        $keyboard[] = [['text' => tr($lang, '🟢 روشن کردن واترمارک آلبوم', '🟢 Enable Album Watermark')]];
    }
    $keyboard[] = [['text' => tr($lang, '🖼 تغییر تصویر واترمارک', '🖼 Change Watermark Image')]];
    $keyboard[] = [['text' => tr($lang, '📐 تنظیم اندازه واترمارک', '📐 Set Watermark Size')]];
    $keyboard[] = [['text' => tr($lang, '📍 تنظیم موقعیت واترمارک', '📍 Set Watermark Position')]];
    $keyboard[] = [['text' => tr($lang, '❌ حذف تصویر واترمارک', '❌ Remove Watermark Image')]];
    $keyboard[] = [['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]];

    bot('sendMessage', [
        'chat_id' => $chat_id,
        'text' => $status,
        'reply_markup' => json_encode([
            'keyboard' => $keyboard,
            'resize_keyboard' => true,
        ])
    ]);
}

function sendWatermarkPositionMenu($chat_id, $lang = 'fa') {
    $current = getWatermarkPositionSetting();
    $currentLabel = getWatermarkPositionLabel($current, $lang);

    $keyboard = [
        [['text' => tr($lang, '📍 پایین-راست', '📍 Bottom-Right')]],
        [['text' => tr($lang, '📍 پایین-چپ', '📍 Bottom-Left')]],
        [['text' => tr($lang, '📍 بالا-راست', '📍 Top-Right')]],
        [['text' => tr($lang, '📍 بالا-چپ', '📍 Top-Left')]],
        [['text' => tr($lang, '🔙 بازگشت به منوی واترمارک', '🔙 Back to Watermark Menu')]],
    ];

    bot('sendMessage', [
        'chat_id' => $chat_id,
        'text' => tr($lang, "📍 موقعیت فعلی: {$currentLabel}\n\nموقعیت جدید را انتخاب کنید:", "📍 Current Position: {$currentLabel}\n\nSelect new position:"),
        'reply_markup' => json_encode([
            'keyboard' => $keyboard,
            'resize_keyboard' => true,
        ])
    ]);
}

// ---------- Broadcasting Functions ----------
function sendTextToAll($cleanText, $signature = '', $lang = 'fa') {
    global $telegram_chat_id, $bale_token, $bale_chat_id, $eitaa_token, $eitaa_chat_id, $rubika_token, $rubika_chat_id;

    $finalText = $cleanText;
    if (!empty($signature)) {
        $finalText .= "\n" . $signature;
    }
    $finalText = appendChannelMention($finalText);

    $results = [];

    $tg = bot('sendMessage', ['chat_id' => $telegram_chat_id, 'text' => $finalText]);
    $results[tr($lang, 'تلگرام', 'Telegram')] = isset($tg['ok']) && $tg['ok'];

    $bale = sendToBale($bale_token, $bale_chat_id, $finalText, null);
    $results[tr($lang, 'بله', 'Bale')] = isset($bale['ok']) && $bale['ok'];

    $eitaa = sendToEitaa($eitaa_token, $eitaa_chat_id, $finalText, null);
    $results[tr($lang, 'ایتا', 'Eitaa')] = isset($eitaa['ok']) && $eitaa['ok'];

    $rubika = sendToRubika($rubika_token, $rubika_chat_id, $finalText, null);
    $results[tr($lang, 'روبیکا', 'Rubika')] = isset($rubika['ok']) && $rubika['ok'];

    return $results;
}

function sendFileToAll($file_type, $file_id, $caption = '', $signature = '', $lang = 'fa') {
    global $telegram_chat_id, $bale_token, $bale_chat_id, $eitaa_token, $eitaa_chat_id, $rubika_token, $rubika_chat_id;

    $results = [];
    $kTg = tr($lang, 'تلگرام', 'Telegram');
    $kBale = tr($lang, 'بله', 'Bale');
    $kEitaa = tr($lang, 'ایتا', 'Eitaa');
    $kRubika = tr($lang, 'روبیکا', 'Rubika');

    $cleanCaption = cleanText($caption);
    if (!empty($signature)) {
        $cleanCaption .= "\n" . $signature;
    }
    $finalCaption = appendChannelMention($cleanCaption);
    if (mb_strlen($finalCaption) > 1024) {
        $finalCaption = mb_substr($finalCaption, 0, 1024);
    }

    if ($file_type == 'photo') {
        $temp_file = downloadTelegramFile($file_id);
        if (!$temp_file) {
            return [$kTg => false, $kBale => false, $kEitaa => false, $kRubika => false];
        }

        $watermarked_file = $temp_file . '_wm.jpg';
        $wm_success = addWatermarkToImage($temp_file, $watermarked_file);

        $send_file = ($wm_success && file_exists($watermarked_file)) ? $watermarked_file : $temp_file;

        $tg = bot('sendPhoto', [
            'chat_id' => $telegram_chat_id,
            'photo' => new CURLFile($send_file),
            'caption' => $finalCaption
        ]);
        $results[$kTg] = isset($tg['ok']) && $tg['ok'];

        $bale = sendToBale($bale_token, $bale_chat_id, $finalCaption, $send_file);
        $results[$kBale] = isset($bale['ok']) && $bale['ok'];

        $eitaa = sendToEitaa($eitaa_token, $eitaa_chat_id, $finalCaption, $send_file);
        $results[$kEitaa] = isset($eitaa['ok']) && $eitaa['ok'];

        $rubika = sendToRubika($rubika_token, $rubika_chat_id, $finalCaption, $send_file);
        $results[$kRubika] = isset($rubika['ok']) && $rubika['ok'];

        @unlink($temp_file);
        if ($wm_success && file_exists($watermarked_file)) @unlink($watermarked_file);
        safeRmdir(dirname($temp_file));

        return $results;
    }

    $tg_method = '';
    $tg_data = ['chat_id' => $telegram_chat_id, 'caption' => $finalCaption];

    switch ($file_type) {
        case 'video':    $tg_method = 'sendVideo';    $tg_data['video'] = $file_id; break;
        case 'audio':    $tg_method = 'sendAudio';    $tg_data['audio'] = $file_id; break;
        case 'voice':    $tg_method = 'sendVoice';    $tg_data['voice'] = $file_id; break;
        case 'document':
        default:         $tg_method = 'sendDocument'; $tg_data['document'] = $file_id; break;
    }

    $tg = bot($tg_method, $tg_data);
    $results[$kTg] = isset($tg['ok']) && $tg['ok'];

    $temp_file = downloadTelegramFile($file_id);
    if (!$temp_file) {
        return $results;
    }

    $bale = sendToBale($bale_token, $bale_chat_id, $finalCaption, $temp_file);
    $results[$kBale] = isset($bale['ok']) && $bale['ok'];

    $eitaa = sendToEitaa($eitaa_token, $eitaa_chat_id, $finalCaption, $temp_file);
    $results[$kEitaa] = isset($eitaa['ok']) && $eitaa['ok'];

    $rubika = sendToRubika($rubika_token, $rubika_chat_id, $finalCaption, $temp_file);
    $results[$kRubika] = isset($rubika['ok']) && $rubika['ok'];

    @unlink($temp_file);
    safeRmdir(dirname($temp_file));

    return $results;
}

function sendAlbumToAll($file_ids, $caption = '', $signature = '', $lang = 'fa') {
    global $telegram_chat_id, $bale_token, $bale_chat_id, $eitaa_token, $eitaa_chat_id, $rubika_token, $rubika_chat_id;

    $results = [];
    $count = count($file_ids);

    if ($count < 2) {
        return ['error' => tr($lang, 'آلبوم باید حداقل شامل ۲ عکس باشد.', 'Album must contain at least 2 photos.')];
    }
    if ($count > 10) {
        $file_ids = array_slice($file_ids, 0, 10);
        $count = 10;
    }

    $cleanCaption = cleanText($caption);
    if (!empty($signature)) {
        $cleanCaption .= "\n" . $signature;
    }
    $finalCaption = appendChannelMention($cleanCaption);

    $temp_files = [];
    $temp_dirs = [];
    foreach ($file_ids as $fid) {
        $tf = downloadTelegramFile($fid);
        if ($tf) {
            $temp_files[] = $tf;
            $temp_dirs[] = dirname($tf);
        }
    }

    if (count($temp_files) < 2) {
        foreach ($temp_files as $tf) @unlink($tf);
        foreach ($temp_dirs as $td) safeRmdir($td);
        return ['error' => tr($lang, 'دانلود عکس‌ها ناموفق بود.', 'Failed to download photos.')];
    }

    if (isAlbumWatermarkEnabled() && getWatermarkPath()) {
        $watermarked = [];
        foreach ($temp_files as $tf) {
            $wm_file = $tf . '_wm.png';
            if (addWatermarkToImage($tf, $wm_file) && file_exists($wm_file)) {
                $watermarked[] = $wm_file;
            } else {
                $watermarked[] = $tf;
            }
        }
        $final_files = $watermarked;
    } else {
        $final_files = $temp_files;
    }

    $kTg = tr($lang, 'تلگرام', 'Telegram');
    $kBale = tr($lang, 'بله', 'Bale');
    $kEitaa = tr($lang, 'ایتا', 'Eitaa');
    $kRubika = tr($lang, 'روبیکا', 'Rubika');

    if (count($final_files) >= 2) {
        $media = [];
        $attachKeys = [];
        foreach ($final_files as $i => $path) {
            $key = "photo{$i}";
            $media[] = [
                'type' => 'photo',
                'media' => 'attach://' . $key,
                'caption' => ($i === 0) ? $finalCaption : ''
            ];
            $attachKeys[$key] = new CURLFile($path, 'image/png', basename($path));
        }
        $postFields = array_merge(['chat_id' => $telegram_chat_id, 'media' => json_encode($media)], $attachKeys);
        $tg = bot('sendMediaGroup', $postFields);
        $results[$kTg] = isset($tg['ok']) && $tg['ok'];
    }

    if (count($final_files) >= 2) {
        $bale = sendAlbumToBale($bale_token, $bale_chat_id, $final_files, $finalCaption);
        $results[$kBale] = isset($bale['ok']) && $bale['ok'];
    }

    if (count($final_files) >= 2) {
        $grid_file = sys_get_temp_dir() . '/album_grid_' . uniqid() . '.png';
        $grid_ok = mergeImagesGrid($final_files, $grid_file, 10, [255, 255, 255]);

        if ($grid_ok && file_exists($grid_file)) {
            $eitaa = sendToEitaa($eitaa_token, $eitaa_chat_id, $finalCaption, $grid_file);
            $results[$kEitaa] = isset($eitaa['ok']) && $eitaa['ok'];
            @unlink($grid_file);
        } else {
            $results[$kEitaa] = false;
            foreach ($final_files as $tf) {
                sendToEitaa($eitaa_token, $eitaa_chat_id, $finalCaption, $tf);
            }
        }
    }

    if (count($final_files) >= 2) {
        $grid_file2 = sys_get_temp_dir() . '/album_grid_r_' . uniqid() . '.png';
        $grid_ok2 = mergeImagesGrid($final_files, $grid_file2, 10, [255, 255, 255]);

        if ($grid_ok2 && file_exists($grid_file2)) {
            $rubika = sendToRubika($rubika_token, $rubika_chat_id, $finalCaption, $grid_file2);
            $results[$kRubika] = isset($rubika['ok']) && $rubika['ok'];
            @unlink($grid_file2);
        } else {
            $results[$kRubika] = false;
        }
    }

    foreach ($temp_files as $tf) @unlink($tf);
    foreach ($final_files as $ff) {
        if (strpos($ff, '_wm') !== false) @unlink($ff);
    }
    foreach ($temp_dirs as $td) safeRmdir($td);

    return $results;
}

// ---------- Platform Connectors ----------
function sendAlbumToBale($token, $chatId, $photoPaths, $caption = '') {
    $url = "https://tapi.bale.ai/bot{$token}/sendMediaGroup";

    $media = [];
    $attachKeys = [];
    foreach ($photoPaths as $i => $path) {
        $key = "photo{$i}";
        $mime = @mime_content_type($path) ?: 'image/png';
        $media[] = [
            'type' => 'photo',
            'media' => 'attach://' . $key,
            'caption' => ($i === 0) ? $caption : ''
        ];
        $attachKeys[$key] = new CURLFile($path, $mime, basename($path));
    }
    $postFields = array_merge(['chat_id' => $chatId, 'media' => json_encode($media)], $attachKeys);
    return callMultipartAPI($url, $postFields);
}

function sendToBale($token, $chatId, $text, $filePath = null) {
    $url = "https://tapi.bale.ai/bot{$token}/";

    if (!$filePath || !file_exists($filePath)) {
        $data = ['chat_id' => $chatId, 'text' => $text];
        return callJsonAPI($url . 'sendMessage', $data);
    }

    $mime = @mime_content_type($filePath) ?: 'application/octet-stream';

    if (strpos($mime, 'image/') === 0) {
        $method = 'sendPhoto'; $field = 'photo';
    } elseif (strpos($mime, 'video/') === 0) {
        $method = 'sendVideo'; $field = 'video';
    } elseif (strpos($mime, 'audio/') === 0) {
        $method = 'sendAudio'; $field = 'audio';
    } else {
        $method = 'sendDocument'; $field = 'document';
    }

    $postFields = [
        'chat_id' => $chatId,
        'caption' => $text,
        $field => new CURLFile($filePath, $mime)
    ];

    return callMultipartAPI($url . $method, $postFields);
}

function sendToEitaa($token, $chatId, $text, $filePath = null) {
    $url = "https://eitaayar.ir/api/{$token}/";

    if (!$filePath || !file_exists($filePath)) {
        $data = ['chat_id' => $chatId, 'text' => $text];
        return callJsonAPI($url . 'sendMessage', $data);
    }

    $mime = @mime_content_type($filePath) ?: 'application/octet-stream';
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

    $postFields = ['chat_id' => $chatId, 'caption' => $text];

    if ($ext === 'gif') {
        $postFields['gif'] = new CURLFile($filePath, $mime);
    } elseif ($ext === 'webp') {
        $postFields['webp'] = new CURLFile($filePath, $mime);
    } else {
        $postFields['file'] = new CURLFile($filePath, $mime);
    }

    return callMultipartAPI($url . 'sendFile', $postFields);
}

function sendToRubika($token, $chatId, $text, $filePath = null) {
    if (!$filePath || !file_exists($filePath)) {
        $data = ['chat_id' => (string)$chatId, 'text' => $text];
        return callRubikaAPI($token, 'sendMessage', $data);
    }

    $uploadResult = uploadToRubika($token, $filePath);
    if (!$uploadResult['ok']) {
        return ['ok' => false, 'description' => $uploadResult['error'] ?? 'upload failed'];
    }

    $data = [
        'chat_id' => (string)$chatId,
        'file_id' => $uploadResult['file_id']
    ];
    if (!empty($text)) {
        $data['text'] = $text;
    }
    return callRubikaAPI($token, 'sendFile', $data);
}

function callJsonAPI($url, $data) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    $response = curl_exec($ch);
    curl_close($ch);
    $decoded = json_decode((string)$response, true);
    return is_array($decoded) ? $decoded : ['ok' => false];
}

function callMultipartAPI($url, $postFields) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    $response = curl_exec($ch);
    curl_close($ch);
    $decoded = json_decode((string)$response, true);
    return is_array($decoded) ? $decoded : ['ok' => false];
}

function uploadToRubika($token, $filePath) {
    $mime = @mime_content_type($filePath) ?: 'application/octet-stream';
    if ($mime === 'image/gif') $fileType = 'Gif';
    elseif (strpos($mime, 'image/') === 0) $fileType = 'Image';
    elseif (strpos($mime, 'video/') === 0) $fileType = 'Video';
    elseif (strpos($mime, 'audio/') === 0) $fileType = 'Music';
    else $fileType = 'File';

    $requestResult = callRubikaAPI($token, 'requestSendFile', ['type' => $fileType]);
    if (empty($requestResult['ok'])) {
        return ['ok' => false, 'error' => 'Rubika upload URL error: ' . ($requestResult['error'] ?? 'Unknown')];
    }

    $uploadUrl = null;
    if (isset($requestResult['data']['upload_url'])) $uploadUrl = $requestResult['data']['upload_url'];
    elseif (isset($requestResult['upload_url'])) $uploadUrl = $requestResult['upload_url'];
    elseif (isset($requestResult['result']['upload_url'])) $uploadUrl = $requestResult['result']['upload_url'];

    if (!$uploadUrl) return ['ok' => false, 'error' => 'Missing upload_url'];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $uploadUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_POSTFIELDS, ['file' => new CURLFile($filePath, $mime)]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        return ['ok' => false, 'error' => "Upload failed - HTTP $httpCode"];
    }

    $uploadResult = json_decode((string)$response, true);
    if (!is_array($uploadResult)) {
        return ['ok' => false, 'error' => 'Invalid JSON from upload server'];
    }

    $fileId = null;
    if (isset($uploadResult['file_id'])) $fileId = $uploadResult['file_id'];
    elseif (isset($uploadResult['data']['file_id'])) $fileId = $uploadResult['data']['file_id'];
    elseif (isset($uploadResult['result']['file_id'])) $fileId = $uploadResult['result']['file_id'];

    if (!$fileId) return ['ok' => false, 'error' => 'Missing file_id in upload response'];

    return ['ok' => true, 'file_id' => $fileId];
}

function callRubikaAPI($token, $method, $data) {
    $url = "https://botapi.rubika.ir/v3/{$token}/{$method}";
    $jsonData = json_encode($data);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        return ['ok' => false, 'error' => "HTTP $httpCode: " . substr((string)$response, 0, 200)];
    }

    $decoded = json_decode((string)$response, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => "Invalid JSON: " . substr((string)$response, 0, 200)];
    }

    if (isset($decoded['status'])) {
        if ($decoded['status'] === 'OK') {
            return ['ok' => true, 'data' => $decoded['data'] ?? $decoded];
        } else {
            $errorMsg = $decoded['description'] ?? ($decoded['error'] ?? 'Unknown Rubika error');
            return ['ok' => false, 'error' => $errorMsg];
        }
    }
    return ['ok' => false, 'error' => 'Missing status field'];
}

function notifyAdmins($results, $fromId, $messageType, $caption = '', $lang = 'fa') {
    $db = Database::getInstance();
    $admins = $db->getAllAdmins();
    $senderInfo = $db->getAdminInfo($fromId);

    $senderName = $senderInfo['full_name'] ?? tr($lang, 'نامشخص', 'Unknown');
    $senderUsername = $senderInfo['username'] ?? '';

    $notification = tr($lang, "📢 پست جدید منتشر شد!\n\n", "📢 New Post Published!\n\n");
    $notification .= tr($lang, "👤 ارسال توسط: {$senderName}", "👤 Sent by: {$senderName}");
    if ($senderUsername) $notification .= " (@{$senderUsername})";
    $notification .= "\n";
    $notification .= tr($lang, "📝 نوع: {$messageType}\n", "📝 Type: {$messageType}\n");

    if ($caption) {
        $shortCaption = mb_substr($caption, 0, 50);
        $notification .= tr($lang, "💬 متن: {$shortCaption}\n", "💬 Text: {$shortCaption}\n");
    }

    $notification .= tr($lang, "\n📊 نتایج ارسال:\n", "\n📊 Delivery Results:\n");
    foreach ($results as $messenger => $success) {
        $icon = $success ? '✅' : '❌';
        $notification .= "$icon $messenger\n";
        $db->logSend($fromId, $senderName, $messageType, $messenger, $success ? 1 : 0);
    }

    foreach ($admins as $admin) {
        if (($admin['user_id'] ?? '') != $fromId) {
            bot('sendMessage', [
                'chat_id' => $admin['user_id'],
                'text' => $notification
            ]);
        }
    }

    bot('sendMessage', [
        'chat_id' => $fromId,
        'text' => $notification
    ]);
}

// ---------- Test Mode Watermark Preview ----------
function sendTestModeWatermark($chat_id, $from_id, $file_id, $caption, $lang = 'fa') {
    $db = Database::getInstance();

    bot('sendMessage', [
        'chat_id' => $chat_id,
        'text' => tr($lang, "🧪 در حال پردازش عکس آزمایشی...", "🧪 Processing test preview photo...")
    ]);

    $temp_file = downloadTelegramFile($file_id);
    if (!$temp_file) {
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ خطا در دانلود عکس از تلگرام", "❌ Failed to download photo from Telegram.")]);
        return;
    }

    $finalCaption = cleanText($caption);
    $signature = $db->getSignature($from_id);
    if (!empty($signature)) {
        $finalCaption .= "\n" . $signature;
    }
    $finalCaption = appendChannelMention($finalCaption);

    if (!isWatermarkEnabled()) {
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "⚠️ واترمارک خاموش است. این عکس بدون واترمارک ارسال می‌شود.", "⚠️ Watermark is off. Sending without watermark.")]);
        bot('sendPhoto', [
            'chat_id' => $chat_id,
            'photo' => new CURLFile($temp_file),
            'caption' => $finalCaption
        ]);
        @unlink($temp_file);
        safeRmdir(dirname($temp_file));
        return;
    }

    if (!getWatermarkPath()) {
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "⚠️ تصویر واترمارک تنظیم نشده. از منوی مدیریت واترمارک تنظیم کنید.", "⚠️ Watermark image not set. Configure it in Watermark Management.")]);
        @unlink($temp_file);
        safeRmdir(dirname($temp_file));
        return;
    }

    $watermarked_file = $temp_file . '_wm.png';
    $wm_success = addWatermarkToImage($temp_file, $watermarked_file);

    if (!$wm_success || !file_exists($watermarked_file)) {
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ اعمال واترمارک ناموفق بود. عکس اصلی ارسال می‌شود.", "❌ Watermark failed. Sending original photo.")]);
        bot('sendPhoto', [
            'chat_id' => $chat_id,
            'photo' => new CURLFile($temp_file),
            'caption' => $finalCaption
        ]);
        @unlink($temp_file);
        safeRmdir(dirname($temp_file));
        return;
    }

    $posLabel = getWatermarkPositionLabel(getWatermarkPositionSetting(), $lang);
    $sizePercent = (int)(getWatermarkSizeSetting() * 100);

    $result = bot('sendPhoto', [
        'chat_id' => $chat_id,
        'photo' => new CURLFile($watermarked_file),
        'caption' => $finalCaption
    ]);

    if (!empty($result['ok'])) {
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr(
                $lang,
                "✅ نتیجه آزمایش:\n\n📍 موقعیت: {$posLabel}\n📐 اندازه: {$sizePercent}٪\n🎨 شفافیت: ۷۰٪\n\nاگر مناسب است، از منو به حالت عادی برگردید و به کانال بفرستید.",
                "✅ Test Result:\n\n📍 Position: {$posLabel}\n📐 Size: {$sizePercent}%\n🎨 Opacity: 70%\n\nIf satisfied, exit Test Mode to publish to your channels."
            )
        ]);
    } else {
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ ارسال عکس آزمایشی ناموفق بود.", "❌ Failed to send test photo.")]);
    }

    @unlink($temp_file);
    if (file_exists($watermarked_file)) @unlink($watermarked_file);
    safeRmdir(dirname($temp_file));
}

// ==============================================
// Main Update Processing
// ==============================================

$rawInput = file_get_contents('php://input');

if ($rawInput === false || $rawInput === null || $rawInput === '') {
    http_response_code(200);
    echo 'OK';
    exit;
}

$update = json_decode($rawInput, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($update)) {
    http_response_code(200);
    echo 'OK';
    exit;
}

// Prevent Race Condition on duplicate updates
$update_id = $update['update_id'] ?? 0;
$last_id_file = __DIR__ . '/last_update_id.txt';

$fp = fopen($last_id_file, 'c+');
if ($fp && flock($fp, LOCK_EX)) {
    $last_id = (int)stream_get_contents($fp);
    if ($update_id <= $last_id) {
        flock($fp, LOCK_UN);
        fclose($fp);
        http_response_code(200);
        echo 'OK';
        exit;
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, (string)$update_id);
    fflush($fp);
    flock($fp, LOCK_UN);
}
if ($fp) fclose($fp);

http_response_code(200);
echo 'OK';
flush();
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

try {
    $db = Database::getInstance();
} catch (Exception $e) {
    error_log('Bot fatal DB init: ' . $e->getMessage());
    exit;
}

try {

// Inline Keyboard Callback Handling (Slider Navigation)
if (isset($update['callback_query'])) {
    $cb = $update['callback_query'];
    $cb_chat_id = $cb['message']['chat']['id'] ?? null;
    $cb_message_id = $cb['message']['message_id'] ?? null;
    $cb_data = $cb['data'] ?? '';
    $cb_id = $cb['id'] ?? '';

    if (strpos($cb_data, 'swipe_') === 0) {
        $parts = explode('_', $cb_data);
        $action = $parts[1] ?? '';
        $msg_id = $parts[2] ?? '';

        $state = $db->getState('swipe_session_' . $msg_id);
        if ($state && isset($state['data'])) {
            $session = json_decode($state['data'], true);
            if (is_array($session) && isset($session['photos']) && isset($session['current_idx'])) {
                $photos = $session['photos'];
                $idx = (int)$session['current_idx'];
                $total = count($photos);
                $caption = $session['caption'] ?? '';

                if ($action === 'next' && $idx < $total - 1) {
                    $idx++;
                } elseif ($action === 'prev' && $idx > 0) {
                    $idx--;
                }

                $session['current_idx'] = $idx;
                $db->setState('swipe_session_' . $msg_id, 'swipe_active', json_encode($session));

                $keyboard = [];
                if ($total > 1) {
                    $row = [];
                    if ($idx > 0) $row[] = ['text' => '◀️', 'callback_data' => "swipe_prev_{$msg_id}"];
                    $row[] = ['text' => ($idx + 1) . ' / ' . $total, 'callback_data' => "ignore"];
                    if ($idx < $total - 1) $row[] = ['text' => '▶️', 'callback_data' => "swipe_next_{$msg_id}"];
                    $keyboard[] = $row;
                }

                $media = [
                    'type' => 'photo',
                    'media' => $photos[$idx]
                ];
                bot('editMessageMedia', [
                    'chat_id' => $cb_chat_id,
                    'message_id' => $cb_message_id,
                    'media' => json_encode($media)
                ]);

                if (!empty($caption)) {
                    $safe_caption = mb_substr($caption, 0, 1024);
                    bot('editMessageCaption', [
                        'chat_id' => $cb_chat_id,
                        'message_id' => $cb_message_id,
                        'caption' => $safe_caption
                    ]);
                }

                $reply_markup = json_encode(['inline_keyboard' => $keyboard]);
                bot('editMessageReplyMarkup', [
                    'chat_id' => $cb_chat_id,
                    'message_id' => $cb_message_id,
                    'reply_markup' => $reply_markup
                ]);
            }
        }
        bot('answerCallbackQuery', ['callback_query_id' => $cb_id]);
        exit;
    }
}

if (isset($update['message'])) {
    $message = $update['message'];
    $chat_id = $message['chat']['id'] ?? null;
    $from_id = $message['from']['id'] ?? null;
    $from_username = $message['from']['username'] ?? '';
    $from_name = $message['from']['first_name'] ?? '';

    if ($chat_id === null || $from_id === null) {
        exit;
    }

    if (isset($message['from']['last_name'])) {
        $from_name .= ' ' . $message['from']['last_name'];
    }

    $text = $message['text'] ?? '';
    $caption = $message['caption'] ?? '';

    if (!$db->isAdmin($from_id)) {
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => "شما مجاز به استفاده از این ربات نیستید.\nYou are not authorized to use this bot.\nID: $from_id"
        ]);
        exit;
    }

    $isMainAdmin = $db->isMainAdmin($from_id);

    // Language Selection on /start or Language Change button
    if ($text == '/start' || $text == '🌐 تغییر زبان / Change Language') {
        $db->clearState($from_id);
        sendLanguageSelectionMenu($chat_id);
        exit;
    }

    if ($text == '🇮🇷 فارسی (Persian)') {
        $db->setUserLanguage($from_id, 'fa');
        $db->clearState($from_id);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => "✅ زبان ربات به فارسی تنظیم شد."]);
        sendMainMenu($chat_id, $isMainAdmin, 'fa');
        exit;
    }

    if ($text == '🇬🇧 English (انگلیسی)') {
        $db->setUserLanguage($from_id, 'en');
        $db->clearState($from_id);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => "✅ Bot language has been set to English."]);
        sendMainMenu($chat_id, $isMainAdmin, 'en');
        exit;
    }

    $lang = $db->getUserLanguage($from_id);
    if ($lang === null) {
        sendLanguageSelectionMenu($chat_id);
        exit;
    }

    $userState = $db->getState($from_id);
    $currentState = $userState['state'] ?? '';

    $stateData = [];
    if (!empty($userState['data'])) {
        $decodedData = json_decode((string)$userState['data'], true);
        if (is_array($decodedData)) {
            $stateData = $decodedData;
        }
    }

    // ---------- Exit Test Mode ----------
    if ($currentState === 'test_mode' && in_array($text, ['🔙 خروج از حالت آزمایشی', '🔙 Exit Test Mode', '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu'])) {
        $db->clearState($from_id);
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "✅ از حالت آزمایشی خارج شدید.\nاز این پس پست‌ها به کانال‌ها ارسال می‌شوند.", "✅ Exited Test Mode.\nPosts will now be sent to channels.")
        ]);
        sendMainMenu($chat_id, $isMainAdmin, $lang);
        exit;
    }

    // ---------- Enter Test Mode ----------
    if (in_array($text, ['🧪 حالت آزمایشی', '🧪 Test Mode'])) {
        $db->setState($from_id, 'test_mode');
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr(
                $lang,
                "🧪 حالت آزمایشی فعال شد\n\nاز این پس هر عکس یا متنی که بفرستید، فقط برای خودتان ارسال می‌شود تا نتیجه واترمارک را ببینید.\n\nموقعیت فعلی: " . getWatermarkPositionLabel(getWatermarkPositionSetting(), $lang) . "\nاندازه فعلی: " . (int)(getWatermarkSizeSetting() * 100) . "٪\n\nبرای خروج، دکمه زیر را بزنید.",
                "🧪 Test Mode Activated\n\nAny photo or text you send will only be sent back to you to preview the watermark.\n\nCurrent Position: " . getWatermarkPositionLabel(getWatermarkPositionSetting(), $lang) . "\nCurrent Size: " . (int)(getWatermarkSizeSetting() * 100) . "%\n\nTap below to exit."
            ),
            'reply_markup' => json_encode([
                'keyboard' => [[['text' => tr($lang, '🔙 خروج از حالت آزمایشی', '🔙 Exit Test Mode')]]],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Inside Test Mode ----------
    if ($currentState === 'test_mode') {
        if (isset($message['photo'])) {
            $photo = end($message['photo']);
            $file_id = $photo['file_id'];
            sendTestModeWatermark($chat_id, $from_id, $file_id, $caption, $lang);
            exit;
        }

        if (!empty($text)) {
            $cleanText = cleanText($text);
            $signature = $db->getSignature($from_id);
            $finalText = $cleanText;
            if (!empty($signature)) $finalText .= "\n" . $signature;
            $finalText = appendChannelMention($finalText);

            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => tr($lang, "🧪 پیش‌نمایش متن (فقط برای خودتان):\n\n──────────────\n{$finalText}\n──────────────", "🧪 Text Preview (Private):\n\n──────────────\n{$finalText}\n──────────────")
            ]);
            exit;
        }

        if (isset($message['video']) || isset($message['audio']) || isset($message['voice']) || isset($message['document'])) {
            bot('sendMessage', [
                'chat_id' => $chat_id,
                'text' => tr($lang, "⚠️ در حالت آزمایشی فقط عکس و متن پشتیبانی می‌شود.\nبرای فایل‌های دیگر، از حالت عادی استفاده کنید.", "⚠️ Only photos and text are supported in Test Mode.")
            ]);
            exit;
        }
        exit;
    }

    // ---------- Back to Main Menu ----------
    if (in_array($text, ['🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu'])) {
        $db->clearState($from_id);
        sendMainMenu($chat_id, $isMainAdmin, $lang);
        exit;
    }

    // ---------- Back to Watermark Menu ----------
    if (in_array($text, ['🔙 بازگشت به منوی واترمارک', '🔙 Back to Watermark Menu'])) {
        $db->clearState($from_id);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    // ---------- Set Personal Signature ----------
    if (in_array($text, ['تنظیم امضای شخصی', '✍️ Set Personal Signature'])) {
        $db->setState($from_id, 'awaiting_signature');
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "✍️ لطفاً متن امضای شخصی خود را ارسال کنید:\n\nبرای لغو، دکمه انصراف را بزنید.", "✍️ Please send your personal signature text:\n\nTap Cancel to abort."),
            'reply_markup' => json_encode([
                'keyboard' => [[['text' => tr($lang, 'انصراف', 'Cancel')]]],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Clickable Date Message Mode ----------
    if (in_array($text, ['📅 ارسال پیام با تاریخ قابل کلیک', '📅 Send Clickable Date Message'])) {
        $db->setState($from_id, 'awaiting_date_message_text', json_encode(['is_photo' => false]));
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "📅 حالت پیام با تاریخ قابل کلیک\n\nلطفاً متن پیام را ارسال کنید:\n\nبعد از ارسال متن، از شما تاریخ و ساعت دقیق را می‌پرسم.", "📅 Clickable Date Message Mode\n\nPlease send the message text:\n\nNext, I will ask for the exact date and time."),
            'reply_markup' => json_encode([
                'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]]],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Swipeable Slider Post Mode ----------
    if (in_array($text, ['🎞 ارسال پست اسلایدی (ورق‌زن)', '🎞 Send Swipeable Slider Post'])) {
        $db->setState($from_id, 'awaiting_swipe_photos', json_encode(['photos' => [], 'caption' => '']));
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "🎞 حالت پست اسلایدی فعال شد\n\nلطفاً عکس‌ها را یکی‌یکی ارسال کنید (حداکثر ۱۰ عکس).\nپس از اتمام، دکمه «✅ ارسال پست اسلایدی» را بزنید تا متن کپشن را از شما بپرسم.", "🎞 Swipeable Slider Mode Activated\n\nSend photos one by one (max 10).\nWhen finished, tap «✅ Publish Slider Post»."),
            'reply_markup' => json_encode([
                'keyboard' => [
                    [['text' => tr($lang, '✅ ارسال پست اسلایدی', '✅ Publish Slider Post')]],
                    [['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]],
                ],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Photo Album Mode ----------
    if (in_array($text, ['📸 ارسال آلبوم عکس', '📸 Send Photo Album'])) {
        $db->setState($from_id, 'awaiting_album_photos', json_encode(['photos' => []]));
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "📸 حالت آلبوم فعال شد\n\nلطفاً عکس‌ها را یکی‌یکی ارسال کنید (حداقل ۲ و حداکثر ۱۰ عکس).\n\nبعد از اتمام، دکمه «✅ ارسال آلبوم» را بزنید.", "📸 Album Mode Activated\n\nSend photos one by one (2 to 10 photos).\n\nWhen finished, tap «✅ Publish Album»."),
            'reply_markup' => json_encode([
                'keyboard' => [
                    [['text' => tr($lang, '✅ ارسال آلبوم', '✅ Publish Album')]],
                    [['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]],
                ],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Admin Management ----------
    if ($isMainAdmin && in_array($text, ['👥 مدیریت ادمین‌ها', '👥 Manage Admins'])) {
        $db->clearState($from_id);
        sendAdminManagementMenu($chat_id, $lang);
        exit;
    }

    // ---------- Watermark Management ----------
    if ($isMainAdmin && in_array($text, ['🖼 مدیریت واترمارک', '🖼 Manage Watermark'])) {
        $db->clearState($from_id);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    if ($isMainAdmin && in_array($text, ['➕ افزودن ادمین جدید', '➕ Add New Admin'])) {
        $db->setState($from_id, 'awaiting_new_admin_id');
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "➕ افزودن ادمین جدید\n\nلطفاً آیدی عددی کاربر جدید را ارسال کنید:", "➕ Add New Admin\n\nPlease send the numeric User ID of the new admin:"),
            'reply_markup' => json_encode([
                'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]]],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    if ($isMainAdmin && in_array($text, ['❌ حذف ادمین', '❌ Remove Admin'])) {
        $db->setState($from_id, 'awaiting_remove_admin_id');
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "❌ حذف ادمین\n\nلطفاً آیدی عددی ادمینی که می‌خواهید حذف کنید را ارسال کنید:", "❌ Remove Admin\n\nPlease send the numeric User ID of the admin to remove:"),
            'reply_markup' => json_encode([
                'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]]],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Change Watermark Image ----------
    if ($isMainAdmin && in_array($text, ['🖼 تغییر تصویر واترمارک', '🖼 Change Watermark Image'])) {
        $db->setState($from_id, 'awaiting_watermark_image');
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "🖼 لطفاً تصویر جدید واترمارک را ارسال کنید.\n\n⚠️ نکات مهم:\n• تصویر باید حتماً PNG با پس‌زمینه شفاف باشد\n• حداکثر ابعاد: ۲۰۰۰×۲۰۰۰ پیکسل", "🖼 Please send the new watermark image.\n\n⚠️ Important:\n• Must be a transparent PNG image\n• Max dimensions: 2000x2000 px"),
            'reply_markup' => json_encode([
                'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی واترمارک', '🔙 Back to Watermark Menu')]]],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Set Watermark Size ----------
    if ($isMainAdmin && in_array($text, ['📐 تنظیم اندازه واترمارک', '📐 Set Watermark Size'])) {
        $current = (int)(getWatermarkSizeSetting() * 100);
        $db->setState($from_id, 'awaiting_watermark_size');
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "📐 اندازه فعلی: {$current}٪\n\nلطفاً یک عدد بین ۱۰ تا ۲۰ ارسال کنید (مثال: 15):", "📐 Current Size: {$current}%\n\nSend a number between 10 and 20 (e.g., 15):"),
            'reply_markup' => json_encode([
                'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی واترمارک', '🔙 Back to Watermark Menu')]]],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Set Watermark Position ----------
    if ($isMainAdmin && in_array($text, ['📍 تنظیم موقعیت واترمارک', '📍 Set Watermark Position'])) {
        $db->clearState($from_id);
        sendWatermarkPositionMenu($chat_id, $lang);
        exit;
    }

    if ($isMainAdmin && in_array($text, ['📍 پایین-راست', '📍 Bottom-Right'])) {
        $db->setSetting('watermark_position', 'bottom_right');
        $db->clearState($from_id);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ موقعیت به «پایین-راست» تغییر یافت.", "✅ Position changed to Bottom-Right.")]);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    if ($isMainAdmin && in_array($text, ['📍 پایین-چپ', '📍 Bottom-Left'])) {
        $db->setSetting('watermark_position', 'bottom_left');
        $db->clearState($from_id);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ موقعیت به «پایین-چپ» تغییر یافت.", "✅ Position changed to Bottom-Left.")]);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    if ($isMainAdmin && in_array($text, ['📍 بالا-راست', '📍 Top-Right'])) {
        $db->setSetting('watermark_position', 'top_right');
        $db->clearState($from_id);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ موقعیت به «بالا-راست» تغییر یافت.", "✅ Position changed to Top-Right.")]);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    if ($isMainAdmin && in_array($text, ['📍 بالا-چپ', '📍 Top-Left'])) {
        $db->setSetting('watermark_position', 'top_left');
        $db->clearState($from_id);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ موقعیت به «بالا-چپ» تغییر یافت.", "✅ Position changed to Top-Left.")]);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    // ---------- Remove Watermark Image ----------
    if ($isMainAdmin && in_array($text, ['❌ حذف تصویر واترمارک', '❌ Remove Watermark Image'])) {
        $db->setState($from_id, 'confirm_remove_watermark');
        bot('sendMessage', [
            'chat_id' => $chat_id,
            'text' => tr($lang, "⚠️ آیا از حذف تصویر واترمارک مطمئن هستید؟", "⚠️ Are you sure you want to remove the watermark image?"),
            'reply_markup' => json_encode([
                'keyboard' => [
                    [['text' => tr($lang, 'بله، حذف شود', 'Yes, Remove')]],
                    [['text' => tr($lang, '🔙 بازگشت به منوی واترمارک', '🔙 Back to Watermark Menu')]],
                ],
                'resize_keyboard' => true,
            ])
        ]);
        exit;
    }

    // ---------- Toggle Post Watermark ----------
    if ($isMainAdmin && in_array($text, ['🔴 خاموش کردن واترمارک پست', '🔴 Disable Post Watermark'])) {
        $db->setSetting('watermark_enabled', '0');
        $db->clearState($from_id);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "🔴 واترمارک پست‌های عادی خاموش شد.", "🔴 Post watermark disabled.")]);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    if ($isMainAdmin && in_array($text, ['🟢 روشن کردن واترمارک پست', '🟢 Enable Post Watermark'])) {
        $watermarkPath = $db->getSetting('watermark_path');
        if (!$watermarkPath || !file_exists($watermarkPath)) {
            bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "⚠️ ابتدا باید تصویر واترمارک را تنظیم کنید.", "⚠️ Please set a watermark image first.")]);
        } else {
            $db->setSetting('watermark_enabled', '1');
            bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "🟢 واترمارک پست‌های عادی روشن شد.", "🟢 Post watermark enabled.")]);
        }
        $db->clearState($from_id);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    // ---------- Toggle Album Watermark ----------
    if ($isMainAdmin && in_array($text, ['🔴 خاموش کردن واترمارک آلبوم', '🔴 Disable Album Watermark'])) {
        $db->setSetting('album_watermark_enabled', '0');
        $db->clearState($from_id);
        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "🔴 واترمارک آلبوم خاموش شد.", "🔴 Album watermark disabled.")]);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    if ($isMainAdmin && in_array($text, ['🟢 روشن کردن واترمارک آلبوم', '🟢 Enable Album Watermark'])) {
        $watermarkPath = $db->getSetting('watermark_path');
        if (!$watermarkPath || !file_exists($watermarkPath)) {
            bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "⚠️ ابتدا باید تصویر واترمارک را تنظیم کنید.", "⚠️ Please set a watermark image first.")]);
        } else {
            $db->setSetting('album_watermark_enabled', '1');
            bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "🟢 واترمارک آلبوم روشن شد.", "🟢 Album watermark enabled.")]);
        }
        $db->clearState($from_id);
        sendWatermarkManagementMenu($chat_id, $lang);
        exit;
    }

    // ---------- Cancel ----------
    if (in_array($text, ['انصراف', 'Cancel'])) {
        $db->clearState($from_id);
        sendMainMenu($chat_id, $isMainAdmin, $lang);
        exit;
    }

    // ---------- State Machine ----------
    if ($currentState) {
        switch ($currentState) {
            case 'awaiting_signature':
                if (!empty($text)) {
                    $db->saveSignature($from_id, $text);
                    $db->clearState($from_id);
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✅ امضای شخصی شما ثبت شد:\n\n$text", "✅ Personal signature saved:\n\n$text")
                    ]);
                    sendMainMenu($chat_id, $isMainAdmin, $lang);
                }
                exit;

            case 'awaiting_new_admin_id':
                if (preg_match('/^\d+$/', $text) && strlen($text) <= 15) {
                    $db->setState($from_id, 'awaiting_new_admin_name', json_encode(['id' => $text]));
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✅ آیدی ثبت شد: $text\n\nلطفاً نام کامل ادمین جدید را ارسال کنید:", "✅ ID recorded: $text\n\nPlease enter the full name of the new admin:")
                    ]);
                } else {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ لطفاً یک آیدی عددی معتبر ارسال کنید:", "❌ Please enter a valid numeric ID:")]);
                }
                exit;

            case 'awaiting_new_admin_name':
                if (!empty($text) && isset($stateData['id'])) {
                    $newAdminId = (string)$stateData['id'];
                    $newAdminName = $text;
                    $db->addAdmin($newAdminId, '', $newAdminName, $from_id);
                    $db->clearState($from_id);
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✅ ادمین جدید با موفقیت اضافه شد:\n\n👤 نام: $newAdminName\n🆔 آیدی: $newAdminId", "✅ New admin added:\n\n👤 Name: $newAdminName\n🆔 ID: $newAdminId")
                    ]);
                    bot('sendMessage', [
                        'chat_id' => $newAdminId,
                        'text' => "🎉 شما به عنوان ادمین به ربات اضافه شدید! / You have been added as an admin!\nSend /start to begin."
                    ]);
                    sendAdminManagementMenu($chat_id, $lang);
                }
                exit;

            case 'awaiting_remove_admin_id':
                if (preg_match('/^\d+$/', $text) && strlen($text) <= 15) {
                    if ((string)$text === (string)MAIN_ADMIN_ID) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ نمی‌توانید ادمین اصلی را حذف کنید!", "❌ Cannot remove the Main Admin!")]);
                    } else {
                        $db->removeAdmin((string)$text);
                        $db->clearState($from_id);
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ ادمین با آیدی $text حذف شد.", "✅ Admin $text has been removed.")]);
                        sendAdminManagementMenu($chat_id, $lang);
                    }
                } else {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ لطفاً یک آیدی عددی معتبر ارسال کنید:", "❌ Please enter a valid numeric ID:")]);
                }
                exit;

            case 'awaiting_watermark_image':
                if (isset($message['photo']) || isset($message['document'])) {
                    if (isset($message['photo'])) {
                        $photo = end($message['photo']);
                        $file_id = $photo['file_id'];
                    } else {
                        $file_id = $message['document']['file_id'];
                    }
                    $temp_file = downloadTelegramFile($file_id);
                    if (!$temp_file) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ خطا در دانلود تصویر.", "❌ Failed to download image.")]);
                        exit;
                    }
                    $fileInfo = @getimagesize($temp_file);
                    if (!$fileInfo || ($fileInfo['mime'] ?? '') !== 'image/png') {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ تصویر واترمارک باید حتماً PNG باشد.", "❌ Watermark image must be PNG.")]);
                        @unlink($temp_file);
                        safeRmdir(dirname($temp_file));
                        exit;
                    }
                    if ($fileInfo[0] > 2000 || $fileInfo[1] > 2000) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ ابعاد تصویر بیش از ۲۰۰۰×۲۰۰۰ پیکسل است.", "❌ Image dimensions exceed 2000x2000 px.")]);
                        @unlink($temp_file);
                        safeRmdir(dirname($temp_file));
                        exit;
                    }
                    $image = @imagecreatefromstring(file_get_contents($temp_file));
                    if (!$image) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ فایل ارسالی تصویر معتبر نیست.", "❌ Invalid image file.")]);
                        @unlink($temp_file);
                        safeRmdir(dirname($temp_file));
                        exit;
                    }
                    $watermark_dir = __DIR__ . '/watermark';
                    if (!is_dir($watermark_dir)) {
                        @mkdir($watermark_dir, 0755, true);
                    }
                    $watermark_file = $watermark_dir . '/watermark_' . time() . '.png';
                    imagealphablending($image, false);
                    imagesavealpha($image, true);
                    imagepng($image, $watermark_file);
                    imagedestroy($image);
                    $oldWatermark = $db->getSetting('watermark_path');
                    if ($oldWatermark && file_exists($oldWatermark)) {
                        @unlink($oldWatermark);
                    }
                    $db->setSetting('watermark_path', $watermark_file);
                    $db->clearState($from_id);
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✅ تصویر واترمارک جدید با موفقیت تنظیم شد!", "✅ New watermark image set successfully!")
                    ]);
                    sendWatermarkManagementMenu($chat_id, $lang);
                    @unlink($temp_file);
                    safeRmdir(dirname($temp_file));
                } else {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ لطفاً یک تصویر PNG ارسال کنید:", "❌ Please send a PNG image:")]);
                }
                exit;

            case 'awaiting_watermark_size':
                $num = (int)preg_replace('/[^0-9]/', '', (string)$text);
                if ($num >= 10 && $num <= 20) {
                    $db->setSetting('watermark_size_percent', (string)($num / 100));
                    $db->clearState($from_id);
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ اندازه واترمارک به {$num}٪ تغییر یافت.", "✅ Watermark size changed to {$num}%.")]);
                    sendWatermarkManagementMenu($chat_id, $lang);
                } else {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ لطفاً عددی بین ۱۰ تا ۲۰ ارسال کنید.\nمثال: 15", "❌ Please send a number between 10 and 20.\nExample: 15")]);
                }
                exit;

            case 'confirm_remove_watermark':
                if (in_array($text, ['بله، حذف شود', 'بله', 'Yes, Remove', 'Yes'])) {
                    $watermarkPath = $db->getSetting('watermark_path');
                    if ($watermarkPath && file_exists($watermarkPath)) {
                        @unlink($watermarkPath);
                    }
                    $db->setSetting('watermark_path', '');
                    $db->setSetting('watermark_enabled', '0');
                    $db->setSetting('album_watermark_enabled', '0');
                    $db->clearState($from_id);
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ تصویر واترمارک حذف شد.", "✅ Watermark image removed.")]);
                    sendWatermarkManagementMenu($chat_id, $lang);
                }
                exit;

            case 'awaiting_date_message_text':
                if (!empty($text)) {
                    $stateData['message_text'] = $text;
                    $db->setState($from_id, 'awaiting_date_datetime', json_encode($stateData));
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✅ متن دریافت شد.\n\nلطفاً تاریخ و ساعت دقیق را به فرمت میلادی وارد کنید:\nمثال: 2026-11-20 17:00", "✅ Text received.\n\nEnter exact date & time:\nExample: 2026-11-20 17:00"),
                        'reply_markup' => json_encode([
                            'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]]],
                            'resize_keyboard' => true,
                        ])
                    ]);
                }
                exit;

            case 'awaiting_date_datetime':
                $timestamp = convertDateToTimestamp($text);
                if ($timestamp === false) {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ فرمت تاریخ نامعتبر است.\nمثال: 2026-11-20 17:00", "❌ Invalid date format.\nExample: 2026-11-20 17:00")]);
                    exit;
                }
                $stateData['timestamp'] = $timestamp;
                $db->setState($from_id, 'awaiting_date_display_text', json_encode($stateData));
                bot('sendMessage', [
                    'chat_id' => $chat_id,
                    'text' => tr($lang, "✅ تاریخ دریافت شد.\n\nحالا عبارتی از متن اصلی را که می‌خواهید قابل کلیک شود وارد کنید:", "✅ Date received.\n\nNow enter the exact phrase from your text that should become clickable:"),
                    'reply_markup' => json_encode([
                        'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]]],
                        'resize_keyboard' => true,
                    ])
                ]);
                exit;

            case 'awaiting_date_display_text':
                if (!empty($text)) {
                    $messageText = $stateData['message_text'];
                    $timestamp = $stateData['timestamp'];
                    if (strpos($messageText, $text) === false) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ متنی که وارد کردید در متن اصلی وجود ندارد. دوباره وارد کنید:", "❌ Phrase not found in original text. Try again:")]);
                        exit;
                    }
                    $formattedText = formatTextWithDate($messageText, $text, $timestamp);
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "📤 در حال ارسال پیام...", "📤 Sending message...")]);
                    $signature = $db->getSignature($from_id);
                    if (!empty($signature)) $formattedText .= "\n" . $signature;
                    $finalText = appendChannelMention($formattedText);
                    $tg = bot('sendMessage', [
                        'chat_id' => $telegram_chat_id,
                        'text' => $finalText,
                        'parse_mode' => 'HTML'
                    ]);
                    if (isset($tg['ok']) && $tg['ok']) {
                        $db->clearState($from_id);
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ پیام با تاریخ قابل کلیک ارسال شد.", "✅ Clickable date message published.")]);
                        sendMainMenu($chat_id, $isMainAdmin, $lang);
                    } else {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ خطا در ارسال پیام.", "❌ Failed to publish message.")]);
                    }
                }
                exit;

            case 'awaiting_swipe_photos':
                if (isset($message['photo'])) {
                    $photo = end($message['photo']);
                    $file_id = $photo['file_id'];
                    $photos = $stateData['photos'] ?? [];
                    if (!is_array($photos)) $photos = [];
                    if (count($photos) >= 10) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "⚠️ حداکثر ۱۰ عکس مجاز است.", "⚠️ Maximum 10 photos allowed.")]);
                        exit;
                    }
                    $photos[] = $file_id;
                    $count = count($photos);
                    $stateData['photos'] = $photos;
                    $db->setState($from_id, 'awaiting_swipe_photos', json_encode($stateData));
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✅ عکس {$count} دریافت شد.", "✅ Photo {$count} received.")
                    ]);
                    exit;
                }
                if (in_array($text, ['✅ ارسال پست اسلایدی', '✅ Publish Slider Post'])) {
                    $photos = $stateData['photos'] ?? [];
                    if (!is_array($photos) || count($photos) < 1) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ حداقل به ۱ عکس نیاز است.", "❌ At least 1 photo is required.")]);
                        exit;
                    }
                    $db->setState($from_id, 'awaiting_swipe_caption', json_encode($stateData));
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✍️ لطفاً متن کپشن پست اسلایدی را ارسال کنید (اگر متنی نمی‌خواهید، کلمه «ندارد» را بفرستید):", "✍️ Send the caption for the slider post (or send «none»):"),
                        'reply_markup' => json_encode([
                            'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]]],
                            'resize_keyboard' => true,
                        ])
                    ]);
                    exit;
                }
                if (!empty($text)) {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "⚠️ لطفاً فقط عکس ارسال کنید یا دکمه ارسال را بزنید.", "⚠️ Please send photos only or tap Publish.")]);
                }
                exit;

            case 'awaiting_swipe_caption':
                $photos = $stateData['photos'] ?? [];
                $caption = in_array(mb_strtolower(trim($text)), ['ندارد', 'ندارد.', 'none', 'no']) ? '' : $text;
                bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "📤 در حال ارسال پست اسلایدی...", "📤 Publishing slider post...")]);
                $total = count($photos);
                $cleanCaption = cleanText($caption);
                $signature = $db->getSignature($from_id);
                if (!empty($signature)) $cleanCaption .= "\n" . $signature;
                $finalCaption = appendChannelMention($cleanCaption);
                if (mb_strlen($finalCaption) > 1024) {
                    $finalCaption = mb_substr($finalCaption, 0, 1024);
                }

                $keyboard = [];
                if ($total > 1) {
                    $row = [];
                    $row[] = ['text' => '1 / ' . $total, 'callback_data' => "ignore"];
                    $row[] = ['text' => '▶️', 'callback_data' => "swipe_next_PLACEHOLDER"];
                    $keyboard[] = $row;
                }

                $res = bot('sendPhoto', [
                    'chat_id' => $telegram_chat_id,
                    'photo' => $photos[0],
                    'caption' => $finalCaption
                ]);
                if (isset($res['ok']) && $res['ok']) {
                    $sent_msg_id = $res['result']['message_id'];
                    if ($total > 1) {
                        $keyboard[0][1]['callback_data'] = "swipe_next_{$sent_msg_id}";
                        bot('editMessageReplyMarkup', [
                            'chat_id' => $telegram_chat_id,
                            'message_id' => $sent_msg_id,
                            'reply_markup' => json_encode(['inline_keyboard' => $keyboard])
                        ]);
                    }
                    $session_data = [
                        'photos' => $photos,
                        'current_idx' => 0,
                        'chat_id' => $telegram_chat_id,
                        'caption' => $finalCaption
                    ];
                    $db->setState('swipe_session_' . $sent_msg_id, 'swipe_active', json_encode($session_data));
                    $db->clearState($from_id);
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "✅ پست اسلایدی با موفقیت در کانال منتشر شد.", "✅ Slider post published to channel.")]);
                    sendMainMenu($chat_id, $isMainAdmin, $lang);
                } else {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ خطا در ارسال پست اسلایدی.", "❌ Failed to publish slider post.")]);
                }
                exit;

            case 'awaiting_album_photos':
                if (isset($message['photo'])) {
                    $photo = end($message['photo']);
                    $file_id = $photo['file_id'];
                    $photos = $stateData['photos'] ?? [];
                    if (!is_array($photos)) $photos = [];
                    if (count($photos) >= 10) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "⚠️ حداکثر ۱۰ عکس مجاز است.", "⚠️ Maximum 10 photos allowed.")]);
                        exit;
                    }
                    $photos[] = $file_id;
                    $count = count($photos);
                    $db->setState($from_id, 'awaiting_album_photos', json_encode(['photos' => $photos]));
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✅ عکس {$count} دریافت شد.", "✅ Photo {$count} received.")
                    ]);
                    exit;
                }
                if (in_array($text, ['✅ ارسال آلبوم', '✅ Publish Album'])) {
                    $photos = $stateData['photos'] ?? [];
                    if (!is_array($photos) || count($photos) < 2) {
                        bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "❌ حداقل به ۲ عکس نیاز است.", "❌ At least 2 photos are required.")]);
                        exit;
                    }
                    $db->setState($from_id, 'awaiting_album_caption', json_encode($stateData));
                    bot('sendMessage', [
                        'chat_id' => $chat_id,
                        'text' => tr($lang, "✍️ لطفاً متن کپشن آلبوم را ارسال کنید (اگر متنی نمی‌خواهید، کلمه «ندارد» را بفرستید):", "✍️ Send the album caption (or send «none»):"),
                        'reply_markup' => json_encode([
                            'keyboard' => [[['text' => tr($lang, '🔙 بازگشت به منوی اصلی', '🔙 Back to Main Menu')]]],
                            'resize_keyboard' => true,
                        ])
                    ]);
                    exit;
                }
                if (!empty($text)) {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "⚠️ لطفاً فقط عکس ارسال کنید یا دکمه ارسال را بزنید.", "⚠️ Please send photos only or tap Publish.")]);
                }
                exit;

            case 'awaiting_album_caption':
                $photos = $stateData['photos'] ?? [];
                $caption = in_array(mb_strtolower(trim($text)), ['ندارد', 'ندارد.', 'none', 'no']) ? '' : $text;
                $signature = $db->getSignature($from_id);
                bot('sendMessage', ['chat_id' => $chat_id, 'text' => tr($lang, "📤 در حال ارسال آلبوم به کانال‌ها...", "📤 Publishing album to channels...")]);
                $results = sendAlbumToAll($photos, $caption, $signature, $lang);
                if (isset($results['error'])) {
                    bot('sendMessage', ['chat_id' => $chat_id, 'text' => "❌ " . $results['error']]);
                } else {
                    notifyAdmins($results, $from_id, tr($lang, 'آلبوم عکس', 'Photo Album'), count($photos) . ' photos', $lang);
                }
                $db->clearState($from_id);
                sendMainMenu($chat_id, $isMainAdmin, $lang);
                exit;
        }
    }

    // ---------- Standard Direct Broadcasting ----------
    $file_type = null;
    $file_id = null;

    if (isset($message['photo'])) {
        $file_type = 'photo';
        $file_id = end($message['photo'])['file_id'];
    } elseif (isset($message['video'])) {
        $file_type = 'video'; $file_id = $message['video']['file_id'];
    } elseif (isset($message['audio'])) {
        $file_type = 'audio'; $file_id = $message['audio']['file_id'];
    } elseif (isset($message['voice'])) {
        $file_type = 'voice'; $file_id = $message['voice']['file_id'];
    } elseif (isset($message['document'])) {
        $file_type = 'document'; $file_id = $message['document']['file_id'];
    }

    $signature = $db->getSignature($from_id);

    if ($file_type && $file_id) {
        $results = sendFileToAll($file_type, $file_id, $caption, $signature, $lang);
        notifyAdmins($results, $from_id, $file_type, $caption, $lang);
    } elseif (!empty($text)) {
        $cleanText = cleanText($text);
        $results = sendTextToAll($cleanText, $signature, $lang);
        notifyAdmins($results, $from_id, 'text', $text, $lang);
    }
}

} catch (Throwable $e) {
    error_log('Bot uncaught: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
}

http_response_code(200);
echo 'OK';
