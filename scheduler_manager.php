<?php
require_once 'functions.php';
require_once 'database.php';

// Проверка авторизации
session_start([
    'cookie_httponly' => true,
    'cookie_secure' => !empty($_SERVER['HTTPS']),
    'cookie_samesite' => 'Strict'
]);

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Проверка CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        http_response_code(403);
        die('CSRF token mismatch');
    }
}

// Аутентификация (упрощенная для демо)
if (!isset($_SESSION['admin']) || !$_SESSION['admin']) {
    if (isset($_POST['login'])) {
        if (hash_equals(ADMIN_PASSWORD, $_POST['password'] ?? '')) {
            $_SESSION['admin'] = true;
            $_SESSION['admin_time'] = time();
        } else {
            $error = "Неверный пароль!";
        }
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: scheduler_manager.php');
    exit;
}

$message = '';

if (isset($_SESSION['admin']) && $_SESSION['admin']) {
    // Инициализация БД
    if (!initializeDatabase()) {
        $message = "Ошибка подключения к базе данных";
    }
    
    // Обработка действий
    if (isset($_POST['schedule_post'])) {
        $title = trim($_POST['title']);
        $template_id = $_POST['template_id'];
        $chat_id = trim($_POST['chat_id']);
        $scheduled_date = $_POST['scheduled_date'];
        $scheduled_time = $_POST['scheduled_time'];
        $repeat_type = $_POST['repeat_type'] ?? 'none';
        $repeat_until = !empty($_POST['repeat_until']) ? $_POST['repeat_until'] : null;
        
        $scheduled_at = $scheduled_date . ' ' . $scheduled_time . ':00';
        
        // Загружаем шаблон
        $templates = loadTemplates();
        if (!isset($templates[$template_id])) {
            $message = "Шаблон не найден";
        } else {
            $template_data = $templates[$template_id];
            
            $post_id = schedulePost($title, $template_id, $chat_id, $template_data, $scheduled_at, $repeat_type, $repeat_until);
            
            if ($post_id) {
                $message = "✅ Пост запланирован успешно (ID: {$post_id})";
                
                // Добавляем чат в базу если его там нет
                upsertChat($chat_id, 'Чат ' . $chat_id, 'group');
            } else {
                $message = "❌ Ошибка планирования поста";
            }
        }
    }
    
    // Отмена поста
    if (isset($_POST['cancel_post'])) {
        $post_id = (int)$_POST['post_id'];
        if (cancelScheduledPost($post_id)) {
            $message = "✅ Пост отменен";
        } else {
            $message = "❌ Ошибка отмены поста";
        }
    }
    
    // Удаление поста
    if (isset($_POST['delete_post'])) {
        $post_id = (int)$_POST['post_id'];
        if (deleteScheduledPost($post_id)) {
            $message = "✅ Пост удален";
        } else {
            $message = "❌ Ошибка удаления поста";
        }
    }
    
    // Принудительная отправка поста
    if (isset($_POST['send_now'])) {
        $post_id = (int)$_POST['post_id'];
        
        // Получаем данные поста
        $posts = getAllScheduledPosts();
        $target_post = null;
        foreach ($posts as $post) {
            if ($post['id'] == $post_id && $post['status'] == 'pending') {
                $target_post = $post;
                break;
            }
        }
        
        if ($target_post) {
            $template_data = json_decode($target_post['template_data'], true);
            
            switch ($template_data['type']) {
                case 'photo':
                    if (!empty($template_data['media_url'])) {
                        $result = sendPhotoWithButtons($target_post['chat_id'], $template_data['media_url'], $template_data['text'], $template_data['buttons']);
                    } else {
                        $result = sendMessageWithButtons($target_post['chat_id'], $template_data['text'], $template_data['buttons']);
                    }
                    break;
                case 'video':
                    if (!empty($template_data['media_url'])) {
                        $result = sendVideoWithButtons($target_post['chat_id'], $template_data['media_url'], $template_data['text'], $template_data['buttons']);
                    } else {
                        $result = sendMessageWithButtons($target_post['chat_id'], $template_data['text'], $template_data['buttons']);
                    }
                    break;
                default:
                    $result = sendMessageWithButtons($target_post['chat_id'], $template_data['text'], $template_data['buttons']);
            }
            
            if ($result && $result['ok']) {
                updatePostStatus($post_id, 'sent');
                $message = "✅ Пост отправлен немедленно";
            } else {
                updatePostStatus($post_id, 'failed', $result['description'] ?? 'Unknown error');
                $message = "❌ Ошибка отправки: " . ($result['description'] ?? 'Unknown error');
            }
        } else {
            $message = "❌ Пост не найден или уже обработан";
        }
    }
    
    // Получаем данные для отображения
    $templates = loadTemplates();
    $scheduled_posts = getAllScheduledPosts(50);
    $chats = getActiveChats();
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Планировщик постов</title>
    <meta name="robots" content="noindex, nofollow">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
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
            position: relative;
        }
        
        .logout {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255,255,255,0.2);
            color: white;
            padding: 8px 16px;
            text-decoration: none;
            border-radius: 20px;
            font-size: 12px;
        }
        
        .main-content {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 0;
            min-height: 80vh;
        }
        
        .sidebar {
            background: #f8f9fa;
            padding: 20px;
            border-right: 1px solid #dee2e6;
        }
        
        .content-area {
            padding: 20px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
        }
        
        input, textarea, select {
            width: 100%;
            padding: 10px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        
        input:focus, textarea:focus, select:focus {
            outline: none;
            border-color: #2196F3;
        }
        
        .btn {
            background: linear-gradient(135deg, #2196F3, #21CBF3);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
            margin: 5px;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn:hover {
            transform: translateY(-2px);
        }
        
        .btn-small {
            padding: 5px 10px;
            font-size: 12px;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #4CAF50, #45a049);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #f44336, #e91e63);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #ff9800, #f57c00);
        }
        
        .alert {
            padding: 15px;
            margin: 20px 0;
            border-radius: 8px;
            font-weight: 500;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .posts-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        
        .posts-table th,
        .posts-table td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        .posts-table th {
            background: #f8f9fa;
            font-weight: 600;
        }
        
        .status-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-sent {
            background: #d4edda;
            color: #155724;
        }
        
        .status-failed {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-cancelled {
            background: #e2e3e5;
            color: #383d41;
        }
        
        .datetime-inputs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .repeat-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
        }
        
        .login-form {
            max-width: 300px;
            margin: 50px auto;
            text-align: center;
            padding: 20px;
        }
        
        .section-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin: 20px 0 10px 0;
            padding-bottom: 10px;
            border-bottom: 2px solid #2196F3;
        }
        
        .post-preview {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-left: 4px solid #2196F3;
            font-size: 12px;
        }
        
        .actions-column {
            white-space: nowrap;
        }
        
        .chat-info {
            background: #e3f2fd;
            padding: 10px;
            border-radius: 5px;
            margin: 10px 0;
            font-size: 12px;
        }
        
        @media (max-width: 768px) {
            .main-content {
                grid-template-columns: 1fr;
            }
            
            .datetime-inputs {
                grid-template-columns: 1fr;
            }
            
            .posts-table {
                font-size: 12px;
            }
            
            .posts-table th,
            .posts-table td {
                padding: 5px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📅 Планировщик постов</h1>
            <div style="font-size: 14px; margin-top: 5px;">Управление отложенными публикациями</div>
            <?php if (isset($_SESSION['admin'])): ?>
                <a href="?logout=1" class="logout">Выйти</a>
            <?php endif; ?>
        </div>
        
        <?php if (!isset($_SESSION['admin']) || !$_SESSION['admin']): ?>
            <!-- Форма входа -->
            <div class="login-form">
                <h2>🔐 Авторизация</h2>
                <br>
                <?php if (isset($error)): ?>
                    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div class="form-group">
                        <label>Пароль администратора:</label>
                        <input type="password" name="password" required>
                    </div>
                    <button type="submit" name="login" class="btn">Войти</button>
                </form>
            </div>
            
        <?php else: ?>
            <!-- Интерфейс планировщика -->
            
            <?php if ($message): ?>
                <div style="padding: 20px;">
                    <div class="alert <?= strpos($message, '✅') !== false ? 'alert-success' : 'alert-error' ?>">
                        <?= htmlspecialchars($message) ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="main-content">
                <!-- Форма создания поста -->
                <div class="sidebar">
                    <h3 class="section-title">➕ Запланировать пост</h3>
                    
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        
                        <div class="form-group">
                            <label>Название:</label>
                            <input type="text" name="title" required placeholder="Например: Утренний пост о турах">
                        </div>
                        
                        <div class="form-group">
                            <label>Шаблон:</label>
                            <select name="template_id" required>
                                <option value="">Выберите шаблон</option>
                                <?php foreach ($templates as $id => $template): ?>
                                    <option value="<?= htmlspecialchars($id) ?>">
                                        <?= htmlspecialchars($template['name']) ?> (<?= htmlspecialchars($template['type']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Chat ID:</label>
                            <input type="text" name="chat_id" required placeholder="-1001234567890">
                            <small>Для групп начинается с -100</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Дата и время:</label>
                            <div class="datetime-inputs">
                                <input type="date" name="scheduled_date" required 
                                       min="<?= date('Y-m-d') ?>">
                                <input type="time" name="scheduled_time" required>
                            </div>
                        </div>
                        
                        <div class="repeat-section">
                            <h4>🔄 Повторение</h4>
                            
                            <div class="form-group">
                                <label>Тип повторения:</label>
                                <select name="repeat_type" onchange="toggleRepeatUntil(this.value)">
                                    <option value="none">Без повторения</option>
                                    <option value="daily">Ежедневно</option>
                                    <option value="weekly">Еженедельно</option>
                                    <option value="monthly">Ежемесячно</option>
                                </select>
                            </div>
                            
                            <div class="form-group" id="repeatUntilGroup" style="display: none;">
                                <label>Повторять до:</label>
                                <input type="date" name="repeat_until">
                            </div>
                        </div>
                        
                        <button type="submit" name="schedule_post" class="btn btn-success">
                            📅 Запланировать
                        </button>
                    </form>
                    
                    <?php if (!empty($chats)): ?>
                        <div class="chat-info">
                            <strong>💬 Сохраненные чаты:</strong><br>
                            <?php foreach (array_slice($chats, 0, 5) as $chat): ?>
                                <small><?= htmlspecialchars($chat['chat_id']) ?>: <?= htmlspecialchars($chat['title']) ?></small><br>
                            <?php endforeach; ?>
                            <?php if (count($chats) > 5): ?>
                                <small>... и еще <?= count($chats) - 5 ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <div style="margin-top: 20px;">
                        <a href="button_editor.php" class="btn btn-small" target="_blank">🎨 Редактор шаблонов</a>
                        <a href="admin.php" class="btn btn-small" target="_blank">⚙️ Админ-панель</a>
                    </div>
                </div>
                
                <!-- Список запланированных постов -->
                <div class="content-area">
                    <h3 class="section-title">📋 Запланированные посты</h3>
                    
                    <?php if (!empty($scheduled_posts)): ?>
                        <table class="posts-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Название</th>
                                    <th>Чат</th>
                                    <th>Запланировано</th>
                                    <th>Статус</th>
                                    <th>Действия</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($scheduled_posts as $post): ?>
                                    <tr>
                                        <td><?= $post['id'] ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($post['title']) ?></strong><br>
                                            <small>Шаблон: <?= htmlspecialchars($post['template_id']) ?></small>
                                            <?php if ($post['repeat_type'] !== 'none'): ?>
                                                <br><small>🔄 <?= htmlspecialchars($post['repeat_type']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($post['chat_id']) ?><br>
                                            <?php if ($post['chat_title']): ?>
                                                <small><?= htmlspecialchars($post['chat_title']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?= date('d.m.Y H:i', strtotime($post['scheduled_at'])) ?>
                                            <?php 
                                            $time_diff = strtotime($post['scheduled_at']) - time();
                                            if ($time_diff > 0): 
                                            ?>
                                                <br><small>через <?= formatTimeDiff($time_diff) ?></small>
                                            <?php elseif ($post['status'] === 'pending'): ?>
                                                <br><small style="color: red;">просрочено</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= $post['status'] ?>">
                                                <?php
                                                $statuses = [
                                                    'pending' => 'Ожидает',
                                                    'sent' => 'Отправлено', 
                                                    'failed' => 'Ошибка',
                                                    'cancelled' => 'Отменено'
                                                ];
                                                echo $statuses[$post['status']] ?? $post['status'];
                                                ?>
                                            </span>
                                            <?php if ($post['error_message']): ?>
                                                <br><small style="color: red;" title="<?= htmlspecialchars($post['error_message']) ?>">
                                                    ⚠️ Ошибка
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="actions-column">
                                            <?php if ($post['status'] === 'pending'): ?>
                                                <form method="post" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                    <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
                                                    <button type="submit" name="send_now" class="btn btn-small btn-success" 
                                                            onclick="return confirm('Отправить пост немедленно?')">
                                                        📤 Сейчас
                                                    </button>
                                                </form>
                                                
                                                <form method="post" style="display: inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                    <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
                                                    <button type="submit" name="cancel_post" class="btn btn-small btn-warning"
                                                            onclick="return confirm('Отменить пост?')">
                                                        ⏸️ Отменить
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            
                                            <form method="post" style="display: inline;">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
                                                <button type="submit" name="delete_post" class="btn btn-small btn-danger"
                                                        onclick="return confirm('Удалить пост?')">
                                                    🗑️ Удалить
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="post-preview">
                            📭 Нет запланированных постов
                        </div>
                    <?php endif; ?>
                    
                    <div style="margin-top: 20px; text-align: center;">
                        <a href="javascript:location.reload()" class="btn btn-small">🔄 Обновить</a>
                        <small style="color: #666; margin-left: 20px;">
                            Для автоматической отправки настройте cron: 
                            <code>* * * * * php <?= __DIR__ ?>/scheduler.php run</code>
                        </small>
                    </div>
                </div>
            </div>
            
        <?php endif; ?>
    </div>
    
    <script>
        function toggleRepeatUntil(repeatType) {
            const group = document.getElementById('repeatUntilGroup');
            if (repeatType === 'none') {
                group.style.display = 'none';
            } else {
                group.style.display = 'block';
            }
        }
        
        function formatTimeDiff(seconds) {
            // Эта функция будет добавлена на PHP стороне
        }
        
        // Установка минимальной даты на сегодня
        document.addEventListener('DOMContentLoaded', function() {
            const dateInput = document.querySelector('input[name="scheduled_date"]');
            if (dateInput) {
                const today = new Date().toISOString().split('T')[0];
                dateInput.setAttribute('min', today);
                dateInput.value = today;
            }
            
            const timeInput = document.querySelector('input[name="scheduled_time"]');
            if (timeInput && !timeInput.value) {
                const now = new Date();
                now.setHours(now.getHours() + 1);
                timeInput.value = now.toTimeString().substr(0, 5);
            }
        });
    </script>
</body>
</html>

<?php
// Вспомогательная функция для форматирования времени
function formatTimeDiff($seconds) {
    if ($seconds < 60) {
        return $seconds . ' сек';
    } elseif ($seconds < 3600) {
        return floor($seconds / 60) . ' мин';
    } elseif ($seconds < 86400) {
        return floor($seconds / 3600) . ' ч';
    } else {
        return floor($seconds / 86400) . ' дн';
    }
}
?>