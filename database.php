<?php
require_once 'config.php';

// Создание подключения к базе данных
function createDatabaseConnection() {
    try {
        $dsn = "mysql:host=" . DB_HOST . ";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
        ]);
        
        // Создаем базу данных если её нет
        $pdo->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE " . DB_NAME);
        
        return $pdo;
    } catch (PDOException $e) {
        logMessage("Database connection failed: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Создание таблиц для отложенных постов
function createScheduledPostsTable($pdo) {
    $sql = "
        CREATE TABLE IF NOT EXISTS scheduled_posts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            template_id VARCHAR(100) NOT NULL,
            chat_id VARCHAR(50) NOT NULL,
            template_data JSON NOT NULL,
            scheduled_at DATETIME NOT NULL,
            status ENUM('pending', 'sent', 'failed', 'cancelled') DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            sent_at DATETIME NULL,
            error_message TEXT NULL,
            created_by VARCHAR(100) DEFAULT 'admin',
            repeat_type ENUM('none', 'daily', 'weekly', 'monthly') DEFAULT 'none',
            repeat_until DATE NULL,
            INDEX idx_scheduled_at (scheduled_at),
            INDEX idx_status (status),
            INDEX idx_chat_id (chat_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    
    try {
        $pdo->exec($sql);
        logMessage("Scheduled posts table created/verified", 'INFO');
        return true;
    } catch (PDOException $e) {
        logMessage("Failed to create scheduled posts table: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Создание таблицы для групп/каналов
function createChatsTable($pdo) {
    $sql = "
        CREATE TABLE IF NOT EXISTS chats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            chat_id VARCHAR(50) UNIQUE NOT NULL,
            title VARCHAR(255) NOT NULL,
            type ENUM('group', 'supergroup', 'channel') NOT NULL,
            username VARCHAR(100) NULL,
            is_active BOOLEAN DEFAULT TRUE,
            added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_post_at DATETIME NULL,
            INDEX idx_chat_id (chat_id),
            INDEX idx_is_active (is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    
    try {
        $pdo->exec($sql);
        logMessage("Chats table created/verified", 'INFO');
        return true;
    } catch (PDOException $e) {
        logMessage("Failed to create chats table: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Инициализация базы данных
function initializeDatabase() {
    $pdo = createDatabaseConnection();
    if (!$pdo) {
        return false;
    }
    
    $success = true;
    $success &= createScheduledPostsTable($pdo);
    $success &= createChatsTable($pdo);
    
    if ($success) {
        logMessage("Database initialized successfully", 'INFO');
    } else {
        logMessage("Database initialization failed", 'ERROR');
    }
    
    return $success;
}

// Получение подключения к БД (для использования в других файлах)
function getDatabase() {
    static $pdo = null;
    
    if ($pdo === null) {
        $pdo = createDatabaseConnection();
        if ($pdo) {
            // Создаем таблицы если их нет
            createScheduledPostsTable($pdo);
            createChatsTable($pdo);
        }
    }
    
    return $pdo;
}

// Добавление отложенного поста
function schedulePost($title, $template_id, $chat_id, $template_data, $scheduled_at, $repeat_type = 'none', $repeat_until = null) {
    $pdo = getDatabase();
    if (!$pdo) {
        return false;
    }
    
    try {
        $sql = "INSERT INTO scheduled_posts (title, template_id, chat_id, template_data, scheduled_at, repeat_type, repeat_until) 
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute([
            $title,
            $template_id,
            $chat_id,
            json_encode($template_data, JSON_UNESCAPED_UNICODE),
            $scheduled_at,
            $repeat_type,
            $repeat_until
        ]);
        
        if ($result) {
            $post_id = $pdo->lastInsertId();
            logMessage("Scheduled post created: ID {$post_id}, title: {$title}, scheduled for: {$scheduled_at}", 'INFO');
            return $post_id;
        }
        
        return false;
    } catch (PDOException $e) {
        logMessage("Failed to schedule post: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Получение постов готовых к отправке
function getPendingPosts($limit = 50) {
    $pdo = getDatabase();
    if (!$pdo) {
        return [];
    }
    
    try {
        $sql = "SELECT * FROM scheduled_posts 
                WHERE status = 'pending' AND scheduled_at <= NOW() 
                ORDER BY scheduled_at ASC 
                LIMIT ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$limit]);
        
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        logMessage("Failed to get pending posts: " . $e->getMessage(), 'ERROR');
        return [];
    }
}

// Обновление статуса поста
function updatePostStatus($post_id, $status, $error_message = null) {
    $pdo = getDatabase();
    if (!$pdo) {
        return false;
    }
    
    try {
        $sql = "UPDATE scheduled_posts SET status = ?, error_message = ?";
        $params = [$status, $error_message];
        
        if ($status === 'sent') {
            $sql .= ", sent_at = NOW()";
        }
        
        $sql .= " WHERE id = ?";
        $params[] = $post_id;
        
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        logMessage("Failed to update post status: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Получение всех запланированных постов
function getAllScheduledPosts($limit = 100, $offset = 0) {
    $pdo = getDatabase();
    if (!$pdo) {
        return [];
    }
    
    try {
        $sql = "SELECT sp.*, c.title as chat_title 
                FROM scheduled_posts sp 
                LEFT JOIN chats c ON sp.chat_id = c.chat_id 
                ORDER BY sp.scheduled_at DESC 
                LIMIT ? OFFSET ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$limit, $offset]);
        
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        logMessage("Failed to get scheduled posts: " . $e->getMessage(), 'ERROR');
        return [];
    }
}

// Удаление поста
function deleteScheduledPost($post_id) {
    $pdo = getDatabase();
    if (!$pdo) {
        return false;
    }
    
    try {
        $stmt = $pdo->prepare("DELETE FROM scheduled_posts WHERE id = ?");
        return $stmt->execute([$post_id]);
    } catch (PDOException $e) {
        logMessage("Failed to delete scheduled post: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Отмена поста
function cancelScheduledPost($post_id) {
    return updatePostStatus($post_id, 'cancelled');
}

// Добавление/обновление информации о чате
function upsertChat($chat_id, $title, $type, $username = null) {
    $pdo = getDatabase();
    if (!$pdo) {
        return false;
    }
    
    try {
        $sql = "INSERT INTO chats (chat_id, title, type, username) 
                VALUES (?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE 
                title = VALUES(title), 
                type = VALUES(type), 
                username = VALUES(username),
                is_active = TRUE";
        
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$chat_id, $title, $type, $username]);
    } catch (PDOException $e) {
        logMessage("Failed to upsert chat: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

// Получение списка чатов
function getActiveChats() {
    $pdo = getDatabase();
    if (!$pdo) {
        return [];
    }
    
    try {
        $sql = "SELECT * FROM chats WHERE is_active = TRUE ORDER BY title";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        logMessage("Failed to get active chats: " . $e->getMessage(), 'ERROR');
        return [];
    }
}

// Статистика по постам
function getPostsStatistics() {
    $pdo = getDatabase();
    if (!$pdo) {
        return [];
    }
    
    try {
        $sql = "SELECT 
                    status,
                    COUNT(*) as count,
                    DATE(created_at) as date
                FROM scheduled_posts 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY status, DATE(created_at)
                ORDER BY date DESC";
        
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        logMessage("Failed to get posts statistics: " . $e->getMessage(), 'ERROR');
        return [];
    }
}
?>