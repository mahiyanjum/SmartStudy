<?php
// notes.php
session_start();
require_once 'config/db.php';
require_once 'includes/auth_check.php';
require_once 'includes/notes_helpers.php';
require_once 'includes/moderation_helpers.php';

enforce_active_account($pdo);

$userId = $_SESSION['user_id'];
$search = trim($_GET['search'] ?? '');
$category = trim($_GET['category'] ?? '');

// Fetch notes dynamically from database
try {
    $sql = "SELECT n.*, u.full_name AS uploader_name FROM notes n LEFT JOIN users u ON u.user_id = n.user_id WHERE 1=1";
    $params = [];

    if (!empty($search)) {
        $sql .= " AND (title LIKE ? OR category LIKE ? OR description LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    if (!empty($category)) {
        $sql .= " AND category LIKE ?";
        $params[] = "%$category%";
    }

    $sql .= " ORDER BY n.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $notes = [];
}

$totalNotesCount = count($notes);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Notes & Materials – SmartStudy</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    :root {
      --primary-color: #6366f1;
      --primary-hover: #4f46e5;
      --bg-light: #f8fafc;
      --sidebar-width: 260px;
    }
    body {
      background-color: var(--bg-light);
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      color: #334155;
    }
    .app-container {
      display: flex;
      min-height: 100vh;
    }
    .sidebar {
      width: var(--sidebar-width);
      background-color: #ffffff;
      border-right: 1px solid #e2e8f0;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      position: fixed;
      top: 0;
      bottom: 0;
      left: 0;
      z-index: 1000;
      padding: 1.5rem 1rem;
    }
    .main-wrapper {
      margin-left: var(--sidebar-width);
      flex: 1;
      display: flex;
      flex-direction: column;
    }
    .nav-pill-link {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 10px 16px;
      color: #64748b;
      font-weight: 500;
      border-radius: 12px;
      text-decoration: none;
      transition: all 0.2s ease;
      margin-bottom: 4px;
    }
    .nav-pill-link:hover {
      color: var(--primary-color);
      background-color: #f1f5f9;
    }
    .nav-pill-link.active {
      background-color: var(--primary-color);
      color: #ffffff;
    }
    .top-header {
      background: #ffffff;
      border-bottom: 1px solid #e2e8f0;
      padding: 12px 32px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .search-pill-input {
      background: #f1f5f9;
      border: none;
      border-radius: 20px;
      padding: 8px 16px 8px 40px;
      font-size: 0.9rem;
      width: 320px;
    }
    .stat-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 18px 24px;
      display: flex;
      align-items: center;
      gap: 16px;
    }
    .stat-icon-box {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.25rem;
    }
    .note-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 20px;
      transition: transform 0.2s, box-shadow 0.2s;
    }
    .note-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05);
    }
    .badge-course {
      background-color: #e0e7ff;
      color: #4338ca;
      font-weight: 600;
      font-size: 0.75rem;
      border-radius: 20px;
      padding: 4px 12px;
    }
    .badge-filetype {
      font-weight: 700;
      font-size: 0.7rem;
      text-transform: uppercase;
      padding: 3px 8px;
      border-radius: 6px;
    }
    .badge-pdf { background-color: #ffe4e6; color: #be123c; }
    .badge-doc { background-color: #dbeafe; color: #1d4ed8; }
    .badge-other { background-color: #e2e8f0; color: #475569; }
    .promo-banner {
      background: #f5f3ff;
      border: 1px solid #ddd6fe;
      border-radius: 16px;
      padding: 24px;
    }
  </style>
</head>
<body>

<div class="app-container">

  <!-- Sidebar -->
  <aside class="sidebar">
    <div>
      <a href="<?php echo e(home_for_role($_SESSION['role'] ?? 'student')); ?>" class="d-flex align-items-center gap-2 text-decoration-none text-dark mb-4 px-2">
        <span class="badge bg-primary rounded-3 p-2"><i class="bi bi-journal-bookmark-fill fs-5 text-white"></i></span>
        <span class="fw-bold fs-5 tracking-tight" style="color: var(--primary-color);">SmartStudy</span>
      </a>

      <nav>
        <a href="<?php echo e(home_for_role($_SESSION['role'] ?? 'student')); ?>" class="nav-pill-link">
          <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
        <a href="notes.php" class="nav-pill-link active">
          <i class="bi bi-journal-text"></i> Notes &amp; Materials
        </a>
        <a href="groups.php" class="nav-pill-link">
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

  <!-- Main Content Wrapper -->
  <div class="main-wrapper">

    <!-- Top Header -->
    <header class="top-header">
      <div class="position-relative">
        <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted ms-3"></i>
        <input type="text" class="form-control search-pill-input" placeholder="Search courses, notes, flashcards...">
      </div>

      <div class="d-flex align-items-center gap-3">
        <button class="btn btn-light rounded-circle p-2 border-0"><i class="bi bi-bell text-muted"></i></button>
        <div class="d-flex align-items-center gap-2 bg-light px-3 py-1 rounded-pill border">
          <i class="bi bi-person-circle fs-5 text-secondary"></i>
          <div class="lh-1 text-start">
            <span class="fw-semibold d-block small"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Name'); ?></span>
            <small class="text-muted" style="font-size: 0.75rem;">Computer Science</small>
          </div>
        </div>
      </div>
    </header>

    <!-- Page Body -->
    <main class="p-4 p-xl-5">

      <?php echo flash_html(); ?>

      <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
          <h2 class="fw-bold text-dark mb-1">Notes &amp; Materials</h2>
          <p class="text-muted small mb-0">Access, search, and manage your course lecture notes, study guides, and reference documents.</p>
        </div>
        <div>
          <button class="btn btn-primary rounded-pill px-4 py-2 fw-semibold small shadow-sm" data-bs-toggle="modal" data-bs-target="#uploadNoteModal" style="background-color: var(--primary-color); border: none;">
            <i class="bi bi-upload me-1"></i> Upload Note
          </button>
        </div>
      </div>

      <!-- Stats Cards -->
      <div class="row g-3 mb-4" style="max-width: 600px;">
        <div class="col-md-6">
          <div class="stat-card">
            <div class="stat-icon-box bg-primary-subtle text-primary">
              <i class="bi bi-journal-text"></i>
            </div>
            <div>
              <h4 class="fw-bold mb-0 text-dark"><?php echo $totalNotesCount; ?></h4>
              <small class="text-muted">Total Materials</small>
            </div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="stat-card">
            <div class="stat-icon-box bg-purple-subtle text-purple" style="background-color: #f3e8ff; color: #a855f7;">
              <i class="bi bi-check-lg"></i>
            </div>
            <div>
              <h4 class="fw-bold mb-0 text-dark">0</h4>
              <small class="text-muted">Downloaded Offline</small>
            </div>
          </div>
        </div>
      </div>

      <!-- Search & Filter Bar -->
      <div class="bg-white border rounded-4 p-2 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 flex-grow-1">
          <form action="notes.php" method="GET" class="position-relative flex-grow-1" style="max-width: 320px;">
            <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted ms-3"></i>
            <input type="text" name="search" class="form-control form-control-sm border-0 bg-light rounded-pill ps-5" placeholder="Search note title, course code..." value="<?php echo htmlspecialchars($search); ?>">
          </form>
          <div class="d-flex align-items-center gap-1 overflow-auto">
            <a href="notes.php" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" style="background-color: var(--primary-color); border: none;">All Courses</a>
            <a href="notes.php?category=CS" class="btn btn-sm btn-light text-secondary rounded-pill px-3 fw-semibold">Computer Science (CS)</a>
            <a href="notes.php?category=MAT" class="btn btn-sm btn-light text-secondary rounded-pill px-3 fw-semibold">Mathematics</a>
            <a href="notes.php?category=PHYS" class="btn btn-sm btn-light text-secondary rounded-pill px-3 fw-semibold">Physics</a>
            <a href="notes.php?category=SE" class="btn btn-sm btn-light text-secondary rounded-pill px-3 fw-semibold">Software Eng</a>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <select class="form-select form-select-sm border-0 bg-light rounded-pill px-3" style="width: auto;">
            <option>All Types</option>
            <option>PDF Documents</option>
            <option>Word Docs</option>
          </select>
          <select class="form-select form-select-sm border-0 bg-light rounded-pill px-3" style="width: auto;">
            <option>Sort: Newest First</option>
            <option>Sort: Oldest First</option>
          </select>
        </div>
      </div>

      <!-- Notes Content Cards Grid or Fresh Empty State -->
      <div class="row g-4 mb-4">
        <?php if ($totalNotesCount > 0): ?>
          <?php foreach ($notes as $note): ?>
            <div class="col-md-6 col-lg-4">
              <div class="note-card h-100 d-flex flex-column justify-content-between">
                <div>
                  <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="badge-course"><?php echo htmlspecialchars($note['category'] ?? 'General'); ?></span>
                    <?php $ext = note_file_ext($note['file_path'] ?? ''); $bcls = $ext === 'pdf' ? 'badge-pdf' : (in_array($ext, ['doc','docx','ppt','pptx','xls','xlsx'], true) ? 'badge-doc' : 'badge-other'); ?>
                    <span class="badge-filetype <?php echo $bcls; ?>"><i class="bi bi-file-earmark-<?php echo $ext === 'pdf' ? 'pdf' : 'text'; ?> me-1"></i> <?php echo $ext !== '' ? e(strtoupper($ext)) : 'TEXT'; ?></span>
                  </div>
                  <h6 class="fw-bold text-dark mb-2"><?php echo htmlspecialchars($note['title']); ?></h6>
                  <p class="text-muted small mb-3" style="font-size: 0.85rem;">
                    <?php echo htmlspecialchars($note['description'] ?? 'Course lecture notes and reference document.'); ?>
                  </p>
                  <p class="small text-muted mb-0"><i class="bi bi-person me-1"></i> <?php echo htmlspecialchars($note['uploader_name'] ?? 'Unknown'); ?></p>
                </div>

                <?php $fileOk = !empty($note['file_path']) && note_abs_path($note['file_path']); $canManage = note_can_manage($note); ?>
                <div class="pt-3 border-top mt-3">
                  <?php if (!empty($note['file_path'])): ?>
                    <p class="small text-muted mb-2 text-truncate" title="<?php echo e(note_original_name($note['file_path'])); ?>">
                      <i class="bi bi-paperclip me-1"></i><?php echo e(note_original_name($note['file_path'])); ?>
                      <?php if (!empty($note['file_size'])): ?> &middot; <?php echo e($note['file_size']); ?><?php endif; ?>
                    </p>
                  <?php endif; ?>
                  <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                    <span class="small text-muted"><i class="bi bi-clock me-1"></i> <?php echo date('M d, Y', strtotime($note['created_at'])); ?></span>
                    <?php if ($fileOk): ?>
                      <div class="d-flex gap-1">
                        <?php if (in_array($ext, ['pdf', 'txt'], true)): ?>
                          <a href="download_note.php?id=<?php echo (int)$note['note_id']; ?>&amp;view=1" target="_blank" rel="noopener" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" style="background-color: var(--primary-color); border: none;">
                            <i class="bi bi-eye me-1"></i> View
                          </a>
                        <?php endif; ?>
                        <a href="download_note.php?id=<?php echo (int)$note['note_id']; ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                          <i class="bi bi-download me-1"></i> Download
                        </a>
                      </div>
                    <?php elseif (!empty($note['file_path'])): ?>
                      <span class="badge bg-warning-subtle text-warning-emphasis" title="The file is missing on the server">
                        <i class="bi bi-exclamation-triangle me-1"></i> File missing
                      </span>
                    <?php else: ?>
                      <span class="badge bg-light text-secondary">Text Note</span>
                    <?php endif; ?>
                  </div>
                </div>
                <?php if (!$fileOk && !empty($note['file_path']) && $canManage): ?>
                  <p class="small text-warning-emphasis mt-2 mb-0">The PDF is not on the server. Click <strong>Edit</strong> and choose the file under &ldquo;Replace file&rdquo;.</p>
                <?php endif; ?>
                <div class="d-flex gap-2 pt-2 flex-wrap">
                  <?php if ($canManage): ?>
                    <a href="edit_note.php?id=<?php echo (int)$note['note_id']; ?>" class="btn btn-sm btn-light border rounded-pill px-3 fw-semibold"><i class="bi bi-pencil me-1"></i> <?php echo $fileOk ? 'Edit' : 'Re-upload'; ?></a>
                    <a href="delete_note.php?id=<?php echo (int)$note['note_id']; ?>" class="btn btn-sm btn-light border rounded-pill px-3 fw-semibold text-danger"><i class="bi bi-trash me-1"></i> Delete</a>
                  <?php endif; ?>
                  <?php if ((int)$note['user_id'] !== (int)$userId): ?>
                    <a href="report_content.php?type=note&amp;id=<?php echo (int)$note['note_id']; ?>" class="btn btn-sm btn-light border rounded-pill px-3 fw-semibold text-muted ms-auto" title="Report inappropriate or inaccurate note">
                      <i class="bi bi-flag me-1"></i> Report
                    </a>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <!-- Fresh Empty State (No notes uploaded yet) -->
          <div class="col-12 text-center py-5">
            <div class="card p-5 border-0 shadow-sm rounded-4 bg-white" style="max-width: 500px; margin: 0 auto;">
              <div class="mb-3">
                <span class="badge bg-primary-subtle text-primary rounded-circle p-3 fs-3"><i class="bi bi-journal-plus"></i></span>
              </div>
              <h5 class="fw-bold text-dark">No Study Notes Uploaded Yet</h5>
              <p class="text-muted small mb-4">Your repository is clean and ready! Upload lecture slides, cheat sheets, or course guides to get started.</p>
              <button class="btn btn-primary rounded-pill px-4 py-2 mx-auto fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#uploadNoteModal" style="background-color: var(--primary-color); border: none;">
                <i class="bi bi-upload me-1"></i> Upload First Note
              </button>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <!-- Bottom Callout Banner -->
      <div class="promo-banner d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
          <div class="bg-white rounded-circle p-3 text-primary fs-4 shadow-sm">
            <i class="bi bi-cloud-arrow-up-fill" style="color: var(--primary-color);"></i>
          </div>
          <div>
            <h6 class="fw-bold text-dark mb-1">Have new study notes or lecture slides?</h6>
            <p class="text-muted small mb-0">Share your summaries with peers and earn verified contributor badges.</p>
          </div>
        </div>
        <button class="btn btn-primary rounded-pill px-4 py-2 fw-semibold text-nowrap shadow-sm" data-bs-toggle="modal" data-bs-target="#uploadNoteModal" style="background-color: var(--primary-color); border: none;">
          Upload Now
        </button>
      </div>

    </main>

  </div>

</div>

<!-- Upload Note Modal -->
<div class="modal fade" id="uploadNoteModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4 p-3">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold text-dark">Upload Study Material</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form action="notes_action.php" method="POST" enctype="multipart/form-data">
          <?php echo csrf_field(); ?>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Title *</label>
            <input type="text" class="form-control rounded-3" name="title" placeholder="e.g., Data Structures Midterm Guide" required>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Category / Course Code *</label>
            <input type="text" class="form-control rounded-3" name="category" placeholder="e.g., CS301: Data Structures" required>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Description</label>
            <textarea class="form-control rounded-3" name="description" rows="3" placeholder="Briefly describe what this material covers..."></textarea>
          </div>
          <div class="mb-4">
            <label class="form-label fw-semibold small">Select File (PDF, DOC/DOCX, PPT/PPTX, XLS/XLSX, TXT, ZIP – max 10 MB)</label>
            <input type="file" class="form-control rounded-3" name="note_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.zip">
          </div>
          <button type="submit" class="btn btn-primary w-100 py-3 rounded-pill fw-semibold shadow-sm" style="background-color: var(--primary-color); border: none;">
            Publish Material <i class="bi bi-check-circle ms-1"></i>
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Settings Modal -->
<div class="modal fade" id="settingsModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4 p-3">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold text-dark"><i class="bi bi-gear me-2"></i> Account Settings</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Full Name</label>
            <input type="text" class="form-control rounded-3" value="<?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Student'); ?>">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Academic Major / Department</label>
            <input type="text" class="form-control rounded-3" value="Computer Science">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Interface Theme</label>
            <select class="form-select rounded-3">
              <option selected>Purple Accent (Default)</option>
              <option>Dark Mode</option>
              <option>High Contrast</option>
            </select>
          </div>
          <button type="button" class="btn btn-primary w-100 py-2 rounded-pill fw-semibold shadow-sm" data-bs-dismiss="modal" style="background-color: var(--primary-color); border: none;">
            Save Changes
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Help & Support Modal -->
<div class="modal fade" id="helpModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow rounded-4 p-3">
      <div class="modal-header border-0 pb-0">
        <h5 class="fw-bold text-dark"><i class="bi bi-question-circle me-2"></i> Help &amp; Support</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-3">Welcome to SmartStudy Support. Here is how you can get assistance with your coursework platform:</p>
        
        <div class="vstack gap-3 mb-4">
          <div class="p-3 bg-light rounded-3">
            <h6 class="fw-bold text-dark mb-1 small"><i class="bi bi-book me-1 text-primary"></i> Documentation & Guides</h6>
            <p class="text-muted mb-0" style="font-size: 0.8rem;">Review the IEEE SRS documentation and user manual for platform instructions.</p>
          </div>
          <div class="p-3 bg-light rounded-3">
            <h6 class="fw-bold text-dark mb-1 small"><i class="bi bi-envelope me-1 text-primary"></i> Contact Instructor / Admin</h6>
            <p class="text-muted mb-0" style="font-size: 0.8rem;">For backend support or database inquiries, contact your lab supervisor or system administrator.</p>
          </div>
        </div>

        <button type="button" class="btn btn-secondary w-100 py-2 rounded-pill fw-semibold" data-bs-dismiss="modal">
          Close
        </button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
