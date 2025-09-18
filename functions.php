<?php
require_once 'config.php';

// Отправка HTTP запроса к Telegram API с обработкой ошибок
function telegramRequest($method, $parameters = []) {
    $url = TELEGRAM_API . $method;
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($parameters));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    
    $response = curl_exec($ch);
    $curl_error = curl_error($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($curl_error) {
        logMessage("CURL Error for {$method}: {$curl_error}", 'ERROR');
        return ['ok' => false, 'error' => $curl_error];
    }
    
    if ($http_code !== 200) {
        logMessage("HTTP Error for {$method}: Code {$http_code}", 'ERROR');
        return ['ok' => false, 'error' => "HTTP Error: {$http_code}"];
    }
    
    $decoded = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        logMessage("JSON Error for {$method}: " . json_last_error_msg(), 'ERROR');
        return ['ok' => false, 'error' => 'Invalid JSON response'];
    }
    
    // Логируем неуспешные ответы от Telegram
    if (!$decoded['ok']) {
        logMessage("Telegram API Error for {$method}: " . ($decoded['description'] ?? 'Unknown error'), 'WARNING');
    }
    
    return $decoded;
}

// Создание клавиатуры из массива кнопок с правильной структурой
function createInlineKeyboard($buttons) {
    $keyboard = [];
    
    foreach ($buttons as $row) {
        $keyboard_row = [];
        foreach ($row as $button) {
            $btn = ['text' => $button['text']];
            
            if (isset($button['url'])) {
                $btn['url'] = $button['url'];
            } elseif (isset($button['callback_data'])) {
                $btn['callback_data'] = $button['callback_data'];
            } else {
                // Fallback для старых структур с type/value
                if (isset($button['type']) && isset($button['value'])) {
                    if ($button['type'] === 'url') {
                        $btn['url'] = $button['value'];
                    } else {
                        $btn['callback_data'] = $button['value'];
                    }
                }
            }
            
            $keyboard_row[] = $btn;
        }
        if (!empty($keyboard_row)) {
            $keyboard[] = $keyboard_row;
        }
    }
    
    return $keyboard;
}

// Отправка сообщения с кнопками
function sendMessageWithButtons($chat_id, $text, $buttons = []) {
    $parameters = [
        'chat_id' => $chat_id,
        'text' => $text,
        'parse_mode' => 'HTML'
    ];
    
    if (!empty($buttons)) {
        $parameters['reply_markup'] = [
            'inline_keyboard' => createInlineKeyboard($buttons)
        ];
    }
    
    return telegramRequest('sendMessage', $parameters);
}

// Отправка фото с кнопками
function sendPhotoWithButtons($chat_id, $photo_url, $caption, $buttons = []) {
    if (empty($photo_url)) {
        return sendMessageWithButtons($chat_id, $caption, $buttons);
    }
    
    $parameters = [
        'chat_id' => $chat_id,
        'photo' => $photo_url,
        'caption' => $caption,
        'parse_mode' => 'HTML'
    ];
    
    if (!empty($buttons)) {
        $parameters['reply_markup'] = [
            'inline_keyboard' => createInlineKeyboard($buttons)
        ];
    }
    
    return telegramRequest('sendPhoto', $parameters);
}

// Отправка видео с кнопками
function sendVideoWithButtons($chat_id, $video_url, $caption, $buttons = []) {
    if (empty($video_url)) {
        return sendMessageWithButtons($chat_id, $caption, $buttons);
    }
    
    $parameters = [
        'chat_id' => $chat_id,
        'video' => $video_url,
        'caption' => $caption,
        'parse_mode' => 'HTML'
    ];
    
    if (!empty($buttons)) {
        $parameters['reply_markup'] = [
            'inline_keyboard' => createInlineKeyboard($buttons)
        ];
    }
    
    return telegramRequest('sendVideo', $parameters);
}

// Отправка анимации (GIF) с кнопками
function sendAnimationWithButtons($chat_id, $animation_url, $caption, $buttons = []) {
    if (empty($animation_url)) {
        return sendMessageWithButtons($chat_id, $caption, $buttons);
    }
    
    $parameters = [
        'chat_id' => $chat_id,
        'animation' => $animation_url,
        'caption' => $caption,
        'parse_mode' => 'HTML'
    ];
    
    if (!empty($buttons)) {
        $parameters['reply_markup'] = [
            'inline_keyboard' => createInlineKeyboard($buttons)
        ];
    }
    
    return telegramRequest('sendAnimation', $parameters);
}

// Обработка callback запросов
function answerCallbackQuery($callback_query_id, $text = '', $show_alert = false) {
    return telegramRequest('answerCallbackQuery', [
        'callback_query_id' => $callback_query_id,
        'text' => $text,
        'show_alert' => $show_alert
    ]);
}

// Редактирование сообщения
function editMessageText($chat_id, $message_id, $text, $buttons = []) {
    $parameters = [
        'chat_id' => $chat_id,
        'message_id' => $message_id,
        'text' => $text,
        'parse_mode' => 'HTML'
    ];
    
    if (!empty($buttons)) {
        $parameters['reply_markup'] = [
            'inline_keyboard' => createInlineKeyboard($buttons)
        ];
    }
    
    return telegramRequest('editMessageText', $parameters);
}

// Функция для закрепления сообщения
function pinMessage($chat_id, $message_id, $disable_notification = true) {
    return telegramRequest('pinChatMessage', [
        'chat_id' => $chat_id,
        'message_id' => $message_id,
        'disable_notification' => $disable_notification
    ]);
}

// Удаление сообщения с обработкой ошибок
function deleteMessage($chat_id, $message_id) {
    $result = telegramRequest('deleteMessage', [
        'chat_id' => $chat_id,
        'message_id' => $message_id
    ]);
    
    // Логируем только серьезные ошибки, не права доступа
    if (!$result['ok'] && !strpos($result['description'] ?? '', 'not enough rights')) {
        logMessage("Failed to delete message {$message_id} in chat {$chat_id}: " . 
                  ($result['description'] ?? 'Unknown error'), 'WARNING');
    }
    
    return $result;
}

// Проверка прав администратора с кешированием
$admin_cache = [];
$admin_cache_ttl = [];

function isAdmin($chat_id, $user_id) {
    global $admin_cache, $admin_cache_ttl;
    
    $cache_key = "{$chat_id}:{$user_id}";
    $current_time = time();
    
    // Проверяем кеш (действителен 5 минут)
    if (isset($admin_cache[$cache_key]) && 
        isset($admin_cache_ttl[$cache_key]) && 
        $admin_cache_ttl[$cache_key] > $current_time) {
        return $admin_cache[$cache_key];
    }
    
    $response = telegramRequest('getChatMember', [
        'chat_id' => $chat_id,
        'user_id' => $user_id
    ]);
    
    $is_admin = false;
    if ($response['ok']) {
        $status = $response['result']['status'];
        $is_admin = in_array($status, ['creator', 'administrator']);
    }
    
    // Кешируем результат на 5 минут
    $admin_cache[$cache_key] = $is_admin;
    $admin_cache_ttl[$cache_key] = $current_time + 300;
    
    return $is_admin;
}

// Валидация webhook запроса
function validateWebhookRequest() {
    $secret_token = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    
    if (empty($secret_token)) {
        return false;
    }
    
    return hash_equals(WEBHOOK_SECRET, $secret_token);
}

// Безопасная валидация файла
function validateUploadedFile($file) {
    $errors = [];
    
    // Проверка ошибок загрузки
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Ошибка загрузки файла (код: ' . $file['error'] . ')';
        return $errors;
    }
    
    // Проверка размера
    if ($file['size'] > MAX_FILE_SIZE) {
        $errors[] = 'Файл слишком большой (максимум ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB)';
    }
    
    // Проверка MIME типа
    if (!in_array($file['type'], ALLOWED_MIME_TYPES)) {
        $errors[] = 'Неподдерживаемый тип файла: ' . $file['type'];
    }
    
    // Проверка расширения файла
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ALLOWED_EXTENSIONS)) {
        $errors[] = 'Недопустимое расширение файла: ' . $extension;
    }
    
    // Дополнительная проверка для изображений
    if (strpos($file['type'], 'image/') === 0) {
        $image_info = getimagesize($file['tmp_name']);
        if (!$image_info) {
            $errors[] = 'Поврежденный файл изображения';
        }
    }
    
    return $errors;
}

// Генерация безопасного имени файла
function generateSecureFilename($original_filename) {
    $extension = strtolower(pathinfo($original_filename, PATHINFO_EXTENSION));
    $safe_name = 'media_' . bin2hex(random_bytes(8)) . '_' . time();
    return $safe_name . '.' . $extension;
}

// Загрузка шаблонов с валидацией
function loadTemplates() {
    if (!file_exists(TEMPLATES_FILE)) {
        return createDefaultTemplates();
    }
    
    $content = file_get_contents(TEMPLATES_FILE);
    if ($content === false) {
        logMessage('Failed to read templates file', 'ERROR');
        return [];
    }
    
    $templates = json_decode($content, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        logMessage('Invalid JSON in templates file: ' . json_last_error_msg(), 'ERROR');
        return createDefaultTemplates();
    }
    
    return $templates;
}

// Сохранение шаблонов
function saveTemplates($templates) {
    $json = json_encode($templates, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        logMessage('Failed to encode templates to JSON', 'ERROR');
        return false;
    }
    
    $result = file_put_contents(TEMPLATES_FILE, $json, LOCK_EX);
    if ($result === false) {
        logMessage('Failed to save templates file', 'ERROR');
        return false;
    }
    
    return true;
}

// Создание шаблонов по умолчанию с исправленной структурой
function createDefaultTemplates() {
    $default_templates = [
        'main_menu' => [
            'name' => 'Главное меню',
            'type' => 'text',
            'text' => '🖖 <b>Добро пожаловать в наше турагентство!</b>' . "\n\n" . 'Выберите интересующий вас вариант:',
            'media_url' => '',
            'buttons' => [
                [
                    ['text' => '📱 СВЯЗАТЬСЯ С МЕНЕДЖЕРОМ', 'url' => 'https://t.me/VipTravelAgent_bot']
                ],
                [
                    ['text' => '👑 ПОДОБРАТЬ ТУР', 'callback_data' => 'select_tour']
                ],
                [
                    ['text' => '✨ БОЛЬШЕ ТУРОВ НА САЙТЕ', 'url' => 'https://fta.travel']
                ]
            ]
        ],
        'hot_offers' => [
            'name' => 'Горящие предложения',
            'type' => 'photo',
            'text' => '🔥 <b>ГОРЯЩИЕ ТУРЫ!</b>' . "\n\n" . 
                     '🇹🇷 Турция от 35,000₽' . "\n" . 
                     '🇪🇬 Египет от 28,000₽' . "\n" . 
                     '🇬🇷 Греция от 42,000₽' . "\n\n" . 
                     '⚡ Количество мест ограничено!',
            'media_url' => 'https://images.unsplash.com/photo-1488646953014-85cb44e25828?w=800&q=80',
            'buttons' => [
                [
                    ['text' => '🇹🇷 ТУРЦИЯ', 'callback_data' => 'turkey'],
                    ['text' => '🇪🇬 ЕГИПЕТ', 'callback_data' => 'egypt']
                ],
                [
                    ['text' => '📞 ЗАБРОНИРОВАТЬ', 'url' => 'https://t.me/VipTravelAgent_bot']
                ]
            ]
        ]
    ];
    
    if (saveTemplates($default_templates)) {
        logMessage('Created default templates', 'INFO');
        return $default_templates;
    }
    
    return [];
}
?>