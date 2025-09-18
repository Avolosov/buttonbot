<?php
require_once 'functions.php';

session_start();

// Простая авторизация
$admin_password = 'AnexTour_2025';

if (isset($_POST['login'])) {
    if ($_POST['password'] === $admin_password) {
        $_SESSION['admin'] = true;
    } else {
        $error = "Неверный пароль!";
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: button_editor.php');
    exit;
}

// Загрузка шаблонов
$templates_file = 'templates.json';
if (!file_exists($templates_file)) {
    $default_templates = [
        'main_menu' => [
            'name' => 'Главное меню',
            'type' => 'text', // text, photo, video, animation
            'text' => '🏖️ <b>Добро пожаловать в наше турагентство!</b>\n\nВыберите интересующий вас вариант:',
            'media_url' => '',
            'buttons' => [
                [
                    ['text' => '📱 СВЯЗАТЬСЯ С МЕНЕДЖЕРОМ', 'type' => 'url', 'value' => 'https://t.me/your_manager']
                ],
                [
                    ['text' => '👑 ПОДОБРАТЬ ТУР', 'type' => 'callback', 'value' => 'select_tour']
                ],
                [
                    ['text' => '✨ БОЛЬШЕ ТУРОВ НА САЙТЕ', 'type' => 'url', 'value' => 'https://yoursite.com']
                ]
            ]
        ],
        'beach_promo' => [
            'name' => 'Пляжный отдых с фото',
            'type' => 'photo',
            'text' => '🏖️ <b>ПЛЯЖНЫЙ ОТДЫХ 2024!</b>\n\n🌊 Лучшие пляжи мира ждут вас!\n✈️ Вылеты каждый день\n🏨 Отели 4-5 звезд\n\n🔥 Раннее бронирование -20%!',
            'media_url' => 'https://images.unsplash.com/photo-1506905925346-21bda4d32df4?w=800',
            'buttons' => [
                [
                    ['text' => '🏖️ ТУРЦИЯ', 'type' => 'callback', 'value' => 'turkey'],
                    ['text' => '🏝️ МАЛЬДИВЫ', 'type' => 'callback', 'value' => 'maldives']
                ],
                [
                    ['text' => '📞 ЗАБРОНИРОВАТЬ', 'type' => 'url', 'value' => 'https://t.me/your_manager']
                ]
            ]
        ]
    ];
    file_put_contents($templates_file, json_encode($default_templates, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

$templates = json_decode(file_get_contents($templates_file), true);

// Обработка действий
$message = '';
if (isset($_SESSION['admin']) && $_SESSION['admin']) {
    
    // Сохранение шаблона
    if (isset($_POST['save_template'])) {
        $template_id = $_POST['template_id'];
        $template_name = $_POST['template_name'];
        $template_type = $_POST['template_type'];
        $template_text = $_POST['template_text'];
        $media_url = $_POST['media_url'];
        $buttons_data = json_decode($_POST['buttons_json'], true);
        
        $templates[$template_id] = [
            'name' => $template_name,
            'type' => $template_type,
            'text' => $template_text,
            'media_url' => $media_url,
            'buttons' => $buttons_data
        ];
        
        file_put_contents($templates_file, json_encode($templates, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $message = "✅ Шаблон '{$template_name}' сохранен!";
    }
    
    // Отправка черновика в группу
    if (isset($_POST['send_draft'])) {
        $group_id = $_POST['group_id'];
        $template_type = $_POST['template_type'];
        $template_text = $_POST['template_text'];
        $media_url = $_POST['media_url'];
        $buttons_data = json_decode($_POST['buttons_json'], true);
        
        // Добавляем пометку "ЧЕРНОВИК"
        $draft_text = "📝 <b>ЧЕРНОВИК</b> (предварительный просмотр)\n\n" . $template_text;
        
        $response = false;
        switch ($template_type) {
            case 'photo':
                if (!empty($media_url)) {
                    $response = sendPhotoWithButtons($group_id, $media_url, $draft_text, $buttons_data);
                } else {
                    $response = sendMessageWithButtons($group_id, $draft_text, $buttons_data);
                }
                break;
                
            case 'video':
                if (!empty($media_url)) {
                    $response = sendVideoWithButtons($group_id, $media_url, $draft_text, $buttons_data);
                } else {
                    $response = sendMessageWithButtons($group_id, $draft_text, $buttons_data);
                }
                break;
                
            case 'animation':
                if (!empty($media_url)) {
                    $response = sendAnimationWithButtons($group_id, $media_url, $draft_text, $buttons_data);
                } else {
                    $response = sendMessageWithButtons($group_id, $draft_text, $buttons_data);
                }
                break;
                
            default:
                $response = sendMessageWithButtons($group_id, $draft_text, $buttons_data);
        }
        
        if ($response && $response['ok']) {
            $message = "✅ Черновик отправлен в группу!";
        } else {
            $message = "❌ Ошибка отправки: " . ($response['description'] ?? 'Неизвестная ошибка');
        }
    }
    
    // Отправка финальной версии
    if (isset($_POST['send_final'])) {
        $template_id = $_POST['template_id'];
        $group_id = $_POST['group_id'];
        
        if (isset($templates[$template_id])) {
            $template = $templates[$template_id];
            
            $response = false;
            switch ($template['type']) {
                case 'photo':
                    if (!empty($template['media_url'])) {
                        $response = sendPhotoWithButtons($group_id, $template['media_url'], $template['text'], $template['buttons']);
                    } else {
                        $response = sendMessageWithButtons($group_id, $template['text'], $template['buttons']);
                    }
                    break;
                    
                case 'video':
                    if (!empty($template['media_url'])) {
                        $response = sendVideoWithButtons($group_id, $template['media_url'], $template['text'], $template['buttons']);
                    } else {
                        $response = sendMessageWithButtons($group_id, $template['text'], $template['buttons']);
                    }
                    break;
                    
                case 'animation':
                    if (!empty($template['media_url'])) {
                        $response = sendAnimationWithButtons($group_id, $template['media_url'], $template['text'], $template['buttons']);
                    } else {
                        $response = sendMessageWithButtons($group_id, $template['text'], $template['buttons']);
                    }
                    break;
                    
                default:
                    $response = sendMessageWithButtons($group_id, $template['text'], $template['buttons']);
            }
            
            if ($response && $response['ok']) {
                $message = "✅ Финальное сообщение отправлено в группу!";
            } else {
                $message = "❌ Ошибка отправки: " . ($response['description'] ?? 'Неизвестная ошибка');
            }
        }
    }
    
    // Удаление шаблона
    if (isset($_POST['delete_template'])) {
        $template_id = $_POST['template_id'];
        if (isset($templates[$template_id])) {
            $template_name = $templates[$template_id]['name'];
            unset($templates[$template_id]);
            file_put_contents($templates_file, json_encode($templates, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $message = "✅ Шаблон '{$template_name}' удален!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Медиа-редактор Telegram бота</title>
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
            max-width: 1400px;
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
            display: flex;
            min-height: 80vh;
        }
        
        .sidebar {
            width: 280px;
            background: #f8f9fa;
            border-right: 1px solid #dee2e6;
            padding: 20px;
        }
        
        .editor-area {
            flex: 1;
            padding: 20px;
            max-width: 600px;
        }
        
        .preview-area {
            width: 350px;
            background: #f8f9fa;
            border-left: 1px solid #dee2e6;
            padding: 20px;
        }
        
        .template-list {
            list-style: none;
        }
        
        .template-item {
            background: white;
            margin: 10px 0;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #dee2e6;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
        }
        
        .template-item:hover {
            border-color: #2196F3;
            transform: translateY(-2px);
        }
        
        .template-item.active {
            border-color: #2196F3;
            background: #e3f2fd;
        }
        
        .template-type-badge {
            position: absolute;
            top: 5px;
            right: 5px;
            background: #2196F3;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: bold;
        }
        
        .template-type-badge.photo { background: #4CAF50; }
        .template-type-badge.video { background: #FF9800; }
        .template-type-badge.animation { background: #9C27B0; }
        .template-type-badge.text { background: #607D8B; }
        
        .template-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
            padding-right: 50px;
        }
        
        .template-preview {
            font-size: 12px;
            color: #666;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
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
        
        textarea {
            resize: vertical;
            min-height: 100px;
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
        
        .btn-success {
            background: linear-gradient(135deg, #4CAF50, #45a049);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #f44336, #e91e63);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #ff9800, #f57c00);
        }
        
        .btn-draft {
            background: linear-gradient(135deg, #9C27B0, #E91E63);
        }
        
        .btn-small {
            padding: 8px 16px;
            font-size: 12px;
        }
        
        .media-preview {
            margin: 10px 0;
            border: 1px solid #ddd;
            border-radius: 8px;
            overflow: hidden;
            max-width: 100%;
        }
        
        .media-preview img,
        .media-preview video {
            width: 100%;
            height: auto;
            max-height: 200px;
            object-fit: cover;
        }
        
        .media-upload-area {
            border: 2px dashed #ddd;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            margin: 10px 0;
            transition: border-color 0.3s;
        }
        
        .media-upload-area:hover {
            border-color: #2196F3;
        }
        
        .media-upload-area.dragover {
            border-color: #4CAF50;
            background: #f0f8f0;
        }
        
        .button-editor {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
            background: #f8f9fa;
        }
        
        .button-row {
            display: flex;
            align-items: center;
            margin: 10px 0;
            padding: 15px;
            background: white;
            border-radius: 8px;
            border: 1px solid #dee2e6;
        }
        
        .button-in-row {
            flex: 1;
            margin: 0 5px;
            padding: 10px;
            background: #e3f2fd;
            border: 1px solid #2196F3;
            border-radius: 6px;
            position: relative;
        }
        
        .button-controls {
            display: flex;
            gap: 10px;
            margin-left: 10px;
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
            transition: background 0.3s;
        }
        
        .telegram-button:hover {
            background: #1976D2;
        }
        
        .telegram-button-row {
            display: flex;
            justify-content: center;
            margin: 5px 0;
            padding: 0 15px 15px 15px;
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
        
        .button-type-select {
            margin: 5px 0;
        }
        
        .button-input {
            margin: 5px 0;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 12px;
        }
        
        .add-button-controls {
            text-align: center;
            margin: 15px 0;
        }
        
        .group-send-form {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .draft-send-form {
            background: #e8f5e8;
            border: 1px solid #b8e6b8;
            border-radius: 8px;
            padding: 15px;
            margin: 20px 0;
        }
        
        .media-type-selector {
            display: flex;
            gap: 10px;
            margin: 10px 0;
        }
        
        .media-type-btn {
            padding: 8px 16px;
            border: 2px solid #ddd;
            background: white;
            border-radius: 20px;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 12px;
        }
        
        .media-type-btn.active {
            border-color: #2196F3;
            background: #e3f2fd;
            color: #2196F3;
        }
        
        .url-examples {
            font-size: 11px;
            color: #666;
            margin-top: 5px;
        }
        
        .url-examples a {
            color: #2196F3;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎨 Медиа-редактор Telegram</h1>
            <div style="font-size: 14px; margin-top: 5px;">Создавайте посты с фото, видео и кнопками</div>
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
                    <div class="alert alert-error"><?= $error ?></div>
                <?php endif; ?>
                
                <form method="post">
                    <div class="form-group">
                        <label>Пароль администратора:</label>
                        <input type="password" name="password" required>
                    </div>
                    <button type="submit" name="login" class="btn">Войти</button>
                </form>
            </div>
            
        <?php else: ?>
            <!-- Медиа-редактор -->
            
            <?php if ($message): ?>
                <div style="padding: 20px;">
                    <div class="alert <?= strpos($message, '✅') !== false ? 'alert-success' : 'alert-error' ?>">
                        <?= $message ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <div class="main-content">
                <!-- Боковая панель с шаблонами -->
                <div class="sidebar">
                    <h3 class="section-title">📋 Шаблоны</h3>
                    
                    <button class="btn btn-success" onclick="createNewTemplate()">➕ Новый шаблон</button>
                    
                    <ul class="template-list" id="templateList">
                        <?php foreach ($templates as $id => $template): ?>
                            <li class="template-item" data-template-id="<?= $id ?>" onclick="loadTemplate('<?= $id ?>')">
                                <div class="template-type-badge <?= $template['type'] ?>">
                                    <?php
                                    $type_icons = [
                                        'text' => '💬',
                                        'photo' => '📷',
                                        'video' => '🎥',
                                        'animation' => '🎞️'
                                    ];
                                    echo $type_icons[$template['type']] ?? '💬';
                                    ?>
                                </div>
                                <div class="template-name"><?= htmlspecialchars($template['name']) ?></div>
                                <div class="template-preview"><?= htmlspecialchars(substr(strip_tags($template['text']), 0, 40)) ?>...</div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <!-- Область редактирования -->
                <div class="editor-area">
                    <form id="templateForm" method="post">
                        <input type="hidden" id="templateId" name="template_id" value="">
                        <input type="hidden" id="buttonsJson" name="buttons_json" value="">
                        
                        <div class="form-group">
                            <label for="templateName">Название шаблона:</label>
                            <input type="text" id="templateName" name="template_name" placeholder="Например: Летняя акция с фото" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Тип контента:</label>
                            <div class="media-type-selector">
                                <div class="media-type-btn active" data-type="text" onclick="selectMediaType('text')">
                                    💬 Текст
                                </div>
                                <div class="media-type-btn" data-type="photo" onclick="selectMediaType('photo')">
                                    📷 Фото
                                </div>
                                <div class="media-type-btn" data-type="video" onclick="selectMediaType('video')">
                                    🎥 Видео
                                </div>
                                <div class="media-type-btn" data-type="animation" onclick="selectMediaType('animation')">
                                    🎞️ GIF
                                </div>
                            </div>
                            <select id="templateType" name="template_type" style="display: none;">
                                <option value="text">Текст</option>
                                <option value="photo">Фото</option>
                                <option value="video">Видео</option>
                                <option value="animation">GIF/Анимация</option>
                            </select>
                        </div>
                        
                        <!-- Область для медиафайлов -->
                        <div class="form-group" id="mediaSection" style="display: none;">
                            <label for="mediaUrl">URL медиафайла:</label>
                            <input type="url" id="mediaUrl" name="media_url" placeholder="https://example.com/image.jpg">
                            <div class="url-examples">
                                💡 Примеры: 
                                <a href="#" onclick="insertExampleUrl('photo')">Фото Unsplash</a> | 
                                <a href="#" onclick="insertExampleUrl('video')">Видео</a> | 
                                <a href="#" onclick="insertExampleUrl('gif')">GIF</a>
                            </div>
                            
                            <div class="media-upload-area" id="mediaUploadArea">
                                <div>📎 Перетащите файл сюда или вставьте URL выше</div>
                                <div style="font-size: 12px; color: #666; margin-top: 10px;">
                                    Поддерживаются: JPG, PNG, GIF, MP4, WEBM
                                </div>
                            </div>
                            
                            <div id="mediaPreview" class="media-preview" style="display: none;"></div>
                        </div>
                        
                        <div class="form-group">
                            <label for="templateText">Текст сообщения:</label>
                            <textarea id="templateText" name="template_text" placeholder="Введите текст сообщения. Можно использовать HTML теги: <b>жирный</b>, <i>курсив</i>" rows="4"></textarea>
                        </div>
                        
                        <div class="section-title">🔘 Редактор кнопок</div>
                        
                        <div class="button-editor">
                            <div id="buttonRows"></div>
                            
                            <div class="add-button-controls">
                                <button type="button" class="btn btn-small" onclick="addButtonRow()">➕ Добавить ряд кнопок</button>
                            </div>
                        </div>
                        
                        <div style="text-align: center; margin: 20px 0;">
                            <button type="button" class="btn btn-warning" onclick="previewTemplate()">👁️ Обновить превью</button>
                            <button type="submit" name="save_template" class="btn btn-success">💾 Сохранить шаблон</button>
                            <button type="button" class="btn btn-danger" onclick="deleteCurrentTemplate()">🗑️ Удалить</button>
                        </div>
                    </form>
                    
                    <!-- Форма отправки черновика -->
                    <div class="draft-send-form">
                        <h4>📝 Отправить черновик в группу</h4>
                        <p style="font-size: 12px; color: #666; margin: 5px 0;">Черновик будет помечен как "ЧЕРНОВИК" для предварительного просмотра</p>
                        <form method="post" style="display: flex; gap: 10px; align-items: end;">
                            <input type="hidden" name="template_type" id="draftTemplateType" value="">
                            <input type="hidden" name="template_text" id="draftTemplateText" value="">
                            <input type="hidden" name="media_url" id="draftMediaUrl" value="">
                            <input type="hidden" name="buttons_json" id="draftButtonsJson" value="">
                            
                            <div class="form-group" style="flex: 1; margin: 0;">
                                <label>Chat ID группы:</label>
                                <input type="text" name="group_id" id="draftGroupId" placeholder="-1001234567890" required>
                            </div>
                            <button type="submit" name="send_draft" class="btn btn-draft">📝 Отправить черновик</button>
                        </form>
                    </div>
                    
                    <!-- Форма отправки финальной версии -->
                    <div class="group-send-form">
                        <h4>📤 Отправить финальную версию</h4>
                        <p style="font-size: 12px; color: #666; margin: 5px 0;">Отправляет сохраненный шаблон без пометки "ЧЕРНОВИК"</p>
                        <form method="post" style="display: flex; gap: 10px; align-items: end;">
                            <input type="hidden" name="template_id" id="sendTemplateId" value="">
                            <div class="form-group" style="flex: 1; margin: 0;">
                                <label>Chat ID группы:</label>
                                <input type="text" name="group_id" id="finalGroupId" placeholder="-1001234567890" required>
                                <small style="color: #666;">💡 Добавьте бота @userinfobot в группу для получения Chat ID</small>
                            </div>
                            <button type="submit" name="send_final" class="btn btn-success">📤 Отправить финал</button>
                        </form>
                    </div>
                </div>
                
                <!-- Область предварительного просмотра -->
                <div class="preview-area">
                    <h3 class="section-title">👁️ Предварительный просмотр</h3>
                    
                    <div class="telegram-preview">
                        <div class="telegram-message" id="previewMessage">
                            <div id="previewMedia" style="display: none;"></div>
                            <div class="telegram-text">
                                <div id="previewText">Выберите шаблон для предварительного просмотра</div>
                            </div>
                            <div id="previewButtons"></div>
                        </div>
                    </div>
                    
                    <div style="margin-top: 20px;">
                        <h4>📊 Статистика:</h4>
                        <div style="background: white; padding: 15px; border-radius: 8px; margin: 10px 0;">
                            <div>Тип: <span id="contentType">Текст</span></div>
                            <div>Символов в тексте: <span id="textLength">0</span></div>
                            <div>Количество кнопок: <span id="buttonCount">0</span></div>
                            <div>Рядов кнопок: <span id="rowCount">0</span></div>
                            <div>Медиафайл: <span id="mediaStatus">Нет</span></div>
                        </div>
                    </div>
                    
                    <div style="margin-top: 20px;">
                        <h4>💡 Советы:</h4>
                        <div style="background: white; padding: 15px; border-radius: 8px; margin: 10px 0; font-size: 12px;">
                            <div>• Используйте качественные изображения (минимум 800px)</div>
                            <div>• Видео не должно превышать 50MB</div>
                            <div>• GIF лучше оптимизировать для быстрой загрузки</div>
                            <div>• Тестируйте черновики перед финальной отправкой</div>
                        </div>
                    </div>
                </div>
            </div>
            
        <?php endif; ?>
    </div>
    
    <script>
        let currentTemplateId = '';
        let templates = <?= json_encode($templates) ?>;
        let buttonRowCounter = 0;
        
        // Примеры URL для разных типов медиа
        const exampleUrls = {
            photo: 'https://images.unsplash.com/photo-1506905925346-21bda4d32df4?w=800&q=80',
            video: 'https://sample-videos.com/zip/10/mp4/SampleVideo_1280x720_1mb.mp4',
            gif: 'https://media.giphy.com/media/3o7btPCcdNniyf0ArS/giphy.gif'
        };
        
        // Вставка примера URL
        function insertExampleUrl(type) {
            document.getElementById('mediaUrl').value = exampleUrls[type];
            updateMediaPreview();
        }
        
        // Выбор типа медиа
        function selectMediaType(type) {
            document.querySelectorAll('.media-type-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            document.querySelector(`[data-type="${type}"]`).classList.add('active');
            document.getElementById('templateType').value = type;
            
            const mediaSection = document.getElementById('mediaSection');
            if (type === 'text') {
                mediaSection.style.display = 'none';
            } else {
                mediaSection.style.display = 'block';
                updatePlaceholder(type);
            }
            
            updatePreview();
        }
        
        // Обновление placeholder для URL
        function updatePlaceholder(type) {
            const input = document.getElementById('mediaUrl');
            const placeholders = {
                photo: 'https://example.com/photo.jpg',
                video: 'https://example.com/video.mp4',
                animation: 'https://example.com/animation.gif'
            };
            input.placeholder = placeholders[type] || 'https://example.com/file';
        }
        
        // Обновление превью медиа
        function updateMediaPreview() {
            const url = document.getElementById('mediaUrl').value;
            const type = document.getElementById('templateType').value;
            const preview = document.getElementById('mediaPreview');
            
            if (!url) {
                preview.style.display = 'none';
                return;
            }
            
            preview.style.display = 'block';
            
            if (type === 'photo') {
                preview.innerHTML = `<img src="${url}" alt="Превью" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMjAwIiBoZWlnaHQ9IjEwMCIgZmlsbD0iI2RkZCIvPjx0ZXh0IHg9IjUwJSIgeT0iNTAlIiBmaWxsPSIjOTk5IiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBkb21pbmFudC1iYXNlbGluZT0iY2VudHJhbCI+T2hpYmthINDfyDPQsNOC0LfQsNCI</text></svg>'">`;
            } else if (type === 'video') {
                preview.innerHTML = `<video controls><source src="${url}" type="video/mp4">Ваш браузер не поддерживает видео.</video>`;
            } else if (type === 'animation') {
                preview.innerHTML = `<img src="${url}" alt="GIF превью" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMjAwIiBoZWlnaHQ9IjEwMCIgZmlsbD0iI2RkZCIvPjx0ZXh0IHg9IjUwJSIgeT0iNTAlIiBmaWxsPSIjOTk5IiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBkb21pbmFudC1iYXNlbGluZT0iY2VudHJhbCI+R0lGINC+0YDQuNCx0LrQsA==</text></svg>'">`;
            }
            
            updatePreview();
        }
        
        // Загрузка шаблона
        function loadTemplate(templateId) {
            currentTemplateId = templateId;
            const template = templates[templateId];
            
            document.getElementById('templateId').value = templateId;
            document.getElementById('templateName').value = template.name;
            document.getElementById('templateText').value = template.text;
            document.getElementById('mediaUrl').value = template.media_url || '';
            document.getElementById('sendTemplateId').value = templateId;
            
            // Устанавливаем тип медиа
            selectMediaType(template.type);
            
            // Обновляем превью медиа
            if (template.media_url) {
                updateMediaPreview();
            }
            
            // Очистка текущих кнопок
            document.getElementById('buttonRows').innerHTML = '';
            buttonRowCounter = 0;
            
            // Загрузка кнопок
            template.buttons.forEach(row => {
                addButtonRow(row);
            });
            
            // Активация элемента в списке
            document.querySelectorAll('.template-item').forEach(item => {
                item.classList.remove('active');
            });
            document.querySelector(`[data-template-id="${templateId}"]`).classList.add('active');
            
            updatePreview();
        }
        
        // Создание нового шаблона
        function createNewTemplate() {
            currentTemplateId = 'new_' + Date.now();
            document.getElementById('templateId').value = currentTemplateId;
            document.getElementById('templateName').value = '';
            document.getElementById('templateText').value = '';
            document.getElementById('mediaUrl').value = '';
            document.getElementById('sendTemplateId').value = currentTemplateId;
            
            // Сброс типа медиа
            selectMediaType('text');
            
            document.getElementById('buttonRows').innerHTML = '';
            buttonRowCounter = 0;
            
            // Добавляем один ряд по умолчанию
            addButtonRow();
            
            // Снимаем активацию
            document.querySelectorAll('.template-item').forEach(item => {
                item.classList.remove('active');
            });
            
            updatePreview();
        }
        
        // Добавление ряда кнопок (остается прежним)
        function addButtonRow(buttonsData = null) {
            buttonRowCounter++;
            const rowId = 'row_' + buttonRowCounter;
            
            const rowDiv = document.createElement('div');
            rowDiv.className = 'button-row';
            rowDiv.id = rowId;
            
            if (!buttonsData) {
                buttonsData = [
                    {text: 'Кнопка', type: 'callback', value: 'button_action'}
                ];
            }
            
            let buttonsHtml = '';
            buttonsData.forEach((buttonData, index) => {
                const buttonId = rowId + '_btn_' + index;
                buttonsHtml += `
                    <div class="button-in-row" id="${buttonId}">
                        <input type="text" class="button-input" placeholder="Текст кнопки" 
                               value="${buttonData.text}" onchange="updatePreview()">
                        <select class="button-type-select" onchange="toggleButtonValue(this); updatePreview()">
                            <option value="callback" ${buttonData.type === 'callback' ? 'selected' : ''}>Действие (callback)</option>
                            <option value="url" ${buttonData.type === 'url' ? 'selected' : ''}>Ссылка (URL)</option>
                        </select>
                        <input type="text" class="button-input" placeholder="Значение" 
                               value="${buttonData.value}" onchange="updatePreview()">
                        <button type="button" class="btn btn-danger btn-small" onclick="removeButton('${buttonId}')">×</button>
                    </div>
                `;
            });
            
            rowDiv.innerHTML = `
                ${buttonsHtml}
                <div class="button-controls">
                    <button type="button" class="btn btn-small" onclick="addButtonToRow('${rowId}')">+ Кнопка</button>
                    <button type="button" class="btn btn-danger btn-small" onclick="removeButtonRow('${rowId}')">Удалить ряд</button>
                </div>
            `;
            
            document.getElementById('buttonRows').appendChild(rowDiv);
            updatePreview();
        }
        
        // Добавление кнопки в ряд (остается прежним)
        function addButtonToRow(rowId) {
            const row = document.getElementById(rowId);
            const buttonIndex = row.querySelectorAll('.button-in-row').length;
            const buttonId = rowId + '_btn_' + buttonIndex;
            
            const buttonDiv = document.createElement('div');
            buttonDiv.className = 'button-in-row';
            buttonDiv.id = buttonId;
            buttonDiv.innerHTML = `
                <input type="text" class="button-input" placeholder="Текст кнопки" 
                       value="Новая кнопка" onchange="updatePreview()">
                <select class="button-type-select" onchange="toggleButtonValue(this); updatePreview()">
                    <option value="callback">Действие (callback)</option>
                    <option value="url">Ссылка (URL)</option>
                </select>
                <input type="text" class="button-input" placeholder="Значение" 
                       value="new_action" onchange="updatePreview()">
                <button type="button" class="btn btn-danger btn-small" onclick="removeButton('${buttonId}')">×</button>
            `;
            
            const controls = row.querySelector('.button-controls');
            row.insertBefore(buttonDiv, controls);
            updatePreview();
        }
        
        // Удаление кнопки (остается прежним)
        function removeButton(buttonId) {
            document.getElementById(buttonId).remove();
            updatePreview();
        }
        
        // Удаление ряда кнопок (остается прежним)
        function removeButtonRow(rowId) {
            document.getElementById(rowId).remove();
            updatePreview();
        }
        
        // Переключение типа кнопки (остается прежним)
        function toggleButtonValue(select) {
            const valueInput = select.nextElementSibling;
            if (select.value === 'url') {
                valueInput.placeholder = 'https://example.com';
                if (valueInput.value && !valueInput.value.startsWith('http')) {
                    valueInput.value = 'https://';
                }
            } else {
                valueInput.placeholder = 'callback_data';
            }
        }
        
        // Обновление предварительного просмотра
        function updatePreview() {
            const text = document.getElementById('templateText').value || 'Текст сообщения';
            const mediaUrl = document.getElementById('mediaUrl').value;
            const mediaType = document.getElementById('templateType').value;
            const buttonRows = document.querySelectorAll('.button-row');
            
            // Обновляем медиа
            const previewMedia = document.getElementById('previewMedia');
            if (mediaUrl && mediaType !== 'text') {
                previewMedia.style.display = 'block';
                
                if (mediaType === 'photo') {
                    previewMedia.innerHTML = `<img src="${mediaUrl}" class="telegram-media" alt="Медиа" onerror="this.style.display='none'">`;
                } else if (mediaType === 'video') {
                    previewMedia.innerHTML = `<video class="telegram-media" controls><source src="${mediaUrl}" type="video/mp4">Видео</video>`;
                } else if (mediaType === 'animation') {
                    previewMedia.innerHTML = `<img src="${mediaUrl}" class="telegram-media" alt="GIF" onerror="this.style.display='none'">`;
                }
            } else {
                previewMedia.style.display = 'none';
            }
            
            // Обновляем текст
            document.getElementById('previewText').innerHTML = text;
            
            // Обновляем кнопки
            const previewButtons = document.getElementById('previewButtons');
            previewButtons.innerHTML = '';
            
            let totalButtons = 0;
            buttonRows.forEach(row => {
                const rowDiv = document.createElement('div');
                rowDiv.className = 'telegram-button-row';
                
                const buttons = row.querySelectorAll('.button-in-row');
                buttons.forEach(button => {
                    const textInput = button.querySelector('input[type="text"]');
                    const typeSelect = button.querySelector('select');
                    
                    if (textInput.value.trim()) {
                        const btnElement = document.createElement('span');
                        btnElement.className = 'telegram-button';
                        btnElement.textContent = textInput.value;
                        
                        if (typeSelect.value === 'url') {
                            btnElement.style.background = '#2196F3';
                        } else {
                            btnElement.style.background = '#4CAF50';
                        }
                        
                        rowDiv.appendChild(btnElement);
                        totalButtons++;
                    }
                });
                
                if (rowDiv.children.length > 0) {
                    previewButtons.appendChild(rowDiv);
                }
            });
            
            // Обновляем статистику
            const typeLabels = {
                text: 'Текст',
                photo: 'Фото',
                video: 'Видео',
                animation: 'GIF'
            };
            
            document.getElementById('contentType').textContent = typeLabels[mediaType];
            document.getElementById('textLength').textContent = text.length;
            document.getElementById('buttonCount').textContent = totalButtons;
            document.getElementById('rowCount').textContent = previewButtons.children.length;
            document.getElementById('mediaStatus').textContent = mediaUrl ? 'Есть' : 'Нет';
            
            // Обновляем JSON и данные для черновика
            updateButtonsJson();
            updateDraftData();
        }
        
        // Обновление данных для черновика
        function updateDraftData() {
            document.getElementById('draftTemplateType').value = document.getElementById('templateType').value;
            document.getElementById('draftTemplateText').value = document.getElementById('templateText').value;
            document.getElementById('draftMediaUrl').value = document.getElementById('mediaUrl').value;
            document.getElementById('draftButtonsJson').value = document.getElementById('buttonsJson').value;
        }
        
        // Обновление JSON кнопок (остается прежним)
        function updateButtonsJson() {
            const buttonRows = document.querySelectorAll('.button-row');
            const buttonsArray = [];
            
            buttonRows.forEach(row => {
                const rowButtons = [];
                const buttons = row.querySelectorAll('.button-in-row');
                
                buttons.forEach(button => {
                    const textInput = button.querySelector('input[type="text"]');
                    const typeSelect = button.querySelector('select');
                    const valueInput = button.querySelectorAll('input[type="text"]')[1];
                    
                    if (textInput.value.trim()) {
                        if (typeSelect.value === 'url') {
                            rowButtons.push({
                                text: textInput.value,
                                url: valueInput.value
                            });
                        } else {
                            rowButtons.push({
                                text: textInput.value,
                                callback_data: valueInput.value
                            });
                        }
                    }
                });
                
                if (rowButtons.length > 0) {
                    buttonsArray.push(rowButtons);
                }
            });
            
            document.getElementById('buttonsJson').value = JSON.stringify(buttonsArray);
        }
        
        // Предварительный просмотр
        function previewTemplate() {
            updatePreview();
            alert('Предварительный просмотр обновлен! Посмотрите в правую панель.');
        }
        
        // Удаление текущего шаблона
        function deleteCurrentTemplate() {
            if (!currentTemplateId || currentTemplateId.startsWith('new_')) {
                alert('Выберите существующий шаблон для удаления');
                return;
            }
            
            if (confirm('Вы уверены, что хотите удалить этот шаблон?')) {
                const form = document.createElement('form');
                form.method = 'post';
                form.innerHTML = `
                    <input type="hidden" name="delete_template" value="1">
                    <input type="hidden" name="template_id" value="${currentTemplateId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Инициализация
        document.addEventListener('DOMContentLoaded', function() {
            // Если есть шаблоны, загружаем первый
            const firstTemplate = Object.keys(templates)[0];
            if (firstTemplate) {
                loadTemplate(firstTemplate);
            } else {
                createNewTemplate();
            }
            
            // Обработчики событий
            document.getElementById('templateText').addEventListener('input', updatePreview);
            document.getElementById('mediaUrl').addEventListener('input', updateMediaPreview);
            
            // Drag & Drop для медиафайлов
            const uploadArea = document.getElementById('mediaUploadArea');
            
            uploadArea.addEventListener('dragover', function(e) {
                e.preventDefault();
                uploadArea.classList.add('dragover');
            });
            
            uploadArea.addEventListener('dragleave', function(e) {
                e.preventDefault();
                uploadArea.classList.remove('dragover');
            });
            
            uploadArea.addEventListener('drop', function(e) {
                e.preventDefault();
                uploadArea.classList.remove('dragover');
                
                const files = e.dataTransfer.files;
                if (files.length > 0) {
                    // В реальном проекте здесь была бы загрузка файла на сервер
                    alert('Загрузка файлов пока не реализована.\nВставьте URL медиафайла в поле выше.');
                }
            });
            
            // Синхронизация Chat ID между формами
            document.getElementById('draftGroupId').addEventListener('input', function() {
                document.getElementById('finalGroupId').value = this.value;
            });
            
            document.getElementById('finalGroupId').addEventListener('input', function() {
                document.getElementById('draftGroupId').value = this.value;
            });
        });
    </script>
</body>
</html>