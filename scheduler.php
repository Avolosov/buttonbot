<?php
require_once 'functions.php';
require_once 'database.php';

// Основная функция обработки отложенных постов
function processScheduledPosts() {
    echo "🕒 Запуск планировщика постов: " . date('Y-m-d H:i:s') . "\n";
    
    $pending_posts = getPendingPosts(100);
    $processed = 0;
    $sent = 0;
    $failed = 0;
    
    if (empty($pending_posts)) {
        echo "ℹ️ Нет постов к отправке\n";
        return ['processed' => 0, 'sent' => 0, 'failed' => 0];
    }
    
    echo "📋 Найдено постов к обработке: " . count($pending_posts) . "\n\n";
    
    foreach ($pending_posts as $post) {
        $processed++;
        echo "📤 Обработка поста #{$post['id']}: {$post['title']}\n";
        echo "   Чат: {$post['chat_id']}\n";
        echo "   Запланировано на: {$post['scheduled_at']}\n";
        
        try {
            $template_data = json_decode($post['template_data'], true);
            
            if (!$template_data) {
                throw new Exception("Некорректные данные шаблона");
            }
            
            $result = sendTemplatePost($post['chat_id'], $template_data);
            
            if ($result && $result['ok']) {
                updatePostStatus($post['id'], 'sent');
                $sent++;
                echo "   ✅ Отправлено успешно (Message ID: {$result['result']['message_id']})\n";
                
                // Обновляем время последнего поста в чате
                updateChatLastPost($post['chat_id']);
                
                // Создаем повторяющийся пост если нужно
                if ($post['repeat_type'] !== 'none') {
                    createRepeatPost($post);
                }
                
            } else {
                $error = $result['description'] ?? 'Неизвестная ошибка';
                updatePostStatus($post['id'], 'failed', $error);
                $failed++;
                echo "   ❌ Ошибка отправки: {$error}\n";
            }
            
        } catch (Exception $e) {
            $error = $e->getMessage();
            updatePostStatus($post['id'], 'failed', $error);
            $failed++;
            echo "   ❌ Исключение: {$error}\n";
        }
        
        echo "\n";
        
        // Небольшая пауза между отправками
        usleep(500000); // 0.5 секунды
    }
    
    $result = [
        'processed' => $processed,
        'sent' => $sent,
        'failed' => $failed
    ];
    
    echo "📊 Итоги обработки:\n";
    echo "   Обработано: {$processed}\n";
    echo "   Отправлено: {$sent}\n";
    echo "   Ошибок: {$failed}\n";
    
    logMessage("Scheduler processed {$processed} posts: {$sent} sent, {$failed} failed", 'INFO');
    
    return $result;
}

// Отправка поста по данным шаблона
function sendTemplatePost($chat_id, $template_data) {
    switch ($template_data['type']) {
        case 'photo':
            if (!empty($template_data['media_url'])) {
                return sendPhotoWithButtons(
                    $chat_id, 
                    $template_data['media_url'], 
                    $template_data['text'], 
                    $template_data['buttons']
                );
            }
            break;
            
        case 'video':
            if (!empty($template_data['media_url'])) {
                return sendVideoWithButtons(
                    $chat_id, 
                    $template_data['media_url'], 
                    $template_data['text'], 
                    $template_data['buttons']
                );
            }
            break;
            
        case 'animation':
            if (!empty($template_data['media_url'])) {
                return sendAnimationWithButtons(
                    $chat_id, 
                    $template_data['media_url'], 
                    $template_data['text'], 
                    $template_data['buttons']
                );
            }
            break;
    }
    
    // Fallback - отправляем как текст
    return sendMessageWithButtons($chat_id, $template_data['text'], $template_data['buttons']);
}

// Обновление времени последнего поста в чате
function updateChatLastPost($chat_id) {
    $pdo = getDatabase();
    if (!$pdo) {
        return false;
    }
    
    try {
        $stmt = $pdo->prepare("UPDATE chats SET last_post_at = NOW() WHERE chat_id = ?");
        return $stmt->execute([$chat_id]);
    } catch (PDOException $e) {
        logMessage("Failed to update chat last post time: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Создание повторяющегося поста
function createRepeatPost($original_post) {
    if ($original_post['repeat_type'] === 'none') {
        return false;
    }
    
    $next_date = calculateNextRepeatDate($original_post['scheduled_at'], $original_post['repeat_type']);
    
    // Проверяем, не превышает ли дата окончания повторений
    if ($original_post['repeat_until'] && $next_date > $original_post['repeat_until']) {
        logMessage("Repeat post skipped - beyond repeat_until date: {$original_post['repeat_until']}", 'INFO');
        return false;
    }
    
    $new_post_id = schedulePost(
        $original_post['title'],
        $original_post['template_id'],
        $original_post['chat_id'],
        json_decode($original_post['template_data'], true),
        $next_date,
        $original_post['repeat_type'],
        $original_post['repeat_until']
    );
    
    if ($new_post_id) {
        logMessage("Created repeat post #{$new_post_id} for {$next_date}", 'INFO');
    }
    
    return $new_post_id;
}

// Вычисление следующей даты повторения
function calculateNextRepeatDate($current_date, $repeat_type) {
    $date = new DateTime($current_date);
    
    switch ($repeat_type) {
        case 'daily':
            $date->add(new DateInterval('P1D'));
            break;
        case 'weekly':
            $date->add(new DateInterval('P7D'));
            break;
        case 'monthly':
            $date->add(new DateInterval('P1M'));
            break;
        default:
            return $current_date;
    }
    
    return $date->format('Y-m-d H:i:s');
}

// Очистка старых постов
function cleanupOldPosts($days_old = 30) {
    echo "🧹 Очистка старых постов (старше {$days_old} дней)...\n";
    
    $pdo = getDatabase();
    if (!$pdo) {
        return false;
    }
    
    try {
        // Удаляем отправленные и отмененные посты старше указанного периода
        $sql = "DELETE FROM scheduled_posts 
                WHERE status IN ('sent', 'cancelled') 
                AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$days_old]);
        
        $deleted = $stmt->rowCount();
        echo "🗑️ Удалено старых постов: {$deleted}\n";
        
        logMessage("Cleaned up {$deleted} old posts older than {$days_old} days", 'INFO');
        
        return $deleted;
    } catch (PDOException $e) {
        logMessage("Failed to cleanup old posts: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Получение статистики работы планировщика
function getSchedulerStats() {
    $pdo = getDatabase();
    if (!$pdo) {
        return [];
    }
    
    try {
        $stats = [];
        
        // Общая статистика
        $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
                FROM scheduled_posts";
        
        $stmt = $pdo->query($sql);
        $stats['totals'] = $stmt->fetch();
        
        // Статистика за сегодня
        $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
                FROM scheduled_posts 
                WHERE DATE(sent_at) = CURDATE() OR DATE(updated_at) = CURDATE()";
        
        $stmt = $pdo->query($sql);
        $stats['today'] = $stmt->fetch();
        
        // Ближайшие посты
        $sql = "SELECT * FROM scheduled_posts 
                WHERE status = 'pending' AND scheduled_at > NOW() 
                ORDER BY scheduled_at ASC 
                LIMIT 5";
        
        $stmt = $pdo->query($sql);
        $stats['upcoming'] = $stmt->fetchAll();
        
        return $stats;
    } catch (PDOException $e) {
        logMessage("Failed to get scheduler stats: " . $e->getMessage(), 'ERROR');
        return [];
    }
}

// Проверка и автоматическое создание недостающих таблиц
function ensureDatabaseReady() {
    return initializeDatabase();
}

// CLI интерфейс
if (php_sapi_name() === 'cli') {
    echo "📅 Планировщик постов Telegram Bot\n";
    echo "Время: " . date('Y-m-d H:i:s') . "\n";
    echo str_repeat("=", 50) . "\n\n";
    
    $command = $argv[1] ?? 'run';
    
    switch ($command) {
        case 'run':
            // Убеждаемся что БД готова
            if (!ensureDatabaseReady()) {
                echo "❌ Ошибка инициализации базы данных\n";
                exit(1);
            }
            
            processScheduledPosts();
            break;
            
        case 'cleanup':
            $days = isset($argv[2]) ? (int)$argv[2] : 30;
            cleanupOldPosts($days);
            break;
            
        case 'stats':
            if (!ensureDatabaseReady()) {
                echo "❌ Ошибка подключения к базе данных\n";
                exit(1);
            }
            
            $stats = getSchedulerStats();
            
            echo "📊 Статистика планировщика:\n\n";
            
            if (isset($stats['totals'])) {
                echo "Общая статистика:\n";
                echo "  Всего постов: {$stats['totals']['total']}\n";
                echo "  Ожидают: {$stats['totals']['pending']}\n";
                echo "  Отправлено: {$stats['totals']['sent']}\n";
                echo "  Ошибок: {$stats['totals']['failed']}\n";
                echo "  Отменено: {$stats['totals']['cancelled']}\n\n";
            }
            
            if (isset($stats['today'])) {
                echo "За сегодня:\n";
                echo "  Обработано: {$stats['today']['total']}\n";
                echo "  Отправлено: {$stats['today']['sent']}\n";
                echo "  Ошибок: {$stats['today']['failed']}\n\n";
            }
            
            if (!empty($stats['upcoming'])) {
                echo "Ближайшие посты:\n";
                foreach ($stats['upcoming'] as $post) {
                    echo "  • {$post['scheduled_at']}: {$post['title']}\n";
                }
            } else {
                echo "Нет запланированных постов\n";
            }
            break;
            
        case 'init':
            echo "🔧 Инициализация базы данных...\n";
            if (initializeDatabase()) {
                echo "✅ База данных инициализирована успешно\n";
            } else {
                echo "❌ Ошибка инициализации базы данных\n";
                exit(1);
            }
            break;
            
        case 'help':
            echo "Доступные команды:\n";
            echo "  run        - запустить обработку отложенных постов\n";
            echo "  cleanup [days] - очистить старые посты (по умолчанию 30 дней)\n";
            echo "  stats      - показать статистику\n";
            echo "  init       - инициализировать базу данных\n";
            echo "  help       - эта справка\n\n";
            echo "Примеры:\n";
            echo "  php scheduler.php run\n";
            echo "  php scheduler.php cleanup 60\n";
            echo "  php scheduler.php stats\n";
            break;
            
        default:
            echo "❌ Неизвестная команда: {$command}\n";
            echo "Используйте 'php scheduler.php help' для справки\n";
            exit(1);
    }
    
    echo "\n" . str_repeat("=", 50) . "\n";
    echo "✅ Выполнение завершено\n";
} else {
    // Если запущен через веб
    http_response_code(403);
    die('Доступ запрещен. Используйте командную строку.');
}
?>