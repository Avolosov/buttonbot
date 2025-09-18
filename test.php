<?php
// Безопасная диагностика системы
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Проверка доступа (базовая защита)
$allowed_ips = ['127.0.0.1', '::1']; // Только localhost
$user_ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'];

if (!in_array($user_ip, $allowed_ips) && !isset($_GET['allow'])) {
    http_response_code(403);
    die('Access denied. Add ?allow=1 to URL if you are the admin.');
}

// Установка заголовков безопасности
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

function checkStatus($condition, $message) {
    echo $condition ? "✅ " : "❌ ";
    echo $message . "<br>";
    return $condition;
}

function formatBytes($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    return round($bytes, 2) . ' ' . $units[$i];
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Диагностика Telegram Bot</title>
    <meta name="robots" content="noindex, nofollow">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        .header {
            background: linear-gradient(135deg, #2196F3, #21CBF3);
            color: white;
            padding: 20px;
            text-align: center;
        }
        .content { padding: 30px; }
        .section {
            margin: 20px 0;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 10px;
            border-left: 4px solid #2196F3;
        }
        .section h3 {
            margin-bottom: 15px;
            color: #333;
            font-size: 18px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 15px;
            margin: 15px 0;
        }
        .info-item {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #ddd;
        }
        .status-good { color: #28a745; }
        .status-bad { color: #dc3545; }
        .status-warning { color: #ffc107; }
        pre {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            overflow-x: auto;
            font-size: 12px;
            margin: 10px 0;
        }
        .btn {
            background: #2196F3;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            display: inline-block;
            margin: 5px;
            cursor: pointer;
        }
        .warning {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            padding: 15px;
            border-radius: 5px;
            margin: 15px 0;
            color: #856404;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔍 Диагностика Telegram Bot</h1>
            <div style="font-size: 14px; margin-top: 5px;">
                Время проверки: <?= date('Y-m-d H:i:s') ?>
            </div>
        </div>
        
        <div class="content">
            <?php if (!in_array($user_ip, $allowed_ips)): ?>
                <div class="warning">
                    ⚠️ <strong>Внимание!</strong> Эта страница доступна извне. 
                    В продакшене удалите файл test.php или ограничьте доступ к нему.
                </div>
            <?php endif; ?>
            
            <div class="section">
                <h3>🐘 PHP Environment</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <strong>PHP версия:</strong> <?= PHP_VERSION ?><br>
                        <?php checkStatus(version_compare(PHP_VERSION, '7.4.0', '>='), 'PHP 7.4+ поддерживается'); ?>
                    </div>
                    <div class="info-item">
                        <strong>Расширения:</strong><br>
                        <?php 
                        checkStatus(extension_loaded('curl'), 'cURL');
                        checkStatus(extension_loaded('json'), 'JSON');
                        checkStatus(extension_loaded('openssl'), 'OpenSSL');
                        checkStatus(extension_loaded('mbstring'), 'mbstring');
                        ?>
                    </div>
                </div>
                
                <div class="info-grid">
                    <div class="info-item">
                        <strong>Память:</strong><br>
                        Лимит: <?= ini_get('memory_limit') ?><br>
                        Используется: <?= formatBytes(memory_get_usage(true)) ?><br>
                        Пик: <?= formatBytes(memory_get_peak_usage(true)) ?>
                    </div>
                    <div class="info-item">
                        <strong>Загрузка файлов:</strong><br>
                        <?php checkStatus(ini_get('file_uploads'), 'Включена'); ?>
                        Макс. размер: <?= ini_get('upload_max_filesize') ?><br>
                        Макс. POST: <?= ini_get('post_max_size') ?>
                    </div>
                </div>
            </div>
            
            <div class="section">
                <h3>📁 Файловая система</h3>
                <?php
                echo "<strong>Основные файлы:</strong><br>";
                $files = ['config.php', 'functions.php', 'webhook.php', 'admin.php', 'button_editor.php', 'upload.php'];
                foreach ($files as $file) {
                    checkStatus(file_exists($file), $file);
                }
                
                echo "<br><strong>Директории:</strong><br>";
                $dirs = ['data', 'logs', 'uploads'];
                foreach ($dirs as $dir) {
                    $exists = is_dir($dir);
                    $writable = $exists && is_writable($dir);
                    checkStatus($exists, "{$dir}/ существует");
                    if ($exists) {
                        checkStatus($writable, "{$dir}/ записываемая");
                    }
                }
                ?>
            </div>
            
            <div class="section">
                <h3>⚙️ Конфигурация бота</h3>
                <?php
                if (file_exists('config.php')) {
                    try {
                        require_once 'config.php';
                        
                        echo "<div class='info-grid'>";
                        echo "<div class='info-item'>";
                        echo "<strong>Токен:</strong><br>";
                        checkStatus(defined('TELEGRAM_TOKEN') && !empty(TELEGRAM_TOKEN), 'Telegram токен установлен');
                        if (defined('TELEGRAM_TOKEN') && !empty(TELEGRAM_TOKEN)) {
                            echo "Токен: " . substr(TELEGRAM_TOKEN, 0, 10) . "***<br>";
                        }
                        echo "</div>";
                        
                        echo "<div class='info-item'>";
                        echo "<strong>Webhook:</strong><br>";
                        checkStatus(defined('WEBHOOK_URL') && !empty(WEBHOOK_URL), 'Webhook URL установлен');
                        checkStatus(defined('WEBHOOK_SECRET') && !empty(WEBHOOK_SECRET), 'Webhook Secret установлен');
                        if (defined('WEBHOOK_URL')) {
                            echo "URL: " . WEBHOOK_URL . "<br>";
                        }
                        echo "</div>";
                        echo "</div>";
                        
                        // Проверка констант
                        echo "<br><strong>Константы:</strong><br>";
                        $constants = ['ADMIN_PASSWORD', 'MAX_FILE_SIZE', 'TEMPLATES_FILE', 'LOG_FILE'];
                        foreach ($constants as $const) {
                            checkStatus(defined($const), $const . ' определена');
                        }
                        
                    } catch (Exception $e) {
                        echo "❌ Ошибка загрузки config.php: " . $e->getMessage();
                    }
                } else {
                    echo "❌ Файл config.php не найден";
                }
                ?>
            </div>
            
            <div class="section">
                <h3>📋 Шаблоны и данные</h3>
                <?php
                if (file_exists('functions.php') && file_exists('config.php')) {
                    try {
                        require_once 'functions.php';
                        
                        $templates = loadTemplates();
                        echo "📊 Количество шаблонов: " . count($templates) . "<br><br>";
                        
                        if (!empty($templates)) {
                            echo "<strong>Список шаблонов:</strong><br>";
                            foreach ($templates as $id => $template) {
                                $type_emoji = ['text' => '💬', 'photo' => '📷', 'video' => '🎥', 'animation' => '🎞️'];
                                $emoji = $type_emoji[$template['type']] ?? '💬';
                                echo "• {$emoji} <code>{$id}</code> - {$template['name']}<br>";
                            }
                        }
                        
                        // Проверка логов
                        echo "<br><strong>Логи:</strong><br>";
                        if (file_exists(LOG_FILE)) {
                            $log_lines = count(file(LOG_FILE));
                            echo "📄 Записей в логе: {$log_lines}<br>";
                            
                            if ($log_lines > 0) {
                                $recent_logs = array_slice(file(LOG_FILE), -5);
                                echo "<strong>Последние 5 записей:</strong>";
                                echo "<pre>" . htmlspecialchars(implode('', $recent_logs)) . "</pre>";
                            }
                        } else {
                            echo "📄 Лог-файл отсутствует<br>";
                        }
                        
                        // Проверка загруженных файлов
                        echo "<br><strong>Загруженные файлы:</strong><br>";
                        if (is_dir(UPLOAD_DIR)) {
                            $files = glob(UPLOAD_DIR . '*');
                            echo "📁 Файлов в uploads: " . count($files) . "<br>";
                            
                            if (count($files) > 0) {
                                $total_size = 0;
                                foreach ($files as $file) {
                                    if (is_file($file)) {
                                        $total_size += filesize($file);
                                    }
                                }
                                echo "💾 Общий размер: " . formatBytes($total_size) . "<br>";
                            }
                        } else {
                            echo "📁 Директория uploads не существует<br>";
                        }
                        
                    } catch (Exception $e) {
                        echo "❌ Ошибка загрузки данных: " . $e->getMessage();
                    }
                }
                ?>
            </div>
            
            <div class="section">
                <h3>🔗 Проверка связи с Telegram</h3>
                <?php
                if (defined('TELEGRAM_TOKEN') && !empty(TELEGRAM_TOKEN)) {
                    try {
                        $response = telegramRequest('getMe');
                        
                        if ($response['ok']) {
                            $bot = $response['result'];
                            echo "✅ Связь с Telegram API установлена<br><br>";
                            
                            echo "<div class='info-grid'>";
                            echo "<div class='info-item'>";
                            echo "<strong>Информация о боте:</strong><br>";
                            echo "Имя: {$bot['first_name']}<br>";
                            echo "Username: @{$bot['username']}<br>";
                            echo "ID: {$bot['id']}<br>";
                            echo "</div>";
                            
                            // Проверка webhook
                            $webhook_info = telegramRequest('getWebhookInfo');
                            echo "<div class='info-item'>";
                            echo "<strong>Webhook статус:</strong><br>";
                            if ($webhook_info['ok']) {
                                $info = $webhook_info['result'];
                                if (!empty($info['url'])) {
                                    echo "✅ Webhook установлен<br>";
                                    echo "URL: " . $info['url'] . "<br>";
                                    echo "Ожидает: " . $info['pending_update_count'] . " обновлений<br>";
                                    
                                    if (isset($info['last_error_date'])) {
                                        echo "⚠️ Последняя ошибка: " . date('Y-m-d H:i:s', $info['last_error_date']) . "<br>";
                                        echo "Сообщение: " . $info['last_error_message'] . "<br>";
                                    }
                                } else {
                                    echo "❌ Webhook не установлен<br>";
                                }
                            }
                            echo "</div>";
                            echo "</div>";
                            
                        } else {
                            echo "❌ Ошибка связи с Telegram API: " . ($response['description'] ?? 'Unknown error');
                        }
                    } catch (Exception $e) {
                        echo "❌ Исключение при обращении к API: " . $e->getMessage();
                    }
                } else {
                    echo "❌ Токен бота не установлен";
                }
                ?>
            </div>
            
            <div class="section">
                <h3>🛡️ Рекомендации по безопасности</h3>
                <div class="warning">
                    <strong>Обязательно выполните:</strong><br>
                    • Смените пароль администратора в .env файле<br>
                    • Удалите или ограничьте доступ к test.php<br>
                    • Настройте HTTPS для webhook<br>
                    • Установите права доступа 644 для PHP файлов<br>
                    • Регулярно проверяйте логи на подозрительную активность<br>
                    • Используйте переменные окружения для секретных данных
                </div>
            </div>
            
            <div style="text-align: center; margin: 30px 0;">
                <a href="admin.php" class="btn">🛠️ Админ-панель</a>
                <a href="button_editor.php" class="btn">🎨 Редактор шаблонов</a>
                <?php if (file_exists('logs/bot.log')): ?>
                    <a href="logs/bot.log" class="btn" target="_blank">📄 Просмотр логов</a>
                <?php endif; ?>
            </div>
            
            <div style="text-align: center; color: #666; font-size: 12px; margin-top: 20px;">
                Диагностика завершена. Все системы проверены.
            </div>
        </div>
    </div>
</body>
</html>