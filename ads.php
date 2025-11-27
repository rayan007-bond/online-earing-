<?php
require_once 'config.php';

class Ads {
    private $conn;
    private $users_table = "users";
    private $ads_table = "ads";
    private $history_table = "user_ads_history";

    public function __construct($db) {
        $this->conn = $db;
    }

    // Get available ads for user
    public function getAvailableAds($user_id) {
        $query = "SELECT * FROM " . $this->ads_table . " WHERE active = 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Watch ad and earn reward
    public function watchAd($user_id, $ad_id) {
        // Check if user exists and get account type
        $user_query = "SELECT account_type, ads_watched_today FROM " . $this->users_table . " WHERE id = :user_id";
        $user_stmt = $this->conn->prepare($user_query);
        $user_stmt->bindParam(':user_id', $user_id);
        $user_stmt->execute();
        
        if ($user_stmt->rowCount() == 0) {
            return ["success" => false, "message" => "User not found"];
        }

        $user = $user_stmt->fetch(PDO::FETCH_ASSOC);

        // Check daily limit (10 ads per day)
        if ($user['ads_watched_today'] >= 10) {
            return ["success" => false, "message" => "Daily ad limit reached"];
        }

        // Get ad details and reward based on account type
        $ad_query = "SELECT * FROM " . $this->ads_table . " WHERE id = :ad_id AND active = 1";
        $ad_stmt = $this->conn->prepare($ad_query);
        $ad_stmt->bindParam(':ad_id', $ad_id);
        $ad_stmt->execute();

        if ($ad_stmt->rowCount() == 0) {
            return ["success" => false, "message" => "Ad not found"];
        }

        $ad = $ad_stmt->fetch(PDO::FETCH_ASSOC);
        $reward_column = "reward_" . $user['account_type'];
        $earned_amount = $ad[$reward_column];

        // Start transaction
        $this->conn->beginTransaction();

        try {
            // Add to earnings
            $update_query = "UPDATE " . $this->users_table . " 
                            SET total_earnings = total_earnings + :amount,
                                ads_watched_today = ads_watched_today + 1,
                                last_ad_watch = CURDATE()
                            WHERE id = :user_id";
            $update_stmt = $this->conn->prepare($update_query);
            $update_stmt->bindParam(':amount', $earned_amount);
            $update_stmt->bindParam(':user_id', $user_id);
            $update_stmt->execute();

            // Record in history
            $history_query = "INSERT INTO " . $this->history_table . " (user_id, ad_id, earned_amount) 
                             VALUES (:user_id, :ad_id, :earned_amount)";
            $history_stmt = $this->conn->prepare($history_query);
            $history_stmt->bindParam(':user_id', $user_id);
            $history_stmt->bindParam(':ad_id', $ad_id);
            $history_stmt->bindParam(':earned_amount', $earned_amount);
            $history_stmt->execute();

            $this->conn->commit();

            return [
                "success" => true, 
                "message" => "Ad watched successfully! Earned $" . $earned_amount,
                "earned" => $earned_amount,
                "ads_watched_today" => $user['ads_watched_today'] + 1
            ];

        } catch (Exception $e) {
            $this->conn->rollBack();
            return ["success" => false, "message" => "Error processing ad: " . $e->getMessage()];
        }
    }

    // Get user's ad watching stats
    public function getUserStats($user_id) {
        $query = "SELECT 
                    u.ads_watched_today,
                    u.total_earnings,
                    u.account_type,
                    (SELECT COUNT(*) FROM " . $this->history_table . " WHERE user_id = :user_id) as total_ads_watched,
                    (SELECT SUM(earned_amount) FROM " . $this->history_table . " WHERE user_id = :user_id2) as total_earned
                  FROM " . $this->users_table . " u 
                  WHERE u.id = :user_id3";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':user_id2', $user_id);
        $stmt->bindParam(':user_id3', $user_id);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isLoggedIn()) {
    $database = new Database();
    $db = $database->getConnection();
    $ads = new Ads($db);

    $action = $_POST['action'] ?? '';
    $user_id = $_SESSION['user_id'];

    if ($action == 'get_ads') {
        $available_ads = $ads->getAvailableAds($user_id);
        echo json_encode(["success" => true, "ads" => $available_ads]);

    } elseif ($action == 'watch_ad') {
        $ad_id = $_POST['ad_id'] ?? 0;
        $result = $ads->watchAd($user_id, $ad_id);
        echo json_encode($result);

    } elseif ($action == 'get_stats') {
        $stats = $ads->getUserStats($user_id);
        echo json_encode(["success" => true, "stats" => $stats]);
    }
}
?>