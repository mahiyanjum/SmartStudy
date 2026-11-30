<?php
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/moderation_helpers.php';

enforce_active_account($pdo);

$groupId = (int)($_GET['id'] ?? 0);
$me      = (int)$_SESSION['user_id'];
$staff   = is_staff($pdo);
$msgPk   = group_message_pk($pdo);

// Load the group
$groupStmt = $pdo->prepare('SELECT * FROM `groups` WHERE group_id = ?');
$groupStmt->execute([$groupId]);
$group = $groupStmt->fetch(PDO::FETCH_ASSOC);
if (!$group) {
    flash_set('error', 'That group does not exist.');
    header('Location: groups.php');
    exit();
}

// Only members can read / post (teachers/admins can always inspect for moderation)
$memStmt = $pdo->prepare('SELECT 1 FROM group_members WHERE group_id = ? AND user_id = ?');
$memStmt->execute([$groupId, $me]);
$isMember = (bool)$memStmt->fetchColumn();
if (!$isMember && !$staff) {
    flash_set('warning', 'Join the group first to open its chat.');
    header('Location: groups.php');
    exit();
}

// Handle sending a new message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $chatMessage = trim($_POST['message'] ?? '');
    if (csrf_valid() && $chatMessage !== '' && mb_strlen($chatMessage) <= 2000) {
        $pdo->prepare('INSERT INTO group_messages (group_id, user_id, message) VALUES (?, ?, ?)')
            ->execute([$groupId, $me, $chatMessage]);
    }
    header('Location: group_view.php?id=' . $groupId);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo htmlspecialchars($group['group_name'] ?? 'Group Discussion'); ?> – SmartStudy</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    :root {
      --primary-color: #6366f1;
      --primary-hover: #4f46e5;
      --bg-light: #f8fafc;
    }
    body {
      background-color: var(--bg-light);
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      color: #334155;
    }
    .btn-purple { background-color: var(--primary-color); color: #fff; }
    .btn-purple:hover { background-color: var(--primary-hover); color: #fff; }
    
    .sidebar {
      width: 260px;
      height: 100vh;
      position: fixed;
      top: 0;
      left: 0;
      background: #fff;
      border-right: 1px solid #e2e8f0;
      padding: 1.5rem;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }
    .main-content {
      margin-left: 260px;
      padding: 2rem;
    }
    .nav-pill-link {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 10px 16px;
      color: #64748b;
      text-decoration: none;
      font-weight: 500;
      border-radius: 12px;
      margin-bottom: 4px;
    }
    .nav-pill-link:hover, .nav-pill-link.active {
      background-color: #e0e7ff;
      color: var(--primary-color);
    }
    .chat-container {
      max-height: 400px;
      overflow-y: auto;
      padding-right: 8px;
    }
  </style>
</head>
<body>

  <!-- Sidebar -->
  <aside class="sidebar">
    <div>
      <a href="<?php echo e(home_for_role($_SESSION['role'] ?? 'student')); ?>" class="d-flex align-items-center gap-2 text-decoration-none text-dark mb-4 px-2">
        <span class="badge bg-primary rounded-3 p-2" style="background-color: var(--primary-color) !important;"><i class="bi bi-journal-bookmark-fill fs-5 text-white"></i></span>
        <span class="fw-bold fs-5 tracking-tight" style="color: var(--primary-color);">SmartStudy</span>
      </a>

      <nav>
        <a href="<?php echo e(home_for_role($_SESSION['role'] ?? 'student')); ?>" class="nav-pill-link">
          <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
        <a href="notes.php" class="nav-pill-link">
          <i class="bi bi-journal-text"></i> Notes &amp; Materials
        </a>
        <a href="groups.php" class="nav-pill-link active">
          <i class="bi bi-people"></i> Study Groups
        </a>
        <a href="quizzes.php" class="nav-pill-link">
          <i class="bi bi-file-earmark-text"></i> Quiz
        </a>
        <a href="flashcards.php" class="nav-pill-link">
          <i class="bi bi-card-text"></i> Flashcards
        </a>
        <a href="report_content.php" class="nav-pill-link">
          <i class="bi bi-flag"></i> Report Content
        </a>
      </nav>
    </div>

    <div>
      <a href="#" class="nav-pill-link" data-bs-toggle="modal" data-bs-target="#settingsModal"><i class="bi bi-gear"></i> Settings</a>
      <a href="#" class="nav-pill-link" data-bs-toggle="modal" data-bs-target="#helpModal"><i class="bi bi-question-circle"></i> Help &amp; Support</a>
      <a href="auth/logout.php" class="nav-pill-link text-danger"><i class="bi bi-box-arrow-right"></i> Log Out</a>
    </div>
  </aside>

  <!-- Main Content -->
  <div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <a href="groups.php" class="text-decoration-none text-muted small"><i class="bi bi-arrow-left me-1"></i> Back to All Groups</a>
        <h3 class="fw-bold text-dark mt-2 mb-1"><?php echo htmlspecialchars($group['group_name'] ?? 'Study Group Discussion'); ?></h3>
        <p class="text-muted small mb-0"><?php echo htmlspecialchars($group['description'] ?? 'Discuss coursework problems and collaborate with peers.'); ?></p>
      </div>
    </div>

    <?php echo flash_html(); ?>

    <!-- Discussion Board Card -->
    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
      <h5 class="fw-bold text-dark mb-3"><i class="bi bi-chat-dots text-primary me-2"></i> Group Discussion Board</h5>
      <hr class="text-muted opacity-25">

      <!-- Messages Stream -->
      <div class="chat-container mb-3">
        <?php
        try {
            $chatStmt = $pdo->prepare("
                SELECT gm.*, gm.{$msgPk} AS msg_id, u.full_name 
                FROM group_messages gm 
                JOIN users u ON gm.user_id = u.user_id 
                WHERE gm.group_id = ? AND COALESCE(gm.is_removed, 0) = 0
                ORDER BY gm.created_at ASC
            ");
            $chatStmt->execute([$groupId]);
            $messages = $chatStmt->fetchAll(PDO::FETCH_ASSOC);

            if (count($messages) > 0) {
                foreach ($messages as $msg) {
                    $isMe = ($msg['user_id'] == ($_SESSION['user_id']));
                    $mid  = (int)$msg['msg_id'];
                    ?>
                    <div class="mb-3 p-3 rounded-4 <?php echo $isMe ? 'bg-primary-subtle ms-auto' : 'bg-light'; ?>" style="max-width: 80%;">
                      <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
                        <span class="fw-bold small text-dark"><?php echo htmlspecialchars($msg['full_name']); ?></span>
                        <div class="d-flex align-items-center gap-2">
                          <small class="text-muted" style="font-size: 0.7rem;"><?php echo date('M d, g:i a', strtotime($msg['created_at'])); ?></small>
                          <?php if (!$isMe): ?>
                            <a href="report_content.php?type=group_message&amp;id=<?php echo $mid; ?>" class="text-muted text-decoration-none" style="font-size: 0.75rem;" title="Report message">
                              <i class="bi bi-flag"></i>
                            </a>
                          <?php endif; ?>
                          <?php if ($staff): ?>
                            <button type="button"
                                    class="btn btn-link p-0 text-danger text-decoration-none open-chat-mod"
                                    style="font-size: 0.75rem;"
                                    title="Remove message"
                                    data-bs-toggle="modal"
                                    data-bs-target="#removeMsgModal"
                                    data-message-id="<?php echo $mid; ?>"
                                    data-message-preview="<?php echo e(mb_strimwidth((string)$msg['message'], 0, 100, '...')); ?>">
                              <i class="bi bi-trash"></i>
                            </button>
                          <?php endif; ?>
                        </div>
                      </div>
                      <p class="mb-0 text-dark small"><?php echo nl2br(htmlspecialchars($msg['message'])); ?></p>
                    </div>
                    <?php
                }
            } else {
                echo '<div class="text-center py-5 text-muted small"><p class="mb-0">No discussion messages yet. Be the first to post a question or topic!</p></div>';
            }
        } catch (PDOException $e) {
            echo '<p class="text-danger small">Could not load messages. Please run database_update.sql and moderation_update.sql.</p>';
        }
        ?>
      </div>

      <!-- Message Input Form -->
      <form method="POST" class="d-flex gap-2 mt-3">
        <?php echo csrf_field(); ?>
        <input type="text" name="message" class="form-control rounded-pill px-3 py-2 border" placeholder="Type a message or discuss a problem..." required autocomplete="off">
        <button type="submit" name="send_message" class="btn btn-purple rounded-pill px-4 py-2 fw-semibold shadow-sm border-0">
          <i class="bi bi-send-fill me-1"></i> Send
        </button>
      </form>
    </div>
  </div>

  <?php if ($staff): ?>
  <!-- Staff Remove Message Modal -->
  <div class="modal fade" id="removeMsgModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow rounded-4 p-3">
        <div class="modal-header border-0 pb-0">
          <h5 class="fw-bold text-dark mb-0">Remove Group Message</h5>
          <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
        </div>
        <form action="content_moderation.php" method="POST">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="remove_group_message">
          <input type="hidden" name="message_id" id="chatModMsgId">
          <input type="hidden" name="return_to" value="group_view.php?id=<?php echo $groupId; ?>">
          <div class="modal-body">
            <div class="p-3 bg-light rounded-3 small mb-3" id="chatModPreview"></div>
            <div class="mb-3">
              <label class="form-label fw-semibold small">Reason for Removal *</label>
              <textarea name="reason" id="chatModReason" class="form-control rounded-3" rows="2" maxlength="500" required placeholder="Explain why this message is being removed..."></textarea>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="confirm_action" value="1" id="chatModConfirm" required>
              <label class="form-check-label small fw-semibold text-dark" for="chatModConfirm">Confirm message removal</label>
            </div>
          </div>
          <div class="modal-footer border-0 pt-0">
            <button type="button" class="btn btn-light border rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-danger rounded-pill px-4 fw-semibold">Remove Message</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Account Settings Modal -->
  <div class="modal fade" id="settingsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow rounded-4 p-4">
        <div class="modal-header border-0 pb-0">
          <h5 class="fw-bold text-dark d-flex align-items-center gap-2 m-0"><i class="bi bi-gear fs-5 text-secondary"></i> Account Settings</h5>
          <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body py-4">
          <form>
            <div class="mb-3">
              <label class="form-label fw-semibold small text-muted">Full Name</label>
              <input type="text" class="form-control rounded-3 py-2 bg-light border" value="<?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Student'); ?>" readonly>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold small text-muted">Academic Major / Department</label>
              <input type="text" class="form-control rounded-3 py-2 bg-light border" value="Computer Science" readonly>
            </div>
            <div class="mb-4">
              <label class="form-label fw-semibold small text-muted">Interface Theme</label>
              <select class="form-select rounded-3 py-2"><option selected>Purple Accent (Default)</option></select>
            </div>
            <button type="button" class="btn btn-purple w-100 py-2 rounded-pill fw-semibold shadow-sm border-0" data-bs-dismiss="modal">Save Changes</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- Help & Support Modal -->
  <div class="modal fade" id="helpModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content border-0 shadow rounded-4 p-4">
        <div class="modal-header border-0 pb-0">
          <h5 class="fw-bold text-dark d-flex align-items-center gap-2 m-0"><i class="bi bi-question-circle fs-5 text-secondary"></i> Help &amp; Support</h5>
          <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body py-4">
          <p class="text-muted small mb-4">Welcome to SmartStudy Support. Here is how you can get assistance with your coursework platform:</p>
          <div class="card border p-3 rounded-4 mb-3 bg-light">
            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-journal-text text-primary me-2"></i> Documentation &amp; Guides</h6>
            <p class="text-muted small mb-0">Review the IEEE SRS documentation and user manual for platform instructions.</p>
          </div>
          <div class="card border p-3 rounded-4 mb-4 bg-light">
            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-envelope text-primary me-2"></i> Contact Instructor / Admin</h6>
            <p class="text-muted small mb-0">For backend support or database inquiries, contact your lab supervisor or system administrator.</p>
          </div>
          <button type="button" class="btn btn-secondary w-100 py-2 rounded-pill fw-semibold shadow-sm border-0" data-bs-dismiss="modal" style="background-color: #64748b;">Close</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    var chat = document.querySelector('.chat-container');
    if (chat) chat.scrollTop = chat.scrollHeight;

    document.querySelectorAll('.open-chat-mod').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.getElementById('chatModMsgId').value = this.getAttribute('data-message-id');
        document.getElementById('chatModPreview').textContent = this.getAttribute('data-message-preview');
        document.getElementById('chatModReason').value = '';
        document.getElementById('chatModConfirm').checked = false;
      });
    });
  </script>
</body>
</html>
