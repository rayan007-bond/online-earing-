<?php
require_once 'config.php';

class Premium {
    private $conn;
    private $users_table = "users";
    private $payments_table = "premium_payments";

    public function __construct($db) {
        $this->conn = $db;
    }

    // Get premium plans and pricing
    public function getPlans() {
        return [
            'bronze' => ['price' => 9.99, 'name' => 'Bronze'],
            'silver' => ['price' => 19.99, 'name' => 'Silver'],
            'gold' => ['price' => 29.99, 'name' => 'Gold'],
            'platinum' => ['price' => 49.99, 'name' => 'Platinum']
        ];
    }

    // Get plan benefits
    public function getPlanBenefits() {
        return [
            'free' => [
                'ads_per_day' => 10,
                'reward_per_ad' => 0.10,
                'withdrawal_fee' => '5%',
                'support' => 'Basic'
            ],
            'bronze' => [
                'ads_per_day' => 20,
                'reward_per_ad' => 0.15,
                'withdrawal_fee' => '3%',
                'support' => 'Priority'
            ],
            'silver' => [
                'ads_per_day' => 30,
                'reward_per_ad' => 0.20,
                'withdrawal_fee' => '2%',
                'support' => 'Priority'
            ],
            'gold' => [
                'ads_per_day' => 50,
                'reward_per_ad' => 0.25,
                'withdrawal_fee' => '1%',
                'support' => '24/7'
            ],
            'platinum' => [
                'ads_per_day' => 100,
                'reward_per_ad' => 0.30,
                'withdrawal_fee' => '0%',
                'support' => 'Dedicated'
            ]
        ];
    }

    // Submit premium upgrade request
    public function requestUpgrade($user_id, $account_type, $transaction_hash) {
        $plans = $this->getPlans();
        
        if (!isset($plans[$account_type])) {
            return ["success" => false, "message" => "Invalid plan selected"];
        }

        // Check if transaction hash already used
        if ($this->transactionExists($transaction_hash)) {
            return ["success" => false, "message" => "Transaction hash already used"];
        }

        $price = $plans[$account_type]['price'];

        // Create payment record
        $query = "INSERT INTO " . $this->payments_table . " 
                  (user_id, account_type, amount, transaction_hash) 
                  VALUES (:user_id, :account_type, :amount, :transaction_hash)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':account_type', $account_type);
        $stmt->bindParam(':amount', $price);
        $stmt->bindParam(':transaction_hash', $transaction_hash);

        if ($stmt->execute()) {
            return ["success" => true, "message" => "Upgrade request submitted. Waiting for admin approval."];
        }

        return ["success" => false, "message" => "Error submitting upgrade request"];
    }

    // Check if transaction hash exists
    private function transactionExists($transaction_hash) {
        $query = "SELECT id FROM " . $this->payments_table . " WHERE transaction_hash = :transaction_hash";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':transaction_hash', $transaction_hash);
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }

    // Get user's current plan and upgrade status
    public function getUserPlan($user_id) {
        $query = "SELECT u.account_type, p.status as upgrade_status, p.account_type as requested_plan
                  FROM " . $this->users_table . " u
                  LEFT JOIN " . $this->payments_table . " p ON u.id = p.user_id AND p.status = 'pending'
                  WHERE u.id = :user_id
                  ORDER BY p.created_at DESC LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isLoggedIn()) {
    $database = new Database();
    $db = $database->getConnection();
    $premium = new Premium($db);

    $action = $_POST['action'] ?? '';
    $user_id = $_SESSION['user_id'];

    if ($action == 'get_plans') {
        $plans = $premium->getPlans();
        $benefits = $premium->getPlanBenefits();
        $user_plan = $premium->getUserPlan($user_id);
        
        echo json_encode([
            "success" => true, 
            "plans" => $plans, 
            "benefits" => $benefits,
            "user_plan" => $user_plan
        ]);

    } elseif ($action == 'request_upgrade') {
        $account_type = $_POST['account_type'] ?? '';
        $transaction_hash = $_POST['transaction_hash'] ?? '';
        
        $result = $premium->requestUpgrade($user_id, $account_type, $transaction_hash);
        echo json_encode($result);
    }
}
?>