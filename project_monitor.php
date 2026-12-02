<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('supervisor');
$uid = (int) $user['id'];
$pdo = db();

$projectId = (int) ($_GET['id'] ?? $_POST['project_id'] ?? 0);
if ($projectId <= 0 || !can_access_project($projectId, $user)) {
    set_flash('error', 'Project not found or not under your supervision.');
    redirect('supervisor/projects.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_feedback') {
    verify_csrf();
    $category = $_POST['category'] ?? 'general';
    if (!in_array($category, ['general', 'proposal', 'progress', 'final_report'], true)) {
        $category = 'general';
    }
    $comment = trim($_POST['comment'] ?? '');
    if ($comment === '') {
        set_flash('error', 'Feedback comment cannot be empty.');
    } else {
        $pdo->prepare('INSERT INTO feedback (project_id, supervisor_id, category, comment) VALUES (?, ?, ?, ?)')
            ->execute([$projectId, $uid, $category, $comment]);

        $tStmt = $pdo->prepare('SELECT title FROM projects WHERE id = ? LIMIT 1');
        $tStmt->execute([$projectId]);
        $pTitle = (string) $tStmt->fetchColumn();

        $mStmt = $pdo->prepare('SELECT student_id FROM project_members WHERE project_id = ?');
        $mStmt->execute([$projectId]);
        foreach ($mStmt->fetchAll(PDO::FETCH_COLUMN) as $memberUid) {
            notify_user(
                (int) $memberUid,
                'New Supervisor Feedback (' . labelize($category) . ')',
                $user['full_name'] . ' posted feedback on "' . $pTitle . '".',
                'student/project_view.php?id=' . $projectId
            );
        }
        set_flash('success', 'Feedback sent to the research team.');
    }
    redirect('supervisor/project_monitor.php?id=' . $projectId);
}

$projStmt = $pdo->prepare('SELECT p.*, u.full_name AS creator_name FROM projects p JOIN users u ON u.id = p.creator_id WHERE p.id = ? LIMIT 1');
$projStmt->execute([$projectId]);
$project = $projStmt->fetch();

$membersStmt = $pdo->prepare(
    'SELECT pm.member_role, u.full_name, u.email, u.department, sp.skills
     FROM project_members pm
     JOIN users u ON u.id = pm.student_id
     LEFT JOIN student_profiles sp ON sp.user_id = u.id
     WHERE pm.project_id = ?'
);
$membersStmt->execute([$projectId]);
$members = $membersStmt->fetchAll();

$tasksStmt = $pdo->prepare(
    'SELECT t.*, u.full_name AS assignee_name
     FROM tasks t
     LEFT JOIN users u ON u.id = t.assigned_to
     WHERE t.project_id = ?
     ORDER BY FIELD(t.status, "in_progress", "pending", "completed"), (t.due_date IS NULL), t.due_date ASC'
);
$tasksStmt->execute([$projectId]);
$tasks = $tasksStmt->fetchAll();

$docsStmt = $pdo->prepare(
    'SELECT d.*, u.full_name AS uploader_name
     FROM documents d
     JOIN users u ON u.id = d.uploaded_by
     WHERE d.project_id = ?
     ORDER BY d.created_at DESC'
);
$docsStmt->execute([$projectId]);
$documents = $docsStmt->fetchAll();

$fbStmt = $pdo->prepare(
    'SELECT f.*, u.full_name AS supervisor_name
     FROM feedback f
     JOIN users u ON u.id = f.supervisor_id
     WHERE f.project_id = ?
     ORDER BY f.created_at DESC'
);
$fbStmt->execute([$projectId]);
$feedbacks = $fbStmt->fetchAll();

render_dashboard_start('Monitor: ' . $project['title'], 'projects', $user);
?>

<div class="card mb-3">
    <div class="flex-between mb-1">
        <div class="flex-wrap">
            <span class="badge badge-primary"><?= e($project['domain']) ?></span>
            <span class="badge <?= e(status_badge_class($project['project_status'])) ?>"><?= e(labelize($project['project_status'])) ?></span>
            <span class="badge <?= e(status_badge_class($project['proposal_status'])) ?>">Proposal: <?= e(labelize($project['proposal_status'])) ?></span>
            <span class="badge <?= e(status_badge_class($project['final_report_status'])) ?>">Final Report: <?= e(labelize($project['final_report_status'])) ?></span>
        </div>
        <a href="<?= e(base_url('supervisor/proposals.php')) ?>" class="btn btn-outline btn-sm">Review Proposal / Report</a>
    </div>
    <h2 style="font-size: 1.35rem; margin-bottom: 0.45rem;"><?= e($project['title']) ?></h2>
    <p class="text-sm text-muted mb-2"><?= nl2br(e($project['abstract'])) ?></p>
    <div class="flex-between text-xs text-muted mb-1">
        <span>Overall Progress <?= !empty($project['progress_note']) ? '— ' . e($project['progress_note']) : '' ?></span>
        <span class="fw-600"><?= (int) $project['progress_percent'] ?>%</span>
    </div>
    <div class="progress-track">
        <div class="progress-fill" style="width: <?= (int) $project['progress_percent'] ?>%;"></div>
    </div>
</div>

<div class="grid-2 mb-3">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Team Members</h3>
        </div>
        <?php foreach ($members as $m): ?>
            <div style="padding: 0.65rem 0; border-bottom: 1px solid var(--border);">
                <div class="flex-between">
                    <span class="fw-600 text-sm"><?= e($m['full_name']) ?></span>
                    <span class="badge badge-primary"><?= e($m['member_role']) ?></span>
                </div>
                <div class="text-xs text-muted"><?= e($m['department']) ?> • <?= e($m['email']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Uploaded Documents</h3>
        </div>
        <?php if (!$documents): ?>
            <div class="empty-state">No documents uploaded yet.</div>
        <?php else: ?>
            <?php foreach ($documents as $doc): ?>
                <div class="flex-between" style="padding: 0.65rem 0; border-bottom: 1px solid var(--border);">
                    <div>
                        <div class="fw-600 text-sm"><?= e($doc['original_name']) ?></div>
                        <div class="text-xs text-muted"><?= e(labelize($doc['doc_type'])) ?> • <?= e(format_bytes((int) $doc['file_size'])) ?> • <?= e($doc['uploader_name']) ?></div>
                    </div>
                    <a href="<?= e(base_url('download.php?id=' . (int) $doc['id'])) ?>" class="btn btn-outline btn-sm">Download</a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Project Tasks Breakdown</h3>
        </div>
        <?php if (!$tasks): ?>
            <div class="empty-state">No tasks created by the team yet.</div>
        <?php else: ?>
            <?php foreach ($tasks as $t): ?>
                <div class="flex-between" style="padding: 0.65rem 0; border-bottom: 1px solid var(--border);">
                    <div>
                        <div class="fw-600 text-sm"><?= e($t['title']) ?></div>
                        <div class="text-xs text-muted">
                            Assigned: <?= e($t['assignee_name'] ?: 'Unassigned') ?> • Priority: <?= e(ucfirst($t['priority'])) ?> • Due: <?= e(format_date($t['due_date'])) ?>
                        </div>
                    </div>
                    <span class="badge <?= e(status_badge_class($t['status'])) ?>"><?= e(labelize($t['status'])) ?></span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Supervisor Feedback</h3>
        </div>
        <form method="post" action="" class="mb-2" style="padding-bottom: 1rem; border-bottom: 1px solid var(--border);">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_feedback">
            <div class="form-group">
                <label class="form-label" for="category">Feedback Category</label>
                <select class="form-control" id="category" name="category">
                    <option value="general">General Guidance</option>
                    <option value="proposal">Proposal</option>
                    <option value="progress">Progress &amp; Milestones</option>
                    <option value="final_report">Final Report</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="comment">Feedback Comment *</label>
                <textarea class="form-control" id="comment" name="comment" required placeholder="Provide actionable feedback for the team..."></textarea>
            </div>
            <button type="submit" class="btn btn-accent btn-sm">Send Feedback</button>
        </form>

        <?php if (!$feedbacks): ?>
            <div class="empty-state">No feedback posted yet.</div>
        <?php else: ?>
            <?php foreach ($feedbacks as $fb): ?>
                <div style="padding: 0.7rem 0; border-bottom: 1px solid var(--border);">
                    <div class="flex-between mb-1">
                        <span class="badge badge-primary"><?= e(labelize($fb['category'])) ?></span>
                        <span class="text-xs text-muted"><?= e(format_date($fb['created_at'], 'M d, Y h:i A')) ?></span>
                    </div>
                    <p class="text-sm mb-0"><?= nl2br(e($fb['comment'])) ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php render_dashboard_end(); ?>
