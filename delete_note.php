<?php
// delete_note.php - delete your OWN note (admins can delete any note) (GET = "are you sure?" page, POST = really delete)
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/page_shell.php';
require_once 'includes/notes_helpers.php';

$me     = (int)$_SESSION['user_id'];
$noteId = (int)($_GET['id'] ?? $_POST['note_id'] ?? 0);

$stmt = $pdo->prepare('SELECT note_id, user_id, title, file_path FROM notes WHERE note_id = ?');
$stmt->execute([$noteId]);
$note = $stmt->fetch();

if (!$note) {
    flash_set('error', 'That note does not exist.');
    header('Location: notes.php');
    exit();
}
if (!note_can_manage($note)) {   // owner or admin
    flash_set('error', 'You can only delete notes that you uploaded.');
    header('Location: notes.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash_set('error', 'Your session expired. Please try again.');
        header('Location: notes.php');
        exit();
    }
    try {
        $del = $pdo->prepare('DELETE FROM notes WHERE note_id = ?');
        $del->execute([$noteId]);
        if ($del->rowCount() > 0 && $note['file_path'] && ($abs = note_abs_path($note['file_path']))) {
            @unlink($abs);   // remove the uploaded file as well
        }
        flash_set('success', 'Note deleted.');
    } catch (PDOException $e) {
        app_log('delete_note: ' . $e->getMessage());
        flash_set('error', 'Database error while deleting the note.');
    }
    header('Location: notes.php');
    exit();
}

shell_head('Delete Note', 'notes');
?>
<div class="panel-card text-center mx-auto" style="max-width: 520px;">
  <div class="mb-3"><span class="badge rounded-circle p-3 fs-3" style="background:#fee2e2;color:#dc2626;"><i class="bi bi-trash"></i></span></div>
  <h4 class="fw-bold text-dark">Delete this note?</h4>
  <p class="text-muted mb-1"><strong><?php echo e($note['title']); ?></strong></p>
  <?php if ($note['file_path']): ?>
    <p class="text-muted small">The uploaded file (<?php echo e(note_original_name($note['file_path'])); ?>) will be deleted too. This cannot be undone.</p>
  <?php else: ?>
    <p class="text-muted small">This cannot be undone.</p>
  <?php endif; ?>
  <form method="POST" class="d-flex justify-content-center gap-2 mt-4">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="note_id" value="<?php echo (int)$note['note_id']; ?>">
    <button type="submit" class="btn btn-danger rounded-pill px-4 fw-semibold">Yes, delete</button>
    <a href="notes.php" class="btn btn-light border rounded-pill px-4 fw-semibold">Cancel</a>
  </form>
</div>
<?php shell_foot();
