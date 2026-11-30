<?php
// edit_note.php - edit your OWN note (title, course, description, optionally replace the file)
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/page_shell.php';
require_once 'includes/notes_helpers.php';

$me     = (int)$_SESSION['user_id'];
$noteId = (int)($_GET['id'] ?? $_POST['note_id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM notes WHERE note_id = ?');
$stmt->execute([$noteId]);
$note = $stmt->fetch();

if (!$note) {
    flash_set('error', 'That note does not exist.');
    header('Location: notes.php');
    exit();
}
if (!note_can_manage($note)) {   // owner or admin
    flash_set('error', 'You can only edit notes that you uploaded.');
    header('Location: notes.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $err = null;
    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if (!csrf_valid()) {
        $err = 'Your session expired. Please try again.';
    } elseif ($title === '' || $category === '') {
        $err = 'Title and Category are required.';
    } elseif (mb_strlen($title) > 150 || mb_strlen($category) > 50) {
        $err = 'Title can be at most 150 characters and Category at most 50.';
    } elseif (mb_strlen($description) > 2000) {
        $err = 'Description is too long (max 2000 characters).';
    }

    $filePath = $note['file_path']; $fileSize = $note['file_size']; $fileType = $note['file_type'];
    $newFile = false;
    if (!$err && isset($_FILES['note_file']) && $_FILES['note_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $up = note_store_upload($_FILES['note_file']);
        if (!$up['ok']) {
            $err = $up['error'];
        } else {
            $newFile = true;
            $filePath = $up['path']; $fileSize = $up['size']; $fileType = $up['type'];
        }
    }

    if (!$err) {
        try {
            $pdo->prepare('UPDATE notes SET title = ?, category = ?, description = ?, file_path = ?, file_size = ?, file_type = ? WHERE note_id = ?')
                ->execute([$title, $category, $description, $filePath, $fileSize, $fileType, $noteId]);
            if ($newFile && $note['file_path'] && ($old = note_abs_path($note['file_path']))) {
                @unlink($old);   // remove the replaced file
            }
            flash_set('success', 'Note updated.');
            header('Location: notes.php');
            exit();
        } catch (PDOException $e) {
            if ($newFile && ($abs = note_abs_path($filePath))) {
                @unlink($abs);
            }
            app_log('edit_note: ' . $e->getMessage());
            $err = 'Database error while saving the note.';
        }
    }
    flash_set('error', $err);
    // show the submitted text again
    $note['title'] = $title; $note['category'] = $category; $note['description'] = $description;
}

shell_head('Edit Note', 'notes');
?>
<div class="mb-4">
  <h2 class="fw-bold text-dark mb-1">Edit Note</h2>
  <p class="text-muted small mb-0">Update the details of your uploaded note.</p>
</div>
<div class="panel-card" style="max-width: 640px;">
  <form method="POST" enctype="multipart/form-data">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="note_id" value="<?php echo (int)$note['note_id']; ?>">
    <div class="mb-3">
      <label class="form-label fw-semibold small">Title *</label>
      <input type="text" class="form-control rounded-3" name="title" maxlength="150" required value="<?php echo e($note['title']); ?>">
    </div>
    <div class="mb-3">
      <label class="form-label fw-semibold small">Category / Course Code *</label>
      <input type="text" class="form-control rounded-3" name="category" maxlength="50" required value="<?php echo e($note['category']); ?>">
    </div>
    <div class="mb-3">
      <label class="form-label fw-semibold small">Description</label>
      <textarea class="form-control rounded-3" name="description" rows="3" maxlength="2000"><?php echo e($note['description'] ?? ''); ?></textarea>
    </div>
    <div class="mb-4">
      <label class="form-label fw-semibold small">Replace file (optional – PDF, DOC/DOCX, PPT/PPTX, XLS/XLSX, TXT, ZIP; max 10 MB)</label>
      <input type="file" class="form-control rounded-3" name="note_file">
      <div class="form-text">
        <?php
          if (!$note['file_path']) { echo 'This note has no file attached.'; }
          elseif (!note_abs_path($note['file_path'])) { echo '<span class="text-danger">The saved file (' . e(note_original_name($note['file_path'])) . ') is missing on the server. Please choose it again above and save.</span>'; }
          else { echo 'Current file: ' . e(note_original_name($note['file_path'])); }
        ?>
      </div>
    </div>
    <div class="d-flex gap-2">
      <button type="submit" class="btn btn-brand rounded-pill px-4 fw-semibold">Save changes</button>
      <a href="notes.php" class="btn btn-light border rounded-pill px-4 fw-semibold">Cancel</a>
    </div>
  </form>
</div>
<?php shell_foot();
