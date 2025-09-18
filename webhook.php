<?php
require_once 'functions.php';

// Установка заголовков для безопасности
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

// Проверка метода запроса
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

// Валидация webhook запроса
if (!validateWebhookRequest()) {
    logMessage('Invalid webhook request from IP: ' . ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR']), 'WARNING');
    http_response_code(403);
    exit('Forbidden');
}

// Получение и валидация данных
$input = file_get_contents('php://input');
if (empty($input)) {
    http_response_code(400);
    exit('Empty request');
}

$update = json_decode($input, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    logMessage('Invalid JSON in webhook: ' . json_last_error_msg(), 'ERROR');
    http_response_code(400);
    exit('Invalid JSON');
}

// Логирование входящего запроса
logMessage('Webhook received: ' . substr($input, 0, 1000), 'DEBUG');

// Загрузка шаблонов
$templates = loadTemplates();

// Функция отправки шаблона
function sendTemplateToGroup($chat_id, $template) {
    if (empty($template) || !isset($template['type'])) {
        return ['ok' => false, 'description' => 'Invalid template'];
    }
    
    switch ($template['type']) {
        case 'photo':
            if (!empty($template['media_url'])) {
                return sendPhotoWithButtons($chat_id, $template['media_url'], $template['text'], $template['buttons']);
            }
            break;
            
        case 'video':
            if (!empty($template['media_url'])) {
                return sendVideoWithButtons($chat_id, $template['media_url'], $template['text'], $template['buttons']);
            }
            break;
            
        case 'animation':
            if (!empty($template['media_url'])) {
                return sendAnimationWithButtons($chat_id, $template['media_url'], $template['text'], $template['buttons']);
            }
            break;
    }
    
    // Fallback - отправляем как текстовое сообщение
    return sendMessageWithButtons($chat_id, $template['text'], $template['buttons']);
}

// Обработка сообщений
if (isset($update['message'])) {
    $message = $update['message'];
    $chat_id = $message['chat']['id'];
    $text = $message['text'] ?? '';
    $message_id = $message['message_id'];
    $chat_type = $message['chat']['type'];
    $user_id = $message['from']['id'];
    $username = $message['from']['username'] ?? '';
    
    // Логирование сообщения
    logMessage("Message from user {$user_id} (@{$username}) in chat {$chat_id}: {$text}", 'INFO');
    
    // Обработка команд в группах/супергруппах
    if ($chat_type === 'group' || $chat_type === 'supergroup') {
        
        // Команда для отправки шаблона (только для админов)
        if (preg_match('/^\/template\s+(\w+)$/', $text, $matches)) {
            $is_admin = isAdmin($chat_id, $user_id);
            
            if (!$is_admin) {
                logMessage("Non-admin user {$user_id} tried to use /template command in chat {$chat_id}", 'WARNING');
                return;
            }
            
            // Удаляем команду администратора
            deleteMessage($chat_id, $message_id);
            
            $template_id = $matches[1];
            
            if (isset($templates[$template_id])) {
                $template = $templates[$template_id];
                $result = sendTemplateToGroup($chat_id, $template);
                
                if ($result['ok']) {
                    logMessage("Template '{$template_id}' sent successfully to chat {$chat_id} by admin {$user_id}", 'INFO');
                } else {
                    logMessage("Failed to send template '{$template_id}' to chat {$chat_id}: " . ($result['description'] ?? 'Unknown error'), 'ERROR');
                }
            } else {
                // Отправляем список доступных шаблонов
                $template_list = "❌ Шаблон '{$template_id}' не найден!\n\n📋 <b>Доступные шаблоны:</b>\n";
                
                foreach ($templates as $id => $tmpl) {
                    $type_emojis = [
                        'text' => '💬', 
                        'photo' => '📷', 
                        'video' => '🎥', 
                        'animation' => '🎞️'
                    ];
                    $emoji = $type_emojis[$tmpl['type']] ?? '💬';
                    $template_list .= "{$emoji} <code>/template {$id}</code> - {$tmpl['name']}\n";
                }
                
                sendMessageWithButtons($chat_id, $template_list, []);
                logMessage("Template list sent to chat {$chat_id} (invalid template: {$template_id})", 'INFO');
            }
        }
        
        // Список всех шаблонов (только для админов)
        elseif ($text === '/templates') {
            $is_admin = isAdmin($chat_id, $user_id);
            
            if (!$is_admin) {
                return;
            }
            
            deleteMessage($chat_id, $message_id);
            
            if (empty($templates)) {
                sendMessageWithButtons($chat_id, "📋 <b>Шаблоны не найдены</b>\n\nОбратитесь к администратору для настройки шаблонов.", []);
                return;
            }
            
            $template_list = "📋 <b>Доступные медиашаблоны:</b>\n\n";
            
            foreach ($templates as $id => $template) {
                $type_emojis = [
                    'text' => '💬', 
                    'photo' => '📷', 
                    'video' => '🎥', 
                    'animation' => '🎞️'
                ];
                $emoji = $type_emojis[$template['type']] ?? '💬';
                $template_list .= "{$emoji} <code>/template {$id}</code> - {$template['name']}\n";
            }
            
            $template_list .= "\n💡 Используйте <code>/template [id]</code> для отправки";
            
            sendMessageWithButtons($chat_id, $template_list, []);
            logMessage("Templates list sent to chat {$chat_id} by admin {$user_id}", 'INFO');
        }
        
        // Помощь по командам (только для админов)
        elseif ($text === '/help' && isAdmin($chat_id, $user_id)) {
            deleteMessage($chat_id, $message_id);
            
            $help_text = "🤖 <b>Команды бота (только для администраторов):</b>\n\n";
            $help_text .= "📋 <code>/templates</code> - показать все доступные шаблоны\n";
            $help_text .= "📤 <code>/template [id]</code> - отправить конкретный шаблон\n";
            $help_text .= "❓ <code>/help</code> - показать эту справку\n\n";
            $help_text .= "💡 <b>Примеры:</b>\n";
            $help_text .= "<code>/template main_menu</code>\n";
            $help_text .= "<code>/template hot_offers</code>";
            
            sendMessageWithButtons($chat_id, $help_text, []);
        }
    }
    
    // Обработка личных сообщений боту
    elseif ($chat_type === 'private') {
        if ($text === '/start') {
            if (isset($templates['main_menu'])) {
                sendTemplateToGroup($chat_id, $templates['main_menu']);
            } else {
                $welcome_text = "🖖 <b>Добро пожаловать!</b>\n\n";
                $welcome_text .= "Это бот турагентства AnexTour.\n";
                $welcome_text .= "Добавьте меня в группу и используйте команды для отправки шаблонов.";
                
                sendMessageWithButtons($chat_id, $welcome_text, [
                    [['text' => '📱 Связаться с менеджером', 'url' => 'https://t.me/VipTravelAgent_bot']],
                    [['text' => '🌐 Наш сайт', 'url' => 'https://fta.travel']]
                ]);
            }
            
            logMessage("User {$user_id} started bot conversation", 'INFO');
        }
        
        elseif ($text === '/help') {
            $help_text = "ℹ️ <b>Информация о боте</b>\n\n";
            $help_text .= "Этот бот предназначен для отправки красивых шаблонов сообщений в группы.\n\n";
            $help_text .= "🔧 <b>Для администраторов групп:</b>\n";
            $help_text .= "• Добавьте бота в вашу группу\n";
            $help_text .= "• Дайте права администратора\n";
            $help_text .= "• Используйте команды /templates и /template [id]\n\n";
            $help_text .= "📞 <b>Поддержка:</b> @VipTravelAgent_bot";
            
            sendMessageWithButtons($chat_id, $help_text, []);
        }
        
        else {
            // Неизвестная команда в личке
            $unknown_text = "🤔 Не понимаю эту команду.\n\n";
            $unknown_text .= "Доступные команды:\n";
            $unknown_text .= "• /start - главное меню\n";
            $unknown_text .= "• /help - справка";
            
            sendMessageWithButtons($chat_id, $unknown_text, []);
        }
    }
}

// Обработка callback запросов
elseif (isset($update['callback_query'])) {
    $callback_query = $update['callback_query'];
    $callback_data = $callback_query['data'];
    $callback_id = $callback_query['id'];
    $user_id = $callback_query['from']['id'];
    $chat_id = $callback_query['message']['chat']['id'];
    $message_id = $callback_query['message']['message_id'];
    
    logMessage("Callback query from user {$user_id}: {$callback_data}", 'INFO');
    
    // Обработка различных callback действий
    switch ($callback_data) {
        case 'select_tour':
            answerCallbackQuery($callback_id, '🔍 Подбор тура... Свяжитесь с менеджером!');
            break;
            
        case 'turkey':
        case 'egypt':
        case 'turkey_beach':
        case 'maldives':
        case 'thailand':
        case 'cyprus':
            $country_names = [
                'turkey' => 'Турция',
                'egypt' => 'Египет',
                'turkey_beach' => 'Турция (пляжный отдых)',
                'maldives' => 'Мальдивы',
                'thailand' => 'Таиланд',
                'cyprus' => 'Кипр'
            ];
            $country = $country_names[$callback_data] ?? $callback_data;
            answerCallbackQuery($callback_id, "🌍 {$country} - отличный выбор! Свяжитесь с менеджером для деталей.");
            break;
            
        case 'austria_ski':
        case 'swiss_ski':
        case 'france_ski':
        case 'italy_ski':
            $ski_countries = [
                'austria_ski' => 'Австрия',
                'swiss_ski' => 'Швейцария',
                'france_ski' => 'Франция',
                'italy_ski' => 'Италия'
            ];
            $country = $ski_countries[$callback_data] ?? $callback_data;
            answerCallbackQuery($callback_id, "⛷️ Горнолыжные курорты {$country} ждут вас!");
            break;
            
        case 'ski_dates':
            answerCallbackQuery($callback_id, "📅 Сезон: декабрь-март. Обратитесь к менеджеру за точными датами!");
            break;
            
        default:
            answerCallbackQuery($callback_id, '⚠️ Функция временно недоступна');
            logMessage("Unknown callback data: {$callback_data}", 'WARNING');
    }
}

// Обработка других типов обновлений (при необходимости)
elseif (isset($update['channel_post'])) {
    // Обработка постов в каналах
    logMessage('Channel post received: ' . json_encode($update['channel_post']), 'DEBUG');
}

// Возвращаем успешный ответ Telegram
http_response_code(200);
echo "OK";
?>