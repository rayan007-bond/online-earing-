<?php
// config.php
session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'moneybank');
define('DB_USER', 'root'); // Change if different
define('DB_PASS', ''); // Set your MySQL password

// Application configuration
define('SITE_URL', 'http://localhost/moneybank'); // Change to your domain
define('CSRF_TOKEN_EXPIRY', 3600); // 1 hour

// Database connection
function getDBConnection() {
    try {
        $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch(PDOException $e) {
        error_log("Database connection failed: " . $e->getMessage());
        return null;
    }
}

// Security class
class Security {
    public static function generateCSRFToken() {
        if (empty($_SESSION['csrf_token']) || time() > $_SESSION['csrf_token_expiry']) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['csrf_token_expiry'] = time() + CSRF_TOKEN_EXPIRY;
        }
        return $_SESSION['csrf_token'];
    }
    
    public static function validateCSRFToken($token) {
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        
        if (time() > $_SESSION['csrf_token_expiry']) {
            unset($_SESSION['csrf_token']);
            unset($_SESSION['csrf_token_expiry']);
            return false;
        }
        
        return hash_equals($_SESSION['csrf_token'], $token);
    }
    
    public static function sanitizeInput($data) {
        return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
    }
    
    public static function generateRandomString($length = 20) {
        return bin2hex(random_bytes($length));
    }
}

// Authentication functions
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function getUser($userId = null) {
    if ($userId === null) {
        if (!isLoggedIn()) return null;
        $userId = $_SESSION['user_id'];
    }
    
    $pdo = getDBConnection();
    if (!$pdo) return null;
    
    try {
        // Removed email_verified from SELECT
        $stmt = $pdo->prepare("SELECT id, name, email, wallet_address, balance, created_at FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Get user error: " . $e->getMessage());
        return null;
    }
}

// Add this function to your config.php file
function generateReferralCode($name) {
    if (empty($name)) {
        $name = 'USER';
    }
    
    // Get first 3 letters of name (uppercase, letters only)
    $base = substr(preg_replace('/[^a-z]/i', '', strtoupper($name)), 0, 3);
    if (empty($base)) {
        $base = 'EC';
    }
    
    // Generate random 4-digit number
    $random = mt_rand(1000, 9999);
    
    $code = $base . $random;
    
    // Check if code already exists in database
    $pdo = getDBConnection();
    if ($pdo) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE ref_code = ?");
        $stmt->execute([$code]);
        if ($stmt->fetch()) {
            // If code exists, generate a new one with different random number
            return generateReferralCode($name . mt_rand(10, 99));
        }
    }
    
    return $code;
}
?>