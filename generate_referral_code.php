<?php
// generate_referral_code.php
require_once 'config.php';

if (!isLoggedIn()) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$user = getUser();
$pdo = getDBConnection();

if (!$pdo) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

try {
    // Check if user already has a referral code
    if (!empty($user['ref_code'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'referral_code' => $user['ref_code']]);
        exit;
    }
    
    // Generate referral code function
    function generateReferralCode($name = '') {
        $prefix = substr(preg_replace('/[^A-Z]/', '', strtoupper($name)), 0, 2);
        if (empty($prefix)) $prefix = 'EC';
        
        $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $random = '';
        for ($i = 0; $i < 6; $i++) {
            $random .= $characters[rand(0, strlen($characters) - 1)];
        }
        
        return $prefix . $random;
    }
    
    $new_ref_code = generateReferralCode($user['name']);
    
    // Save to database
    $stmt = $pdo->prepare("UPDATE users SET ref_code = ? WHERE id = ?");
    $result = $stmt->execute([$new_ref_code, $user['id']]);
    
    if ($result) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'referral_code' => $new_ref_code]);
    } else {
        throw new Exception('Failed to save referral code');
    }
    
} catch(Exception $e) {
    error_log("Manual referral generation error: " . $e->getMessage());
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>