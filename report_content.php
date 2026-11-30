<?php
// report_content.php - Allows students (and active users) to report inappropriate notes, group messages, or rule violations
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/page_shell.php';
require_once 'includes/moderation_helpers.php';

enforce_active_account($pdo);

$me = (int)$_SESSION['user_id'];
$msgPk = group_message_pk($pdo);

// Pre-selected target from links in notes.php or group_view.php
$prefType = trim($_GET['type'] ?? $_POST['content_type'] ?? 'note');
if ($prefType === 'message') {
    $prefType = 'group_message';
}
if (!in_array($prefType, ['note', 'group_message', 'other'], true)) {
    $prefType = 'note';
}
$prefId = (int)($_GET['id'] ?? $_POST['content_id'] ?? 0);

// Handle submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        flash_set('error', 'Your session expired. Please try again.');
        header('Location: report_content.php');
        exit();
    }

    $contentType = trim($_POST['content_type'] ?? '');
    if ($contentType === 'message') {
        $contentType = 'group_message';
    }
    $contentId = (int)($_POST['content_id'] ?? 0);
    $reason    = trim($_POST['reason'] ?? '');
    $details   = trim($_POST['details'] ?? '');

    $allowedReasons = [
        'Inappropriate or offensive content',
        'Incorrect or misleading academic information',
        'Spam or off-topic promotion',
        'Harassment or disrespectful behavior',
        'Academic dishonesty / plagiarism',
        'Other SmartStudy rule violation',
    ];

    if (!in_array($contentType, ['note', 'group_message', 'other'], true)) {
        flash_set('error', 'Please select a valid content category to report.');
        header('Location: report_content.php');
        exit();
    }
    if (!in_array($reason, $allowedReasons, true)) {
        flash_set('error', 'Please choose a valid report reason.');
        header('Location: report_content.php');
        exit();
    }
    if (mb_strlen($details) > 2000) {
        flash_set('error', 'Additional details must be 2000 characters or fewer.');
        header('Location: report_content.php');
        exit();
    }
    if ($contentType === 'other' && mb_strlen($details) < 10) {
        flash_set('error', 'Please describe the issue (at least 10 characters) when reporting other rule violations.');
        header('Location: report_content.php?type=other');
        exit();
    }

    try {
        $reportedUserId = null;
        $snapshot = '';

        if ($contentType === 'note') {
            if ($contentId <= 0) {
                flash_set('error', 'Please select the note you want to report.');
                header('Location: report_content.php?type=note');
                exit();
            }
            $st = $pdo->prepare(
                'SELECT n.note_id, n.user_id, n.title, n.category, u.full_name AS author_name
                 FROM notes n LEFT JOIN users u ON u.user_id = n.user_id
                 WHERE n.note_id = ?'
            );
            $st->execute([$contentId]);
            $note = $st->fetch(PDO::FETCH_ASSOC);
            if (!$note) {
                flash_set('error', 'The selected note could not be found.');
                header('Location: report_content.php?type=note');
                exit();
            }
            $reportedUserId = !empty($note['user_id']) ? (int)$note['user_id'] : null;
            $snapshot = 'Note #' . $contentId . ': "' . $note['title'] . '" (' . $note['category'] . ') by ' . ($note['author_name'] ?? 'Unknown');
        } elseif ($contentType === 'group_message') {
            if ($contentId <= 0) {
                flash_set('error', 'Please select the group message you want to report.');
                header('Location: report_content.php?type=group_message');
                exit();
            }
            $st = $pdo->prepare(
                "SELECT gm.{$msgPk} AS msg_id, gm.group_id, gm.user_id, gm.message,
                        COALESCE(gm.is_removed, 0) AS is_removed,
                        g.group_name, u.full_name AS author_name
                 FROM group_messages gm
                 LEFT JOIN `groups` g ON g.group_id = gm.group_id
                 LEFT JOIN users u ON u.user_id = gm.user_id
                 WHERE gm.{$msgPk} = ?"
            );
            $st->execute([$contentId]);
            $msg = $st->fetch(PDO::FETCH_ASSOC);
            if (!$msg || (int)$msg['is_removed'] === 1) {
                flash_set('error', 'The selected group message could not be found or has already been removed.');
                header('Location: report_content.php?type=group_message');
                exit();
            }
            // Ensure the reporter is a member of that group (or staff)
            if (!is_staff($pdo)) {
                $mem = $pdo->prepare('SELECT 1 FROM group_members WHERE group_id = ? AND user_id = ?');
                $mem->execute([(int)$msg['group_id'], $me]);
                if (!$mem->fetchColumn()) {
                    flash_set('error', 'You can only report messages in study groups you belong to.');
                    header('Location: report_content.php?type=group_message');
                    exit();
                }
            }
            $reportedUserId = !empty($msg['user_id']) ? (int)$msg['user_id'] : null;
            $snapshot = 'Group "' . ($msg['group_name'] ?? ('#' . (int)$msg['group_id'])) . '" message by ' . ($msg['author_name'] ?? 'Unknown') . ': "' . mb_strimwidth((string)$msg['message'], 0, 220, '...') . '"';
        } else {
            $contentId = null;
            $snapshot = 'General SmartStudy rule violation report';
        }

        // Prevent duplicate pending report by the same student for the same content item
        if ($contentId !== null) {
            $dup = $pdo->prepare(
                "SELECT report_id FROM content_reports
                 WHERE reporter_id = ? AND content_type = ? AND content_id = ? AND status = 'pending'
                 LIMIT 1"
            );
            $dup->execute([$me, $contentType, $contentId]);
            if ($dup->fetchColumn()) {
                flash_set('warning', 'You already have a pending report for this item. An administrator will review it soon.');
                header('Location: report_content.php');
                exit();
            }
        }

        $ins = $pdo->prepare(
            'INSERT INTO content_reports
                (reporter_id, content_type, content_id, reported_user_id, content_snapshot, reason, details, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, "pending")'
        );
        $ins->execute([$me, $contentType, $contentId, $reportedUserId, $snapshot, $reason, $details]);

        flash_set('success', 'Thank you. Your report has been submitted for review.');
        header('Location: report_content.php');
        exit();
    } catch (PDOException $e) {
        app_log('report_content: ' . $e->getMessage());
        flash_set('error', 'Could not submit report. Please ask an administrator to run moderation_update.sql.');
        header('Location: report_content.php');
        exit();
    }
}

// Fetch selectable notes & group messages for the form
$notesList = [];
$messagesList = [];
$myReports = [];
try {
    $notesList = $pdo->query(
        'SELECT n.note_id, n.title, n.category, u.full_name AS author_name
         FROM notes n LEFT JOIN users u ON u.user_id = n.user_id
         ORDER BY n.created_at DESC LIMIT 80'
    )->fetchAll(PDO::FETCH_ASSOC);

    if (is_staff($pdo)) {
        $messagesList = $pdo->query(
            "SELECT gm.{$msgPk} AS msg_id, gm.message, g.group_name, u.full_name AS author_name
             FROM group_messages gm
             LEFT JOIN `groups` g ON g.group_id = gm.group_id
             LEFT JOIN users u ON u.user_id = gm.user_id
             WHERE COALESCE(gm.is_removed, 0) = 0
             ORDER BY gm.created_at DESC LIMIT 80"
        )->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $mst = $pdo->prepare(
            "SELECT gm.{$msgPk} AS msg_id, gm.message, g.group_name, u.full_name AS author_name
             FROM group_messages gm
             JOIN group_members mem ON mem.group_id = gm.group_id AND mem.user_id = ?
             LEFT JOIN `groups` g ON g.group_id = gm.group_id
             LEFT JOIN users u ON u.user_id = gm.user_id
             WHERE COALESCE(gm.is_removed, 0) = 0
             ORDER BY gm.created_at DESC LIMIT 80"
        );
        $mst->execute([$me]);
        $messagesList = $mst->fetchAll(PDO::FETCH_ASSOC);
    }

    $rst = $pdo->prepare(
        'SELECT report_id, content_type, content_snapshot, reason, status, created_at, resolution_note
         FROM content_reports
         WHERE reporter_id = ?
         ORDER BY created_at DESC, report_id DESC
         LIMIT 15'
    );
    $rst->execute([$me]);
    $myReports = $rst->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    app_log('report_content load: ' . $e->getMessage());
}

shell_head('Report Content', 'report');
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
  <div>
    <h2 class="fw-bold text-dark mb-1">Report Content</h2>
    <p class="text-muted small mb-0">Flag inappropriate notes, inaccurate group chat messages, or other SmartStudy rule violations.</p>
  </div>
  <a href="dashboard.php" class="btn btn-light border rounded-pill px-4 fw-semibold small">
    <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
  </a>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="panel-card">
      <h5 class="fw-bold text-dark mb-3"><i class="bi bi-flag-fill text-danger me-2"></i>Submit a Report</h5>
      <form method="POST" action="report_content.php">
        <?php echo csrf_field(); ?>

        <div class="mb-3">
          <label class="form-label fw-semibold small">Content Type *</label>
          <select name="content_type" id="reportTypeSelect" class="form-select rounded-3" required>
            <option value="note" <?php echo $prefType === 'note' ? 'selected' : ''; ?>>Uploaded Note / Study Material</option>
            <option value="group_message" <?php echo $prefType === 'group_message' ? 'selected' : ''; ?>>Study Group Chat Message</option>
            <option value="other" <?php echo $prefType === 'other' ? 'selected' : ''; ?>>Other Rule Violation</option>
          </select>
        </div>

        <div class="mb-3" id="noteTargetBox">
          <label class="form-label fw-semibold small">Select Reported Note *</label>
          <select name="content_id" id="noteSelect" class="form-select rounded-3">
            <option value="">-- Choose a note --</option>
            <?php foreach ($notesList as $n): $nid = (int)$n['note_id']; ?>
              <option value="<?php echo $nid; ?>" <?php echo ($prefType === 'note' && $prefId === $nid) ? 'selected' : ''; ?>>
                #<?php echo $nid; ?> – <?php echo e($n['title']); ?> (<?php echo e($n['category']); ?> by <?php echo e($n['author_name'] ?? 'Unknown'); ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3" id="messageTargetBox" style="display:none;">
          <label class="form-label fw-semibold small">Select Reported Group Message *</label>
          <select name="content_id" id="messageSelect" class="form-select rounded-3" disabled>
            <option value="">-- Choose a group message --</option>
            <?php foreach ($messagesList as $m): $mid = (int)$m['msg_id']; ?>
              <option value="<?php echo $mid; ?>" <?php echo ($prefType === 'group_message' && $prefId === $mid) ? 'selected' : ''; ?>>
                [<?php echo e($m['group_name'] ?? 'Group'); ?>] <?php echo e($m['author_name'] ?? 'Unknown'); ?>: <?php echo e(mb_strimwidth((string)$m['message'], 0, 70, '...')); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Only messages from study groups you have joined are listed here.</div>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold small">Reason *</label>
          <select name="reason" class="form-select rounded-3" required>
            <option value="">-- Select a reason --</option>
            <option value="Inappropriate or offensive content">Inappropriate or offensive content</option>
            <option value="Incorrect or misleading academic information">Incorrect or misleading academic information</option>
            <option value="Spam or off-topic promotion">Spam or off-topic promotion</option>
            <option value="Harassment or disrespectful behavior">Harassment or disrespectful behavior</option>
            <option value="Academic dishonesty / plagiarism">Academic dishonesty / plagiarism</option>
            <option value="Other SmartStudy rule violation">Other SmartStudy rule violation</option>
          </select>
        </div>

        <div class="mb-4">
          <label class="form-label fw-semibold small">Additional Details</label>
          <textarea name="details" id="reportDetails" class="form-control rounded-3" rows="3" maxlength="2000" placeholder="Provide specific details to help administrators review this report..."></textarea>
        </div>

        <button type="submit" class="btn btn-brand rounded-pill px-4 py-2 fw-semibold w-100">
          <i class="bi bi-send me-1"></i> Submit Report
        </button>
      </form>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="panel-card">
      <h5 class="fw-bold text-dark mb-3">Your Submitted Reports</h5>
      <?php if ($myReports): ?>
        <div class="vstack gap-3">
          <?php foreach ($myReports as $r): ?>
            <div class="p-3 bg-light rounded-3 border">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="fw-semibold small text-dark">#<?php echo (int)$r['report_id']; ?> &middot; <?php echo e($r['reason']); ?></span>
                <?php echo report_status_badge($r['status']); ?>
              </div>
              <p class="small text-muted mb-1"><?php echo e($r['content_snapshot'] ?? ucfirst($r['content_type'])); ?></p>
              <div class="d-flex justify-content-between align-items-center text-muted" style="font-size: 0.75rem;">
                <span>Submitted <?php echo e(date('M d, Y g:i A', strtotime($r['created_at']))); ?></span>
                <?php if (!empty($r['resolution_note'])): ?>
                  <span>Note: <?php echo e($r['resolution_note']); ?></span>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="text-muted small mb-0">You have not submitted any content reports yet.</p>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
  (function () {
    var typeSel = document.getElementById('reportTypeSelect');
    var noteBox = document.getElementById('noteTargetBox');
    var msgBox = document.getElementById('messageTargetBox');
    var noteSel = document.getElementById('noteSelect');
    var msgSel = document.getElementById('messageSelect');
    var details = document.getElementById('reportDetails');

    function syncType() {
      var val = typeSel.value;
      noteBox.style.display = val === 'note' ? 'block' : 'none';
      noteSel.disabled = val !== 'note';
      noteSel.required = val === 'note';

      msgBox.style.display = val === 'group_message' ? 'block' : 'none';
      msgSel.disabled = val !== 'group_message';
      msgSel.required = val === 'group_message';

      details.required = val === 'other';
    }
    typeSel.addEventListener('change', syncType);
    syncType();
  })();
</script>
<?php shell_foot();
