<?php
// dashboard.php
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

// Get user stats from database
$pdo = getDBConnection();

// Get user's ad watching stats with proper error handling
$ad_stats = [
    'ads_watched_today' => isset($user['ads_watched_today']) ? $user['ads_watched_today'] : 0,
    'total_earnings' => isset($user['total_earnings']) ? $user['total_earnings'] : 0,
    'total_ads_watched' => 0,
    'today_earnings' => 0
];

if ($pdo) {
    try {
        // Get total ads watched
        $stmt = $pdo->prepare("SELECT COUNT(*) as total_ads, COALESCE(SUM(earned_amount), 0) as total_earned 
                              FROM user_ads_history 
                              WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $ad_history = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($ad_history) {
            $ad_stats['total_ads_watched'] = $ad_history['total_ads'] ?? 0;
        }
        
        // Get today's earnings
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(earned_amount), 0) as today_earned 
                              FROM user_ads_history 
                              WHERE user_id = ? AND DATE(watched_at) = CURDATE()");
        $stmt->execute([$user['id']]);
        $today_stats = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($today_stats) {
            $ad_stats['today_earnings'] = $today_stats['today_earned'] ?? 0;
        }
        
    } catch(PDOException $e) {
        // If table doesn't exist, continue with default values
        error_log("Dashboard stats error: " . $e->getMessage());
    }
}

// Get referral stats
$referral_stats = [
    'total_referrals' => 0,
    'active_referrals' => 0
];

if ($pdo) {
    try {
        // Get total referrals count
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users WHERE referred_by = ?");
        $stmt->execute([$user['ref_code'] ?? '']);
        $referral_stats['total_referrals'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        
        // Get active referrals
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT u.id) as active FROM users u 
                              LEFT JOIN user_ads_history uah ON u.id = uah.user_id 
                              WHERE u.referred_by = ? AND uah.id IS NOT NULL");
        $stmt->execute([$user['ref_code'] ?? '']);
        $referral_stats['active_referrals'] = $stmt->fetch(PDO::FETCH_ASSOC)['active'] ?? 0;
        
    } catch(PDOException $e) {
        error_log("Referral stats error: " . $e->getMessage());
    }
}

// Get recent activity
$recent_activity = [];
if ($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT 'ad_watch' as type, earned_amount as amount, watched_at as date 
                              FROM user_ads_history 
                              WHERE user_id = ? 
                              UNION ALL
                              SELECT 'referral' as type, (earned_amount * 0.1) as amount, watched_at as date
                              FROM user_ads_history uah
                              JOIN users u ON uah.user_id = u.id
                              WHERE u.referred_by = ?
                              ORDER BY date DESC 
                              LIMIT 5");
        $stmt->execute([$user['id'], $user['ref_code'] ?? '']);
        $recent_activity = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        // Use sample data if table doesn't exist
        $recent_activity = [
            ['type' => 'ad_watch', 'amount' => 2.5, 'date' => date('Y-m-d H:i:s', strtotime('-2 hours'))],
            ['type' => 'referral', 'amount' => 5.0, 'date' => date('Y-m-d H:i:s', strtotime('-1 day'))],
            ['type' => 'withdrawal', 'amount' => -20.0, 'date' => date('Y-m-d H:i:s', strtotime('-3 days'))]
        ];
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
    if (!$date || $date == '0000-00-00 00:00:00') return 'N/A';
    try {
        $timestamp = strtotime($date);
        $now = time();
        $diff = $now - $timestamp;
        
        if ($diff < 3600) {
            $minutes = ceil($diff / 60);
            return $minutes . ' min ago';
        } elseif ($diff < 86400) {
            $hours = ceil($diff / 3600);
            return $hours . ' hours ago';
        } elseif ($diff < 604800) {
            $days = ceil($diff / 86400);
            return $days . ' days ago';
        } else {
            return date('M j, Y', $timestamp);
        }
    } catch (Exception $e) {
        return 'N/A';
    }
}

function getActivityIcon($type) {
    $icons = [
        'ad_watch' => '📺',
        'referral' => '👥',
        'withdrawal' => '💸'
    ];
    return $icons[$type] ?? '💰';
}

function getActivityTitle($type) {
    $titles = [
        'ad_watch' => 'Ad Watch Reward',
        'referral' => 'Referral Bonus',
        'withdrawal' => 'Withdrawal'
    ];
    return $titles[$type] ?? 'Transaction';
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
    <title>EarnCrypto - Watch Ads, Earn Rewards</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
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

        /* Enhanced Ad Container */
        .ad-container {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius);
            padding: 0;
            margin-bottom: 20px;
            box-shadow: var(--shadow-medium);
            position: relative;
            overflow: hidden;
        }

        .ad-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient-accent);
        }

        .ad-header {
            padding: 24px 24px 16px 24px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        }

        .ad-body {
            padding: 24px;
        }

        .ad-placeholder {
            width: 100%;
            height: 180px;
            background: var(--gradient-secondary);
            border-radius: var(--border-radius);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-medium);
        }

        .ad-placeholder::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.1), transparent);
            animation: shine 3s infinite;
        }

        @keyframes shine {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }

        .timer-container {
            margin: 24px 0;
        }

        .timer {
            font-size: 3rem;
            font-weight: 800;
            color: var(--primary-light);
            margin: 16px 0;
            text-align: center;
            text-shadow: 0 0 20px rgba(59, 130, 246, 0.3);
        }

        .progress-bar {
            height: 8px;
            background: var(--card-border);
            border-radius: 4px;
            overflow: hidden;
            margin: 20px 0;
        }

        .progress {
            height: 100%;
            background: var(--gradient-primary);
            width: 0%;
            transition: width 1s linear;
            border-radius: 4px;
            position: relative;
        }

        .progress::after {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            bottom: 0;
            width: 20px;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3));
            border-radius: 4px;
        }

        /* Enhanced Plan Cards */
        .plans-grid {
            display: flex;
            flex-direction: column;
            gap: 20px;
            margin-bottom: 24px;
        }

        .plan-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius);
            padding: 0;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .plan-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-medium);
            border-color: rgba(59, 130, 246, 0.3);
        }

        .plan-card.featured {
            border: 2px solid var(--primary-light);
            transform: scale(1.02);
            box-shadow: var(--shadow-glow);
        }

        .plan-card.featured::before {
            content: 'MOST POPULAR';
            position: absolute;
            top: 16px;
            right: -32px;
            background: var(--gradient-primary);
            color: white;
            padding: 6px 40px;
            font-size: 0.75rem;
            font-weight: 700;
            transform: rotate(45deg);
            box-shadow: var(--shadow-medium);
        }

        .plan-header {
            padding: 24px 24px 16px 24px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.05), transparent);
        }

        .plan-body {
            padding: 24px;
        }

        .plan-footer {
            padding: 20px 24px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            background: rgba(0, 0, 0, 0.1);
        }

        .plan-name {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--text-primary);
        }

        .plan-price {
            font-size: 2.2rem;
            font-weight: 800;
            color: var(--text-primary);
            margin: 16px 0;
        }

        .plan-features {
            list-style: none;
            margin: 20px 0;
        }

        .plan-features li {
            padding: 12px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--text-secondary);
        }

        .plan-features li::before {
            content: '✓';
            color: var(--success);
            font-weight: 700;
            font-size: 1.1rem;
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

        /* Enhanced Balance Display */
        .balance-display {
            background: linear-gradient(135deg, rgba(30, 41, 59, 0.8), rgba(15, 23, 42, 0.9));
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius);
            padding: 24px;
            margin-bottom: 20px;
            border-left: 4px solid var(--success);
            box-shadow: var(--shadow-soft);
        }

        /* Enhanced Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }

        .action-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius);
            padding: 24px;
            text-align: center;
            transition: var(--transition);
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }

        .action-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient-primary);
        }

        .action-card:hover {
            border-color: var(--primary-light);
            transform: translateY(-4px);
            box-shadow: var(--shadow-medium);
        }

        .action-icon {
            width: 60px;
            height: 60px;
            background: var(--gradient-primary);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin: 0 auto 16px auto;
            box-shadow: var(--shadow-medium);
        }

        /* Responsive */
        @media (max-width: 428px) {
            .main-content {
                padding: 20px;
                padding-bottom: 90px;
            }
            
            .card, .stat-card, .plan-card {
                border-radius: 18px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            
            .timer {
                font-size: 2.5rem;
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
    </style>
</head>
<body>
    <div class="app-container">
        <!-- App Header -->
        <header class="app-header">
            <div class="header-content">
                <div class="logo">
                    <div class="logo-icon">₿</div>
                    <span>EarnCrypto</span>
                </div>
                <div class="user-avatar" onclick="toggleUserMenu()"><?php echo getInitials(safeGet($user, 'name')); ?></div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Dashboard Page -->
            <div id="dashboard" class="page active">
                <!-- Quick Actions -->
                <div class="quick-actions">
                    <div class="action-card" onclick="showPage('watch')">
                        <div class="action-icon">🎬</div>
                        <div class="font-bold">Watch Ads</div>
                        <div class="text-sm text-muted">Earn Crypto</div>
                    </div>
                    <div class="action-card" onclick="showPage('withdraw')">
                        <div class="action-icon">💸</div>
                        <div class="font-bold">Withdraw</div>
                        <div class="text-sm text-muted">Get Paid</div>
                    </div>
                </div>

                <!-- Stats -->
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
                                <div class="stat-icon">💰</div>
                                <div class="stat-value"><?php echo safeNumber(safeGet($user, 'total_earnings')); ?> EC</div>
                                <div class="stat-label">Total Balance</div>
                                <div class="stat-desc">$<?php echo safeNumber(floatval(safeGet($user, 'total_earnings')) * 0.25); ?> USD</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">📈</div>
                                <div class="stat-value"><?php echo safeNumber(safeGet($ad_stats, 'today_earnings')); ?> EC</div>
                                <div class="stat-label">Today's Earnings</div>
                                <div class="stat-desc"><?php echo safeGet($ad_stats, 'ads_watched_today'); ?> ads watched</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-icon">🎬</div>
                                <div class="stat-value"><?php echo safeNumber(safeGet($ad_stats, 'total_ads_watched'), 0); ?></div>
                                <div class="stat-label">Ads Watched</div>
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

                <!-- Recent Activity -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <div class="icon">📊</div>
                            Recent Activity
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="activity-list">
                            <?php if (!empty($recent_activity)): ?>
                                <?php foreach($recent_activity as $activity): ?>
                                <div class="activity-item">
                                    <div class="activity-info">
                                        <div class="activity-icon"><?php echo getActivityIcon(safeGet($activity, 'type')); ?></div>
                                        <div>
                                            <div class="font-bold"><?php echo getActivityTitle(safeGet($activity, 'type')); ?></div>
                                            <div class="text-sm text-muted"><?php echo formatDate(safeGet($activity, 'date')); ?></div>
                                        </div>
                                    </div>
                                    <div class="<?php echo floatval(safeGet($activity, 'amount')) >= 0 ? 'text-success' : 'text-danger'; ?> font-bold">
                                        <?php echo (floatval(safeGet($activity, 'amount')) >= 0 ? '+' : '') . safeNumber(safeGet($activity, 'amount')); ?> EC
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div style="text-align: center; padding: 20px; color: var(--text-tertiary);">
                                    <div style="font-size: 3rem; margin-bottom: 16px;">📊</div>
                                    <div class="font-bold">No activity yet</div>
                                    <div class="text-sm">Start watching ads to see your activity here!</div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Watch Ads Page -->
            <div id="watch" class="page">
                <div class="ad-container">
                    <div class="ad-header">
                        <div class="card-title">
                            <div class="icon">🎥</div>
                            Watch & Earn
                        </div>
                    </div>
                    <div class="ad-body">
                        <div class="ad-placeholder">
                            <div style="text-align: center; color: white;">
                                <div style="font-size: 2.5rem;">📺</div>
                                <div style="font-weight: 600; margin-top: 8px;">Premium Advertisement</div>
                                <div style="font-size: 0.9rem; opacity: 0.8; margin-top: 4px;">Crypto Trading Platform</div>
                            </div>
                        </div>
                        
                        <div style="text-align: center; margin-bottom: 20px;">
                            <h3 style="margin-bottom: 8px;">Watch for 15 seconds</h3>
                            <p class="text-muted">Earn <span class="text-success font-bold">2.5 EC</span> upon completion</p>
                        </div>
                        
                        <div class="timer-container">
                            <div class="timer" id="countdown">15</div>
                            <div class="progress-bar">
                                <div class="progress" id="progress-bar"></div>
                            </div>
                        </div>
                        
                        <div style="display: flex; gap: 12px;">
                            <button class="btn btn-secondary" style="flex: 1;" id="start-btn" onclick="startAdTimer()">
                                ▶ Start Watching
                            </button>
                            <button class="btn btn-success" style="flex: 1;" id="claim-btn" disabled onclick="claimReward()">
                                💰 Claim 2.5 EC
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <div class="icon">📋</div>
                            Available Ads
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="activity-list">
                            <div class="activity-item" style="border: none; padding: 16px 0;">
                                <div class="activity-info">
                                    <div class="activity-icon">📱</div>
                                    <div>
                                        <div class="font-bold">Tech Product Review</div>
                                        <div class="text-sm text-muted">15s • 2.5 EC Reward</div>
                                    </div>
                                </div>
                                <button class="btn" onclick="startAdTimer(1)">Watch</button>
                            </div>
                            <div class="activity-item" style="border: none; padding: 16px 0;">
                                <div class="activity-info">
                                    <div class="activity-icon">💱</div>
                                    <div>
                                        <div class="font-bold">Crypto Exchange Ad</div>
                                        <div class="text-sm text-muted">20s • 3.5 EC Reward</div>
                                    </div>
                                </div>
                                <button class="btn" onclick="startAdTimer(2)">Watch</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Withdraw Page -->
            <div id="withdraw" class="page">
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">
                            <div class="icon">💸</div>
                            Withdraw Earnings
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="balance-display">
                            <div class="text-sm text-muted">Available Balance</div>
                            <div class="stat-value"><?php echo safeNumber(safeGet($user, 'total_earnings')); ?> EC</div>
                            <div class="text-sm text-muted">$<?php echo safeNumber(floatval(safeGet($user, 'total_earnings')) * 0.25); ?> USD</div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Amount to Withdraw (EC)</label>
                            <input type="number" class="form-control" id="withdrawAmount" placeholder="Enter amount" min="10" max="<?php echo safeGet($user, 'total_earnings', 0); ?>" step="0.1" value="<?php echo min(20, floatval(safeGet($user, 'total_earnings', 0))); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Solana Wallet Address</label>
                            <input type="text" class="form-control" id="walletAddress" placeholder="Enter Solana wallet address" value="<?php echo htmlspecialchars(safeGet($user, 'wallet_address', '')); ?>">
                        </div>
                    </div>
                    <div class="card-footer">
                        <button class="btn btn-large" onclick="processWithdrawal()">
                            💸 Withdraw Now
                        </button>
                    </div>
                </div>
            </div>

            <!-- Premium Page -->
            <div id="premium" class="page">
                <div class="plans-grid">
                    <div class="plan-card <?php echo (safeGet($user, 'account_type') == 'free') ? 'featured' : ''; ?>">
                        <div class="plan-header">
                            <div class="plan-name">Basic</div>
                        </div>
                        <div class="plan-body">
                            <div class="plan-price">Free</div>
                            <ul class="plan-features">
                                <li>Watch 10 ads per day</li>
                                <li>2.5 EC per ad</li>
                                <li>Standard withdrawal fee</li>
                                <li>Basic support</li>
                            </ul>
                        </div>
                        <div class="plan-footer">
                            <button class="btn btn-secondary" <?php echo (safeGet($user, 'account_type') == 'free') ? 'disabled' : ''; ?>>
                                <?php echo (safeGet($user, 'account_type') == 'free') ? 'Current Plan' : 'Select Plan'; ?>
                            </button>
                        </div>
                    </div>
                    
                    <div class="plan-card <?php echo (safeGet($user, 'account_type') == 'bronze') ? 'featured' : ''; ?>">
                        <div class="plan-header">
                            <div class="plan-name">Premium</div>
                        </div>
                        <div class="plan-body">
                            <div class="plan-price">$9.99<span class="text-sm text-muted">/month</span></div>
                            <ul class="plan-features">
                                <li>Unlimited ads per day</li>
                                <li>5.0 EC per ad</li>
                                <li>50% lower withdrawal fee</li>
                                <li>Priority support</li>
                                <li>Exclusive ad campaigns</li>
                            </ul>
                        </div>
                        <div class="plan-footer">
                            <button class="btn btn-large" onclick="upgradeToPremium('bronze')">
                                <?php echo (safeGet($user, 'account_type') == 'bronze') ? 'Current Plan' : 'Upgrade to Premium'; ?>
                            </button>
                        </div>
                    </div>
                    
                    <div class="plan-card <?php echo (safeGet($user, 'account_type') == 'silver' || safeGet($user, 'account_type') == 'gold' || safeGet($user, 'account_type') == 'platinum') ? 'featured' : ''; ?>">
                        <div class="plan-header">
                            <div class="plan-name">Pro</div>
                        </div>
                        <div class="plan-body">
                            <div class="plan-price">$19.99<span class="text-sm text-muted">/month</span></div>
                            <ul class="plan-features">
                                <li>All Premium features</li>
                                <li>7.5 EC per ad</li>
                                <li>No withdrawal fees</li>
                                <li>24/7 dedicated support</li>
                                <li>Early access to features</li>
                            </ul>
                        </div>
                        <div class="plan-footer">
                            <button class="btn btn-large" onclick="upgradeToPremium('silver')">
                                <?php echo (safeGet($user, 'account_type') == 'silver' || safeGet($user, 'account_type') == 'gold' || safeGet($user, 'account_type') == 'platinum') ? 'Current Plan' : 'Go Pro'; ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- Bottom Navigation -->
        <nav class="bottom-nav">
            <a href="#" class="nav-item active" data-page="dashboard">
                <span class="nav-icon">📊</span>
                <span>Home</span>
            </a>
            <a href="#" class="nav-item" data-page="watch">
                <span class="nav-icon">🎬</span>
                <span>Earn</span>
            </a>
            <a href="#" class="nav-item" data-page="withdraw">
                <span class="nav-icon">💸</span>
                <span>Cash Out</span>
            </a>
            <a href="#" class="nav-item" data-page="premium">
                <span class="nav-icon">⭐</span>
                <span>Premium</span>
            </a>
        </nav>
    </div>

    <script>
        // Mobile App Navigation
        document.addEventListener('DOMContentLoaded', function() {
            const navItems = document.querySelectorAll('.nav-item');
            
            navItems.forEach(item => {
                item.addEventListener('click', function(e) {
                    e.preventDefault();
                    const pageId = this.getAttribute('data-page');
                    
                    navItems.forEach(nav => nav.classList.remove('active'));
                    this.classList.add('active');
                    
                    showPage(pageId);
                });
            });
            
            // Add hover effects to cards
            const cards = document.querySelectorAll('.card, .stat-card, .plan-card, .action-card');
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-4px)';
                });
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });

        function showPage(pageId) {
            const pages = document.querySelectorAll('.page');
            pages.forEach(page => {
                page.classList.remove('active');
            });
            document.getElementById(pageId).classList.add('active');
            window.scrollTo(0, 0);
        }

        // Ad Timer Functionality
        let currentTimer = null;
        let secondsLeft = 15;

        function startAdTimer() {
            const startBtn = document.getElementById('start-btn');
            const claimBtn = document.getElementById('claim-btn');
            const countdown = document.getElementById('countdown');
            const progressBar = document.getElementById('progress-bar');
            
            startBtn.disabled = true;
            startBtn.innerHTML = '<div class="loading-spinner"></div> Loading...';
            secondsLeft = 15;
            countdown.textContent = secondsLeft;
            progressBar.style.width = '0%';
            
            currentTimer = setInterval(() => {
                secondsLeft--;
                countdown.textContent = secondsLeft;
                progressBar.style.width = `${((15 - secondsLeft) / 15) * 100}%`;
                
                if (secondsLeft <= 0) {
                    clearInterval(currentTimer);
                    claimBtn.disabled = false;
                    startBtn.disabled = true;
                    startBtn.innerHTML = '▶ Start Watching';
                    
                    // Show notification
                    showNotification('Ad completed! Click claim to get your reward.', 'success');
                }
            }, 1000);
        }

        function claimReward() {
            showNotification('🎉 Congratulations! You earned 2.5 EC!', 'success');
            document.getElementById('claim-btn').disabled = true;
            document.getElementById('start-btn').disabled = false;
            document.getElementById('progress-bar').style.width = '0%';
            
            // In a real app, you would make an AJAX call to update the user's balance
            // updateUserBalance(2.5);
        }

        function processWithdrawal() {
            const amount = document.getElementById('withdrawAmount').value;
            const walletAddress = document.getElementById('walletAddress').value;
            
            if (!amount || amount < 10) {
                showNotification('❌ Minimum withdrawal amount is 10 EC', 'error');
                return;
            }
            
            if (!walletAddress) {
                showNotification('❌ Please enter your wallet address', 'error');
                return;
            }
            
            const btn = event.target;
            const originalText = btn.innerHTML;
            btn.innerHTML = '<div class="loading-spinner"></div> Processing...';
            btn.disabled = true;
            
            // Simulate API call
            setTimeout(() => {
                showNotification('✅ Withdrawal processed successfully! Funds will arrive within 24 hours.', 'success');
                btn.innerHTML = originalText;
                btn.disabled = false;
                
                // In a real app, you would make an AJAX call to process the withdrawal
                // processWithdrawalRequest(amount, walletAddress);
            }, 2000);
        }

        function upgradeToPremium(plan) {
            showNotification('🔄 Redirecting to premium upgrade...', 'info');
            // In a real app, you would redirect to premium payment page
            // window.location.href = 'premium.php?plan=' + plan;
        }

        function toggleUserMenu() {
            // Redirect to profile page
            window.location.href = 'useradmin.php';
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
            if (e.target.classList.contains('btn') || e.target.closest('.btn')) {
                const btn = e.target.classList.contains('btn') ? e.target : e.target.closest('.btn');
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
        document.head.appendChild(style);
    </script>
</body>
</html>