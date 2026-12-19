<?php
// checkin.php — toggles a check-in for a food spot
require_once __DIR__ . '/partials/session.php';
require 'db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$user_id = $_SESSION['user']['id'];
$spot_id = intval($_POST['spot_id'] ?? 0);

if (!$spot_id) {
    echo json_encode(['success' => false, 'message' => 'No spot specified']);
    exit();
}

// Check if already checked in
$stmt = $conn->prepare("SELECT id FROM checkins WHERE user_id = ? AND spot_id = ?");
$stmt->bind_param("ii", $user_id, $spot_id);
$stmt->execute();
$exists = $stmt->get_result()->num_rows > 0;
$stmt->close();

if ($exists) {
    $stmt = $conn->prepare("DELETE FROM checkins WHERE user_id = ? AND spot_id = ?");
    $stmt->bind_param("ii", $user_id, $spot_id);
    $stmt->execute();
    $stmt->close();
    echo json_encode(['success' => true, 'action' => 'removed']);
} else {
    $stmt = $conn->prepare("INSERT INTO checkins (user_id, spot_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $user_id, $spot_id);
    $stmt->execute();
    $stmt->close();

    // Check if trail is now complete
    $res = $conn->prepare("
        SELECT
          (SELECT COUNT(*) FROM food_spots WHERE trail_id = s.trail_id) AS total,
          (SELECT COUNT(*) FROM checkins c
             JOIN food_spots f ON c.spot_id = f.id
            WHERE c.user_id = ? AND f.trail_id = s.trail_id) AS done
        FROM food_spots s WHERE s.id = ?
    ");
    $res->bind_param("ii", $user_id, $spot_id);
    $res->execute();
    $row = $res->get_result()->fetch_assoc();
    $res->close();

    $trailComplete = ($row && $row['total'] > 0 && $row['done'] >= $row['total']);
    echo json_encode(['success' => true, 'action' => 'added', 'trail_complete' => $trailComplete]);
}
?>
