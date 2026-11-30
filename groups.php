<?php
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';

$me      = (int)$_SESSION['user_id'];
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';

try {
    $stmt = $pdo->prepare("
        SELECT g.group_id, g.group_name, g.description, g.created_by, g.created_at,
               u.full_name AS creator_name,
               (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.group_id) AS member_count,
               (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.group_id AND gm.user_id = ?) AS is_member
        FROM `groups` g
        LEFT JOIN users u ON u.user_id = g.created_by
        ORDER BY g.created_at DESC, g.group_id DESC
    ");
    $stmt->execute([$me]);
    $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $groups = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Study Groups – SmartStudy</title>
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
      z-index: 100;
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
  </style>
</head>
<body>

  <!-- Sidebar -->
  <aside class="sidebar">
    <div>
      <a href="dashboard.php" class="d-flex align-items-center gap-2 text-decoration-none text-dark mb-4 px-2">
        <span class="badge bg-primary rounded-3 p-2" style="background-color: var(--primary-color) !important;"><i class="bi bi-journal-bookmark-fill fs-5 text-white"></i></span>
        <span class="fw-bold fs-5 tracking-tight" style="color: var(--primary-color);">SmartStudy</span>
      </a>

      <nav>
        <a href="dashboard.php" class="nav-pill-link">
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
      </nav>
    </div>

    <div>
      <a href="#" class="nav-pill-link" data-bs-toggle="modal" data-bs-target="#settingsModal"><i class="bi bi-gear"></i> Settings</a>
      <a href="#" class="nav-pill-link" data-bs-toggle="modal" data-bs-target="#helpModal"><i class="bi bi-question-circle"></i> Help &amp; Support</a>
      <a href="auth/logout.php" class="nav-pill-link text-danger"><i class="bi bi-box-arrow-right"></i> Log Out</a>
    </div>
  </aside>

  <!-- Main Content Area -->
  <div class="main-content">
    
    <!-- Page Header & Create Button -->
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <h3 class="fw-bold text-dark mb-1">Study Groups</h3>
        <p class="text-muted small mb-0">Collaborate with peers, share lab code, and discuss coursework.</p>
      </div>
      <button class="btn btn-purple rounded-pill px-4 py-2 fw-semibold shadow-sm border-0" data-bs-toggle="modal" data-bs-target="#createGroupModal">
        <i class="bi bi-plus-lg me-1"></i> Create Group
      </button>
    </div>

    <?php echo flash_html(); ?>

    <!-- Search Bar -->
    <div class="card border-0 shadow-sm rounded-4 p-3 mb-4 bg-white">
      <div class="input-group bg-light rounded-pill border px-3 py-1">
        <span class="input-group-text bg-transparent border-0 text-muted"><i class="bi bi-search"></i></span>
        <input type="text" id="groupSearch" class="form-control bg-transparent border-0 shadow-none small" placeholder="Search groups by name or topic...">
      </div>
    </div>

    <!-- Group Cards Grid -->
    <div class="row g-4" id="groupGrid">
      <?php if (!empty($groups)): ?>
        <?php foreach ($groups as $group): ?>
          <?php
            $gid      = (int)$group['group_id'];
            $isMember = (int)$group['is_member'] > 0;
            $canDelete = $isAdmin || (int)$group['created_by'] === $me;
          ?>
          <div class="col-md-6 col-lg-4 group-card" data-search="<?php echo e(strtolower($group['group_name'] . ' ' . $group['description'])); ?>">
            <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100 d-flex flex-column justify-content-between">
              <div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                  <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2 fw-semibold" style="font-size: 0.75rem;">Study Circle</span>
                  <span class="text-muted small fw-semibold"><i class="bi bi-people me-1"></i><?php echo (int)$group['member_count']; ?> member<?php echo (int)$group['member_count'] === 1 ? '' : 's'; ?></span>
                </div>
                <h5 class="fw-bold text-dark mb-2"><?php echo e($group['group_name']); ?></h5>
                <p class="text-muted small mb-2"><?php echo e($group['description']); ?></p>
                <p class="text-muted mb-4" style="font-size: 0.75rem;">Created by <?php echo e($group['creator_name'] ?? 'Unknown'); ?></p>
              </div>

              <div class="pt-3 border-top d-flex align-items-center gap-2">
                <?php if ($isMember): ?>
                  <a href="group_view.php?id=<?php echo $gid; ?>" class="btn btn-purple rounded-pill flex-grow-1 py-2 small fw-semibold text-decoration-none">
                    <i class="bi bi-chat-dots-fill me-1"></i> Open Chat
                  </a>
                  <form action="group_action.php" method="POST" class="m-0" onsubmit="return confirm('Leave this group?');">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="leave">
                    <input type="hidden" name="group_id" value="<?php echo $gid; ?>">
                    <button type="submit" class="btn btn-outline-secondary rounded-pill py-2 px-3 small" title="Leave group"><i class="bi bi-box-arrow-left"></i></button>
                  </form>
                <?php else: ?>
                  <form action="group_action.php" method="POST" class="flex-grow-1 m-0">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="join">
                    <input type="hidden" name="group_id" value="<?php echo $gid; ?>">
                    <button type="submit" class="btn btn-outline-primary rounded-pill w-100 py-2 small fw-semibold">
                      <i class="bi bi-box-arrow-in-right me-1"></i> Join Group
                    </button>
                  </form>
                <?php endif; ?>

                <?php if ($canDelete): ?>
                  <form action="group_action.php" method="POST" class="m-0" onsubmit="return confirm('Delete this group and all its messages?');">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="group_id" value="<?php echo $gid; ?>">
                    <button type="submit" class="btn btn-outline-danger rounded-pill py-2 px-3 small" title="Delete group"><i class="bi bi-trash"></i></button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="col-12 text-center py-5">
          <p class="text-muted">No study groups yet. Click "Create Group" to start the first one!</p>
        </div>
      <?php endif; ?>
    </div>
    <p id="noMatch" class="text-center text-muted py-4" style="display:none;">No groups match your search.</p>

  </div>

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
<!-- Create Group Modal -->
<div class="modal fade" id="createGroupModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4 p-4">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold text-dark d-flex align-items-center gap-2 m-0"><i class="bi bi-people-fill fs-5 text-primary"></i> Create Study Group</h5>
        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body py-4">
        <form action="group_action.php" method="POST">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="create">
          <div class="mb-3">
            <label class="form-label fw-semibold small text-muted">Group Name</label>
            <input type="text" name="group_name" class="form-control rounded-3 py-2 border" placeholder="e.g. Operating Systems Lab Circle" minlength="3" maxlength="100" required>
          </div>
          <div class="mb-4">
            <label class="form-label fw-semibold small text-muted">Description / Topics</label>
            <textarea name="description" class="form-control rounded-3 py-2 border" rows="3" maxlength="1000" placeholder="Briefly describe what your group will focus on..." required></textarea>
          </div>
          <button type="submit" class="btn btn-purple w-100 py-2 rounded-pill fw-semibold shadow-sm border-0">Create Group</button>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
  // live search
  document.getElementById('groupSearch').addEventListener('input', function () {
    var q = this.value.toLowerCase().trim(), shown = 0;
    document.querySelectorAll('.group-card').forEach(function (c) {
      var hit = c.dataset.search.indexOf(q) !== -1;
      c.style.display = hit ? '' : 'none';
      if (hit) shown++;
    });
    document.getElementById('noMatch').style.display = (shown === 0 && document.querySelectorAll('.group-card').length) ? 'block' : 'none';
  });
</script>
</body>
</html>
