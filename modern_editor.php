<?php
require_once 'functions.php';
require_once 'database.php';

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

// Простая авторизация
if (!isset($_SESSION['admin']) || !$_SESSION['admin']) {
    if (isset($_POST['login'])) {
        if (hash_equals(ADMIN_PASSWORD, $_POST['password'] ?? '')) {
            $_SESSION['admin'] = true;
            $_SESSION['admin_time'] = time();
        }
        
        // Автосохранение
        let autoSaveTimeout;
        function autoSave() {
            clearTimeout(autoSaveTimeout);
            autoSaveTimeout = setTimeout(async () => {
                try {
                    let editorData;
                    const fallbackEditor = document.getElementById('fallback-editor');
                    
                    if (fallbackEditor) {
                        editorData = {
                            blocks: [{
                                type: 'paragraph',
                                data: { text: fallbackEditor.value }
                            }]
                        };
                    } else {
                        if (!editor || !editorReady) return;
                        editorData = await editor.save();
                    }
                    
                    const buttonsData = getButtonsData();
                    
                    const autosaveData = {
                        templateName: document.getElementById('templateName').value,
                        postType: document.getElementById('postType').value,
                        mediaUrl: document.getElementById('mediaUrl').value,
                        editorData: editorData,
                        buttonsData: buttonsData,
                        timestamp: new Date().toISOString()
                    };
                    
                    localStorage.setItem('telegram_editor_autosave', JSON.stringify(autosaveData));
                } catch (error) {
                    console.error('Autosave error:', error);
                }
            }, 30000); // Автосохранение каждые 30 секунд
        }
        
        // Восстановление из автосохранения
        function restoreFromAutosave() {
            const autosaved = localStorage.getItem('telegram_editor_autosave');
            if (autosaved && confirm('Найдено автосохранение. Восстановить?')) {
                try {
                    const data = JSON.parse(autosaved);
                    
                    document.getElementById('templateName').value = data.templateName || 'Восстановленный пост';
                    document.getElementById('postType').value = data.postType || 'text';
                    document.getElementById('mediaUrl').value = data.mediaUrl || '';
                    
                    // Восстановление в редактор
                    const fallbackEditor = document.getElementById('fallback-editor');
                    
                    if (fallbackEditor && data.editorData && data.editorData.blocks && data.editorData.blocks[0]) {
                        fallbackEditor.value = data.editorData.blocks[0].data.text || '';
                    } else if (editor && data.editorData) {
                        editor.render(data.editorData);
                    }
                    
                    if (data.buttonsData) {
                        loadButtons(data.buttonsData);
                    }
                    
                    updatePostType();
                    updateMediaPreview();
                    
                    localStorage.removeItem('telegram_editor_autosave');
                    showNotification('Данные восстановлены из автосохранения', 'success');
                } catch (error) {
                    console.error('Restore error:', error);
                    showNotification('Ошибка восстановления данных', 'error');
                }
            }
        }
        
        // Запуск автосохранения и восстановления
        setTimeout(() => {
            restoreFromAutosave();
            setInterval(autoSave, 30000);
        }, 2000);
        
        // Обработчики для автосохранения при изменениях
        document.addEventListener('input', function(e) {
            if (e.target.matches('#templateName, #mediaUrl, #postType') || 
                e.target.closest('.button-item') || 
                e.target.id === 'fallback-editor') {
                autoSave();
            }
        });
        
        // Предотвращение потери данных при закрытии страницы
        window.addEventListener('beforeunload', function(e) {
            autoSave();
        });
    </script>
</body>
</html> else {
            $error = "Неверный пароль!";
        }
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: modern_editor.php');
    exit;
}

$message = '';

if (isset($_SESSION['admin']) && $_SESSION['admin']) {
    // Обработка сохранения
    if (isset($_POST['save_template'])) {
        $template_name = trim($_POST['template_name']);
        $template_id = $_POST['template_id'] ?: 'modern_' . uniqid();
        $editor_data = json_decode($_POST['editor_data'], true);
        $buttons_data = json_decode($_POST['buttons_data'], true);
        $media_url = trim($_POST['media_url']);
        $post_type = $_POST['post_type'];
        
        if ($template_name && $editor_data) {
            // Конвертируем EditorJS данные в текст
            $text_content = convertEditorJSToText($editor_data);
            
            $templates = loadTemplates();
            $templates[$template_id] = [
                'name' => $template_name,
                'type' => $post_type,
                'text' => $text_content,
                'media_url' => $media_url,
                'buttons' => $buttons_data ?: [],
                'editor_data' => $editor_data // Сохраняем оригинальные данные EditorJS
            ];
            
            if (saveTemplates($templates)) {
                $message = "✅ Шаблон '{$template_name}' сохранен!";
            } else {
                $message = "❌ Ошибка сохранения шаблона";
            }
        }
    }
    
    // Отправка поста
    if (isset($_POST['send_post'])) {
        $chat_id = trim($_POST['chat_id']);
        $editor_data = json_decode($_POST['editor_data'], true);
        $buttons_data = json_decode($_POST['buttons_data'], true);
        $media_url = trim($_POST['media_url']);
        $post_type = $_POST['post_type'];
        
        if ($chat_id && $editor_data) {
            $text_content = convertEditorJSToText($editor_data);
            
            $result = false;
            switch ($post_type) {
                case 'photo':
                    if (!empty($media_url)) {
                        $result = sendPhotoWithButtons($chat_id, $media_url, $text_content, $buttons_data);
                    } else {
                        $result = sendMessageWithButtons($chat_id, $text_content, $buttons_data);
                    }
                    break;
                case 'video':
                    if (!empty($media_url)) {
                        $result = sendVideoWithButtons($chat_id, $media_url, $text_content, $buttons_data);
                    } else {
                        $result = sendMessageWithButtons($chat_id, $text_content, $buttons_data);
                    }
                    break;
                default:
                    $result = sendMessageWithButtons($chat_id, $text_content, $buttons_data);
            }
            
            if ($result && $result['ok']) {
                $message = "✅ Пост отправлен успешно!";
            } else {
                $message = "❌ Ошибка отправки: " . ($result['description'] ?? 'Unknown error');
            }
        }
    }
    
    // Планирование поста
    if (isset($_POST['schedule_post'])) {
        if (!initializeDatabase()) {
            $message = "❌ Ошибка подключения к базе данных";
        } else {
            $chat_id = trim($_POST['chat_id']);
            $editor_data = json_decode($_POST['editor_data'], true);
            $buttons_data = json_decode($_POST['buttons_data'], true);
            $media_url = trim($_POST['media_url']);
            $post_type = $_POST['post_type'];
            $scheduled_at = $_POST['scheduled_date'] . ' ' . $_POST['scheduled_time'] . ':00';
            $title = $_POST['template_name'] ?: 'Запланированный пост';
            
            if ($chat_id && $editor_data) {
                $text_content = convertEditorJSToText($editor_data);
                
                $template_data = [
                    'type' => $post_type,
                    'text' => $text_content,
                    'media_url' => $media_url,
                    'buttons' => $buttons_data ?: []
                ];
                
                $post_id = schedulePost($title, 'modern_temp', $chat_id, $template_data, $scheduled_at);
                
                if ($post_id) {
                    $message = "✅ Пост запланирован на {$scheduled_at}";
                } else {
                    $message = "❌ Ошибка планирования поста";
                }
            }
        }
    }
    
    $templates = loadTemplates();
}

// Функция конвертации EditorJS в Telegram-совместимый текст
function convertEditorJSToText($editorData) {
    $text = '';
    
    if (!isset($editorData['blocks'])) {
        return $text;
    }
    
    foreach ($editorData['blocks'] as $block) {
        switch ($block['type']) {
            case 'header':
                $level = $block['data']['level'] ?? 1;
                $text .= ($level <= 2 ? '<b>' : '') . $block['data']['text'] . ($level <= 2 ? '</b>' : '') . "\n\n";
                break;
                
            case 'paragraph':
                $text .= $block['data']['text'] . "\n\n";
                break;
                
            case 'list':
                foreach ($block['data']['items'] as $item) {
                    $text .= "• " . $item . "\n";
                }
                $text .= "\n";
                break;
                
            case 'quote':
                $text .= "" . $block['data']['text'] . " "\n\n";
                break;
                
            case 'delimiter':
                $text .= "***\n\n";
                break;
                
            case 'raw':
                $text .= $block['data']['html'] . "\n\n";
                break;
        }
    }
    
    return trim($text);
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Современный редактор постов</title>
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
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            min-height: 100vh;
            display: grid;
            grid-template-rows: auto 1fr;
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
        
        .main-layout {
            display: grid;
            grid-template-columns: 350px 1fr 350px;
            height: calc(100vh - 80px);
        }
        
        .sidebar {
            background: #f8f9fa;
            border-right: 1px solid #dee2e6;
            padding: 20px;
            overflow-y: auto;
        }
        
        .editor-area {
            display: flex;
            flex-direction: column;
            background: white;
        }
        
        .editor-toolbar {
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
            padding: 15px 20px;
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .editor-content {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
        }
        
        .preview-area {
            background: #f8f9fa;
            border-left: 1px solid #dee2e6;
            padding: 20px;
            overflow-y: auto;
        }
        
        .editor-container {
            border: 1px solid #ddd;
            border-radius: 8px;
            min-height: 300px;
            background: white;
        }
        
        .ce-block__content {
            max-width: none !important;
        }
        
        .ce-toolbar__content {
            max-width: none !important;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }
        
        input, textarea, select {
            width: 100%;
            padding: 10px;
            border: 2px solid #ddd;
            border-radius: 6px;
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
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: transform 0.2s;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn:hover {
            transform: translateY(-1px);
        }
        
        .btn-sm {
            padding: 6px 12px;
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
        
        .btn-outline {
            background: white;
            color: #2196F3;
            border: 2px solid #2196F3;
        }
        
        .section-title {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            margin: 20px 0 10px 0;
            padding-bottom: 8px;
            border-bottom: 2px solid #2196F3;
        }
        
        .template-item {
            background: white;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 12px;
            margin: 8px 0;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .template-item:hover {
            border-color: #2196F3;
            transform: translateY(-1px);
        }
        
        .template-name {
            font-weight: 600;
            margin-bottom: 4px;
        }
        
        .template-type {
            font-size: 12px;
            color: #666;
            background: #f0f0f0;
            padding: 2px 6px;
            border-radius: 3px;
            display: inline-block;
        }
        
        .buttons-editor {
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 15px;
            margin: 15px 0;
        }
        
        .button-row {
            background: white;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 12px;
            margin: 10px 0;
        }
        
        .button-item {
            display: flex;
            gap: 8px;
            align-items: center;
            margin: 8px 0;
        }
        
        .button-item input {
            flex: 1;
            margin: 0;
        }
        
        .button-item select {
            width: 120px;
            margin: 0;
        }
        
        .telegram-preview {
            background: #0088cc;
            color: white;
            padding: 20px;
            border-radius: 12px;
            margin: 20px 0;
        }
        
        .telegram-message {
            background: white;
            color: #333;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            overflow: hidden;
            margin: 10px 0;
        }
        
        .telegram-media {
            width: 100%;
            max-height: 200px;
            object-fit: cover;
        }
        
        .telegram-text {
            padding: 15px;
            white-space: pre-wrap;
            line-height: 1.4;
        }
        
        .telegram-buttons {
            padding: 0 15px 15px;
        }
        
        .telegram-button-row {
            display: flex;
            gap: 5px;
            margin: 5px 0;
            justify-content: center;
        }
        
        .telegram-button {
            background: #2196F3;
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
            transition: background 0.3s;
        }
        
        .telegram-button:hover {
            background: #1976D2;
        }
        
        .media-upload {
            border: 2px dashed #ddd;
            border-radius: 6px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .media-upload:hover,
        .media-upload.dragover {
            border-color: #2196F3;
            background: #f0f8ff;
        }
        
        .media-preview {
            margin: 10px 0;
            text-align: center;
        }
        
        .media-preview img,
        .media-preview video {
            max-width: 100%;
            max-height: 200px;
            border-radius: 6px;
        }
        
        .actions-panel {
            background: white;
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 15px;
            margin: 15px 0;
        }
        
        .action-form {
            display: none;
            background: #f8f9fa;
            border-radius: 6px;
            padding: 15px;
            margin: 10px 0;
        }
        
        .action-form.active {
            display: block;
        }
        
        .alert {
            padding: 12px 15px;
            border-radius: 6px;
            margin: 15px 20px;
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
        
        .login-form {
            max-width: 350px;
            margin: 50px auto;
            padding: 30px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .stats-info {
            background: white;
            border-radius: 6px;
            padding: 12px;
            margin: 10px 0;
            font-size: 12px;
            color: #666;
        }
        
        .stats-row {
            display: flex;
            justify-content: space-between;
            margin: 4px 0;
        }
        
        .error-notice {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 10px;
            border-radius: 6px;
            margin: 10px 0;
            text-align: center;
        }
        
        .fallback-editor {
            border: 1px solid #ddd;
            border-radius: 6px;
            padding: 15px;
            background: #f9f9f9;
        }
        
        .fallback-editor textarea {
            width: 100%;
            height: 250px;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            resize: vertical;
            font-family: inherit;
        }
        
        @media (max-width: 1200px) {
            .main-layout {
                grid-template-columns: 1fr;
                grid-template-rows: auto auto auto;
            }
            
            .sidebar, .preview-area {
                border: none;
                border-top: 1px solid #dee2e6;
                max-height: 400px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🚀 Современный редактор постов</h1>
            <div style="font-size: 14px; margin-top: 5px;">Создавайте посты с помощью блочного редактора</div>
            <?php if (isset($_SESSION['admin'])): ?>
                <a href="?logout=1" class="logout">Выйти</a>
            <?php endif; ?>
        </div>
        
        <?php if (!isset($_SESSION['admin']) || !$_SESSION['admin']): ?>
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
            
            <?php if ($message): ?>
                <div class="alert <?= strpos($message, '✅') !== false ? 'alert-success' : 'alert-error' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>
            
            <div class="main-layout">
                <!-- Боковая панель -->
                <div class="sidebar">
                    <div class="section-title">📋 Шаблоны</div>
                    
                    <button class="btn btn-success" onclick="createNewTemplate()" style="width: 100%; margin-bottom: 15px;">
                        ➕ Новый пост
                    </button>
                    
                    <div class="template-list">
                        <?php foreach ($templates as $id => $template): ?>
                            <div class="template-item" onclick="loadTemplate('<?= htmlspecialchars($id) ?>')">
                                <div class="template-name"><?= htmlspecialchars($template['name']) ?></div>
                                <span class="template-type"><?= htmlspecialchars($template['type']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="section-title">⚙️ Настройки</div>
                    
                    <div class="form-group">
                        <label>Название поста:</label>
                        <input type="text" id="templateName" placeholder="Введите название" value="Новый пост">
                    </div>
                    
                    <div class="form-group">
                        <label>Тип поста:</label>
                        <select id="postType" onchange="updatePostType()">
                            <option value="text">Текстовый</option>
                            <option value="photo">С фото</option>
                            <option value="video">С видео</option>
                            <option value="animation">С GIF</option>
                        </select>
                    </div>
                    
                    <div class="form-group" id="mediaSection" style="display: none;">
                        <label>URL медиа:</label>
                        <input type="url" id="mediaUrl" placeholder="https://example.com/image.jpg" oninput="updateMediaPreview()">
                        
                        <div class="media-upload" onclick="document.getElementById('fileInput').click()">
                            Нажмите для загрузки файла
                        </div>
                        <input type="file" id="fileInput" style="display: none;" 
                               accept="image/*,video/*" onchange="handleFileUpload(this)">
                        
                        <div id="mediaPreview" class="media-preview"></div>
                    </div>
                    
                    <div style="margin-top: 20px;">
                        <a href="scheduler_manager.php" class="btn btn-sm btn-outline" target="_blank">📅 Планировщик</a>
                        <a href="admin.php" class="btn btn-sm btn-outline" target="_blank">⚙️ Админ</a>
                    </div>
                </div>
                
                <!-- Область редактора -->
                <div class="editor-area">
                    <div class="editor-toolbar">
                        <button class="btn btn-sm" onclick="insertTemplate('header')">📝 Заголовок</button>
                        <button class="btn btn-sm" onclick="insertTemplate('list')">📋 Список</button>
                        <button class="btn btn-sm" onclick="insertTemplate('quote')">💬 Цитата</button>
                        <button class="btn btn-sm" onclick="insertTemplate('delimiter')">➖ Разделитель</button>
                        <button class="btn btn-sm btn-warning" onclick="clearEditor()">🗑️ Очистить</button>
                        <button class="btn btn-sm btn-success" onclick="updatePreview()">👁️ Обновить превью</button>
                    </div>
                    
                    <div class="editor-content">
                        <div id="editorjs" class="editor-container"></div>
                        
                        <div class="buttons-editor">
                            <h4>🔘 Кнопки</h4>
                            <div id="buttonRows">
                                <div class="button-row">
                                    <div class="button-item">
                                        <input type="text" placeholder="Текст кнопки" value="Кнопка 1" oninput="updatePreview()">
                                        <select onchange="updatePreview()">
                                            <option value="callback">Действие</option>
                                            <option value="url">Ссылка</option>
                                        </select>
                                        <input type="text" placeholder="Значение" value="action_1" oninput="updatePreview()">
                                        <button class="btn btn-sm btn-danger" onclick="removeButton(this)">×</button>
                                    </div>
                                    <button class="btn btn-sm" onclick="addButton(this.parentElement)">+ Кнопка</button>
                                    <button class="btn btn-sm btn-warning" onclick="removeButtonRow(this.parentElement)">Удалить ряд</button>
                                </div>
                            </div>
                            <button class="btn btn-sm btn-success" onclick="addButtonRow()">+ Новый ряд</button>
                        </div>
                        
                        <div class="actions-panel">
                            <h4>🚀 Действия</h4>
                            
                            <button class="btn btn-success" onclick="saveTemplate()">💾 Сохранить шаблон</button>
                            <button class="btn btn-warning" onclick="toggleForm('scheduleForm')">📅 Запланировать</button>
                            <button class="btn" onclick="toggleForm('sendForm')">📤 Отправить</button>
                            
                            <!-- Форма сохранения -->
                            <form method="post" id="saveForm" style="display: none;">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="template_id" id="saveTemplateId">
                                <input type="hidden" name="template_name" id="saveTemplateName">
                                <input type="hidden" name="editor_data" id="saveEditorData">
                                <input type="hidden" name="buttons_data" id="saveButtonsData">
                                <input type="hidden" name="media_url" id="saveMediaUrl">
                                <input type="hidden" name="post_type" id="savePostType">
                                <input type="hidden" name="save_template" value="1">
                            </form>
                            
                            <!-- Форма планирования -->
                            <div id="scheduleForm" class="action-form">
                                <h5>📅 Планирование</h5>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                    <input type="hidden" name="template_name" class="form-template-name">
                                    <input type="hidden" name="editor_data" class="form-editor-data">
                                    <input type="hidden" name="buttons_data" class="form-buttons-data">
                                    <input type="hidden" name="media_url" class="form-media-url">
                                    <input type="hidden" name="post_type" class="form-post-type">
                                    <input type="hidden" name="schedule_post" value="1">
                                    
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                        <input type="date" name="scheduled_date" required min="<?= date('Y-m-d') ?>">
                                        <input type="time" name="scheduled_time" required>
                                    </div>
                                    <input type="text" name="chat_id" placeholder="Chat ID (-1001234567890)" required style="margin: 10px 0;">
                                    <button type="submit" class="btn btn-success">📅 Запланировать</button>
                                </form>
                            </div>
                            
                            <!-- Форма отправки -->
                            <div id="sendForm" class="action-form">
                                <h5>📤 Отправка</h5>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                    <input type="hidden" name="editor_data" class="form-editor-data">
                                    <input type="hidden" name="buttons_data" class="form-buttons-data">
                                    <input type="hidden" name="media_url" class="form-media-url">
                                    <input type="hidden" name="post_type" class="form-post-type">
                                    <input type="hidden" name="send_post" value="1">
                                    
                                    <input type="text" name="chat_id" placeholder="Chat ID (-1001234567890)" required style="margin: 10px 0;">
                                    <button type="submit" class="btn btn-danger" onclick="return confirm('Отправить пост сейчас?')">📤 Отправить</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Панель превью -->
                <div class="preview-area">
                    <div class="section-title">👁️ Превью Telegram</div>
                    
                    <div class="telegram-preview">
                        <div class="telegram-message">
                            <div id="previewMedia" style="display: none;"></div>
                            <div class="telegram-text" id="previewText">
                                Здесь будет превью вашего поста
                            </div>
                            <div class="telegram-buttons" id="previewButtons"></div>
                        </div>
                    </div>
                    
                    <div class="stats-info">
                        <div class="stats-row">
                            <span>Символов:</span>
                            <span id="charCount">0</span>
                        </div>
                        <div class="stats-row">
                            <span>Блоков:</span>
                            <span id="blockCount">0</span>
                        </div>
                        <div class="stats-row">
                            <span>Кнопок:</span>
                            <span id="buttonCount">0</span>
                        </div>
                        <div class="stats-row">
                            <span>Медиа:</span>
                            <span id="mediaStatus">Нет</span>
                        </div>
                    </div>
                    
                    <div class="section-title">💡 Советы</div>
                    <div style="font-size: 12px; color: #666; line-height: 1.4;">
                        • Используйте заголовки для структуры<br>
                        • Добавляйте списки для перечислений<br>
                        • Кнопки лучше группировать по смыслу<br>
                        • Проверяйте превью перед отправкой
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- EditorJS CDN -->
    <script src="https://cdn.jsdelivr.net/npm/@editorjs/editorjs@2.28.2"></script>
    <script src="https://cdn.jsdelivr.net/npm/@editorjs/header@2.7.0"></script>
    <script src="https://cdn.jsdelivr.net/npm/@editorjs/list@1.8.0"></script>
    <script src="https://cdn.jsdelivr.net/npm/@editorjs/quote@2.5.0"></script>
    <script src="https://cdn.jsdelivr.net/npm/@editorjs/delimiter@1.3.0"></script>
    <script src="https://cdn.jsdelivr.net/npm/@editorjs/paragraph@2.10.0"></script>
    <script src="https://cdn.jsdelivr.net/npm/@editorjs/simple-image@1.5.1"></script>
    
    <script>
        let editor = null;
        let editorReady = false;
        let currentTemplateId = '';
        const templates = <?= json_encode($templates, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        
        // Проверка готовности редактора
        function ensureEditorReady(functionName = 'операция') {
            if (!editor || !editorReady) {
                showNotification('Редактор еще не готов. Попробуйте через несколько секунд.', 'warning');
                return false;
            }
            return true;
        }
        
        // Показ уведомлений
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `alert alert-${type === 'warning' ? 'error' : type}`;
            notification.style.cssText = 'position: fixed; top: 20px; right: 20px; z-index: 1000; max-width: 300px;';
            notification.textContent = message;
            
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.remove();
            }, 3000);
        }
        
        // Fallback редактор
        function showFallbackEditor() {
            const editorContainer = document.getElementById('editorjs');
            editorContainer.innerHTML = `
                <div class="fallback-editor">
                    <div style="color: #666; margin-bottom: 10px; font-size: 14px;">
                        ⚠️ Блочный редактор недоступен. Используйте простой текстовый режим:
                    </div>
                    <textarea 
                        id="fallback-editor" 
                        placeholder="Введите текст поста..."
                        style="width: 100%; height: 250px; padding: 10px; border: 1px solid #ddd; border-radius: 4px; resize: vertical;"
                    ></textarea>
                </div>
            `;
            
            // Подключаем обработчик для fallback
            const textarea = document.getElementById('fallback-editor');
            textarea.addEventListener('input', function() {
                const previewText = document.getElementById('previewText');
                previewText.innerHTML = this.value || 'Введите текст...';
                updateStatsFromText(this.value);
            });
            
            editorReady = true; // Устанавливаем флаг готовности для fallback
        }
        
        // Обновление статистики для текстового режима
        function updateStatsFromText(text) {
            document.getElementById('charCount').textContent = text.length;
            document.getElementById('blockCount').textContent = '1 (текст)';
            
            const buttons = getButtonsData();
            let totalButtons = 0;
            buttons.forEach(row => totalButtons += row.length);
            document.getElementById('buttonCount').textContent = totalButtons;
            
            const mediaUrl = document.getElementById('mediaUrl').value;
            document.getElementById('mediaStatus').textContent = mediaUrl ? 'Есть' : 'Нет';
        }
        
        // Инициализация EditorJS
        async function initializeEditor() {
            try {
                // Проверяем доступность EditorJS и его компонентов
                const requiredComponents = ['EditorJS', 'Header', 'List', 'Quote', 'Delimiter', 'SimpleImage'];
                const missing = requiredComponents.filter(component => typeof window[component] === 'undefined');
                
                if (missing.length > 0) {
                    console.error('Не загружены компоненты EditorJS:', missing);
                    throw new Error(`Не загружены компоненты: ${missing.join(', ')}`);
                }

                editor = new EditorJS({
                    holder: 'editorjs',
                    autofocus: true,
                    placeholder: 'Начните писать ваш пост...',
                    tools: {
                        header: {
                            class: Header,
                            config: {
                                levels: [1, 2, 3],
                                defaultLevel: 2
                            }
                        },
                        list: {
                            class: List,
                            inlineToolbar: true
                        },
                        quote: {
                            class: Quote,
                            inlineToolbar: true
                        },
                        delimiter: Delimiter,
                        image: SimpleImage
                    },
                    onChange: function() {
                        if (editorReady) {
                            updatePreview();
                        }
                    },
                    onReady: function() {
                        editorReady = true;
                        console.log('EditorJS готов к работе');
                        updatePreview();
                        showNotification('Редактор готов к работе!', 'success');
                    },
                    minHeight: 200
                });

                // Ждем готовности редактора
                await editor.isReady;
                
            } catch (error) {
                console.error('Ошибка инициализации EditorJS:', error);
                showNotification('Не удалось загрузить блочный редактор. Используется упрощенный режим.', 'warning');
                showFallbackEditor();
            }
        }
        
        // Инициализация при загрузке страницы
        document.addEventListener('DOMContentLoaded', function() {
            // Проверяем загрузку EditorJS с задержкой
            setTimeout(async () => {
                if (typeof EditorJS === 'undefined') {
                    console.error('EditorJS не загружен через CDN');
                    showNotification('Не удалось загрузить EditorJS. Используется упрощенный режим.', 'warning');
                    showFallbackEditor();
                } else {
                    await initializeEditor();
                }
                
                // Остальная инициализация
                const dateInputs = document.querySelectorAll('input[type="date"]');
                const today = new Date().toISOString().split('T')[0];
                dateInputs.forEach(input => {
                    input.min = today;
                    if (!input.value) input.value = today;
                });

                const timeInputs = document.querySelectorAll('input[type="time"]');
                timeInputs.forEach(input => {
                    if (!input.value) {
                        const now = new Date();
                        now.setHours(now.getHours() + 1);
                        input.value = now.toTimeString().substr(0, 5);
                    }
                });
                
            }, 1000); // Даем время на загрузку CDN
        });
        
        // Обновление превью
        async function updatePreview() {
            try {
                let editorData, text;
                
                // Проверяем, используется ли fallback редактор
                const fallbackEditor = document.getElementById('fallback-editor');
                if (fallbackEditor) {
                    text = fallbackEditor.value;
                    editorData = { blocks: [{ type: 'paragraph', data: { text: text } }] };
                } else {
                    if (!ensureEditorReady('обновление превью')) return;
                    editorData = await editor.save();
                    text = convertEditorDataToText(editorData);
                }
                
                const buttons = getButtonsData();
                const mediaUrl = document.getElementById('mediaUrl').value;
                const postType = document.getElementById('postType').value;
                
                // Обновление текста превью
                document.getElementById('previewText').innerHTML = text || 'Здесь будет превью вашего поста';
                
                // Обновление медиа превью
                const previewMedia = document.getElementById('previewMedia');
                if (mediaUrl && postType !== 'text') {
                    previewMedia.style.display = 'block';
                    if (postType === 'photo') {
                        previewMedia.innerHTML = `<img src="${mediaUrl}" class="telegram-media" alt="Медиа" onerror="this.style.display='none'">`;
                    } else if (postType === 'video') {
                        previewMedia.innerHTML = `<video class="telegram-media" controls><source src="${mediaUrl}"></video>`;
                    }
                } else {
                    previewMedia.style.display = 'none';
                }
                
                // Обновление кнопок превью
                const previewButtons = document.getElementById('previewButtons');
                previewButtons.innerHTML = '';
                
                buttons.forEach(row => {
                    if (row.length > 0) {
                        const rowDiv = document.createElement('div');
                        rowDiv.className = 'telegram-button-row';
                        
                        row.forEach(button => {
                            const btnElement = document.createElement('span');
                            btnElement.className = 'telegram-button';
                            btnElement.textContent = button.text;
                            rowDiv.appendChild(btnElement);
                        });
                        
                        previewButtons.appendChild(rowDiv);
                    }
                });
                
                // Обновление статистики
                updateStats(editorData, text, buttons, mediaUrl);
                
            } catch (error) {
                console.error('Preview update error:', error);
                document.getElementById('previewText').innerHTML = 'Ошибка обновления превью';
            }
        }
        
        // Конвертация данных EditorJS в текст
        function convertEditorDataToText(editorData) {
            let text = '';
            
            if (!editorData.blocks) return text;
            
            editorData.blocks.forEach(block => {
                switch (block.type) {
                    case 'header':
                        const level = block.data.level || 1;
                        text += (level <= 2 ? '<b>' : '') + block.data.text + (level <= 2 ? '</b>' : '') + '\n\n';
                        break;
                    case 'paragraph':
                        text += block.data.text + '\n\n';
                        break;
                    case 'list':
                        block.data.items.forEach(item => {
                            text += '• ' + item + '\n';
                        });
                        text += '\n';
                        break;
                    case 'quote':
                        text += '" ' + block.data.text + ' "\n\n';
                        break;
                    case 'delimiter':
                        text += '***\n\n';
                        break;
                    case 'image':
                        text += '[Изображение]\n\n';
                        break;
                }
            });
            
            return text.trim();
        }
        
        // Получение данных кнопок
        function getButtonsData() {
            const buttonRows = document.querySelectorAll('#buttonRows .button-row');
            const buttons = [];
            
            buttonRows.forEach(row => {
                const rowButtons = [];
                const buttonItems = row.querySelectorAll('.button-item');
                
                buttonItems.forEach(item => {
                    const inputs = item.querySelectorAll('input');
                    const select = item.querySelector('select');
                    
                    if (inputs[0] && inputs[0].value.trim()) {
                        const button = {
                            text: inputs[0].value.trim()
                        };
                        
                        if (select.value === 'url') {
                            button.url = inputs[1].value.trim();
                        } else {
                            button.callback_data = inputs[1].value.trim();
                        }
                        
                        rowButtons.push(button);
                    }
                });
                
                if (rowButtons.length > 0) {
                    buttons.push(rowButtons);
                }
            });
            
            return buttons;
        }
        
        // Обновление статистики
        function updateStats(editorData, text, buttons, mediaUrl) {
            document.getElementById('charCount').textContent = text.length;
            document.getElementById('blockCount').textContent = editorData.blocks ? editorData.blocks.length : 0;
            
            let totalButtons = 0;
            buttons.forEach(row => totalButtons += row.length);
            document.getElementById('buttonCount').textContent = totalButtons;
            
            document.getElementById('mediaStatus').textContent = mediaUrl ? 'Есть' : 'Нет';
        }
        
        // Управление кнопками
        function addButtonRow() {
            const container = document.getElementById('buttonRows');
            const row = document.createElement('div');
            row.className = 'button-row';
            row.innerHTML = `
                <div class="button-item">
                    <input type="text" placeholder="Текст кнопки" value="Новая кнопка" oninput="updatePreview()">
                    <select onchange="updatePreview()">
                        <option value="callback">Действие</option>
                        <option value="url">Ссылка</option>
                    </select>
                    <input type="text" placeholder="Значение" value="new_action" oninput="updatePreview()">
                    <button class="btn btn-sm btn-danger" onclick="removeButton(this)">×</button>
                </div>
                <button class="btn btn-sm" onclick="addButton(this.parentElement)">+ Кнопка</button>
                <button class="btn btn-sm btn-warning" onclick="removeButtonRow(this.parentElement)">Удалить ряд</button>
            `;
            container.appendChild(row);
            updatePreview();
        }
        
        function addButton(row) {
            const item = document.createElement('div');
            item.className = 'button-item';
            item.innerHTML = `
                <input type="text" placeholder="Текст кнопки" value="Кнопка" oninput="updatePreview()">
                <select onchange="updatePreview()">
                    <option value="callback">Действие</option>
                    <option value="url">Ссылка</option>
                </select>
                <input type="text" placeholder="Значение" value="action" oninput="updatePreview()">
                <button class="btn btn-sm btn-danger" onclick="removeButton(this)">×</button>
            `;
            row.insertBefore(item, row.children[row.children.length - 2]);
            updatePreview();
        }
        
        function removeButton(btn) {
            btn.parentElement.remove();
            updatePreview();
        }
        
        function removeButtonRow(row) {
            if (confirm('Удалить ряд кнопок?')) {
                row.remove();
                updatePreview();
            }
        }
        
        // Управление типом поста
        function updatePostType() {
            const postType = document.getElementById('postType').value;
            const mediaSection = document.getElementById('mediaSection');
            
            if (postType === 'text') {
                mediaSection.style.display = 'none';
            } else {
                mediaSection.style.display = 'block';
            }
            
            updatePreview();
        }
        
        // Обновление превью медиа
        function updateMediaPreview() {
            const url = document.getElementById('mediaUrl').value;
            const preview = document.getElementById('mediaPreview');
            const postType = document.getElementById('postType').value;
            
            if (url) {
                if (postType === 'photo') {
                    preview.innerHTML = `<img src="${url}" alt="Превью" style="max-width: 100%; max-height: 150px;" onerror="this.style.display='none'">`;
                } else if (postType === 'video') {
                    preview.innerHTML = `<video controls style="max-width: 100%; max-height: 150px;"><source src="${url}"></video>`;
                }
            } else {
                preview.innerHTML = '';
            }
            
            updatePreview();
        }
        
        // Загрузка файла
        function handleFileUpload(input) {
            if (input.files && input.files[0]) {
                const file = input.files[0];
                const formData = new FormData();
                formData.append('file', file);
                
                // Простая загрузка через upload.php
                fetch('upload.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('mediaUrl').value = data.url;
                        updateMediaPreview();
                    } else {
                        showNotification('Ошибка загрузки: ' + data.error, 'error');
                    }
                })
                .catch(error => {
                    showNotification('Ошибка загрузки файла', 'error');
                    console.error(error);
                });
            }
        }
        
        // Вставка шаблонов
        async function insertTemplate(type) {
            if (!ensureEditorReady('вставка шаблона')) return;

            const data = {
                header: { type: 'header', data: { text: 'Заголовок', level: 2 } },
                list: { type: 'list', data: { style: 'unordered', items: ['Пункт 1', 'Пункт 2', 'Пункт 3'] } },
                quote: { type: 'quote', data: { text: 'Важная цитата или примечание', caption: '' } },
                delimiter: { type: 'delimiter', data: {} }
            };
            
            if (data[type]) {
                try {
                    await editor.blocks.insert(data[type].type, data[type].data);
                } catch (error) {
                    console.error('Ошибка вставки блока:', error);
                    showNotification('Ошибка вставки блока', 'error');
                }
            }
        }
        
        // Очистка редактора
        async function clearEditor() {
            const fallbackEditor = document.getElementById('fallback-editor');
            
            if (fallbackEditor) {
                if (confirm('Очистить весь контент?')) {
                    fallbackEditor.value = '';
                    updatePreview();
                }
                return;
            }
            
            if (!ensureEditorReady('очистка редактора')) return;

            if (confirm('Очистить весь контент?')) {
                try {
                    await editor.clear();
                    updatePreview();
                } catch (error) {
                    console.error('Ошибка очистки редактора:', error);
                    showNotification('Ошибка очистки редактора', 'error');
                }
            }
        }
        
        // Создание нового шаблона
        function createNewTemplate() {
            currentTemplateId = '';
            document.getElementById('templateName').value = 'Новый пост';
            document.getElementById('postType').value = 'text';
            document.getElementById('mediaUrl').value = '';
            
            clearEditor();
            
            // Очистка кнопок
            document.getElementById('buttonRows').innerHTML = `
                <div class="button-row">
                    <div class="button-item">
                        <input type="text" placeholder="Текст кнопки" value="Кнопка 1" oninput="updatePreview()">
                        <select onchange="updatePreview()">
                            <option value="callback">Действие</option>
                            <option value="url">Ссылка</option>
                        </select>
                        <input type="text" placeholder="Значение" value="action_1" oninput="updatePreview()">
                        <button class="btn btn-sm btn-danger" onclick="removeButton(this)">×</button>
                    </div>
                    <button class="btn btn-sm" onclick="addButton(this.parentElement)">+ Кнопка</button>
                    <button class="btn btn-sm btn-warning" onclick="removeButtonRow(this.parentElement)">Удалить ряд</button>
                </div>
            `;
            
            updatePostType();
        }
        
        // Загрузка шаблона
        async function loadTemplate(templateId) {
            const template = templates[templateId];
            if (!template) return;
            
            currentTemplateId = templateId;
            document.getElementById('templateName').value = template.name;
            document.getElementById('postType').value = template.type || 'text';
            document.getElementById('mediaUrl').value = template.media_url || '';
            
            // Загрузка данных в редактор
            const fallbackEditor = document.getElementById('fallback-editor');
            
            if (fallbackEditor) {
                // Для fallback редактора
                fallbackEditor.value = template.text || '';
            } else {
                if (!ensureEditorReady('загрузка шаблона')) return;
                
                try {
                    if (template.editor_data) {
                        await editor.render(template.editor_data);
                    } else {
                        // Конвертация старого формата
                        await editor.clear();
                        if (template.text) {
                            const blocks = convertTextToEditorBlocks(template.text);
                            await editor.render({ blocks: blocks });
                        }
                    }
                } catch (error) {
                    console.error('Ошибка загрузки шаблона:', error);
                    showNotification('Ошибка загрузки шаблона', 'error');
                }
            }
            
            // Загрузка кнопок
            loadButtons(template.buttons || []);
            
            updatePostType();
            updateMediaPreview();
        }
        
        // Конвертация текста в блоки EditorJS (для старых шаблонов)
        function convertTextToEditorBlocks(text) {
            const blocks = [];
            const lines = text.split('\n');
            
            let currentParagraph = '';
            
            lines.forEach(line => {
                line = line.trim();
                if (line) {
                    if (line.startsWith('<b>') && line.endsWith('</b>')) {
                        if (currentParagraph) {
                            blocks.push({ type: 'paragraph', data: { text: currentParagraph } });
                            currentParagraph = '';
                        }
                        blocks.push({ 
                            type: 'header', 
                            data: { text: line.replace(/<\/?b>/g, ''), level: 2 } 
                        });
                    } else if (line.startsWith('•')) {
                        // Обработка списков
                    } else {
                        currentParagraph += (currentParagraph ? ' ' : '') + line;
                    }
                }
            });
            
            if (currentParagraph) {
                blocks.push({ type: 'paragraph', data: { text: currentParagraph } });
            }
            
            return blocks;
        }
        
        // Загрузка кнопок
        function loadButtons(buttons) {
            const container = document.getElementById('buttonRows');
            container.innerHTML = '';
            
            if (buttons.length === 0) {
                addButtonRow();
                return;
            }
            
            buttons.forEach(row => {
                const rowElement = document.createElement('div');
                rowElement.className = 'button-row';
                
                let buttonsHtml = '';
                row.forEach(button => {
                    buttonsHtml += `
                        <div class="button-item">
                            <input type="text" placeholder="Текст кнопки" value="${button.text}" oninput="updatePreview()">
                            <select onchange="updatePreview()">
                                <option value="callback" ${button.callback_data ? 'selected' : ''}>Действие</option>
                                <option value="url" ${button.url ? 'selected' : ''}>Ссылка</option>
                            </select>
                            <input type="text" placeholder="Значение" value="${button.url || button.callback_data || ''}" oninput="updatePreview()">
                            <button class="btn btn-sm btn-danger" onclick="removeButton(this)">×</button>
                        </div>
                    `;
                });
                
                rowElement.innerHTML = buttonsHtml + `
                    <button class="btn btn-sm" onclick="addButton(this.parentElement)">+ Кнопка</button>
                    <button class="btn btn-sm btn-warning" onclick="removeButtonRow(this.parentElement)">Удалить ряд</button>
                `;
                
                container.appendChild(rowElement);
            });
        }
        
        // Сохранение шаблона
        async function saveTemplate() {
            try {
                let editorData;
                const templateName = document.getElementById('templateName').value.trim();
                
                if (!templateName) {
                    showNotification('Введите название шаблона', 'warning');
                    return;
                }
                
                // Получаем данные из редактора
                const fallbackEditor = document.getElementById('fallback-editor');
                
                if (fallbackEditor) {
                    // Для fallback редактора
                    editorData = {
                        blocks: [{
                            type: 'paragraph',
                            data: { text: fallbackEditor.value }
                        }]
                    };
                } else {
                    if (!ensureEditorReady('сохранение шаблона')) return;
                    editorData = await editor.save();
                }
                
                const buttonsData = getButtonsData();
                
                // Заполнение скрытой формы
                document.getElementById('saveTemplateId').value = currentTemplateId;
                document.getElementById('saveTemplateName').value = templateName;
                document.getElementById('saveEditorData').value = JSON.stringify(editorData);
                document.getElementById('saveButtonsData').value = JSON.stringify(buttonsData);
                document.getElementById('saveMediaUrl').value = document.getElementById('mediaUrl').value;
                document.getElementById('savePostType').value = document.getElementById('postType').value;
                
                // Отправка формы
                document.getElementById('saveForm').submit();
                
            } catch (error) {
                showNotification('Ошибка сохранения: ' + error.message, 'error');
            }
        }
        
        // Переключение форм
        function toggleForm(formId) {
            const form = document.getElementById(formId);
            const isActive = form.classList.contains('active');
            
            // Скрываем все формы
            document.querySelectorAll('.action-form').forEach(f => f.classList.remove('active'));
            
            if (!isActive) {
                form.classList.add('active');
                fillFormData(form);
            }
        }
        
        // Заполнение данных формы
        async function fillFormData(form) {
            try {
                let editorData;
                
                const fallbackEditor = document.getElementById('fallback-editor');
                
                if (fallbackEditor) {
                    editorData = {
                        blocks: [{
                            type: 'paragraph',
                            data: { text: fallbackEditor.value }
                        }]
                    };
                } else {
                    if (!ensureEditorReady('заполнение формы')) return;
                    editorData = await editor.save();
                }
                
                const buttonsData = getButtonsData();
                
                form.querySelector('.form-template-name').value = document.getElementById('templateName').value;
                form.querySelector('.form-editor-data').value = JSON.stringify(editorData);
                form.querySelector('.form-buttons-data').value = JSON.stringify(buttonsData);
                form.querySelector('.form-media-url').value = document.getElementById('mediaUrl').value;
                form.querySelector('.form-post-type').value = document.getElementById('postType').value;
                
            } catch (error) {
                console.error('Error filling form data:', error);
            }
        }