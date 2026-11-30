<?php
// notes_action.php - creates a note (with optional file upload) for the logged-in user
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/notes_helpers.php';

function notes_back(string $type, string $msg): void
{
    flash_set($type, $msg);
    header('Location: notes.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        notes_back('error', 'Your session expired. Please try again.');
    }

    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $userId = (int)$_SESSION['user_id'];

    if ($title === '' || $category === '') {
        notes_back('error', 'Title and Category are required.');
    }
    if (mb_strlen($title) > 150 || mb_strlen($category) > 50) {
        notes_back('error', 'Title can be at most 150 characters and Category at most 50.');
    }
    if (mb_strlen($description) > 2000) {
        notes_back('error', 'Description is too long (max 2000 characters).');
    }

    $filePath = null; $fileSize = null; $fileType = null;

    // Handle file upload if provided (validated: type, size, safe name)
    if (isset($_FILES['note_file']) && $_FILES['note_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $up = note_store_upload($_FILES['note_file']);
        if (!$up['ok']) {
            notes_back('error', $up['error']);
        }
        $filePath = $up['path']; $fileSize = $up['size']; $fileType = $up['type'];
    }

    // Insert into database
    try {
        $stmt = $pdo->prepare("INSERT INTO notes (user_id, title, category, description, file_path, file_size, file_type) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $title, $category, $description, $filePath, $fileSize, $fileType]);
    } catch (PDOException $e) {
        if ($filePath && ($abs = note_abs_path($filePath))) {
            @unlink($abs);
        }
        app_log('notes_action: ' . $e->getMessage());
        notes_back('error', 'Failed to save the note. Please try again.');
    }
    header("Location: notes.php?success=uploaded");
    exit();
} else {
    header("Location: notes.php");
    exit();
}
?>
