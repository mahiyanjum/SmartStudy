<?php
// download_note.php?id=NOTE_ID - sends a note's file to a logged-in user under its ORIGINAL file name.
// The real server path is never shown; the file is looked up from the database record.
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';      // login required
require_once 'includes/notes_helpers.php';

$noteId = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT file_path FROM notes WHERE note_id = ?');
$stmt->execute([$noteId]);
$path = $stmt->fetchColumn();

$abs = $path ? note_abs_path($path) : null;   // must exist and be inside uploads/
if (!$abs) {
    flash_set('error', 'The file for this note is missing on the server. The uploader can re-upload it using Edit.');
    header('Location: notes.php');
    exit();
}

$name = note_original_name($path);
$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$mime = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'txt'  => 'text/plain; charset=utf-8',
    'zip'  => 'application/zip',
][$ext] ?? 'application/octet-stream';

$ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $mime);
// ?view=1 opens PDFs / text files in the browser tab instead of downloading them
$inline = isset($_GET['view']) && in_array($ext, ['pdf', 'txt'], true);
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Content-Length: ' . filesize($abs));
header('X-Content-Type-Options: nosniff');
readfile($abs);
exit();
