<?php
// File: api.php
// This is the main API file that handles all requests from the React app.

// Set CORS headers to allow requests from your local React app.
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle OPTIONS request for preflight checks
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

// --- Load environment variables from .env file ---
function loadEnv($path) {
    if (!file_exists($path)) {
        return false;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
            putenv(sprintf('%s=%s', $name, $value));
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
    return true;
}

$envFilePath = __DIR__ . '/.env';
if (!loadEnv($envFilePath)) {
    die(json_encode(["success" => false, "message" => "Environment file (.env) not found. Please create one."]));
}

// Include PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Path to your PHPMailer installation.
require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php'; // Required for SMTP

// Database configuration now uses environment variables
$servername = "localhost";
$username = getenv('DB_USERNAME'); // Get from .env
$password = getenv('DB_PASSWORD'); // Get from .env
$dbname = getenv('DB_NAME');     // Get from .env

// Create database connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die(json_encode(["success" => false, "message" => "Connection failed: " . $conn->connect_error]));
}

// Get the requested endpoint from the URL
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Handle different API actions
switch ($action) {
    case 'register':
        $data = json_decode(file_get_contents("php://input"), true);
        $name = $data['name'];
        $email = $data['email'];
        $password = password_hash($data['password'], PASSWORD_DEFAULT);

        // Check if email already exists
        $sql = "SELECT id FROM users WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            echo json_encode(["success" => false, "message" => "Email already registered."]);
            $stmt->close();
            break;
        }
        $stmt->close();

        $sql = "INSERT INTO users (name, email, password) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $name, $email, $password);
        if ($stmt->execute()) {
            echo json_encode(["success" => true, "message" => "Registration successful!"]);
        } else {
            echo json_encode(["success" => false, "message" => "Error: " . $stmt->error]);
        }
        $stmt->close();
        break;

    case 'login':
        $data = json_decode(file_get_contents("php://input"), true);
        $email = $data['email'];
        $password = $data['password'];

        $sql = "SELECT id, password FROM users WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            if (password_verify($password, $row['password'])) {
                echo json_encode(["success" => true, "message" => "Login successful!", "user_id" => $row['id']]);
            } else {
                echo json_encode(["success" => false, "message" => "Invalid credentials."]);
            }
        } else {
            echo json_encode(["success" => false, "message" => "Invalid credentials."]);
        }
        $stmt->close();
        break;

    case 'saveQuestions':
        $data = json_decode(file_get_contents("php://input"), true);
        $user_id = $data['user_id'];
        $questions = $data['questions'];
        $image_field = $data['image_field'];
        $video_field = $data['video_field'];
        
        // Fetch user's name
        $sql = "SELECT name FROM users WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user_name = $result->fetch_assoc()['name'];
        $stmt->close();

        // Check if questions already exist for this user
        $sql = "SELECT id FROM user_questions WHERE user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            // Update existing questions
            $stmt->bind_result($question_id);
            $stmt->fetch();
            $stmt->close();
            
            $sql = "UPDATE user_questions SET q1=?, q2=?, q3=?, q4=?, q5=?, q6=?, q7=?, q8=?, q9=?, q10=?, image_field=?, video_field=? WHERE user_id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssssssssssssi", 
                $questions[0], $questions[1], $questions[2], $questions[3], $questions[4],
                $questions[5], $questions[6], $questions[7], $questions[8], $questions[9],
                $image_field, $video_field, $user_id);

            if ($stmt->execute()) {
                echo json_encode(["success" => true, "message" => "Questions updated successfully!"]);
            } else {
                echo json_encode(["success" => false, "message" => "Error updating questions: " . $stmt->error]);
            }
            $stmt->close();

        } else {
            // Insert new questions
            $sql = "INSERT INTO user_questions (user_id, user_name, q1, q2, q3, q4, q5, q6, q7, q8, q9, q10, image_field, video_field) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("isssssssssssss", $user_id, $user_name,
                $questions[0], $questions[1], $questions[2], $questions[3], $questions[4],
                $questions[5], $questions[6], $questions[7], $questions[8], $questions[9],
                $image_field, $video_field);
            
            if ($stmt->execute()) {
                echo json_encode(["success" => true, "message" => "Questions saved successfully!"]);
            } else {
                echo json_encode(["success" => false, "message" => "Error saving questions: " . $stmt->error]);
            }
            $stmt->close();
        }
        break;
    
    case 'getQuestions':
        $user_id = $_GET['user_id'];
        $sql = "SELECT id, user_name, q1, q2, q3, q4, q5, q6, q7, q8, q9, q10, image_field, video_field FROM user_questions WHERE user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $questions = $result->fetch_assoc();
            echo json_encode(["success" => true, "data" => $questions]);
        } else {
            echo json_encode(["success" => false, "message" => "No questions found for this user."]);
        }
        $stmt->close();
        break;

    case 'getQuestionById':
        $question_id = $_GET['question_id'];
        $sql = "SELECT user_name, q1, q2, q3, q4, q5, q6, q7, q8, q9, q10, image_field, video_field FROM user_questions WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $question_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $questions = $result->fetch_assoc();
            echo json_encode(["success" => true, "data" => $questions]);
        } else {
            echo json_encode(["success" => false, "message" => "No questions found for this link."]);
        }
        $stmt->close();
        break;

    case 'saveAnswers':
        $question_id = $_POST['question_id'] ?? null;
        $friend_name = $_POST['friend_name'] ?? '';
        $video_url = $_POST['video_url'] ?? '';
        
        $answers = [];
        for ($i = 1; $i <= 10; $i++) {
            $answers[] = $_POST['a' . $i] ?? '';
        }

        if ($question_id === null) {
            echo json_encode(["success" => false, "message" => "Question ID is required."]);
            exit;
        }

        $image_url = '';
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $target_dir = "uploads/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0755, true);
            }
            
            $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $new_filename = uniqid('img_') . '.' . $file_extension;
            $target_file = $target_dir . $new_filename;

            $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
            if (!in_array(strtolower($file_extension), $allowed_types)) {
                echo json_encode(["success" => false, "message" => "Invalid file type. Only JPG, PNG, GIF allowed."]);
                exit;
            }

            if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                $image_url = $target_file;
            } else {
                echo json_encode(["success" => false, "message" => "Failed to upload image."]);
                exit;
            }
        }

        $sql = "INSERT INTO friend_answers (question_id, friend_name, a1, a2, a3, a4, a5, a6, a7, a8, a9, a10, image_url, video_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isssssssssssss", 
            $question_id, $friend_name,
            $answers[0], $answers[1], $answers[2], $answers[3], $answers[4],
            $answers[5], $answers[6], $answers[7], $answers[8], $answers[9],
            $image_url, $video_url);

        if ($stmt->execute()) {
            echo json_encode(["success" => true, "message" => "Answers saved successfully!"]);
        } else {
            echo json_encode(["success" => false, "message" => "Error saving answers: " . $stmt->error]);
        }
        $stmt->close();
        break;

    case 'getReport':
        $user_id = $_GET['user_id'];
        $sql = "SELECT uq.q1, uq.q2, uq.q3, uq.q4, uq.q5, uq.q6, uq.q7, uq.q8, uq.q9, uq.q10, uq.image_field, uq.video_field, fa.* FROM friend_answers fa JOIN user_questions uq ON fa.question_id = uq.id WHERE uq.user_id = ? ORDER BY fa.created_at DESC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $answers = [];
        while ($row = $result->fetch_assoc()) {
            $answers[] = $row;
        }

        echo json_encode(["success" => true, "data" => $answers]);
        $stmt->close();
        break;

    case 'deleteAnswer':
        $id = $_GET['id'];
        
        $sql = "DELETE FROM friend_answers WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            echo json_encode(["success" => true, "message" => "Answer deleted successfully!"]);
        } else {
            echo json_encode(["success" => false, "message" => "Error deleting answer: " . $stmt->error]);
        }
        $stmt->close();
        break;

    case 'contact':
        $data = json_decode(file_get_contents("php://input"), true);

        $name = $data['name'] ?? 'N/A';
        $email = $data['email'] ?? 'N/A';
        $subject = $data['subject'] ?? 'No Subject';
        $message_body = $data['message'] ?? 'No message provided.';

        try {
            $mail = new PHPMailer(true);

            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = getenv('SMTP_USERNAME');
            $mail->Password = getenv('SMTP_PASSWORD');
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = 587;

            $mail->setFrom($email, $name);
            $mail->addAddress(getenv('CONTACT_RECIPIENT_EMAIL'));

            $mail->isHTML(false);
            $mail->Subject = 'New Contact Form Submission: ' . $subject;
            $mail->Body = "You have received a new message from the Digital Slam Book contact form.\n\n" .
                         "Name: " . $name . "\n" .
                         "Email: " . $email . "\n" .
                         "Message:\n" . $message_body;

            $mail->send();
            echo json_encode(["success" => true, "message" => "Your message has been sent successfully!"]);

        } catch (Exception $e) {
            echo json_encode(["success" => false, "message" => "Failed to send your message. Mailer Error: {$mail->ErrorInfo}"]);
        }
        break;

    default:
        $action_received = isset($_GET['action']) ? $_GET['action'] : 'not specified';
        echo json_encode(["success" => false, "message" => "Invalid API action: " . $action_received]);
        break;
}

$conn->close();
?>