<?php
require_once 'functions.php';

// Установка заголовков безопасности
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');

session_start([
    'cookie_httponly' => true,
    'cookie_secure' => !empty($_SERVER['HTTPS']),
    'cookie_samesite' => 'Strict'
]);

// Защита от CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        http_response_code(403);
        die('CSRF token mismatch');
    }
}

// Генерация CSRF токена
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ограничение попыток входа
$max_attempts = 5;
$lockout_time = 900; // 15 минут
$ip_address = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'];

// Инициализация попыток входа
if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = [];
}

// Очистка старых попыток
$current_time = time();
$_SESSION['login_attempts'] = array_filter($_SESSION['login_attempts'], 
    function($timestamp) use ($current_time, $lockout_time) {
        return ($current_time - $timestamp) < $lockout_time;
    });

// Проверка блокировки
$attempts_count = count($_SESSION['login_attempts']);
if ($attempts_count >= $max_attempts) {
    $remaining_time = $lockout_time - ($current_time - min($_SESSION['login_attempts']));
    $error = "Слишком много попыток входа. Повторите через " . ceil($remaining_time / 60) . " минут.";
    logMessage("Login blocked for IP {$ip_address} - too many attempts", 'WARNING');
}

// Обработка входа
if (isset($_POST['login']) && !isset($error)) {
    $password = $_POST['password'] ?? '';
    
    if (hash_equals(ADMIN_PASSWORD, $password)) {
        $_SESSION['admin'] = true;
        $_SESSION['admin_time'] = time();
        $_SESSION['admin_ip'] = $ip_address;
        $_SESSION['login_attempts'] = []; // Сброс попыток при успешном входе
        
        logMessage("Admin login successful from IP: {$ip_address}", 'INFO');
        
        // Перенаправление для предотвращения повторной отправки формы
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    } else {
        $_SESSION['login_attempts'][] = time();
        $error = "Неверный пароль!";
        logMessage("Failed admin login attempt from IP: {$ip_address}", 'WARNING');
    }
}

// Проверка сессии
if (isset($_SESSION['admin']) && $_SESSION['admin']) {
    // Проверка времени сессии (максимум 4 часа)
    if (!isset($_SESSION['admin_time']) || (time() - $_SESSION['admin_time']) > 14400) {
        session_destroy();
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    
    // Проверка IP адреса
    if (($_SESSION['admin_ip'] ?? '') !== $ip_address) {
        session_destroy();
        logMessage("Admin session terminated due to IP change: {$_SESSION['admin_ip']} -> {$ip_address}", 'WARNING');
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    
    // Обновление времени активности
    $_SESSION['admin_time'] = time();
}

// Выход
if (isset($_GET['logout'])) {
    logMessage("Admin logout from IP: {$ip_address}", 'INFO');
    session_destroy();
    header('Location: admin.php');
    exit;
}

// Обработка действий администратора
$message = '';
if (isset($_SESSION['admin']) && $_SESSION['admin']) {
    
    // Установка webhook
    if (isset($_POST['set_webhook'])) {
        $webhook_url = filter_var($_POST['webhook_url'], FILTER_VALIDATE_URL);
        
        if (!$webhook_url) {
            $message = "❌ Некорректный URL webhook";
        } else {
            $response = telegramRequest('setWebhook', [
                'url' => $webhook_url,
                'secret_token' => WEBHOOK_SECRET
            ]);
            
            if ($response['ok']) {
                $message = "✅ Webhook установлен успешно!";
                logMessage("Webhook set to: {$webhook_url}", 'INFO');
            } else {
                $message = "❌ Ошибка: " . ($response['description'] ?? 'Неизвестная ошибка');
                logMessage("Failed to set webhook: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
            }
        }
    }
    
    // Удаление webhook
    if (isset($_POST['delete_webhook'])) {
        $response = telegramRequest('deleteWebhook');
        if ($response['ok']) {
            $message = "✅ Webhook удален!";
            logMessage("Webhook deleted", 'INFO');
        } else {
            $message = "❌ Ошибка удаления webhook";
        }
    }
    
    // Получение информации о боте
    if (isset($_POST['get_bot_info'])) {
        $response = telegramRequest('getMe');
        if ($response['ok']) {
            $bot_info = $response['result'];
        } else {
            $message = "❌ Не удалось получить информацию о боте";
        }
    }
    
    // Получение информации о webhook
    if (isset($_POST['get_webhook_info'])) {
        $response = telegramRequest('getWebhookInfo');
        if ($response['ok']) {
            $webhook_info = $response['result'];
        } else {
            $message = "❌ Не удалось получить информацию о webhook";
        }
    }
    
    // Отправка тестового сообщения
    if (isset($_POST['send_test_message'])) {
        $chat_id = trim($_POST['test_chat_id']);
        
        if (!is_numeric($chat_id)) {
            $message = "❌ Некорректный Chat ID";
        } else {
            $test_text = "🧪 <b>Тестовое сообщение от бота!</b>\n\n";
            $test_text .= "Время: " . date('Y-m-d H:i:s') . "\n";
            $test_text .= "Отправлено администратором";
            
            $buttons = [
                [
                    ['text' => '✅ Бот работает!', 'callback_data' => 'test_ok']
                ]
            ];
            
            $response = sendMessageWithButtons($chat_id, $test_text, $buttons);
            
            if ($response['ok']) {
                $message = "✅ Тестовое сообщение отправлено!";
                logMessage("Test message sent to chat: {$chat_id}", 'INFO');
            } else {
                $message = "❌ Ошибка отправки: " . ($response['description'] ?? 'Неизвестная ошибка');
                logMessage("Failed to send test message to {$chat_id}: " . ($response['description'] ?? 'Unknown error'), 'ERROR');
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Админ-панель Telegram бота</title>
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
            max-width: 900px;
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
            transition: background-color 0.3s;
        }
        
        .logout:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .content {
            padding: 30px;
        }
        
        .login-form {
            max-width: 350px;
            margin: 50px auto;
            text-align: center;
        }
        
        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        
        input, textarea, select {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
            font-family: inherit;
        }
        
        input:focus, textarea:focus, select:focus {
            outline: none;
            border-color: #2196F3;
        }
        
        .btn {
            background: linear-gradient(135deg, #2196F3, #21CBF3);
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
            margin: 5px;
        }
        
        .btn:hover {
            transform: translateY(-2px);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #f44336, #e91e63);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #4CAF50, #45a049);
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
        
        .card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin: 20px 0;
            border-left: 4px solid #2196F3;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        
        .info-item {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #ddd;
        }
        
        .info-label {
            font-weight: 600;
            color: #666;
            font-size: 12px;
            text-transform: uppercase;
            margin-bottom: 5px;
        }
        
        .info-value {
            font-size: 16px;
            color: #333;
            word-break: break-all;
        }
        
        .section {
            margin: 30px 0;
            padding: 20px 0;
            border-bottom: 1px solid #eee;
        }
        
        .section:last-child {
            border-bottom: none;
        }
        
        .section-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
        }
        
        .emoji {
            margin-right: 10px;
            font-size: 20px;
        }
        
        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .status-online {
            background: #d4edda;
            color: #155724;
        }
        
        .status-error {
            background: #f8d7da;
            color: #721c24;
        }
        
        small {
            color: #666;
            font-size: 12px;
            display: block;
            margin-top: 5px;
        }
        
        .security-info {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }
        
        .stat-item {
            background: white;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            border: 1px solid #ddd;
        }
        
        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: #2196F3;
        }
        
        .stat-label {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🤖 Админ-панель Telegram Бота</h1>
            <div style="font-size: 14px; margin-top: 5px;">Безопасное управление ботом</div>
            <?php if (isset($_SESSION['admin']) && $_SESSION['admin']): ?>
                <a href="?logout=1" class="logout" onclick="return confirm('Выйти из панели администратора?')">Выйти</a>
            <?php endif; ?>
        </div>
        
        <div class="content">
            <?php if (!isset($_SESSION['admin']) || !$_SESSION['admin']): ?>
                <!-- Форма входа -->
                <div class="login-form">
                    <h2>🔐 Авторизация</h2>
                    <br>
                    
                    <?php if (isset($error)): ?>
                        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>
                    
                    <div class="security-info">
                        <strong>🔒 Безопасность:</strong><br>
                        • Максимум <?= $max_attempts ?> попыток входа<br>
                        • Блокировка на <?= $lockout_time / 60 ?> минут при превышении<br>
                        • Сессия действительна 4 часа<br>
                        • Попыток использовано: <?= $attempts_count ?>/<?= $max_attempts ?>
                    </div>
                    
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <div class="form-group">
                            <label>Пароль администратора:</label>
                            <input type="password" name="password" required autocomplete="current-password" minlength="8">
                        </div>
                        <button type="submit" name="login" class="btn" <?= isset($error) && $attempts_count >= $max_attempts ? 'disabled' : '' ?>>
                            Войти
                        </button>
                    </form>
                </div>
                
            <?php else: ?>
                <!-- Админ-панель -->
                
                <?php if ($message): ?>
                    <div class="alert <?= strpos($message, '✅') !== false ? 'alert-success' : 'alert-error' ?>">
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>
                
                <!-- Информация о сессии -->
                <div class="security-info">
                    <strong>👤 Информация о сессии:</strong><br>
                    IP адрес: <?= htmlspecialchars($ip_address) ?> | 
                    Время входа: <?= date('Y-m-d H:i:s', $_SESSION['admin_time'] ?? time()) ?> | 
                    Осталось: <?= max(0, round((14400 - (time() - ($_SESSION['admin_time'] ?? time()))) / 3600, 1)) ?> ч.
                </div>
                
                <!-- Информация о боте -->
                <div class="section">
                    <h2 class="section-title">
                        <span class="emoji">ℹ️</span>
                        Информация о боте
                    </h2>
                    
                    <form method="post" style="display: inline;">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <button type="submit" name="get_bot_info" class="btn">Обновить информацию</button>
                    </form>
                    
                    <?php if (isset($bot_info)): ?>
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">Имя бота</div>
                                <div class="info-value"><?= htmlspecialchars($bot_info['first_name']) ?></div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-label">Username</div>
                                <div class="info-value">@<?= htmlspecialchars($bot_info['username']) ?></div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-label">ID бота</div>
                                <div class="info-value"><?= htmlspecialchars($bot_info['id']) ?></div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-label">Статус</div>
                                <div class="info-value">
                                    <span class="status-badge status-online">Активен</span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Управление Webhook -->
                <div class="section">
                    <h2 class="section-title">
                        <span class="emoji">🔗</span>
                        Управление Webhook
                    </h2>
                    
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <div class="form-group">
                            <label>URL для Webhook:</label>
                            <input type="url" name="webhook_url" 
                                   value="<?= htmlspecialchars(WEBHOOK_URL) ?>" 
                                   placeholder="https://yoursite.com/webhook.php" required>
                            <small>Webhook должен быть доступен по HTTPS</small>
                        </div>
                        <button type="submit" name="set_webhook" class="btn btn-success">
                            🔧 Установить Webhook
                        </button>
                        <button type="submit" name="delete_webhook" class="btn btn-danger" 
                                onclick="return confirm('Удалить webhook? Бот перестанет получать сообщения!')">
                            🗑️ Удалить Webhook
                        </button>
                        <button type="submit" name="get_webhook_info" class="btn">
                            📊 Проверить статус
                        </button>
                    </form>
                    
                    <?php if (isset($webhook_info)): ?>
                        <div class="card">
                            <h3>📡 Статус Webhook:</h3>
                            <div class="info-grid">
                                <div class="info-item">
                                    <div class="info-label">URL</div>
                                    <div class="info-value"><?= htmlspecialchars($webhook_info['url'] ?? 'Не установлен') ?></div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-label">Статус</div>
                                    <div class="info-value">
                                        <?php if (empty($webhook_info['url'])): ?>
                                            <span class="status-badge status-error">Не настроен</span>
                                        <?php elseif (isset($webhook_info['last_error_date'])): ?>
                                            <span class="status-badge status-error">Ошибки</span>
                                        <?php else: ?>
                                            <span class="status-badge status-online">Работает</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="info-item">
                                    <div class="info-label">Ожидающих обновлений</div>
                                    <div class="info-value"><?= $webhook_info['pending_update_count'] ?? 0 ?></div>
                                </div>
                                
                                <?php if (isset($webhook_info['last_error_date'])): ?>
                                <div class="info-item">
                                    <div class="info-label">Последняя ошибка</div>
                                    <div class="info-value">
                                        <?= date('Y-m-d H:i:s', $webhook_info['last_error_date']) ?>
                                        <small><?= htmlspecialchars($webhook_info['last_error_message']) ?></small>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Тестирование бота -->
                <div class="section">
                    <h2 class="section-title">
                        <span class="emoji">🧪</span>
                        Тестирование
                    </h2>
                    
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <div class="form-group">
                            <label>Chat ID для теста:</label>
                            <input type="text" name="test_chat_id" 
                                   placeholder="Например: 123456789 или -1001234567890" 
                                   pattern="^-?\d+$" required>
                            <small>💡 Для личного чата: найдите @userinfobot и отправьте /start<br>
                                   💡 Для группы: добавьте @userinfobot в группу</small>
                        </div>
                        <button type="submit" name="send_test_message" class="btn btn-success">
                            📨 Отправить тестовое сообщение
                        </button>
                    </form>
                </div>
                
                <!-- Статистика -->
                <div class="section">
                    <h2 class="section-title">
                        <span class="emoji">📊</span>
                        Статистика системы
                    </h2>
                    
                    <div class="stats-grid">
                        <div class="stat-item">
                            <div class="stat-value"><?= count(loadTemplates()) ?></div>
                            <div class="stat-label">Шаблонов</div>
                        </div>
                        
                        <div class="stat-item">
                            <div class="stat-value"><?= file_exists(LOG_FILE) ? count(file(LOG_FILE)) : 0 ?></div>
                            <div class="stat-label">Записей в логе</div>
                        </div>
                        
                        <div class="stat-item">
                            <div class="stat-value"><?= is_dir(UPLOAD_DIR) ? count(glob(UPLOAD_DIR . '*')) : 0 ?></div>
                            <div class="stat-label">Загруженных файлов</div>
                        </div>
                        
                        <div class="stat-item">
                            <div class="stat-value"><?= round(memory_get_usage() / 1024 / 1024, 1) ?>MB</div>
                            <div class="stat-label">Использование памяти</div>
                        </div>
                    </div>
                </div>
                
                <!-- Полезная информация -->
                <div class="section">
                    <h2 class="section-title">
                        <span class="emoji">📚</span>
                        Управление системой
                    </h2>
                    
                    <div class="card">
                        <h3>🔧 Файлы системы:</h3>
                        <ul style="margin: 10px 0; padding-left: 20px;">
                            <li>Шаблоны: <code><?= TEMPLATES_FILE ?></code> <?= file_exists(TEMPLATES_FILE) ? '✅' : '❌' ?></li>
                            <li>Логи: <code><?= LOG_FILE ?></code> <?= file_exists(LOG_FILE) ? '✅' : '❌' ?></li>
                            <li>Загрузки: <code><?= UPLOAD_DIR ?></code> <?= is_dir(UPLOAD_DIR) ? '✅' : '❌' ?></li>
                        </ul>
                        
                        <div style="margin-top: 15px;">
                            <a href="button_editor.php" class="btn" target="_blank">🎨 Редактор шаблонов</a>
                            <a href="<?= LOG_FILE ?>" class="btn" target="_blank" 
                               <?= file_exists(LOG_FILE) ? '' : 'style="display:none"' ?>>📋 Просмотр логов</a>
                        </div>
                    </div>
                    
                    <div class="card">
                        <h3>📱 Команды бота в группах:</h3>
                        <ul style="margin: 10px 0; padding-left: 20px;">
                            <li><code>/templates</code> - показать список всех шаблонов</li>
                            <li><code>/template [id]</code> - отправить конкретный шаблон</li>
                            <li><code>/help</code> - справка по командам</li>
                        </ul>
                    </div>
                    
                    <div class="card">
                        <h3>⚠️ Безопасность:</h3>
                        <ul style="margin: 10px 0; padding-left: 20px; color: #d63384;">
                            <li>Измените пароль в переменных окружения</li>
                            <li>Используйте HTTPS для webhook</li>
                            <li>Регулярно проверяйте логи на подозрительную активность</li>
                            <li>Ограничьте доступ к админ-панели по IP</li>
                        </ul>
                    </div>
                </div>
                
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // Автоматическое обновление времени сессии
        setInterval(function() {
            const timeElement = document.querySelector('.security-info');
            if (timeElement) {
                // Можно добавить AJAX запрос для обновления времени
            }
        }, 60000); // Каждую минуту
        
        // Предупреждение при уходе со страницы
        window.addEventListener('beforeunload', function(e) {
            const isAdminPage = document.querySelector('.logout');
            if (isAdminPage) {
                e.returnValue = 'Вы уверены, что хотите покинуть админ-панель?';
                return e.returnValue;
            }
        });
    </script>
</body>
</html>