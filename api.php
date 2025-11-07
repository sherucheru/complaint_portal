<?php
// Set headers for CORS and JSON response
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

// Exit early for CORS preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// --- Database Connection ---
function db_connect() {
    $db_file = 'cms.sqlite';
    try {
        // Creates the file if it doesn't exist.
        $pdo = new PDO("sqlite:$db_file");
        // Set error mode to exception
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => "Database connection failed: " . $e->getMessage()]);
        exit();
    }
}

// Get the requested action
$action = $_GET['action'] ?? null;
if (!$action) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No action specified.']);
    exit();
}

// Get JSON body data for POST requests
$data = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $json_data = file_get_contents("php://input");
    $data = json_decode($json_data, true);
    if ($data === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid JSON input.']);
        exit();
    }
}

$pdo = db_connect();

// --- API Routing ---

switch ($action) {
    case 'signup':
        handle_signup($pdo, $data);
        break;
    case 'login':
        handle_login($pdo, $data);
        break;
    case 'submit_complaint':
        handle_submit_complaint($pdo, $data);
        break;
    case 'get_my_complaints':
        handle_get_my_complaints($pdo, $_GET);
        break;
    case 'get_assigned_complaints':
        handle_get_assigned_complaints($pdo, $_GET);
        break;
    case 'update_complaint_status':
        handle_update_complaint_status($pdo, $data);
        break;
    case 'submit_feedback':
        handle_submit_feedback($pdo, $data);
        break;
    case 'get_all_feedback':
        handle_get_all_feedback($pdo);
        break;
    default:
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Action not found.']);
        break;
}


// --- Handler Functions ---

function handle_signup($pdo, $data) {
    $code = $data['signupCode'] ?? null;
    $password_hash = password_hash($data['password'], PASSWORD_DEFAULT);

    try {
        if ($code === 'maintenance2025') {
            // Maintenance Staff Signup
            $stmt = $pdo->prepare("INSERT INTO maintenance_staff (staff_id, name, password, email, category, contact_no, address, role) VALUES (?, ?, ?, ?, ?, ?, ?, 'maintenance')");
            $stmt->execute([
                $data['id'],
                $data['name'],
                $password_hash,
                $data['email'],
                $data['category'],
                $data['contact_no'],
                $data['address']
            ]);
            echo json_encode(['success' => true, 'role' => 'maintenance', 'id' => $data['id']]);
        } else {
            // Student Signup
            $stmt = $pdo->prepare("INSERT INTO students (student_id, name, password, email, hostel_name, room_no, contact_no, department, address, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'student')");
            $stmt->execute([
                $data['id'],
                $data['name'],
                $password_hash,
                $data['email'],
                $data['hostel_name'],
                $data['room_no'],
                $data['contact_no'],
                $data['department'],
                $data['address']
            ]);
            echo json_encode(['success' => true, 'role' => 'student', 'id' => $data['id']]);
        }
    } catch (PDOException $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Registration failed. ID or Email may already be in use.', 'error' => $e->getMessage()]);
    }
}

function handle_login($pdo, $data) {
    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    // 1. Check Student Table
    $stmt = $pdo->prepare("SELECT student_id as id, name, password, role FROM students WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        // 2. Check Maintenance Staff Table
        $stmt = $pdo->prepare("SELECT staff_id as id, name, password, role, category FROM maintenance_staff WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if ($user && password_verify($password, $user['password'])) {
        // Successful login
        unset($user['password']);
        echo json_encode(['success' => true, 'user' => $user]);
    } else {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
    }
}

function handle_submit_complaint($pdo, $data) {
    $student_id = $data['student_id'] ?? null;
    $category = $data['category'] ?? null;
    $details = $data['details'] ?? null;

    try {
        $stmt = $pdo->prepare("INSERT INTO complaints (student_id, category, details) VALUES (?, ?, ?)");
        $stmt->execute([$student_id, $category, $details]);
        echo json_encode(['success' => true, 'message' => 'Complaint submitted successfully.', 'complaint_id' => $pdo->lastInsertId()]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to submit complaint.', 'error' => $e->getMessage()]);
    }
}

function handle_get_my_complaints($pdo, $data) {
    $student_id = $data['student_id'] ?? null;

    try {
        $stmt = $pdo->prepare("SELECT * FROM complaints WHERE student_id = ? ORDER BY created_at DESC");
        $stmt->execute([$student_id]);
        $complaints = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Convert SQLite integer (0/1) to boolean for JS frontend compatibility
        $complaints = array_map(function($c) {
            $c['feedbackSubmitted'] = (bool)$c['feedback_submitted'];
            unset($c['feedback_submitted']);
            return $c;
        }, $complaints);

        echo json_encode(['success' => true, 'complaints' => $complaints]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to retrieve complaints.', 'error' => $e->getMessage()]);
    }
}

function handle_get_assigned_complaints($pdo, $data) {
    $category = $data['category'] ?? null;

    try {
        // Select all complaints matching the staff category
        $stmt = $pdo->prepare("
            SELECT
                c.*,
                s.name as student_name,
                s.hostel_name,
                s.room_no
            FROM complaints c
            JOIN students s ON c.student_id = s.student_id
            WHERE c.category = ?
            ORDER BY c.status DESC, c.created_at ASC
        ");
        $stmt->execute([$category]);
        $complaints = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'complaints' => $complaints]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to retrieve assigned complaints.', 'error' => $e->getMessage()]);
    }
}

function handle_update_complaint_status($pdo, $data) {
    $complaint_id = $data['complaint_id'] ?? null;
    $new_status = $data['new_status'] ?? null;

    if (!in_array($new_status, ['Pending', 'In Progress', 'Resolved'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid status value.']);
        return;
    }

    try {
        $stmt = $pdo->prepare("UPDATE complaints SET status = ? WHERE complaint_id = ?");
        $stmt->execute([$new_status, $complaint_id]);
        echo json_encode(['success' => true, 'message' => 'Complaint status updated.']);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to update status.', 'error' => $e->getMessage()]);
    }
}

function handle_submit_feedback($pdo, $data) {
    $complaint_id = $data['complaint_id'] ?? null;
    $student_id = $data['student_id'] ?? null;
    $feedback_text = $data['feedback_text'] ?? null;

    try {
        $pdo->beginTransaction();

        // 1. Insert feedback
        $stmt_insert = $pdo->prepare("INSERT INTO feedback (complaint_id, student_id, feedback_text) VALUES (?, ?, ?)");
        $stmt_insert->execute([$complaint_id, $student_id, $feedback_text]);

        // 2. Update complaint to mark feedback submitted
        $stmt_update = $pdo->prepare("UPDATE complaints SET feedback_submitted = 1 WHERE complaint_id = ?");
        $stmt_update->execute([$complaint_id]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Feedback submitted successfully to all staff.']);

    } catch (PDOException $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to submit feedback.', 'error' => $e->getMessage()]);
    }
}

function handle_get_all_feedback($pdo) {
    try {
        // Join feedback with complaints to get the category
        $stmt = $pdo->prepare("
            SELECT
                f.*,
                c.category,
                s.name as student_name
            FROM feedback f
            JOIN complaints c ON f.complaint_id = c.complaint_id
            JOIN students s ON f.student_id = s.student_id
            ORDER BY f.created_at DESC
        ");
        $stmt->execute();
        $feedback = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'feedback' => $feedback]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to retrieve feedback.', 'error' => $e->getMessage()]);
    }
}