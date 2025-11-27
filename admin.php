<?php
require_once 'config.php';

// Check if user is admin (you can implement proper admin authentication)
if (!isLoggedIn() || $_SESSION['user_email'] != 'admin@earncrypto.com') {
    header('HTTP/1.0 403 Forbidden');
    die('Access denied');
}

class Admin {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    // Get dashboard stats
    public function getDashboardStats() {
        $stats = [];

        // Total users
        $query = "SELECT COUNT(*) as total_users FROM users";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['total_users'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_users'];

        // Total earnings
        $query = "SELECT SUM(total_earnings) as total_earnings FROM users";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['total_earnings'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_earnings'] ?? 0;

        // Pending withdrawals
        $query = "SELECT COUNT(*) as pending_withdrawals, SUM(amount) as pending_amount 
                  FROM withdrawals WHERE status = 'pending'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $stats['pending_withdrawals'] = $result['pending_withdrawals'];
        $stats['pending_amount'] = $result['pending_amount'] ?? 0;

        // Pending upgrades
        $query = "SELECT COUNT(*) as pending_upgrades FROM premium_payments WHERE status = 'pending'";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['pending_upgrades'] = $stmt->fetch(PDO::FETCH_ASSOC)['pending_upgrades'];

        return $stats;
    }

    // Get pending withdrawals
    public function getPendingWithdrawals() {
        $query = "SELECT w.*, u.name, u.email 
                  FROM withdrawals w 
                  JOIN users u ON w.user_id = u.id 
                  WHERE w.status = 'pending' 
                  ORDER BY w.created_at DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Process withdrawal
    public function processWithdrawal($withdrawal_id, $status, $transaction_hash = null) {
        $query = "UPDATE withdrawals 
                  SET status = :status, 
                      processed_at = NOW(),
                      transaction_hash = :transaction_hash
                  WHERE id = :withdrawal_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':status', $status);
        $stmt->bindParam(':transaction_hash', $transaction_hash);
        $stmt->bindParam(':withdrawal_id', $withdrawal_id);

        return $stmt->execute();
    }

    // Get pending upgrades
    public function getPendingUpgrades() {
        $query = "SELECT p.*, u.name, u.email, u.account_type as current_plan
                  FROM premium_payments p 
                  JOIN users u ON p.user_id = u.id 
                  WHERE p.status = 'pending' 
                  ORDER BY p.created_at DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Process upgrade
    public function processUpgrade($payment_id, $status) {
        $this->conn->beginTransaction();

        try {
            // Get payment details
            $query = "SELECT * FROM premium_payments WHERE id = :payment_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':payment_id', $payment_id);
            $stmt->execute();
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$payment) {
                throw new Exception("Payment not found");
            }

            // Update payment status
            $query = "UPDATE premium_payments 
                      SET status = :status, verified_at = NOW() 
                      WHERE id = :payment_id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':status', $status);
            $stmt->bindParam(':payment_id', $payment_id);
            $stmt->execute();

            // If approved, update user's account type
            if ($status == 'verified') {
                $query = "UPDATE users 
                          SET account_type = :account_type 
                          WHERE id = :user_id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':account_type', $payment['account_type']);
                $stmt->bindParam(':user_id', $payment['user_id']);
                $stmt->execute();
            }

            $this->conn->commit();
            return true;

        } catch (Exception $e) {
            $this->conn->rollBack();
            return false;
        }
    }

    // Add new ad
    public function addAd($title, $description, $url, $duration, $rewards) {
        $query = "INSERT INTO ads (title, description, url, duration, 
                  reward_free, reward_bronze, reward_silver, reward_gold, reward_platinum) 
                  VALUES (:title, :description, :url, :duration, 
                  :reward_free, :reward_bronze, :reward_silver, :reward_gold, :reward_platinum)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':title', $title);
        $stmt->bindParam(':description', $description);
        $stmt->bindParam(':url', $url);
        $stmt->bindParam(':duration', $duration);
        $stmt->bindParam(':reward_free', $rewards['free']);
        $stmt->bindParam(':reward_bronze', $rewards['bronze']);
        $stmt->bindParam(':reward_silver', $rewards['silver']);
        $stmt->bindParam(':reward_gold', $rewards['gold']);
        $stmt->bindParam(':reward_platinum', $rewards['platinum']);

        return $stmt->execute();
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $database = new Database();
    $db = $database->getConnection();
    $admin = new Admin($db);

    $action = $_POST['action'] ?? '';

    if ($action == 'get_stats') {
        $stats = $admin->getDashboardStats();
        echo json_encode(["success" => true, "stats" => $stats]);

    } elseif ($action == 'get_pending_withdrawals') {
        $withdrawals = $admin->getPendingWithdrawals();
        echo json_encode(["success" => true, "withdrawals" => $withdrawals]);

    } elseif ($action == 'process_withdrawal') {
        $withdrawal_id = $_POST['withdrawal_id'] ?? 0;
        $status = $_POST['status'] ?? '';
        $transaction_hash = $_POST['transaction_hash'] ?? null;

        $result = $admin->processWithdrawal($withdrawal_id, $status, $transaction_hash);
        echo json_encode(["success" => $result, "message" => $result ? "Withdrawal processed" : "Error processing withdrawal"]);

    } elseif ($action == 'get_pending_upgrades') {
        $upgrades = $admin->getPendingUpgrades();
        echo json_encode(["success" => true, "upgrades" => $upgrades]);

    } elseif ($action == 'process_upgrade') {
        $payment_id = $_POST['payment_id'] ?? 0;
        $status = $_POST['status'] ?? '';

        $result = $admin->processUpgrade($payment_id, $status);
        echo json_encode(["success" => $result, "message" => $result ? "Upgrade processed" : "Error processing upgrade"]);

    } elseif ($action == 'add_ad') {
        $title = $_POST['title'] ?? '';
        $description = $_POST['description'] ?? '';
        $url = $_POST['url'] ?? '';
        $duration = $_POST['duration'] ?? 15;
        $rewards = [
            'free' => $_POST['reward_free'] ?? 0.10,
            'bronze' => $_POST['reward_bronze'] ?? 0.15,
            'silver' => $_POST['reward_silver'] ?? 0.20,
            'gold' => $_POST['reward_gold'] ?? 0.25,
            'platinum' => $_POST['reward_platinum'] ?? 0.30
        ];

        $result = $admin->addAd($title, $description, $url, $duration, $rewards);
        echo json_encode(["success" => $result, "message" => $result ? "Ad added successfully" : "Error adding ad"]);
    }
}
?>