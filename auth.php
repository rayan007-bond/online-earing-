<?php
// auth.php
require_once 'config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'register':
        handleRegistration();
        break;
    case 'login':
        handleLogin();
        break;
    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
}

function handleRegistration() {
    // Validate CSRF token
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid or expired']);
        return;
    }
    
    // Get and sanitize inputs
    $name = Security::sanitizeInput($_POST['name'] ?? '');
    $email = Security::sanitizeInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $wallet_address = Security::sanitizeInput($_POST['wallet_address'] ?? '');
    $ref_code = Security::sanitizeInput($_POST['ref_code'] ?? '');
    
    // Validation
    if (empty($name) || empty($email) || empty($password) || empty($wallet_address)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required']);
        return;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email format']);
        return;
    }
    
    if (strlen($password) < 8) {
        echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters long']);
        return;
    }
    
    if ($password !== $confirm_password) {
        echo json_encode(['success' => false, 'message' => 'Passwords do not match']);
        return;
    }
    
    // Validate Solana wallet address (basic validation)
    if (strlen($wallet_address) < 32 || strlen($wallet_address) > 44) {
        echo json_encode(['success' => false, 'message' => 'Invalid Solana wallet address']);
        return;
    }
    
    $pdo = getDBConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        return;
    }
    
    try {
        // Check if email already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Email already registered']);
            return;
        }
        
        // Check referral code if provided
        $referred_by = null;
        if (!empty($ref_code)) {
            $stmt = $pdo->prepare("SELECT user_id FROM referral_codes WHERE code = ? AND uses < max_uses");
            $stmt->execute([$ref_code]);
            $referrer = $stmt->fetch();
            if (!$referrer) {
                echo json_encode(['success' => false, 'message' => 'Invalid referral code']);
                return;
            }
            $referred_by = $ref_code;
        }
        
        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Generate unique referral code for new user
        $user_ref_code = generateReferralCode($name);
        
        // Insert user (NO email verification fields)
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, wallet_address, ref_code, referred_by) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $email, $hashed_password, $wallet_address, $user_ref_code, $referred_by]);
        
        $user_id = $pdo->lastInsertId();
        
        // Create referral code entry
        $stmt = $pdo->prepare("INSERT INTO referral_codes (user_id, code) VALUES (?, ?)");
        $stmt->execute([$user_id, $user_ref_code]);
        
        // Update referral count if used referral code
        if (!empty($ref_code)) {
            $stmt = $pdo->prepare("UPDATE referral_codes SET uses = uses + 1 WHERE code = ?");
            $stmt->execute([$ref_code]);
        }
        
        echo json_encode([
            'success' => true, 
            'message' => 'Registration successful! You can now login.'
        ]);
        
    } catch(PDOException $e) {
        error_log("Registration error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Registration failed. Please try again.']);
    }
}
function handleLogin() {
    // Validate CSRF token
    if (!Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Security token invalid or expired']);
        return;
    }
    
    $email = Security::sanitizeInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Email and password are required']);
        return;
    }
    
    $pdo = getDBConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        return;
    }
    
    try {
        // REMOVED email_verified check from the query
        $stmt = $pdo->prepare("SELECT id, email, password, name FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user || !password_verify($password, $user['password'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid email or password']);
            return;
        }
        
        // REMOVED email verification check entirely
        
        // Set session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['name'];
        
        // Generate new CSRF token for the session
        Security::generateCSRFToken();
        
        echo json_encode([
            'success' => true, 
            'message' => 'Login successful!'
        ]);
        
    } catch(PDOException $e) {
        error_log("Login error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Login failed. Please try again.']);
    }
}
?>