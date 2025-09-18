<?php
require_once 'functions.php';

// Установка webhook с секретным токеном
function setWebhook() {
    echo "🔧 Установка webhook...\n";
    
    $response = telegramRequest('setWebhook', [
        'url' => WEBHOOK_URL,
        'secret_token' => WEBHOOK_SECRET,
        'allowed_updates' => ['message', 'callback_query', 'channel_post']
    ]);
    
    if ($response['ok']) {
        echo "✅ Webhook установлен успешно!\n";
        echo "URL: " . WEBHOOK_URL . "\n";
        echo "Секретный токен: " . substr(WEBHOOK_SECRET, 0, 10) . "***\n";
        logMessage("Webhook set successfully to: " . WEBHOOK_URL, 'INFO');
    } else {
        echo "❌ Ошибка установки webhook: " . ($response['description'] ?? 'Unknown error') . "\n";
        logMessage("Failed to set webhook: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
    }
    
    return $response;
}

// Удаление webhook
function deleteWebhook() {
    echo "🗑️ Удаление webhook...\n";
    
    $response = telegramRequest('deleteWebhook');
    
    if ($response['ok']) {
        echo "✅ Webhook удален!\n";
        logMessage("Webhook deleted", 'INFO');
    } else {
        echo "❌ Ошибка удаления webhook: " . ($response['description'] ?? 'Unknown error') . "\n";
        logMessage("Failed to delete webhook: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
    }
    
    return $response;
}

// Получение информации о боте
function getBotInfo() {
    echo "🤖 Получение информации о боте...\n";
    
    $response = telegramRequest('getMe');
    
    if ($response['ok']) {
        $bot = $response['result'];
        echo "✅ Информация о боте:\n";
        echo "   Имя: " . $bot['first_name'] . "\n";
        echo "   Username: @" . $bot['username'] . "\n";
        echo "   ID: " . $bot['id'] . "\n";
        echo "   Может читать все сообщения: " . ($bot['can_read_all_group_messages'] ? 'Да' : 'Нет') . "\n";
        echo "   Поддерживает inline: " . ($bot['supports_inline_queries'] ? 'Да' : 'Нет') . "\n";
    } else {
        echo "❌ Ошибка получения информации: " . ($response['description'] ?? 'Unknown error') . "\n";
    }
    
    return $response;
}

// Получение информации о webhook
function getWebhookInfo() {
    echo "📡 Проверка статуса webhook...\n";
    
    $response = telegramRequest('getWebhookInfo');
    
    if ($response['ok']) {
        $info = $response['result'];
        echo "✅ Информация о webhook:\n";
        echo "   URL: " . ($info['url'] ?: 'Не установлен') . "\n";
        echo "   Проверяет сертификат: " . ($info['has_custom_certificate'] ? 'Да' : 'Нет') . "\n";
        echo "   Ожидающих обновлений: " . $info['pending_update_count'] . "\n";
        echo "   IP адрес: " . ($info['ip_address'] ?? 'Не определен') . "\n";
        
        if (isset($info['last_error_date'])) {
            echo "   Последняя ошибка: " . date('Y-m-d H:i:s', $info['last_error_date']) . "\n";
            echo "   Сообщение об ошибке: " . $info['last_error_message'] . "\n";
        } else {
            echo "   Ошибок нет ✅\n";
        }
        
        if (isset($info['last_synchronization_error_date'])) {
            echo "   Ошибка синхронизации: " . date('Y-m-d H:i:s', $info['last_synchronization_error_date']) . "\n";
        }
    } else {
        echo "❌ Ошибка получения информации о webhook\n";
    }
    
    return $response;
}

// Отправка тестового сообщения
function sendTestMessage($chat_id) {
    echo "🧪 Отправка тестового сообщения в чат {$chat_id}...\n";
    
    if (!is_numeric($chat_id)) {
        echo "❌ Некорректный Chat ID\n";
        return false;
    }
    
    $test_text = "🧪 <b>Тестовое сообщение от бота!</b>\n\n";
    $test_text .= "📅 Время: " . date('Y-m-d H:i:s') . "\n";
    $test_text .= "🖥️ Отправлено из CLI\n";
    $test_text .= "✅ Бот работает корректно!";
    
    $buttons = [
        [
            ['text' => '✅ Получено!', 'callback_data' => 'test_received'],
            ['text' => '📊 Статус', 'callback_data' => 'test_status']
        ]
    ];
    
    $response = sendMessageWithButtons($chat_id, $test_text, $buttons);
    
    if ($response['ok']) {
        echo "✅ Тестовое сообщение отправлено!\n";
        echo "   Message ID: " . $response['result']['message_id'] . "\n";
        logMessage("Test message sent to chat: {$chat_id}", 'INFO');
    } else {
        echo "❌ Ошибка отправки: " . ($response['description'] ?? 'Unknown error') . "\n";
        logMessage("Failed to send test message to {$chat_id}: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
    }
    
    return $response;
}

// Получение обновлений (для тестирования без webhook)
function getUpdates($limit = 10) {
    echo "📥 Получение последних {$limit} обновлений...\n";
    
    $response = telegramRequest('getUpdates', [
        'limit' => $limit,
        'timeout' => 0
    ]);
    
    if ($response['ok']) {
        $updates = $response['result'];
        echo "✅ Получено " . count($updates) . " обновлений:\n\n";
        
        foreach ($updates as $update) {
            echo "📨 Update ID: " . $update['update_id'] . "\n";
            
            if (isset($update['message'])) {
                $msg = $update['message'];
                echo "   Тип: Сообщение\n";
                echo "   От: " . ($msg['from']['username'] ?? $msg['from']['first_name']) . " (ID: " . $msg['from']['id'] . ")\n";
                echo "   Чат: " . $msg['chat']['id'] . " (" . $msg['chat']['type'] . ")\n";
                echo "   Текст: " . ($msg['text'] ?? '[медиа]') . "\n";
                echo "   Время: " . date('Y-m-d H:i:s', $msg['date']) . "\n";
            } elseif (isset($update['callback_query'])) {
                $cb = $update['callback_query'];
                echo "   Тип: Callback query\n";
                echo "   От: " . ($cb['from']['username'] ?? $cb['from']['first_name']) . " (ID: " . $cb['from']['id'] . ")\n";
                echo "   Данные: " . $cb['data'] . "\n";
            }
            
            echo "\n";
        }
    } else {
        echo "❌ Ошибка получения обновлений: " . ($response['description'] ?? 'Unknown error') . "\n";
    }
    
    return $response;
}

// Проверка системы
function checkSystem() {
    echo "🔍 Проверка системы...\n\n";
    
    // Проверка PHP
    echo "🐘 PHP версия: " . PHP_VERSION . "\n";
    echo "   cURL: " . (extension_loaded('curl') ? '✅' : '❌') . "\n";
    echo "   JSON: " . (extension_loaded('json') ? '✅' : '❌') . "\n";
    echo "   OpenSSL: " . (extension_loaded('openssl') ? '✅' : '❌') . "\n";
    echo "   mbstring: " . (extension_loaded('mbstring') ? '✅' : '❌') . "\n\n";
    
    // Проверка файлов
    echo "📁 Файлы:\n";
    $required_files = ['config.php', 'functions.php', 'webhook.php', 'admin.php', 'button_editor.php', 'upload.php'];
    foreach ($required_files as $file) {
        echo "   {$file}: " . (file_exists($file) ? '✅' : '❌') . "\n";
    }
    echo "   " . TEMPLATES_FILE . ": " . (file_exists(TEMPLATES_FILE) ? '✅' : '❌') . "\n\n";
    
    // Проверка директорий
    echo "📂 Директории:\n";
    $dirs = ['data', 'logs', 'uploads'];
    foreach ($dirs as $dir) {
        $exists = is_dir($dir);
        $writable = $exists && is_writable($dir);
        echo "   {$dir}/: " . ($exists ? '✅' : '❌');
        if ($exists) {
            echo " (" . ($writable ? 'записываемая' : 'только чтение') . ")";
        }
        echo "\n";
    }
    echo "\n";
    
    // Проверка конфигурации
    echo "🔑 Конфигурация:\n";
    echo "   Telegram токен: " . (TELEGRAM_TOKEN ? '✅ Установлен (' . substr(TELEGRAM_TOKEN, 0, 10) . '***)' : '❌ Не установлен') . "\n";
    echo "   Webhook URL: " . (WEBHOOK_URL ? '✅ Установлен' : '❌ Не установлен') . "\n";
    echo "   Webhook Secret: " . (WEBHOOK_SECRET ? '✅ Установлен' : '❌ Не установлен') . "\n";
    echo "   Admin Password: " . (ADMIN_PASSWORD ? '✅ Установлен' : '❌ Не установлен') . "\n\n";
    
    // Проверка шаблонов
    $templates = loadTemplates();
    echo "📋 Шаблоны: " . count($templates) . " шт.\n";
    foreach ($templates as $id => $template) {
        $type_emoji = ['text' => '💬', 'photo' => '📷', 'video' => '🎥', 'animation' => '🎞️'];
        $emoji = $type_emoji[$template['type']] ?? '💬';
        echo "   {$emoji} {$id}: {$template['name']} ({$template['type']})\n";
    }
    echo "\n";
    
    // Проверка логов
    if (file_exists(LOG_FILE)) {
        $log_lines = count(file(LOG_FILE));
        $file_size = filesize(LOG_FILE);
        echo "📄 Лог-файл: {$log_lines} записей (" . round($file_size / 1024, 2) . " KB)\n";
    } else {
        echo "📄 Лог-файл: отсутствует\n";
    }
    
    // Проверка загруженных файлов
    if (is_dir(UPLOAD_DIR)) {
        $files = glob(UPLOAD_DIR . '*');
        $upload_count = count($files);
        echo "📁 Загруженных файлов: {$upload_count}\n";
        
        if ($upload_count > 0) {
            $total_size = 0;
            foreach ($files as $file) {
                if (is_file($file)) {
                    $total_size += filesize($file);
                }
            }
            echo "💾 Общий размер: " . round($total_size / 1024 / 1024, 2) . " MB\n";
        }
    } else {
        echo "📁 Директория uploads: отсутствует\n";
    }
    
    echo "\n🏁 Проверка системы завершена!\n";
}

// Просмотр логов
function viewLogs($lines = 20) {
    echo "📄 Последние {$lines} записей лога:\n\n";
    
    if (!file_exists(LOG_FILE)) {
        echo "❌ Лог-файл не найден\n";
        return;
    }
    
    $log_content = file(LOG_FILE);
    $total_lines = count($log_content);
    
    echo "📊 Всего записей в логе: {$total_lines}\n";
    echo "📅 Показаны последние {$lines} записей:\n";
    echo str_repeat("-", 80) . "\n";
    
    $start_line = max(0, $total_lines - $lines);
    for ($i = $start_line; $i < $total_lines; $i++) {
        echo trim($log_content[$i]) . "\n";
    }
    
    echo str_repeat("-", 80) . "\n";
}

// Очистка логов
function clearLogs() {
    echo "🗑️ Очистка логов...\n";
    
    if (file_exists(LOG_FILE)) {
        if (unlink(LOG_FILE)) {
            echo "✅ Лог-файл очищен\n";
            logMessage("Log file cleared via CLI", 'INFO');
        } else {
            echo "❌ Ошибка очистки лог-файла\n";
        }
    } else {
        echo "ℹ️ Лог-файл не существует\n";
    }
}

// Создание шаблонов по умолчанию
function createDefaultTemplates() {
    echo "📋 Создание шаблонов по умолчанию...\n";
    
    $templates = loadTemplates();
    $initial_count = count($templates);
    
    $default_templates = [
        'welcome' => [
            'name' => 'Приветствие',
            'type' => 'text',
            'text' => '👋 <b>Добро пожаловать!</b>\n\nЭто тестовый шаблон, созданный через CLI.\nВремя создания: ' . date('Y-m-d H:i:s'),
            'media_url' => '',
            'buttons' => [
                [
                    ['text' => '📞 Связаться', 'url' => 'https://t.me/support']
                ]
            ]
        ],
        'cli_test' => [
            'name' => 'CLI тест',
            'type' => 'photo',
            'text' => '🤖 <b>Тестовый шаблон из CLI</b>\n\n✅ Система работает корректно!\n📅 Создан: ' . date('Y-m-d H:i:s'),
            'media_url' => 'https://images.unsplash.com/photo-1518709268805-4e9042af2176?w=800&q=80',
            'buttons' => [
                [
                    ['text' => '✅ Тест пройден', 'callback_data' => 'test_passed'],
                    ['text' => '📊 Статистика', 'callback_data' => 'stats']
                ]
            ]
        ]
    ];
    
    foreach ($default_templates as $id => $template) {
        if (!isset($templates[$id])) {
            $templates[$id] = $template;
            echo "   ✅ Создан шаблон: {$id} - {$template['name']}\n";
        } else {
            echo "   ⚠️ Шаблон уже существует: {$id}\n";
        }
    }
    
    if (saveTemplates($templates)) {
        $final_count = count($templates);
        $added = $final_count - $initial_count;
        echo "✅ Добавлено шаблонов: {$added}\n";
        echo "📊 Всего шаблонов: {$final_count}\n";
        logMessage("Default templates created via CLI, added: {$added}", 'INFO');
    } else {
        echo "❌ Ошибка сохранения шаблонов\n";
    }
}

// Отправка шаблона в группу
function sendTemplate($template_id, $chat_id) {
    echo "📤 Отправка шаблона '{$template_id}' в чат {$chat_id}...\n";
    
    if (!is_numeric($chat_id)) {
        echo "❌ Некорректный Chat ID\n";
        return false;
    }
    
    $templates = loadTemplates();
    
    if (!isset($templates[$template_id])) {
        echo "❌ Шаблон '{$template_id}' не найден\n";
        echo "Доступные шаблоны:\n";
        foreach ($templates as $id => $template) {
            echo "  - {$id}: {$template['name']}\n";
        }
        return false;
    }
    
    $template = $templates[$template_id];
    
    $response = false;
    switch ($template['type']) {
        case 'photo':
            if (!empty($template['media_url'])) {
                $response = sendPhotoWithButtons($chat_id, $template['media_url'], $template['text'], $template['buttons']);
            } else {
                $response = sendMessageWithButtons($chat_id, $template['text'], $template['buttons']);
            }
            break;
            
        case 'video':
            if (!empty($template['media_url'])) {
                $response = sendVideoWithButtons($chat_id, $template['media_url'], $template['text'], $template['buttons']);
            } else {
                $response = sendMessageWithButtons($chat_id, $template['text'], $template['buttons']);
            }
            break;
            
        case 'animation':
            if (!empty($template['media_url'])) {
                $response = sendAnimationWithButtons($chat_id, $template['media_url'], $template['text'], $template['buttons']);
            } else {
                $response = sendMessageWithButtons($chat_id, $template['text'], $template['buttons']);
            }
            break;
            
        default:
            $response = sendMessageWithButtons($chat_id, $template['text'], $template['buttons']);
    }
    
    if ($response && $response['ok']) {
        echo "✅ Шаблон отправлен успешно!\n";
        echo "   Message ID: " . $response['result']['message_id'] . "\n";
        logMessage("Template '{$template_id}' sent to chat {$chat_id} via CLI", 'INFO');
    } else {
        echo "❌ Ошибка отправки: " . ($response['description'] ?? 'Unknown error') . "\n";
        logMessage("Failed to send template '{$template_id}' to {$chat_id} via CLI: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
    }
    
    return $response;
}

// Список доступных команд
function showHelp() {
    echo "🤖 Управление Telegram ботом\n\n";
    echo "Доступные команды:\n";
    echo "  webhook                    - установить webhook\n";
    echo "  webhook-delete             - удалить webhook\n";
    echo "  webhook-info               - информация о webhook\n";
    echo "  info                       - информация о боте\n";
    echo "  test [chat_id]             - отправить тестовое сообщение\n";
    echo "  send [template_id] [chat_id] - отправить шаблон в чат\n";
    echo "  updates [limit]            - получить последние обновления\n";
    echo "  check                      - проверить систему\n";
    echo "  logs [lines]               - просмотреть логи (по умолчанию 20 строк)\n";
    echo "  logs-clear                 - очистить логи\n";
    echo "  templates                  - создать шаблоны по умолчанию\n";
    echo "  help                       - эта справка\n\n";
    echo "Примеры:\n";
    echo "  php bot.php webhook\n";
    echo "  php bot.php test 123456789\n";
    echo "  php bot.php send welcome -1001234567890\n";
    echo "  php bot.php logs 50\n";
    echo "  php bot.php updates 5\n\n";
    echo "Для получения Chat ID используйте @userinfobot в Telegram\n";
}

// Проверка запуска из командной строки
if (php_sapi_name() === 'cli') {
    echo "🚀 Telegram Bot Manager v2.0\n";
    echo "Время: " . date('Y-m-d H:i:s') . "\n";
    echo str_repeat("=", 50) . "\n\n";
    
    if ($argc < 2) {
        showHelp();
        exit(0);
    }
    
    $command = $argv[1];
    
    switch ($command) {
        case 'webhook':
            setWebhook();
            break;
            
        case 'webhook-delete':
            deleteWebhook();
            break;
            
        case 'webhook-info':
            getWebhookInfo();
            break;
            
        case 'info':
            getBotInfo();
            break;
            
        case 'test':
            if ($argc < 3) {
                echo "❌ Укажите Chat ID для тестового сообщения\n";
                echo "Пример: php bot.php test 123456789\n";
                exit(1);
            }
            sendTestMessage($argv[2]);
            break;
            
        case 'send':
            if ($argc < 4) {
                echo "❌ Укажите ID шаблона и Chat ID\n";
                echo "Пример: php bot.php send welcome 123456789\n";
                exit(1);
            }
            sendTemplate($argv[2], $argv[3]);
            break;
            
        case 'updates':
            $limit = isset($argv[2]) ? (int)$argv[2] : 10;
            if ($limit < 1 || $limit > 100) {
                echo "❌ Лимит должен быть от 1 до 100\n";
                exit(1);
            }
            getUpdates($limit);
            break;
            
        case 'check':
            checkSystem();
            break;
            
        case 'logs':
            $lines = isset($argv[2]) ? (int)$argv[2] : 20;
            if ($lines < 1 || $lines > 1000) {
                echo "❌ Количество строк должно быть от 1 до 1000\n";
                exit(1);
            }
            viewLogs($lines);
            break;
            
        case 'logs-clear':
            clearLogs();
            break;
            
        case 'templates':
            createDefaultTemplates();
            break;
            
        case 'help':
        case '--help':
        case '-h':
            showHelp();
            break;
            
        default:
            echo "❌ Неизвестная команда: {$command}\n\n";
            showHelp();
            exit(1);
    }
    
    echo "\n" . str_repeat("=", 50) . "\n";
    echo "✅ Выполнение команды завершено\n";
    
} else {
    // Если скрипт запущен через веб-сервер
    http_response_code(403);
    die('Доступ запрещен. Используйте командную строку.');
}
?>
function setWebhook() {
    echo "🔧 Установка webhook...\n";
    
    $response = telegramRequest('setWebhook', [
        'url' => WEBHOOK_URL,
        'secret_token' => WEBHOOK_SECRET,
        'allowed_updates' => ['message', 'callback_query', 'channel_post']
    ]);
    
    if ($response['ok']) {
        echo "✅ Webhook установлен успешно!\n";
        echo "URL: " . WEBHOOK_URL . "\n";
        echo "Секретный токен: " . substr(WEBHOOK_SECRET, 0, 10) . "***\n";
        logMessage("Webhook set successfully to: " . WEBHOOK_URL, 'INFO');
    } else {
        echo "❌ Ошибка установки webhook: " . ($response['description'] ?? 'Unknown error') . "\n";
        logMessage("Failed to set webhook: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
    }
    
    return $response;
}

// Удаление webhook
function deleteWebhook() {
    echo "🗑️ Удаление webhook...\n";
    
    $response = telegramRequest('deleteWebhook');
    
    if ($response['ok']) {
        echo "✅ Webhook удален!\n";
        logMessage("Webhook deleted", 'INFO');
    } else {
        echo "❌ Ошибка удаления webhook: " . ($response['description'] ?? 'Unknown error') . "\n";
        logMessage("Failed to delete webhook: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
    }
    
    return $response;
}

// Получение информации о боте
function getBotInfo() {
    echo "🤖 Получение информации о боте...\n";
    
    $response = telegramRequest('getMe');
    
    if ($response['ok']) {
        $bot = $response['result'];
        echo "✅ Информация о боте:\n";
        echo "   Имя: " . $bot['first_name'] . "\n";
        echo "   Username: @" . $bot['username'] . "\n";
        echo "   ID: " . $bot['id'] . "\n";
        echo "   Может читать все сообщения: " . ($bot['can_read_all_group_messages'] ? 'Да' : 'Нет') . "\n";
        echo "   Поддерживает inline: " . ($bot['supports_inline_queries'] ? 'Да' : 'Нет') . "\n";
    } else {
        echo "❌ Ошибка получения информации: " . ($response['description'] ?? 'Unknown error') . "\n";
    }
    
    return $response;
}

// Получение информации о webhook
function getWebhookInfo() {
    echo "📡 Проверка статуса webhook...\n";
    
    $response = telegramRequest('getWebhookInfo');
    
    if ($response['ok']) {
        $info = $response['result'];
        echo "✅ Информация о webhook:\n";
        echo "   URL: " . ($info['url'] ?: 'Не установлен') . "\n";
        echo "   Проверяет сертификат: " . ($info['has_custom_certificate'] ? 'Да' : 'Нет') . "\n";
        echo "   Ожидающих обновлений: " . $info['pending_update_count'] . "\n";
        echo "   IP адрес: " . ($info['ip_address'] ?? 'Не определен') . "\n";
        
        if (isset($info['last_error_date'])) {
            echo "   Последняя ошибка: " . date('Y-m-d H:i:s', $info['last_error_date']) . "\n";
            echo "   Сообщение об ошибке: " . $info['last_error_message'] . "\n";
        } else {
            echo "   Ошибок нет ✅\n";
        }
        
        if (isset($info['last_synchronization_error_date'])) {
            echo "   Ошибка синхронизации: " . date('Y-m-d H:i:s', $info['last_synchronization_error_date']) . "\n";
        }
    } else {
        echo "❌ Ошибка получения информации о webhook\n";
    }
    
    return $response;
}

// Отправка тестового сообщения
function sendTestMessage($chat_id) {
    echo "🧪 Отправка тестового сообщения в чат {$chat_id}...\n";
    
    if (!is_numeric($chat_id)) {
        echo "❌ Некорректный Chat ID\n";
        return false;
    }
    
    $test_text = "🧪 <b>Тестовое сообщение от бота!</b>\n\n";
    $test_text .= "📅 Время: " . date('Y-m-d H:i:s') . "\n";
    $test_text .= "🖥️ Отправлено из CLI\n";
    $test_text .= "✅ Бот работает корректно!";
    
    $buttons = [
        [
            ['text' => '✅ Получено!', 'callback_data' => 'test_received'],
            ['text' => '📊 Статус', 'callback_data' => 'test_status']
        ]
    ];
    
    $response = sendMessageWithButtons($chat_id, $test_text, $buttons);
    
    if ($response['ok']) {
        echo "✅ Тестовое сообщение отправлено!\n";
        echo "   Message ID: " . $response['result']['message_id'] . "\n";
        logMessage("Test message sent to chat: {$chat_id}", 'INFO');
    } else {
        echo "❌ Ошибка отправки: " . ($response['description'] ?? 'Unknown error') . "\n";
        logMessage("Failed to send test message to {$chat_id}: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
    }
    
    return $response;
}

// Получение обновлений (для тестирования без webhook)
function getUpdates($limit = 10) {
    echo "📥 Получение последних {$limit} обновлений...\n";
    
    $response = telegramRequest('getUpdates', [
        'limit' => $limit,
        'timeout' => 0
    ]);
    
    if ($response['ok']) {
        $updates = $response['result'];
        echo "✅ Получено " . count($updates) . " обновлений:\n\n";
        
        foreach ($updates as $update) {
            echo "📨 Update ID: " . $update['update_id'] . "\n";
            
            if (isset($update['message'])) {
                $msg = $update['message'];
                echo "   Тип: Сообщение\n";
                echo "   От: " . ($msg['from']['username'] ?? $msg['from']['first_name']) . " (ID: " . $msg['from']['id'] . ")\n";
                echo "   Чат: " . $msg['chat']['id'] . " (" . $msg['chat']['type'] . ")\n";
                echo "   Текст: " . ($msg['text'] ?? '[медиа]') . "\n";
                echo "   Время: " . date('Y-m-d H:i:s', $msg['date']) . "\n";
            } elseif (isset($update['callback_query'])) {
                $cb = $update['callback_query'];
                echo "   Тип: Callback query\n";
                echo "   От: " . ($cb['from']['username'] ?? $cb['from']['first_name']) . " (ID: " . $cb['from']['id'] . ")\n";
                echo "   Данные: " . $cb['data'] . "\n";
            }
            
            echo "\n";
        }
    } else {
        echo "❌ Ошибка получения обновлений: " . ($response['description'] ?? 'Unknown error') . "\n";
    }
    
    return $response;
}

// Проверка системы
function checkSystem() {
    echo "🔍 Проверка системы...\n\n";
    
    // Проверка PHP
    echo "🐘 PHP версия: " . PHP_VERSION . "\n";
    echo "   cURL: " . (extension_loaded('curl') ? '✅' : '❌') . "\n";
    echo "   JSON: " . (extension_loaded('json') ? '✅' : '❌') . "\n";
    echo "   OpenSSL: " . (extension_loaded('openssl') ? '✅' : '❌') . "\n\n";
    
    // Проверка файлов
    echo "📁 Файлы:\n";
    echo "   config.php: " . (file_exists('config.php') ? '✅' : '❌') . "\n";
    echo "   functions.php: " . (file_exists('functions.php') ? '✅' : '❌') . "\n";
    echo "   webhook.php: " . (file_exists('webhook.php') ? '✅'