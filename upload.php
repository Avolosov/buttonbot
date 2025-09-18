<?php
require_once 'config.php';
require_once 'functions.php';

session_start();

// Строгая проверка авторизации
if (!isset($_SESSION['admin']) || !$_SESSION['admin'] || !isset($_SESSION['admin_time'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Не авторизован']);
    exit;
}

// Проверка времени сессии (максимум 4 часа)
if (time() - $_SESSION['admin_time'] > 14400) {
    session_destroy();
    http_response_code(403);
    echo json_encode(['error' => 'Сессия истекла']);
    exit;
}

// Обновляем время последней активности
$_SESSION['admin_time'] = time();

// Проверка метода запроса
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Метод не разрешен']);
    exit;
}

// Проверка наличия файла
if (!isset($_FILES['media']) || empty($_FILES['media']['tmp_name'])) {
    echo json_encode(['error' => 'Файл не был загружен']);
    exit;
}

$file = $_FILES['media'];

// Валидация файла
$validation_errors = validateUploadedFile($file);
if (!empty($validation_errors)) {
    echo json_encode(['error' => implode('; ', $validation_errors)]);
    exit;
}

// Создание директории загрузки если её нет
if (!is_dir(UPLOAD_DIR)) {
    if (!mkdir(UPLOAD_DIR, 0755, true)) {
        logMessage('Failed to create upload directory: ' . UPLOAD_DIR, 'ERROR');
        echo json_encode(['error' => 'Не удалось создать директорию загрузки']);
        exit;
    }
}

// Генерация безопасного имени файла
$safe_filename = generateSecureFilename($file['name']);
$filepath = UPLOAD_DIR . $safe_filename;

// Перемещение файла с проверкой
if (!move_uploaded_file($file['tmp_name'], $filepath)) {
    logMessage('Failed to move uploaded file to: ' . $filepath, 'ERROR');
    echo json_encode(['error' => 'Не удалось сохранить файл']);
    exit;
}

// Установка правильных прав доступа
chmod($filepath, 0644);

// Создание .htaccess для защиты от выполнения PHP файлов в uploads
$htaccess_content = "Options -ExecCGI\nAddHandler cgi-script .php .pl .py .jsp .asp .sh .cgi\nOptions -Indexes\n";
$htaccess_path = UPLOAD_DIR . '.htaccess';

if (!file_exists($htaccess_path)) {
    file_put_contents($htaccess_path, $htaccess_content);
}

// Формирование URL файла
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$script_dir = dirname($_SERVER['REQUEST_URI']);
$file_url = $protocol . '://' . $host . $script_dir . '/' . $filepath;

// Логирование успешной загрузки
logMessage("File uploaded successfully: {$safe_filename} by admin from IP: " . 
           ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR']), 'INFO');

// Возвращение информации о файле
echo json_encode([
    'success' => true,
    'url' => $file_url,
    'filename' => $safe_filename,
    'original_name' => $file['name'],
    'type' => $file['type'],
    'size' => $file['size'],
    'size_formatted' => formatBytes($file['size']),
    'upload_time' => date('Y-m-d H:i:s')
]);

// Функция для форматирования размера файла
function formatBytes($bytes, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    
    return round($bytes, $precision) . ' ' . $units[$i];
}
?>