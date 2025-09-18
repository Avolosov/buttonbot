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

// Проверка авторизации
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
    header('Location: visual_editor.php');
    exit;
}

$message = '';

if (isset($_SESSION['admin']) && $_SESSION['admin']) {
    // Обработка сохранения поста
    if (isset($_POST['save_post'])) {
        $post_data = json_decode($_POST['post_data'], true);
        
        if ($post_data) {
            $template_id = 'visual_' . uniqid();
            $templates = loadTemplates();
            
            $templates[$template_id] = [
                'name' => $post_data['title'] ?? 'Визуальный пост',
                'type' => $post_data['type'] ?? 'text',
                'text' => $post_data['text'] ?? '',
                'media_url' => $post_data['media_url'] ?? '',
                'buttons' => $post_data['buttons'] ?? []
            ];
            
            if (saveTemplates($templates)) {
                $message = "Пост сохранен как шаблон: " . $template_id;
            } else {
                $message = "Ошибка сохранения поста";
            }
        }
    }
    
    // Обработка планирования поста
    if (isset($_POST['schedule_post'])) {
        if (!initializeDatabase()) {
            $message = "Ошибка подключения к базе данных";
        } else {
            $post_data = json_decode($_POST['post_data'], true);
            $scheduled_at = $_POST['scheduled_date'] . ' ' . $_POST['scheduled_time'] . ':00';
            $chat_id = $_POST['chat_id'];
            
            if ($post_data && $chat_id) {
                $post_id = schedulePost(
                    $post_data['title'] ?? 'Визуальный пост',
                    'visual_temp',
                    $chat_id,
                    $post_data,
                    $scheduled_at
                );
                
                if ($post_id) {
                    $message = "Пост запланирован на " . $scheduled_at;
                } else {
                    $message = "Ошибка планирования поста";
                }
            }
        }
    }
    
    // Обработка отправки поста
    if (isset($_POST['send_now'])) {
        $post_data = json_decode($_POST['post_data'], true);
        $chat_id = $_POST['chat_id'];
        
        if ($post_data && $chat_id) {
            $result = false;
            
            switch ($post_data['type']) {
                case 'photo':
                    if (!empty($post_data['media_url'])) {
                        $result = sendPhotoWithButtons($chat_id, $post_data['media_url'], $post_data['text'], $post_data['buttons']);
                    } else {
                        $result = sendMessageWithButtons($chat_id, $post_data['text'], $post_data['buttons']);
                    }
                    break;
                case 'video':
                    if (!empty($post_data['media_url'])) {
                        $result = sendVideoWithButtons($chat_id, $post_data['media_url'], $post_data['text'], $post_data['buttons']);
                    } else {
                        $result = sendMessageWithButtons($chat_id, $post_data['text'], $post_data['buttons']);
                    }
                    break;
                default:
                    $result = sendMessageWithButtons($chat_id, $post_data['text'], $post_data['buttons']);
            }
            
            if ($result && $result['ok']) {
                $message = "Пост отправлен успешно!";
            } else {
                $message = "Ошибка отправки: " . ($result['description'] ?? 'Unknown error');
            }
        }
    }
    
    $templates = loadTemplates();
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Визуальный редактор постов</title>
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
            max-width: 1600px;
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
        
        .editor-layout {
            display: grid;
            grid-template-columns: 300px 1fr 350px;
            min-height: 80vh;
        }
        
        .toolbar {
            background: #f8f9fa;
            border-right: 1px solid #dee2e6;
            padding: 20px;
            overflow-y: auto;
        }
        
        .canvas-area {
            background: #ffffff;
            padding: 20px;
            position: relative;
            overflow-y: auto;
        }
        
        .preview-area {
            background: #f8f9fa;
            border-left: 1px solid #dee2e6;
            padding: 20px;
            overflow-y: auto;
        }
        
        .login-form {
            max-width: 300px;
            margin: 50px auto;
            text-align: center;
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
            margin: 20px;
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
        
        .section-title {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            margin: 20px 0 10px 0;
            padding-bottom: 10px;
            border-bottom: 2px solid #2196F3;
        }
        
        .component-item {
            background: white;
            border: 2px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            margin: 10px 0;
            cursor: grab;
            transition: all 0.3s;
            text-align: center;
        }
        
        .component-item:hover {
            border-color: #2196F3;
            transform: translateY(-2px);
        }
        
        .component-item:active {
            cursor: grabbing;
        }
        
        .component-icon {
            font-size: 24px;
            margin-bottom: 10px;
        }
        
        .canvas {
            min-height: 500px;
            border: 2px dashed #ddd;
            border-radius: 10px;
            padding: 20px;
            position: relative;
            background: #fafafa;
        }
        
        .canvas.drag-over {
            border-color: #4CAF50;
            background: #f0f8f0;
        }
        
        .post-element {
            background: white;
            border: 2px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            margin: 10px 0;
            position: relative;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .post-element:hover {
            border-color: #2196F3;
        }
        
        .post-element.selected {
            border-color: #2196F3;
            box-shadow: 0 0 0 3px rgba(33, 150, 243, 0.1);
        }
        
        .element-controls {
            position: absolute;
            top: -10px;
            right: -10px;
            display: none;
        }
        
        .post-element:hover .element-controls,
        .post-element.selected .element-controls {
            display: block;
        }
        
        .control-btn {
            background: #2196F3;
            color: white;
            border: none;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            cursor: pointer;
            margin-left: 5px;
            font-size: 12px;
        }
        
        .telegram-preview {
            background: #0088cc;
            color: white;
            padding: 20px;
            border-radius: 12px;
            margin: 20px 0;
            font-family: -apple-system, BlinkMacSystemFont, sans-serif;
        }
        
        .telegram-message {
            background: white;
            color: #333;
            border-radius: 12px;
            margin: 10px 0;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .telegram-media {
            width: 100%;
            max-height: 200px;
            object-fit: cover;
        }
        
        .telegram-text {
            padding: 15px;
            white-space: pre-wrap;
        }
        
        .telegram-button {
            display: inline-block;
            background: #2196F3;
            color: white;
            padding: 8px 16px;
            margin: 3px;
            border-radius: 20px;
            text-decoration: none;
            font-size: 14px;
            border: none;
            cursor: pointer;
        }
        
        .telegram-button-row {
            display: flex;
            justify-content: center;
            margin: 5px 0;
            padding: 0 15px 15px 15px;
            flex-wrap: wrap;
        }
        
        .properties-panel {
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            margin: 10px 0;
        }
        
        .color-picker {
            width: 50px;
            height: 30px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }
        
        .text-editor {
            min-height: 100px;
            resize: vertical;
        }
        
        .button-editor {
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            margin: 10px 0;
        }
        
        .button-item {
            display: flex;
            align-items: center;
            margin: 10px 0;
            padding: 10px;
            background: white;
            border-radius: 5px;
        }
        
        .button-item input {
            margin: 0 5px;
            flex: 1;
        }
        
        .media-upload {
            border: 2px dashed #ddd;
            border-radius: 8px;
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
        
        .template-selector {
            margin-bottom: 20px;
        }
        
        .template-item {
            background: white;
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 10px;
            margin: 5px 0;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .template-item:hover {
            border-color: #2196F3;
        }
        
        .actions-panel {
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            margin: 20px 0;
        }
        
        @media (max-width: 1200px) {
            .editor-layout {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .toolbar, .preview-area {
                border: none;
                border-top: 1px solid #dee2e6;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎨 Визуальный редактор постов</h1>
            <div style="font-size: 14px; margin-top: 5px;">Создавайте посты в визуальном режиме</div>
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
                <div class="alert <?= strpos($message, 'успешно') !== false || strpos($message, 'сохранен') !== false || strpos($message, 'запланирован') !== false ? 'alert-success' : 'alert-error' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>
            
            <div class="editor-layout">
                <!-- Панель инструментов -->
                <div class="toolbar">
                    <div class="section-title">📦 Компоненты</div>
                    
                    <div class="template-selector">
                        <label>Загрузить шаблон:</label>
                        <select onchange="loadTemplate(this.value)">
                            <option value="">Пустой пост</option>
                            <?php foreach ($templates as $id => $template): ?>
                                <option value="<?= htmlspecialchars($id) ?>">
                                    <?= htmlspecialchars($template['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="component-item" draggable="true" data-type="text">
                        <div class="component-icon">📝</div>
                        <div>Текстовый блок</div>
                    </div>
                    
                    <div class="component-item" draggable="true" data-type="media">
                        <div class="component-icon">🖼️</div>
                        <div>Медиа (фото/видео)</div>
                    </div>
                    
                    <div class="component-item" draggable="true" data-type="buttons">
                        <div class="component-icon">🔘</div>
                        <div>Кнопки</div>
                    </div>
                    
                    <div class="component-item" draggable="true" data-type="emoji">
                        <div class="component-icon">😀</div>
                        <div>Эмодзи</div>
                    </div>
                    
                    <div class="section-title">⚙️ Настройки поста</div>
                    
                    <div class="form-group">
                        <label>Название поста:</label>
                        <input type="text" id="postTitle" placeholder="Введите название" value="Новый пост">
                    </div>
                    
                    <div class="form-group">
                        <label>Тип поста:</label>
                        <select id="postType" onchange="updatePostType()">
                            <option value="text">Текстовый пост</option>
                            <option value="photo">С фотографией</option>
                            <option value="video">С видео</option>
                            <option value="animation">С GIF</option>
                        </select>
                    </div>
                    
                    <button class="btn" onclick="clearCanvas()">🗑️ Очистить</button>
                    <button class="btn btn-warning" onclick="previewPost()">👁️ Превью</button>
                </div>
                
                <!-- Область редактирования -->
                <div class="canvas-area">
                    <div class="section-title">✏️ Редактор поста</div>
                    
                    <div id="canvas" class="canvas" ondrop="drop(event)" ondragover="allowDrop(event)">
                        <div style="text-align: center; color: #666; padding: 50px;">
                            Перетащите компоненты сюда или выберите шаблон
                        </div>
                    </div>
                    
                    <div class="actions-panel">
                        <h4>🚀 Действия с постом</h4>
                        
                        <form method="post" style="display: inline;">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="post_data" id="savePostData">
                            <button type="submit" name="save_post" class="btn btn-success" onclick="return savePost()">
                                💾 Сохранить как шаблон
                            </button>
                        </form>
                        
                        <button class="btn btn-warning" onclick="toggleScheduleForm()">
                            📅 Запланировать
                        </button>
                        
                        <button class="btn" onclick="toggleSendForm()">
                            📤 Отправить сейчас
                        </button>
                        
                        <!-- Форма планирования -->
                        <div id="scheduleForm" style="display: none; margin-top: 15px; padding: 15px; background: #f8f9fa; border-radius: 8px;">
                            <h5>📅 Планирование поста</h5>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="post_data" id="schedulePostData">
                                
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin: 10px 0;">
                                    <input type="date" name="scheduled_date" required min="<?= date('Y-m-d') ?>">
                                    <input type="time" name="scheduled_time" required>
                                </div>
                                
                                <input type="text" name="chat_id" placeholder="Chat ID (-1001234567890)" required style="margin: 10px 0;">
                                
                                <button type="submit" name="schedule_post" class="btn btn-success" onclick="return schedulePost()">
                                    📅 Запланировать
                                </button>
                            </form>
                        </div>
                        
                        <!-- Форма отправки -->
                        <div id="sendForm" style="display: none; margin-top: 15px; padding: 15px; background: #f0f8ff; border-radius: 8px;">
                            <h5>📤 Отправка поста</h5>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="post_data" id="sendPostData">
                                
                                <input type="text" name="chat_id" placeholder="Chat ID (-1001234567890)" required style="margin: 10px 0;">
                                
                                <button type="submit" name="send_now" class="btn btn-danger" onclick="return sendPost()">
                                    📤 Отправить немедленно
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Панель превью и свойств -->
                <div class="preview-area">
                    <div class="section-title">👁️ Превью Telegram</div>
                    
                    <div class="telegram-preview">
                        <div class="telegram-message" id="telegramPreview">
                            <div id="previewMedia" style="display: none;"></div>
                            <div class="telegram-text" id="previewText">
                                Здесь будет превью вашего поста
                            </div>
                            <div id="previewButtons"></div>
                        </div>
                    </div>
                    
                    <div class="section-title">🔧 Свойства элемента</div>
                    
                    <div id="propertiesPanel" class="properties-panel">
                        <div style="text-align: center; color: #666; padding: 20px;">
                            Выберите элемент для редактирования
                        </div>
                    </div>
                    
                    <div class="section-title">🔗 Быстрые действия</div>
                    
                    <div style="text-align: center;">
                        <a href="button_editor.php" class="btn" target="_blank">🎨 Обычный редактор</a>
                        <a href="scheduler_manager.php" class="btn" target="_blank">📅 Планировщик</a>
                        <a href="admin.php" class="btn" target="_blank">⚙️ Админ-панель</a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        let selectedElement = null;
        let elementCounter = 0;
        let currentPost = {
            title: 'Новый пост',
            type: 'text',
            text: '',
            media_url: '',
            buttons: []
        };
        
        const templates = <?= json_encode($templates, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        
        // Drag and Drop функциональность
        function allowDrop(ev) {
            ev.preventDefault();
            ev.currentTarget.classList.add('drag-over');
        }
        
        function drop(ev) {
            ev.preventDefault();
            ev.currentTarget.classList.remove('drag-over');
            
            const componentType = ev.dataTransfer.getData("text");
            if (componentType) {
                addComponent(componentType);
            }
        }
        
        // Обработка перетаскивания компонентов
        document.addEventListener('DOMContentLoaded', function() {
            const components = document.querySelectorAll('.component-item');
            components.forEach(component => {
                component.addEventListener('dragstart', function(e) {
                    e.dataTransfer.setData("text", this.getAttribute('data-type'));
                });
            });
            
            const canvas = document.getElementById('canvas');
            canvas.addEventListener('dragleave', function(e) {
                this.classList.remove('drag-over');
            });
        });
        
        // Добавление компонента на холст
        function addComponent(type) {
            elementCounter++;
            const canvas = document.getElementById('canvas');
            
            // Очищаем placeholder если это первый элемент
            if (canvas.children.length === 1 && canvas.children[0].style.textAlign === 'center') {
                canvas.innerHTML = '';
            }
            
            const element = document.createElement('div');
            element.className = 'post-element';
            element.setAttribute('data-type', type);
            element.setAttribute('data-id', 'element_' + elementCounter);
            element.onclick = () => selectElement(element);
            
            let content = '';
            
            switch (type) {
                case 'text':
                    content = `
                        <div class="element-controls">
                            <button class="control-btn" onclick="editElement(this.parentElement.parentElement)" title="Редактировать">✏️</button>
                            <button class="control-btn" onclick="deleteElement(this.parentElement.parentElement)" title="Удалить">🗑️</button>
                        </div>
                        <div class="element-content">
                            <strong>📝 Текстовый блок</strong><br>
                            <div class="editable-text" contenteditable="true" oninput="updatePreview()">
                                Введите ваш текст здесь...
                            </div>
                        </div>
                    `;
                    break;
                    
                case 'media':
                    content = `
                        <div class="element-controls">
                            <button class="control-btn" onclick="editElement(this.parentElement.parentElement)" title="Редактировать">✏️</button>
                            <button class="control-btn" onclick="deleteElement(this.parentElement.parentElement)" title="Удалить">🗑️</button>
                        </div>
                        <div class="element-content">
                            <strong>🖼️ Медиа блок</strong><br>
                            <div class="media-upload" onclick="selectMedia(this)">
                                <div>Нажмите для выбора медиа файла</div>
                                <input type="file" style="display: none;" accept="image/*,video/*" onchange="handleMediaUpload(this)">
                            </div>
                            <input type="url" placeholder="Или введите URL" class="media-url" oninput="updateMediaFromUrl(this)" style="margin-top: 10px; width: 100%;">
                        </div>
                    `;
                    break;
                    
                case 'buttons':
                    content = `
                        <div class="element-controls">
                            <button class="control-btn" onclick="editElement(this.parentElement.parentElement)" title="Редактировать">✏️</button>
                            <button class="control-btn" onclick="deleteElement(this.parentElement.parentElement)" title="Удалить">🗑️</button>
                        </div>
                        <div class="element-content">
                            <strong>🔘 Кнопки</strong><br>
                            <div class="button-editor">
                                <div class="button-item">
                                    <input type="text" placeholder="Текст кнопки" value="Кнопка 1" oninput="updatePreview()">
                                    <select onchange="updatePreview()">
                                        <option value="callback">Действие</option>
                                        <option value="url">Ссылка</option>
                                    </select>
                                    <input type="text" placeholder="Значение" value="action_1" oninput="updatePreview()">
                                    <button class="control-btn" onclick="removeButton(this)">×</button>
                                </div>
                                <button class="btn" onclick="addButton(this.parentElement)" style="margin-top: 10px;">+ Добавить кнопку</button>
                            </div>
                        </div>
                    `;
                    break;
                    
                case 'emoji':
                    content = `
                        <div class="element-controls">
                            <button class="control-btn" onclick="editElement(this.parentElement.parentElement)" title="Редактировать">✏️</button>
                            <button class="control-btn" onclick="deleteElement(this.parentElement.parentElement)" title="Удалить">🗑️</button>
                        </div>
                        <div class="element-content">
                            <strong>😀 Эмодзи</strong><br>
                            <div class="emoji-picker">
                                <span class="emoji-option" onclick="selectEmoji(this, '😀')">😀</span>
                                <span class="emoji-option" onclick="selectEmoji(this, '🎉')">🎉</span>
                                <span class="emoji-option" onclick="selectEmoji(this, '🔥')">🔥</span>
                                <span class="emoji-option" onclick="selectEmoji(this, '✨')">✨</span>
                                <span class="emoji-option" onclick="selectEmoji(this, '🏖️')">🏖️</span>
                                <span class="emoji-option" onclick="selectEmoji(this, '✈️')">✈️</span>
                                <span class="emoji-option" onclick="selectEmoji(this, '🌴')">🌴</span>
                                <span class="emoji-option" onclick="selectEmoji(this, '🏨')">🏨</span>
                            </div>
                            <div class="selected-emoji" style="font-size: 48px; text-align: center; margin: 10px;">😀</div>
                        </div>
                    `;
                    break;
            }
            
            element.innerHTML = content;
            canvas.appendChild(element);
            
            // Автоматически выделяем новый элемент
            selectElement(element);
            updatePreview();
        }
        
        // Выбор элемента для редактирования
        function selectElement(element) {
            // Снимаем выделение с предыдущего элемента
            if (selectedElement) {
                selectedElement.classList.remove('selected');
            }
            
            // Выделяем новый элемент
            selectedElement = element;
            element.classList.add('selected');
            
            // Показываем панель свойств
            showProperties(element);
        }
        
        // Показ панели свойств
        function showProperties(element) {
            const panel = document.getElementById('propertiesPanel');
            const type = element.getAttribute('data-type');
            
            let propertiesHtml = '';
            
            switch (type) {
                case 'text':
                    propertiesHtml = `
                        <h4>📝 Свойства текста</h4>
                        <div class="form-group">
                            <label>Текст:</label>
                            <textarea class="text-editor" oninput="updateElementText(this)" placeholder="Введите текст...">${element.querySelector('.editable-text').textContent}</textarea>
                        </div>
                        <div class="form-group">
                            <label>Форматирование:</label>
                            <button class="btn" onclick="formatText('bold')"><b>Б</b></button>
                            <button class="btn" onclick="formatText('italic')"><i>И</i></button>
                            <button class="btn" onclick="formatText('code')">Код</button>
                        </div>
                    `;
                    break;
                    
                case 'media':
                    const mediaUrl = element.querySelector('.media-url').value;
                    propertiesHtml = `
                        <h4>🖼️ Свойства медиа</h4>
                        <div class="form-group">
                            <label>URL медиа:</label>
                            <input type="url" value="${mediaUrl}" oninput="updateElementMedia(this)" placeholder="https://example.com/image.jpg">
                        </div>
                        <div class="form-group">
                            <label>Загрузить файл:</label>
                            <input type="file" accept="image/*,video/*" onchange="uploadElementMedia(this)">
                        </div>
                        <div class="form-group">
                            <label>Тип медиа:</label>
                            <select onchange="updatePostType()">
                                <option value="photo">Фотография</option>
                                <option value="video">Видео</option>
                                <option value="animation">GIF/Анимация</option>
                            </select>
                        </div>
                    `;
                    break;
                    
                case 'buttons':
                    propertiesHtml = `
                        <h4>🔘 Свойства кнопок</h4>
                        <div class="form-group">
                            <button class="btn btn-success" onclick="addButtonToSelected()">+ Добавить кнопку</button>
                            <button class="btn btn-warning" onclick="addButtonRow()">+ Новый ряд</button>
                        </div>
                        <div class="form-group">
                            <label>Стиль кнопок:</label>
                            <select onchange="updateButtonStyle(this.value)">
                                <option value="default">Обычный</option>
                                <option value="primary">Основной</option>
                                <option value="success">Успех</option>
                            </select>
                        </div>
                    `;
                    break;
                    
                case 'emoji':
                    propertiesHtml = `
                        <h4>😀 Свойства эмодзи</h4>
                        <div class="form-group">
                            <label>Размер:</label>
                            <input type="range" min="24" max="72" value="48" oninput="updateEmojiSize(this.value)">
                            <span id="emojiSizeValue">48px</span>
                        </div>
                        <div class="form-group">
                            <label>Выравнивание:</label>
                            <select onchange="updateEmojiAlign(this.value)">
                                <option value="center">По центру</option>
                                <option value="left">Слева</option>
                                <option value="right">Справа</option>
                            </select>
                        </div>
                    `;
                    break;
            }
            
            panel.innerHTML = propertiesHtml;
        }
        
        // Функции для работы с текстом
        function updateElementText(textarea) {
            if (selectedElement) {
                const editableText = selectedElement.querySelector('.editable-text');
                editableText.textContent = textarea.value;
                updatePreview();
            }
        }
        
        function formatText(format) {
            if (selectedElement) {
                const editableText = selectedElement.querySelector('.editable-text');
                const text = editableText.textContent;
                
                switch (format) {
                    case 'bold':
                        editableText.innerHTML = `<b>${text}</b>`;
                        break;
                    case 'italic':
                        editableText.innerHTML = `<i>${text}</i>`;
                        break;
                    case 'code':
                        editableText.innerHTML = `<code>${text}</code>`;
                        break;
                }
                updatePreview();
            }
        }
        
        // Функции для работы с медиа
        function selectMedia(element) {
            element.querySelector('input[type="file"]').click();
        }
        
        function handleMediaUpload(input) {
            if (input.files && input.files[0]) {
                const file = input.files[0];
                
                // Здесь бы была загрузка на сервер
                // Для демо используем локальный URL
                const reader = new FileReader();
                reader.onload = function(e) {
                    const mediaUpload = input.parentElement;
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.style.maxWidth = '100%';
                    img.style.borderRadius = '5px';
                    
                    mediaUpload.innerHTML = '';
                    mediaUpload.appendChild(img);
                    
                    // Обновляем поле URL
                    const urlInput = input.parentElement.parentElement.querySelector('.media-url');
                    urlInput.value = e.target.result;
                    
                    updatePreview();
                };
                reader.readAsDataURL(file);
            }
        }
        
        function updateMediaFromUrl(input) {
            const url = input.value;
            if (url) {
                const mediaUpload = input.parentElement.querySelector('.media-upload');
                
                if (url.match(/\.(jpeg|jpg|gif|png|webp)$/i)) {
                    const img = document.createElement('img');
                    img.src = url;
                    img.style.maxWidth = '100%';
                    img.style.borderRadius = '5px';
                    img.onerror = function() {
                        mediaUpload.innerHTML = '<div style="color: red;">Ошибка загрузки изображения</div>';
                    };
                    
                    mediaUpload.innerHTML = '';
                    mediaUpload.appendChild(img);
                } else if (url.match(/\.(mp4|webm|mov)$/i)) {
                    const video = document.createElement('video');
                    video.src = url;
                    video.controls = true;
                    video.style.maxWidth = '100%';
                    video.style.borderRadius = '5px';
                    
                    mediaUpload.innerHTML = '';
                    mediaUpload.appendChild(video);
                }
                
                updatePreview();
            }
        }
        
        // Функции для работы с кнопками
        function addButton(container) {
            const buttonItem = document.createElement('div');
            buttonItem.className = 'button-item';
            buttonItem.innerHTML = `
                <input type="text" placeholder="Текст кнопки" value="Новая кнопка" oninput="updatePreview()">
                <select onchange="updatePreview()">
                    <option value="callback">Действие</option>
                    <option value="url">Ссылка</option>
                </select>
                <input type="text" placeholder="Значение" value="new_action" oninput="updatePreview()">
                <button class="control-btn" onclick="removeButton(this)">×</button>
            `;
            
            container.insertBefore(buttonItem, container.lastElementChild);
            updatePreview();
        }
        
        function removeButton(btn) {
            btn.parentElement.remove();
            updatePreview();
        }
        
        // Функции для работы с эмодзи
        function selectEmoji(span, emoji) {
            const emojiElement = span.closest('.element-content').querySelector('.selected-emoji');
            emojiElement.textContent = emoji;
            updatePreview();
        }
        
        function updateEmojiSize(size) {
            document.getElementById('emojiSizeValue').textContent = size + 'px';
            if (selectedElement) {
                const emojiElement = selectedElement.querySelector('.selected-emoji');
                emojiElement.style.fontSize = size + 'px';
            }
        }
        
        function updateEmojiAlign(align) {
            if (selectedElement) {
                const emojiElement = selectedElement.querySelector('.selected-emoji');
                emojiElement.style.textAlign = align;
            }
        }
        
        // Удаление элемента
        function deleteElement(element) {
            if (confirm('Удалить этот элемент?')) {
                if (selectedElement === element) {
                    selectedElement = null;
                    document.getElementById('propertiesPanel').innerHTML = '<div style="text-align: center; color: #666; padding: 20px;">Выберите элемент для редактирования</div>';
                }
                element.remove();
                updatePreview();
                
                // Если холст пустой, показываем placeholder
                const canvas = document.getElementById('canvas');
                if (canvas.children.length === 0) {
                    canvas.innerHTML = '<div style="text-align: center; color: #666; padding: 50px;">Перетащите компоненты сюда или выберите шаблон</div>';
                }
            }
        }
        
        // Обновление превью Telegram
        function updatePreview() {
            const canvas = document.getElementById('canvas');
            const elements = canvas.querySelectorAll('.post-element');
            
            let text = '';
            let mediaUrl = '';
            let buttons = [];
            
            elements.forEach(element => {
                const type = element.getAttribute('data-type');
                
                switch (type) {
                    case 'text':
                        const textContent = element.querySelector('.editable-text');
                        if (textContent) {
                            text += textContent.innerHTML + '\n';
                        }
                        break;
                        
                    case 'media':
                        const urlInput = element.querySelector('.media-url');
                        if (urlInput && urlInput.value) {
                            mediaUrl = urlInput.value;
                        }
                        break;
                        
                    case 'buttons':
                        const buttonItems = element.querySelectorAll('.button-item');
                        const buttonRow = [];
                        
                        buttonItems.forEach(item => {
                            const inputs = item.querySelectorAll('input');
                            const select = item.querySelector('select');
                            
                            if (inputs[0] && inputs[0].value.trim()) {
                                const button = {
                                    text: inputs[0].value
                                };
                                
                                if (select.value === 'url') {
                                    button.url = inputs[1].value;
                                } else {
                                    button.callback_data = inputs[1].value;
                                }
                                
                                buttonRow.push(button);
                            }
                        });
                        
                        if (buttonRow.length > 0) {
                            buttons.push(buttonRow);
                        }
                        break;
                        
                    case 'emoji':
                        const emojiElement = element.querySelector('.selected-emoji');
                        if (emojiElement) {
                            text += emojiElement.textContent + ' ';
                        }
                        break;
                }
            });
            
            // Обновляем превью
            const previewText = document.getElementById('previewText');
            const previewMedia = document.getElementById('previewMedia');
            const previewButtons = document.getElementById('previewButtons');
            
            previewText.innerHTML = text || 'Здесь будет превью вашего поста';
            
            // Медиа превью
            if (mediaUrl) {
                previewMedia.style.display = 'block';
                if (mediaUrl.match(/\.(jpeg|jpg|gif|png|webp)$/i)) {
                    previewMedia.innerHTML = `<img src="${mediaUrl}" class="telegram-media" alt="Медиа">`;
                } else if (mediaUrl.match(/\.(mp4|webm|mov)$/i)) {
                    previewMedia.innerHTML = `<video class="telegram-media" controls><source src="${mediaUrl}"></video>`;
                }
            } else {
                previewMedia.style.display = 'none';
            }
            
            // Кнопки превью
            previewButtons.innerHTML = '';
            buttons.forEach(row => {
                const rowDiv = document.createElement('div');
                rowDiv.className = 'telegram-button-row';
                
                row.forEach(button => {
                    const btnElement = document.createElement('span');
                    btnElement.className = 'telegram-button';
                    btnElement.textContent = button.text;
                    rowDiv.appendChild(btnElement);
                });
                
                previewButtons.appendChild(rowDiv);
            });
            
            // Обновляем данные поста
            currentPost = {
                title: document.getElementById('postTitle').value,
                type: document.getElementById('postType').value,
                text: text.trim(),
                media_url: mediaUrl,
                buttons: buttons
            };
        }
        
        // Загрузка шаблона
        function loadTemplate(templateId) {
            if (!templateId) {
                clearCanvas();
                return;
            }
            
            const template = templates[templateId];
            if (!template) return;
            
            clearCanvas();
            
            // Устанавливаем данные поста
            document.getElementById('postTitle').value = template.name;
            document.getElementById('postType').value = template.type;
            
            // Добавляем текст если есть
            if (template.text) {
                addComponent('text');
                const textElement = document.querySelector('.post-element[data-type="text"]:last-child .editable-text');
                if (textElement) {
                    textElement.innerHTML = template.text;
                }
            }
            
            // Добавляем медиа если есть
            if (template.media_url) {
                addComponent('media');
                const mediaElement = document.querySelector('.post-element[data-type="media"]:last-child .media-url');
                if (mediaElement) {
                    mediaElement.value = template.media_url;
                    updateMediaFromUrl(mediaElement);
                }
            }
            
            // Добавляем кнопки если есть
            if (template.buttons && template.buttons.length > 0) {
                addComponent('buttons');
                const buttonElement = document.querySelector('.post-element[data-type="buttons"]:last-child .button-editor');
                
                if (buttonElement) {
                    // Очищаем дефолтную кнопку
                    buttonElement.innerHTML = '<button class="btn" onclick="addButton(this.parentElement)" style="margin-top: 10px;">+ Добавить кнопку</button>';
                    
                    // Добавляем кнопки из шаблона
                    template.buttons.forEach(row => {
                        row.forEach(button => {
                            const buttonItem = document.createElement('div');
                            buttonItem.className = 'button-item';
                            buttonItem.innerHTML = `
                                <input type="text" placeholder="Текст кнопки" value="${button.text}" oninput="updatePreview()">
                                <select onchange="updatePreview()">
                                    <option value="callback" ${button.callback_data ? 'selected' : ''}>Действие</option>
                                    <option value="url" ${button.url ? 'selected' : ''}>Ссылка</option>
                                </select>
                                <input type="text" placeholder="Значение" value="${button.url || button.callback_data || ''}" oninput="updatePreview()">
                                <button class="control-btn" onclick="removeButton(this)">×</button>
                            `;
                            buttonElement.insertBefore(buttonItem, buttonElement.lastElementChild);
                        });
                    });
                }
            }
            
            updatePreview();
        }
        
        // Очистка холста
        function clearCanvas() {
            const canvas = document.getElementById('canvas');
            canvas.innerHTML = '<div style="text-align: center; color: #666; padding: 50px;">Перетащите компоненты сюда или выберите шаблон</div>';
            selectedElement = null;
            document.getElementById('propertiesPanel').innerHTML = '<div style="text-align: center; color: #666; padding: 20px;">Выберите элемент для редактирования</div>';
            updatePreview();
        }
        
        // Обновление типа поста
        function updatePostType() {
            updatePreview();
        }
        
        // Функции для сохранения и отправки
        function savePost() {
            document.getElementById('savePostData').value = JSON.stringify(currentPost);
            return true;
        }
        
        function schedulePost() {
            document.getElementById('schedulePostData').value = JSON.stringify(currentPost);
            return true;
        }
        
        function sendPost() {
            document.getElementById('sendPostData').value = JSON.stringify(currentPost);
            return confirm('Отправить пост немедленно?');
        }
        
        function toggleScheduleForm() {
            const form = document.getElementById('scheduleForm');
            form.style.display = form.style.display === 'none' ? 'block' : 'none';
        }
        
        function toggleSendForm() {
            const form = document.getElementById('sendForm');
            form.style.display = form.style.display === 'none' ? 'block' : 'none';
        }
        
        function previewPost() {
            updatePreview();
            alert('Превью обновлено! Посмотрите в правую панель.');
        }
        
        // Инициализация
        document.addEventListener('DOMContentLoaded', function() {
            updatePreview();
            
            // Устанавливаем минимальную дату для планирования
            const dateInputs = document.querySelectorAll('input[type="date"]');
            dateInputs.forEach(input => {
                input.min = new Date().toISOString().split('T')[0];
            });
        });
    </script>
</body>
</html>
                    content = `
                        <div class="element-controls">
                            <button class="control-btn" onclick="editElement(this.parentElement.parentElement)" title="Редактировать">✏️</button>
                            <button class="control-btn" onclick="deleteElement(this.parentElement.parentElement)" title="Удалить">🗑️</button>
                        </div>