<?php
// useradmin.php
require_once 'config.php';

if (!isLoggedIn()) {
    header("Location: login.php");
    exit;
}

$user = getUser();
if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

$pdo = getDBConnection();

// DEBUG: Check if we have database connection
if (!$pdo) {
    error_log("Database connection failed in useradmin.php");
}

// DEBUG: Check current user ref_code status
error_log("User ID: " . $user['id'] . ", Current ref_code: " . ($user['ref_code'] ?? 'NULL'));

// Check if user needs a referral code and generate one if missing
if ($pdo && empty($user['ref_code'])) {
    try {
        // Make sure generateReferralCode function exists
        if (!function_exists('generateReferralCode')) {
            // Define it if it doesn't exist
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
        }
        
        $new_ref_code = generateReferralCode($user['name']);
        error_log("Generated new ref_code: " . $new_ref_code);
        
        $stmt = $pdo->prepare("UPDATE users SET ref_code = ? WHERE id = ?");
        $result = $stmt->execute([$new_ref_code, $user['id']]);
        
        if ($result) {
            error_log("Successfully updated ref_code in database");
            
            // Refresh user data properly
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$user['id']]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Update session if needed
            if (isset($_SESSION['user'])) {
                $_SESSION['user'] = $user;
            }
            
            // Show success message
            $_SESSION['ref_code_generated'] = true;
            error_log("Ref code generation completed successfully");
        } else {
            error_log("Failed to update ref_code in database");
        }
        
    } catch(PDOException $e) {
        error_log("Referral code generation error: " . $e->getMessage());
    }
} else {
    error_log("Skipping ref_code generation - pdo: " . ($pdo ? 'yes' : 'no') . ", ref_code: " . ($user['ref_code'] ?? 'empty'));
}

// Show notification if referral code was just generated
if (isset($_SESSION['ref_code_generated']) && $_SESSION['ref_code_generated']) {
    // Double check we have the latest user data
    if ($pdo) {
        $stmt = $pdo->prepare("SELECT ref_code FROM users WHERE id = ?");
        $stmt->execute([$user['id']]);
        $latest_user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($latest_user) {
            $user['ref_code'] = $latest_user['ref_code'];
        }
    }
    
    // Check if ref_code exists before using it
    if (isset($user['ref_code']) && !empty($user['ref_code'])) {
        echo '<script>document.addEventListener("DOMContentLoaded", function() { showNotification("🎉 Your referral code has been generated: ' . htmlspecialchars($user['ref_code']) . '", "success"); });</script>';
        error_log("Showing notification with ref_code: " . $user['ref_code']);
    } else {
        echo '<script>document.addEventListener("DOMContentLoaded", function() { showNotification("🎉 Your referral code has been generated!", "success"); });</script>';
        error_log("Showing generic success notification");
    }
    unset($_SESSION['ref_code_generated']);
}

// Rest of your existing code continues...
// Get user's referral stats
$referral_stats = [
    'total_referrals' => 0,
    'active_referrals' => 0,
    'referral_earnings' => 0.00
];

if ($pdo) {
    try {
        // Get total referrals count
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users WHERE referred_by = ?");
        $stmt->execute([$user['ref_code'] ?? '']);
        $referral_stats['total_referrals'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        
        // Get active referrals (users who have watched at least one ad)
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT u.id) as active FROM users u 
                              LEFT JOIN user_ads_history uah ON u.id = uah.user_id 
                              WHERE u.referred_by = ? AND uah.id IS NOT NULL");
        $stmt->execute([$user['ref_code'] ?? '']);
        $referral_stats['active_referrals'] = $stmt->fetch(PDO::FETCH_ASSOC)['active'] ?? 0;
        
        // Get referral earnings (10% of referred users' earnings)
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(uah.earned_amount * 0.1), 0) as earnings 
                              FROM user_ads_history uah 
                              JOIN users u ON uah.user_id = u.id 
                              WHERE u.referred_by = ?");
        $stmt->execute([$user['ref_code'] ?? '']);
        $referral_stats['referral_earnings'] = $stmt->fetch(PDO::FETCH_ASSOC)['earnings'] ?? 0;
        
    } catch(PDOException $e) {
        error_log("Referral stats error: " . $e->getMessage());
    }
}

// Get recent referrals
$recent_referrals = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT name, email, created_at FROM users 
                              WHERE referred_by = ? 
                              ORDER BY created_at DESC 
                              LIMIT 4");
        $stmt->execute([$user['ref_code'] ?? '']);
        $recent_referrals = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Recent referrals error: " . $e->getMessage());
    }
}

// Get user's ad watching stats with proper error handling
$ad_stats = [
    'ads_watched_today' => isset($user['ads_watched_today']) ? $user['ads_watched_today'] : 0,
    'total_earnings' => isset($user['total_earnings']) ? $user['total_earnings'] : 0,
    'total_ads_watched' => 0,
    'lifetime_earnings' => 0
];

if ($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) as total_ads, COALESCE(SUM(earned_amount), 0) as total_earned 
                              FROM user_ads_history 
                              WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $ad_history = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($ad_history) {
            $ad_stats['total_ads_watched'] = $ad_history['total_ads'] ?? 0;
            $ad_stats['lifetime_earnings'] = $ad_history['total_earned'] ?? 0;
        }
    } catch(PDOException $e) {
        // If table doesn't exist, just continue with default values
        error_log("Ad stats error: " . $e->getMessage());
    }
}

$csrf_token = Security::generateCSRFToken();

// Helper functions for display
function getInitials($name) {
    if (empty($name)) return 'US';
    $names = explode(' ', $name);
    $initials = '';
    foreach ($names as $n) {
        if (!empty(trim($n))) {
            $initials .= strtoupper(substr(trim($n), 0, 1));
        }
    }
    return !empty($initials) ? substr($initials, 0, 2) : 'US';
}

function formatDate($date) {
    if (!$date || $date == '0000-00-00') return 'N/A';
    try {
        return date('M j, Y', strtotime($date));
    } catch (Exception $e) {
        return 'N/A';
    }
}

function isWithdrawalEligible($user) {
    if (!isset($user['withdrawal_eligible_date']) || !$user['withdrawal_eligible_date'] || $user['withdrawal_eligible_date'] == '0000-00-00') {
        return false;
    }
    return strtotime($user['withdrawal_eligible_date']) <= time();
}

function getWithdrawalStatus($user) {
    if (!isset($user['withdrawal_eligible_date']) || !$user['withdrawal_eligible_date'] || $user['withdrawal_eligible_date'] == '0000-00-00') {
        return '⏳ Not set';
    }
    
    if (isWithdrawalEligible($user)) {
        return '✅ Eligible';
    } else {
        $eligible_date = formatDate($user['withdrawal_eligible_date']);
        return "⏳ Eligible $eligible_date";
    }
}

function getAccountTypeBadge($account_type) {
    if (empty($account_type)) $account_type = 'free';
    
    $badges = [
        'free' => '🟢 Free',
        'bronze' => '🟤 Bronze',
        'silver' => '⚪ Silver', 
        'gold' => '🟡 Gold',
        'platinum' => '🔵 Platinum'
    ];
    return $badges[$account_type] ?? '🟢 Free';
}

// Safe value getters
function safeGet($array, $key, $default = '') {
    return isset($array[$key]) ? $array[$key] : $default;
}

function safeNumber($value, $decimals = 2) {
    if (is_numeric($value)) {
        return number_format(floatval($value), $decimals);
    }
    return number_format(0, $decimals);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Profile - EarnCrypto</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* Your existing CSS styles remain exactly the same */
        :root {
            --primary: #2563eb;
            --primary-light: #3b82f6;
            --primary-dark: #1d4ed8;
            --secondary: #7c3aed;
            --accent: #f59e0b;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --dark: #0f172a;
            --darker: #020617;
            --card-bg: #1e293b;
            --card-bg-light: #334155;
            --card-border: #374151;
            --text-primary: #f8fafc;
            --text-secondary: #cbd5e1;
            --text-tertiary: #64748b;
            --gradient-primary: linear-gradient(135deg, #2563eb 0%, #7c3aed 100%);
            --gradient-secondary: linear-gradient(135deg, #06b6d4 0%, #3b82f6 100%);
            --gradient-accent: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            --gradient-success: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --gradient-dark: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            --shadow-soft: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-large: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-glow: 0 0 0 1px rgba(59, 130, 246, 0.1), 0 10px 25px -5px rgba(59, 130, 246, 0.2);
            --border-radius: 20px;
            --border-radius-sm: 12px;
            --border-radius-lg: 24px;
            --border-radius-xl: 32px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--gradient-dark);
            color: var(--text-primary);
            line-height: 1.6;
            min-height: 100vh;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        /* App Container */
        .app-container {
            max-width: 428px;
            margin: 0 auto;
            min-height: 100vh;
            background: var(--gradient-dark);
            position: relative;
            overflow: hidden;
        }

        .app-container::before {
            content: '';
            position: fixed;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: 
                radial-gradient(circle at 20% 80%, rgba(37, 99, 235, 0.08) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(124, 58, 237, 0.05) 0%, transparent 50%);
            animation: float 20s infinite linear;
            pointer-events: none;
        }

        @keyframes float {
            0% { transform: translate(0, 0) rotate(0deg); }
            100% { transform: translate(-50%, -50%) rotate(360deg); }
        }

        /* Header Styles */
        .app-header {
            background: rgba(15, 23, 42, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--card-border);
            padding: 18px 20px;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--text-primary);
        }

        .logo-icon {
            width: 40px;
            height: 40px;
            background: var(--gradient-primary);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            font-weight: 700;
            color: white;
            box-shadow: var(--shadow-medium);
        }

        .user-avatar {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: var(--gradient-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 1rem;
            color: white;
            cursor: pointer;
            transition: var(--transition);
            border: 2px solid rgba(255, 255, 255, 0.1);
            box-shadow: var(--shadow-soft);
        }

        .user-avatar:active {
            transform: scale(0.95);
        }

        /* Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(15, 23, 42, 0.95);
            backdrop-filter: blur(20px);
            border-top: 1px solid var(--card-border);
            padding: 14px 20px;
            display: flex;
            justify-content: space-around;
            z-index: 1000;
            box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.15);
        }

        .nav-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            padding: 10px 16px;
            border-radius: var(--border-radius-lg);
            transition: var(--transition);
            text-decoration: none;
            color: var(--text-secondary);
            font-size: 0.75rem;
            font-weight: 500;
            position: relative;
        }

        .nav-item.active {
            color: var(--primary-light);
            background: rgba(37, 99, 235, 0.12);
            transform: translateY(-4px);
        }

        .nav-item.active::before {
            content: '';
            position: absolute;
            top: -6px;
            left: 50%;
            transform: translateX(-50%);
            width: 4px;
            height: 4px;
            background: var(--primary-light);
            border-radius: 50%;
        }

        .nav-icon {
            font-size: 1.4rem;
            transition: var(--transition);
        }

        .nav-item.active .nav-icon {
            transform: translateY(-2px);
        }

        /* Main Content */
        .main-content {
            padding: 24px;
            padding-bottom: 90px;
        }

        .page {
            display: none;
            animation: slideUp 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .page.active {
            display: block;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* ENHANCED CARD STYLES */
        .card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius);
            padding: 0;
            margin-bottom: 20px;
            box-shadow: var(--shadow-medium);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--primary-light), transparent);
            opacity: 0.5;
        }

        .card:hover {
            box-shadow: var(--shadow-large);
            border-color: rgba(59, 130, 246, 0.3);
            transform: translateY(-4px);
        }

        .card-header {
            padding: 24px 24px 16px 24px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        }

        .card-title {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .card-title .icon {
            width: 40px;
            height: 40px;
            background: var(--gradient-primary);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            box-shadow: var(--shadow-soft);
        }

        .card-body {
            padding: 24px;
        }

        .card-footer {
            padding: 20px 24px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            background: rgba(0, 0, 0, 0.1);
        }

        /* Enhanced Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius);
            padding: 24px;
            text-align: center;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient-primary);
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-medium);
            border-color: rgba(59, 130, 246, 0.3);
        }

        .stat-icon {
            width: 56px;
            height: 56px;
            background: var(--gradient-primary);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px auto;
            font-size: 1.5rem;
            box-shadow: var(--shadow-medium);
        }

        .stat-value {
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--text-primary);
            margin: 8px 0;
        }

        .stat-label {
            font-size: 0.85rem;
            color: var(--text-secondary);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-desc {
            font-size: 0.8rem;
            color: var(--text-tertiary);
            margin-top: 4px;
        }

        /* Enhanced Button Styles */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 16px 24px;
            background: var(--gradient-primary);
            color: white;
            border: none;
            border-radius: var(--border-radius-lg);
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-medium);
            font-family: 'Inter', sans-serif;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: var(--transition);
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-large);
        }

        .btn:active {
            transform: translateY(0);
        }

        .btn-secondary {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            color: var(--text-primary);
            box-shadow: var(--shadow-soft);
        }

        .btn-secondary:hover {
            background: var(--card-bg-light);
            border-color: var(--primary-light);
        }

        .btn-success {
            background: var(--gradient-success);
        }

        .btn-large {
            padding: 20px 32px;
            font-size: 1.1rem;
            width: 100%;
            border-radius: var(--border-radius-xl);
        }

        /* User Profile Styles */
        .profile-header {
            text-align: center;
            margin-bottom: 24px;
        }

        .profile-avatar {
            width: 100px;
            height: 100px;
            background: var(--gradient-primary);
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: 700;
            color: white;
            margin: 0 auto 16px auto;
            box-shadow: var(--shadow-large);
            border: 4px solid rgba(255, 255, 255, 0.1);
        }

        .profile-name {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .profile-email {
            color: var(--text-secondary);
            font-size: 1rem;
        }

        .info-grid {
            display: grid;
            gap: 16px;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            color: var(--text-secondary);
            font-weight: 500;
        }

        .info-value {
            font-weight: 600;
            text-align: right;
        }

        .wallet-address {
            font-family: monospace;
            background: rgba(255, 255, 255, 0.05);
            padding: 8px 12px;
            border-radius: var(--border-radius-sm);
            border: 1px solid var(--card-border);
            font-size: 0.8rem;
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .referral-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin: 20px 0;
        }

        .referral-stat {
            text-align: center;
            padding: 16px;
            background: rgba(255, 255, 255, 0.03);
            border-radius: var(--border-radius);
            border: 1px solid var(--card-border);
        }

        .referral-count {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-light);
            margin-bottom: 4px;
        }

        .referral-label {
            font-size: 0.8rem;
            color: var(--text-secondary);
        }

        .referral-code-box {
            background: var(--gradient-primary);
            padding: 20px;
            border-radius: var(--border-radius);
            text-align: center;
            margin: 20px 0;
        }

        .referral-code {
            font-size: 1.4rem;
            font-weight: 700;
            letter-spacing: 2px;
            margin: 8px 0;
            font-family: monospace;
        }

        .copy-btn {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            padding: 8px 16px;
            border-radius: var(--border-radius-sm);
            cursor: pointer;
            transition: var(--transition);
            font-weight: 600;
        }

        .copy-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        /* Enhanced Activity Items */
        .activity-item {
            padding: 20px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: var(--transition);
        }

        .activity-item:hover {
            background: rgba(255, 255, 255, 0.03);
            border-radius: var(--border-radius-sm);
            padding-left: 16px;
            padding-right: 16px;
            margin: 0 -16px;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-info {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .activity-icon {
            width: 48px;
            height: 48px;
            background: var(--gradient-primary);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            box-shadow: var(--shadow-soft);
        }

        /* Enhanced Form Styles */
        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-primary);
            font-size: 0.95rem;
        }

        .form-control {
            width: 100%;
            padding: 16px 20px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius-sm);
            font-size: 1rem;
            color: var(--text-primary);
            transition: var(--transition);
            font-family: 'Inter', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary-light);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
            background: rgba(255, 255, 255, 0.08);
        }

        /* Responsive */
        @media (max-width: 428px) {
            .main-content {
                padding: 20px;
                padding-bottom: 90px;
            }
            
            .card, .stat-card {
                border-radius: 18px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            
            .referral-stats {
                grid-template-columns: 1fr;
            }
        }

        /* Utility Classes */
        .text-success { color: var(--success); }
        .text-danger { color: var(--danger); }
        .text-muted { color: var(--text-tertiary); }
        .font-bold { font-weight: 700; }
        .text-sm { font-size: 0.85rem; }
        .text-xs { font-size: 0.75rem; }
        
        /* Loading Animation */
        .loading-spinner {
            width: 24px;
            height: 24px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top: 2px solid white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            display: inline-block;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Status badges */
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-active {
            background: rgba(16, 185, 129, 0.2);
            color: var(--success);
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .status-premium {
            background: rgba(245, 158, 11, 0.2);
            color: var(--warning);
            border: 1px solid rgba(245, 158, 11, 0.3);
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- App Header -->
        <header class="app-header">
            <div class="header-content">
                <div class="logo">
                    <div class="logo-icon">👤</div>
                    <span>User Profile</span>
                </div>
                <div class="user-avatar" onclick="toggleUserMenu()"><?php echo getInitials(safeGet($user, 'name')); ?></div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Profile Page -->
            <div id="profile" class="page active">
                <!-- Profile Header -->
                <div class="card">
                    <div class="card-body">
                        <div class="profile-header">
                            <div class="profile-avatar"><?php echo getInitials(safeGet($user, 'name')); ?></div>
                            <div class="profile-name"><?php echo htmlspecialchars(safeGet($user, 'name', 'User')); ?></div>
                            <div class="profile-email"><?php echo htmlspecialchars(safeGet($user, 'email')); ?></div>
                            <div style="margin-top: 8px;">
                                <span class="status-badge <?php echo (safeGet($user, 'account_type') && safeGet($user, 'account_type') != 'free') ? 'status-premium' : 'status-active'; ?>">
                                    <?php echo getAccountTypeBadge(safeGet($user, 'account_type')); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Earnings Overview -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <div class="icon">💰</div>
                            Earnings Overview
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-icon">💎</div>
                                <div class="stat-value"><?php echo safeNumber(safeGet($user, 'total_earnings')); ?> EC</div>
                                <div class="stat-label">Total Balance</div>
                                <div class="stat-desc">$<?php echo safeNumber(floatval(safeGet($user, 'total_earnings')) * 0.25); ?> USD</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">📊</div>
                                <div class="stat-value"><?php echo safeNumber(safeGet($ad_stats, 'ads_watched_today')); ?> EC</div>
                                <div class="stat-label">Today's Earnings</div>
                                <div class="stat-desc"><?php echo safeGet($ad_stats, 'ads_watched_today'); ?> ads watched</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">🎬</div>
                                <div class="stat-value"><?php echo safeNumber(safeGet($ad_stats, 'total_ads_watched'), 0); ?></div>
                                <div class="stat-label">Total Ads Watched</div>
                                <div class="stat-desc">Lifetime</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">👥</div>
                                <div class="stat-value"><?php echo safeGet($referral_stats, 'total_referrals'); ?></div>
                                <div class="stat-label">Referrals</div>
                                <div class="stat-desc"><?php echo safeGet($referral_stats, 'active_referrals'); ?> active</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Account Information -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <div class="icon">📋</div>
                            Account Information
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">Full Name</div>
                                <div class="info-value"><?php echo htmlspecialchars(safeGet($user, 'name')); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Email Address</div>
                                <div class="info-value"><?php echo htmlspecialchars(safeGet($user, 'email')); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">User ID</div>
                                <div class="info-value">#EC<?php echo str_pad(safeGet($user, 'id', '000001'), 6, '0', STR_PAD_LEFT); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Member Since</div>
                                <div class="info-value"><?php echo formatDate(safeGet($user, 'created_at')); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Account Type</div>
                                <div class="info-value"><?php echo ucfirst(safeGet($user, 'account_type', 'free')); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Withdrawal Status</div>
                                <div class="info-value <?php echo isWithdrawalEligible($user) ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo getWithdrawalStatus($user); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Wallet Information -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <div class="icon">💰</div>
                            Wallet Information
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">Primary Wallet</div>
                                <div class="info-value">Solana (SOL)</div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Wallet Address</div>
                                <div class="info-value">
                                    <?php $wallet = safeGet($user, 'wallet_address', 'Not set'); ?>
                                    <div class="wallet-address" title="<?php echo htmlspecialchars($wallet); ?>">
                                        <?php 
                                        if (strlen($wallet) > 20) {
                                            echo substr($wallet, 0, 8) . '...' . substr($wallet, -8);
                                        } else {
                                            echo $wallet;
                                        }
                                        ?>
                                    </div>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Available Balance</div>
                                <div class="info-value font-bold"><?php echo safeNumber(safeGet($user, 'total_earnings')); ?> EC</div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">USD Value</div>
                                <div class="info-value">$<?php echo safeNumber(floatval(safeGet($user, 'total_earnings')) * 0.25); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Referral Information -->
         <!-- Referral Information -->
<div class="card">
    <div class="card-header">
        <div class="card-title">
            <div class="icon">👥</div>
            Referral Program
        </div>
    </div>
    <div class="card-body">
        <div class="referral-stats">
            <div class="referral-stat">
                <div class="referral-count"><?php echo safeGet($referral_stats, 'total_referrals'); ?></div>
                <div class="referral-label">Total Referrals</div>
            </div>
            <div class="referral-stat">
                <div class="referral-count"><?php echo safeGet($referral_stats, 'active_referrals'); ?></div>
                <div class="referral-label">Active</div>
            </div>
            <div class="referral-stat">
                <div class="referral-count"><?php echo safeNumber(safeGet($referral_stats, 'referral_earnings'), 1); ?></div>
                <div class="referral-label">EC Earned</div>
            </div>
        </div>

        <?php if (!empty($user['ref_code'])): ?>
        <div class="referral-code-box">
            <div class="text-sm">Your Referral Code</div>
            <div class="referral-code"><?php echo htmlspecialchars($user['ref_code']); ?></div>
            <div style="display: flex; gap: 8px; justify-content: center; margin-top: 12px;">
                <button class="copy-btn" onclick="copyReferralCode('<?php echo htmlspecialchars($user['ref_code']); ?>')">
                    📋 Copy Code
                </button>
                <button class="copy-btn" onclick="shareReferralCode('<?php echo htmlspecialchars($user['ref_code']); ?>')">
                    📤 Share
                </button>
            </div>
        </div>
        <?php else: ?>
<div class="referral-code-box" style="background: var(--gradient-secondary);">
    <div class="text-sm">Referral Code</div>
    <div class="referral-code">GENERATING...</div>
    <div class="text-sm" style="margin-top: 8px; opacity: 0.8;">
        <div class="loading-spinner" style="margin: 0 auto 8px auto;"></div>
        Generating your unique referral code...
    </div>
    <div style="margin-top: 16px;">
        <button class="btn" onclick="generateReferralCodeManually()" style="padding: 12px 24px;">
            🔄 Generate Now
        </button>
    </div>
</div>
<?php endif; ?>

        <div class="text-sm text-muted" style="text-align: center; margin-top: 16px;">
            <strong>Earn 10% commission</strong> on all earnings from users who sign up with your code!
        </div>
        
        <div style="margin-top: 16px; padding: 16px; background: rgba(255,255,255,0.05); border-radius: var(--border-radius-sm);">
            <div class="text-sm font-bold" style="margin-bottom: 8px;">Your Referral Link:</div>
            <div style="display: flex; gap: 8px; align-items: center;">
                <input type="text" id="referralLink" value="<?php echo SITE_URL . '/register.php?ref=' . urlencode($user['ref_code'] ?? ''); ?>" readonly class="form-control" style="flex: 1; font-size: 0.8rem;">
                <button class="copy-btn" onclick="copyReferralLink()" style="white-space: nowrap;">
                    📋
                </button>
            </div>
        </div>
    </div>
</div>

                <!-- Recent Referrals -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <div class="icon">📊</div>
                            Recent Referrals
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="activity-list">
                            <?php if (!empty($recent_referrals)): ?>
                                <?php foreach($recent_referrals as $referral): ?>
                                <div class="activity-item">
                                    <div class="activity-info">
                                        <div class="activity-icon">👤</div>
                                        <div>
                                            <div class="font-bold"><?php echo htmlspecialchars(safeGet($referral, 'name')); ?></div>
                                            <div class="text-sm text-muted">Joined <?php echo formatDate(safeGet($referral, 'created_at')); ?></div>
                                        </div>
                                    </div>
                                    <div class="text-success font-bold">Active</div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div style="text-align: center; padding: 20px; color: var(--text-tertiary);">
                                    <div style="font-size: 3rem; margin-bottom: 16px;">👥</div>
                                    <div class="font-bold">No referrals yet</div>
                                    <div class="text-sm">Share your referral code to start earning!</div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Account Actions -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <div class="icon">⚙️</div>
                            Account Actions
                        </div>
                    </div>
                    <div class="card-body">
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                            <button class="btn btn-secondary" onclick="editProfile()">
                                ✏️ Edit Profile
                            </button>
                            <button class="btn btn-secondary" onclick="changeWallet()">
                                🔄 Change Wallet
                            </button>
                            <button class="btn btn-secondary" onclick="securitySettings()">
                                🔒 Security Settings
                            </button>
                            <a href="logout.php" class="btn btn-secondary" style="text-align: center; background: rgba(239, 68, 68, 0.1); border-color: rgba(239, 68, 68, 0.3); color: var(--danger);">
                                🚪 Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- Bottom Navigation -->
        <nav class="bottom-nav">
            <a href="dashboard.php" class="nav-item">
                <span class="nav-icon">📊</span>
                <span>Home</span>
            </a>
            <a href="#" class="nav-item active">
                <span class="nav-icon">👤</span>
                <span>Profile</span>
            </a>
            <a href="dashboard.php?page=watch" class="nav-item">
                <span class="nav-icon">🎬</span>
                <span>Earn</span>
            </a>
            <a href="dashboard.php?page=withdraw" class="nav-item">
                <span class="nav-icon">💸</span>
                <span>Cash Out</span>
            </a>
        </nav>
    </div>

    <script>
        // Mobile App Navigation
        document.addEventListener('DOMContentLoaded', function() {
            const navItems = document.querySelectorAll('.nav-item');
            
            navItems.forEach(item => {
                item.addEventListener('click', function(e) {
                    if (!this.href || this.getAttribute('href') === '#') {
                        e.preventDefault();
                    }
                    
                    navItems.forEach(nav => nav.classList.remove('active'));
                    this.classList.add('active');
                });
            });
            
            // Add hover effects to cards
            const cards = document.querySelectorAll('.card, .stat-card, .referral-stat');
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-4px)';
                });
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });

        // Copy Referral Code
        function copyReferralCode(code) {
            navigator.clipboard.writeText(code).then(() => {
                showNotification('✅ Referral code copied to clipboard!', 'success');
                
                // Update button text temporarily
                const btn = event.target;
                const originalText = btn.innerHTML;
                btn.innerHTML = '✅ Copied!';
                setTimeout(() => {
                    btn.innerHTML = originalText;
                }, 2000);
            })
            // .catch(err => {
            //     showNotification('❌ Failed to copy referral code', 'error');
            // });
        }

        // Account Actions
        function editProfile() {
            showNotification('📝 Edit profile feature coming soon!', 'info');
        }

        function changeWallet() {
            showNotification('🔄 Wallet change feature coming soon!', 'info');
        }

        function securitySettings() {
            showNotification('🔒 Security settings feature coming soon!', 'info');
        }

        function toggleUserMenu() {
            showNotification('👤 User menu options', 'info');
        }

        // Notification System
        function showNotification(message, type = 'info') {
            // Remove existing notifications
            document.querySelectorAll('.notification').forEach(notification => notification.remove());
            
            const notification = document.createElement('div');
            notification.className = `notification notification-${type}`;
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                left: 20px;
                background: var(--card-bg);
                border: 1px solid var(--card-border);
                border-radius: var(--border-radius);
                padding: 16px;
                box-shadow: var(--shadow-large);
                z-index: 2000;
                animation: slideInRight 0.3s ease;
                border-left: 4px solid ${type === 'success' ? 'var(--success)' : type === 'error' ? 'var(--danger)' : 'var(--primary)'};
            `;
            
            notification.innerHTML = `
                <div style="display: flex; align-items: center; gap: 12px;">
                    <span>${type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️'}</span>
                    <span>${message}</span>
                    <button onclick="this.parentElement.parentElement.remove()" style="margin-left: auto; background: none; border: none; color: var(--text-secondary); font-size: 1.2rem; cursor: pointer;">×</button>
                </div>
            `;
            
            document.body.appendChild(notification);
            
            // Auto-remove after 5 seconds
            setTimeout(() => {
                if (notification.parentElement) {
                    notification.remove();
                }
            }, 5000);
        }

        // Add ripple effect to buttons
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('btn') || e.target.closest('.btn') || 
                e.target.classList.contains('copy-btn') || e.target.closest('.copy-btn')) {
                const btn = e.target.classList.contains('btn') ? e.target : 
                           e.target.classList.contains('copy-btn') ? e.target : 
                           e.target.closest('.btn') || e.target.closest('.copy-btn');
                const ripple = document.createElement('span');
                const rect = btn.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;
                
                ripple.style.cssText = `
                    position: absolute;
                    border-radius: 50%;
                    background: rgba(255,255,255,0.6);
                    transform: scale(0);
                    animation: ripple 0.6s linear;
                    width: ${size}px;
                    height: ${size}px;
                    left: ${x}px;
                    top: ${y}px;
                    pointer-events: none;
                `;
                
                btn.style.position = 'relative';
                btn.style.overflow = 'hidden';
                btn.appendChild(ripple);
                
                setTimeout(() => ripple.remove(), 600);
            }
        });

        // Add animations
        const style = document.createElement('style');
        style.textContent = `
            @keyframes ripple {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
            @keyframes slideInRight {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
        `;
        // Share Referral Code
function shareReferralCode(code) {
    const shareData = {
        title: 'Join EarnCrypto with my referral code!',
        text: `Use my referral code ${code} to join EarnCrypto and start earning cryptocurrency by watching ads!`,
        url: '<?php echo SITE_URL; ?>/register.php?ref=' + code
    };
    
    if (navigator.share) {
        navigator.share(shareData)
            .then(() => showNotification('✅ Referral code shared successfully!', 'success'))
            .catch(err => {
                console.log('Error sharing:', err);
                copyReferralCode(code);
            });
    } else {
        // Fallback to copying if Web Share API is not supported
        copyReferralCode(code);
    }
}

// Copy Referral Link
function copyReferralLink() {
    const referralLink = document.getElementById('referralLink');
    navigator.clipboard.writeText(referralLink.value).then(() => {
        showNotification('✅ Referral link copied to clipboard!', 'success');
    }).catch(err => {
        showNotification('❌ Failed to copy referral link', 'error');
    });
}
// Manual referral code generation as backup
function generateReferralCodeManually() {
    showNotification('🔄 Generating referral code...', 'info');
    
    fetch('generate_referral_code.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'generate_code=true&csrf_token=<?php echo $csrf_token; ?>'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('✅ Referral code generated: ' + data.referral_code, 'success');
            // Reload page to show new code
            setTimeout(() => {
                window.location.reload();
            }, 2000);
        } else {
            showNotification('❌ ' + (data.message || 'Failed to generate code'), 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('❌ Network error. Please try again.', 'error');
    });
}
        document.head.appendChild(style);
    </script>
</body>
</html>