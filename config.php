<?php
// Безопасная конфигурация бота
// Используйте переменные окружения для токенов

// Получение токена из переменных окружения
$telegram_token = $_ENV['TELEGRAM_BOT_TOKEN'] ?? getenv('TELEGRAM_BOT_TOKEN') ?? '';

// Если токена нет в переменных окружения, используем файл (только для разработки!)
if (empty($telegram_token) && file_exists('.env')) {
    $env_content = file_get_contents('.env');
    if (preg_match('/TELEGRAM_BOT_TOKEN=(.+)/', $env_content, $matches)) {
        $telegram_token = trim($matches[1]);
    }
}

// Fallback для тестирования (УДАЛИТЕ в продакшене!)
if (empty($telegram_token)) {
    $telegram_token = '7603280066:AAGf1CEZCGQXsMMSHnKJPbvoNpojqXNuVow';
}

define('TELEGRAM_TOKEN', $telegram_token);
define('TELEGRAM_API', 'https://api.telegram.org/bot' . TELEGRAM_TOKEN . '/');

// Секретный токен для webhook (должен совпадать с настройкой в Telegram)
$webhook_secret = $_ENV['TELEGRAM_WEBHOOK_SECRET'] ?? 'AnexTour_WebhookSecret_2025';
define('WEBHOOK_SECRET', $webhook_secret);

// URL вашего сайта для webhook
$webhook_url = $_ENV['WEBHOOK_URL'] ?? 'https://anexagency.online/buttonbot/webhook.php';
define('WEBHOOK_URL', $webhook_url);

// Пароль администратора
$admin_password = $_ENV['ADMIN_PASSWORD'] ?? 'AnexTour_Admin_2025!';
define('ADMIN_PASSWORD', $admin_password);

// Настройки файлов
define('TEMPLATES_FILE', 'data/templates.json');
define('LOG_FILE', 'logs/bot.log');
define('UPLOAD_DIR', 'uploads/');

// Создание необходимых директорий
$dirs = ['data', 'logs', 'uploads'];
foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

// Настройки безопасности
define('MAX_FILE_SIZE', 50 * 1024 * 1024); // 50MB
define('ALLOWED_MIME_TYPES', [
    'image/jpeg', 'image/png', 'image/gif', 'image/webp',
    'video/mp4', 'video/webm', 'video/quicktime', 'video/avi'
]);
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4', 'webm', 'mov', 'avi']);

// Проверка критических настроек
if (empty(TELEGRAM_TOKEN)) {
    die('ERROR: TELEGRAM_BOT_TOKEN не установлен!');
}

// Функция логирования
function logMessage($message, $level = 'INFO') {
    $log_entry = date('Y-m-d H:i:s') . " [{$level}] " . $message . PHP_EOL;
    file_put_contents(LOG_FILE, $log_entry, FILE_APPEND | LOCK_EX);
}
?>