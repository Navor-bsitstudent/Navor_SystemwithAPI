<?php
session_start();
require_once 'auth.php';

header('Content-Type: application/json');

// Ensure user is logged in
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$userId = $_SESSION['user_id'];

// Get database connection
$pdo = getDBConnection();

// Initialize social features tables
initializeSocialTables($pdo);

function initializeSocialTables($pdo) {
    // Favorites table
    $pdo->exec("CREATE TABLE IF NOT EXISTS favorites (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        duck_url VARCHAR(500) NOT NULL,
        duck_name VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        UNIQUE KEY unique_favorite (user_id, duck_url)
    )");
    
    // Ratings table
    $pdo->exec("CREATE TABLE IF NOT EXISTS ratings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        duck_url VARCHAR(500) NOT NULL,
        duck_name VARCHAR(255),
        rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        UNIQUE KEY unique_rating (user_id, duck_url)
    )");
    
    // Comments table
    $pdo->exec("CREATE TABLE IF NOT EXISTS comments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        duck_url VARCHAR(500) NOT NULL,
        duck_name VARCHAR(255),
        comment TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
}

// Handle different actions
switch ($action) {
    case 'update_profile':
        updateProfile($pdo, $userId);
        break;
        
    case 'add_favorite':
        addFavorite($pdo, $userId);
        break;
        
    case 'remove_favorite':
        removeFavorite($pdo, $userId);
        break;
        
    case 'get_favorites':
        getFavorites($pdo, $userId);
        break;
        
    case 'add_rating':
        addRating($pdo, $userId);
        break;
        
    case 'get_ratings':
        getRatings($pdo, $userId);
        break;
        
    case 'add_comment':
        addComment($pdo, $userId);
        break;
        
    case 'get_comments':
        getComments($pdo, $userId);
        break;
        
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}

function updateProfile($pdo, $userId) {
    $email = trim($_POST['email'] ?? '');
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    // Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'error' => 'Invalid email address']);
        return;
    }
    
    // Check if email is already taken by another user
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
    $stmt->execute([$email, $userId]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Email already in use']);
        return;
    }
    
    // Update email
    $stmt = $pdo->prepare('UPDATE users SET email = ? WHERE id = ?');
    $stmt->execute([$email, $userId]);
    
    // Handle password change if requested
    if (!empty($currentPassword) || !empty($newPassword)) {
        if (empty($currentPassword)) {
            echo json_encode(['success' => false, 'error' => 'Current password required']);
            return;
        }
        
        if (strlen($newPassword) < 6) {
            echo json_encode(['success' => false, 'error' => 'New password must be at least 6 characters']);
            return;
        }
        
        if ($newPassword !== $confirmPassword) {
            echo json_encode(['success' => false, 'error' => 'Passwords do not match']);
            return;
        }
        
        // Verify current password
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!password_verify($currentPassword, $user['password_hash'])) {
            echo json_encode(['success' => false, 'error' => 'Current password is incorrect']);
            return;
        }
        
        // Update password
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([$newHash, $userId]);
    }
    
    echo json_encode(['success' => true, 'message' => 'Profile updated successfully!']);
}

function addFavorite($pdo, $userId) {
    $duckUrl = $_POST['duck_url'] ?? '';
    $duckName = $_POST['duck_name'] ?? '';
    
    if (empty($duckUrl)) {
        echo json_encode(['success' => false, 'error' => 'Duck URL required']);
        return;
    }
    
    try {
        $stmt = $pdo->prepare('INSERT INTO favorites (user_id, duck_url, duck_name) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $duckUrl, $duckName]);
        echo json_encode(['success' => true, 'message' => 'Added to favorites!']);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            echo json_encode(['success' => false, 'error' => 'Already in favorites']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to add favorite']);
        }
    }
}

function removeFavorite($pdo, $userId) {
    $duckUrl = $_POST['duck_url'] ?? '';
    
    if (empty($duckUrl)) {
        echo json_encode(['success' => false, 'error' => 'Duck URL required']);
        return;
    }
    
    $stmt = $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND duck_url = ?');
    $stmt->execute([$userId, $duckUrl]);
    
    echo json_encode(['success' => true, 'message' => 'Removed from favorites']);
}

function getFavorites($pdo, $userId) {
    $stmt = $pdo->prepare('SELECT duck_url, duck_name, created_at FROM favorites WHERE user_id = ? ORDER BY created_at DESC');
    $stmt->execute([$userId]);
    $favorites = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'favorites' => $favorites]);
}

function addRating($pdo, $userId) {
    $duckUrl = $_POST['duck_url'] ?? '';
    $duckName = $_POST['duck_name'] ?? '';
    $rating = intval($_POST['rating'] ?? 0);
    
    if (empty($duckUrl)) {
        echo json_encode(['success' => false, 'error' => 'Duck URL required']);
        return;
    }
    
    if ($rating < 1 || $rating > 5) {
        echo json_encode(['success' => false, 'error' => 'Rating must be between 1 and 5']);
        return;
    }
    
    try {
        // Use INSERT ... ON DUPLICATE KEY UPDATE for MySQL
        $stmt = $pdo->prepare('INSERT INTO ratings (user_id, duck_url, duck_name, rating) 
                              VALUES (?, ?, ?, ?) 
                              ON DUPLICATE KEY UPDATE rating = ?, duck_name = ?');
        $stmt->execute([$userId, $duckUrl, $duckName, $rating, $rating, $duckName]);
        echo json_encode(['success' => true, 'message' => 'Rating saved!']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'Failed to save rating']);
    }
}

function getRatings($pdo, $userId) {
    $stmt = $pdo->prepare('SELECT duck_url, duck_name, rating, created_at FROM ratings WHERE user_id = ? ORDER BY created_at DESC');
    $stmt->execute([$userId]);
    $ratings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'ratings' => $ratings]);
}

function addComment($pdo, $userId) {
    $duckUrl = $_POST['duck_url'] ?? '';
    $duckName = $_POST['duck_name'] ?? '';
    $comment = trim($_POST['comment'] ?? '');
    
    if (empty($duckUrl)) {
        echo json_encode(['success' => false, 'error' => 'Duck URL required']);
        return;
    }
    
    if (empty($comment)) {
        echo json_encode(['success' => false, 'error' => 'Comment cannot be empty']);
        return;
    }
    
    try {
        $stmt = $pdo->prepare('INSERT INTO comments (user_id, duck_url, duck_name, comment) VALUES (?, ?, ?, ?)');
        $stmt->execute([$userId, $duckUrl, $duckName, $comment]);
        echo json_encode(['success' => true, 'message' => 'Comment added!']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'Failed to add comment']);
    }
}

function getComments($pdo, $userId) {
    $stmt = $pdo->prepare('SELECT duck_url, duck_name, comment, created_at FROM comments WHERE user_id = ? ORDER BY created_at DESC');
    $stmt->execute([$userId]);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'comments' => $comments]);
}
?>