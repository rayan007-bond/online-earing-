<?php
require_once 'config.php';

class Withdraw {
    private $conn;
    private $users_table = "users";
    private $withdrawals_table = "withdrawals";

    public function __construct($db) {
        $this->conn = $db;
    }

    // Check withdrawal eligibility
    public function checkEligibility($user_id) {
        $query = "SELECT total_earnings, join_date, withdrawal_eligible_date 
                  FROM " . $this->users_table . " 
                  WHERE id = :user_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();

        if ($stmt->rowCount() == 0) {
            return ["eligible" => false, "message" => "User not found"];
        }

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Check minimum earnings ($10)
        if ($user['total_earnings'] < 10) {
            return [
                "eligible" => false, 
                "message" => "Minimum withdrawal is $10. Current balance: $" . $user['total_earnings']
            ];
        }

        // Check 20 days since joining
        $current_date = date('Y-m-d');
        if ($current_date < $user['withdrawal_eligible_date']) {
            $days_left = ceil((strtotime($user['withdrawal_eligible_date']) - strtotime($current_date)) / (60 * 60 * 24));
            return [
                "eligible" => false, 
                "message" => "Withdrawal available in $days_left days"
            ];
        }

        return ["eligible" => true, "message" => "Eligible for withdrawal"];
    }

    // Process withdrawal request
    public function requestWithdrawal($user_id, $amount, $wallet_address) {
        // Check eligibility
        $eligibility = $this->checkEligibility($user_id);
        if (!$eligibility['eligible']) {
            return $eligibility;
        }

        // Check if user has sufficient balance
        $user_query = "SELECT total_earnings FROM " . $this->users_table . " WHERE id = :user_id";
        $user_stmt = $this->conn->prepare($user_query);
        $user_stmt->bindParam(':user_id', $user_id);
        $user_stmt->execute();
        $user = $user_stmt->fetch(PDO::FETCH_ASSOC);

        if ($user['total_earnings'] < $amount) {
            return ["success" => false, "message" => "Insufficient balance"];
        }

        // Minimum withdrawal amount
        if ($amount < 10) {
            return ["success" => false, "message" => "Minimum withdrawal amount is $10"];
        }

        // Start transaction
        $this->conn->beginTransaction();

        try {
            // Deduct from user's earnings
            $update_query = "UPDATE " . $this->users_table . " 
                            SET total_earnings = total_earnings - :amount 
                            WHERE id = :user_id";
            $update_stmt = $this->conn->prepare($update_query);
            $update_stmt->bindParam(':amount', $amount);
            $update_stmt->bindParam(':user_id', $user_id);
            $update_stmt->execute();

            // Create withdrawal record
            $withdraw_query = "INSERT INTO " . $this->withdrawals_table . " (user_id, amount, wallet_address) 
                              VALUES (:user_id, :amount, :wallet_address)";
            $withdraw_stmt = $this->conn->prepare($withdraw_query);
            $withdraw_stmt->bindParam(':user_id', $user_id);
            $withdraw_stmt->bindParam(':amount', $amount);
            $withdraw_stmt->bindParam(':wallet_address', $wallet_address);
            $withdraw_stmt->execute();

            $this->conn->commit();

            return ["success" => true, "message" => "Withdrawal request submitted successfully"];

        } catch (Exception $e) {
            $this->conn->rollBack();
            return ["success" => false, "message" => "Error processing withdrawal: " . $e->getMessage()];
        }
    }

    // Get user's withdrawal history
    public function getWithdrawalHistory($user_id) {
        $query = "SELECT * FROM " . $this->withdrawals_table . " 
                  WHERE user_id = :user_id 
                  ORDER BY created_at DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get user balance and eligibility
    public function getUserBalance($user_id) {
        $query = "SELECT total_earnings, withdrawal_eligible_date FROM " . $this->users_table . " 
                  WHERE id = :user_id";
        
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
    $withdraw = new Withdraw($db);

    $action = $_POST['action'] ?? '';
    $user_id = $_SESSION['user_id'];

    if ($action == 'check_eligibility') {
        $result = $withdraw->checkEligibility($user_id);
        echo json_encode($result);

    } elseif ($action == 'request_withdrawal') {
        $amount = $_POST['amount'] ?? 0;
        $wallet_address = $_POST['wallet_address'] ?? '';
        
        $result = $withdraw->requestWithdrawal($user_id, $amount, $wallet_address);
        echo json_encode($result);

    } elseif ($action == 'get_history') {
        $history = $withdraw->getWithdrawalHistory($user_id);
        echo json_encode(["success" => true, "history" => $history]);

    } elseif ($action == 'get_balance') {
        $balance = $withdraw->getUserBalance($user_id);
        echo json_encode(["success" => true, "balance" => $balance]);
    }
}
?>