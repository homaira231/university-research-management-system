<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('supervisor');
$uid = (int) $user['id'];
$pdo = db();

// Supervised projects
$projStmt = $pdo->prepare(
    'SELECT p.*, creator.full_name AS creator_name,
            (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id) AS member_count,
            (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.status = "completed") AS done_tasks,
            (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id) AS total_tasks
     FROM projects p
     JOIN users creator ON creator.id = p.creator_id
     WHERE p.supervisor_id = ?
     ORDER BY p.updated_at DESC'
);
$projStmt->execute([$uid]);
$supervisedProjects = $projStmt->fetchAll();

// Pending supervisor requests
$reqStmt = $pdo->prepare(
    'SELECT sr.*, p.title AS project_title, p.domain, u.full_name AS student_name
     FROM supervision_requests sr
     JOIN projects p ON p.id = sr.project_id
     JOIN users u ON u.id = sr.student_id
     WHERE sr.supervisor_id = ? AND sr.status = "pending"
     ORDER BY sr.created_at DESC'
);
$reqStmt->execute([$uid]);
$pendingRequests = $reqStmt->fetchAll();

// Pending proposal & final report reviews
$pendingReviewCount = 0;
foreach ($supervisedProjects as $sp) {
    if ($sp['proposal_status'] === 'submitted') {
        $pendingReviewCount++;
    }
    if ($sp['final_report_status'] === 'submitted') {
        $pendingReviewCount++;
    }
}

$notifStmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5');
$notifStmt->execute([$uid]);
$recentNotifs = $notifStmt->fetchAll();

$unreadCount = unread_notifications_count($uid);

render_dashboard_start('Supervisor Dashboard', 'dashboard', $user);
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Supervised Projects</div>
        <div class="stat-value"><?= count($supervisedProjects) ?></div>
        <div class="stat-hint">Active &amp; completed teams</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Supervisor Requests</div>
        <div class="stat-value"><?= count($pendingRequests) ?></div>
        <div class="stat-hint">Waiting for accept/reject</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Pending Reviews</div>
        <div class="stat-value"><?= $pendingReviewCount ?></div>
        <div class="stat-hint">Proposals &amp; final reports</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Unread Alerts</div>
        <div class="stat-value"><?= $unreadCount ?></div>
        <div class="stat-hint">Submissions &amp; progress</div>
    </div>
</div>

<div class="card mb-3">
    <div class="flex-between">
        <div>
            <h2 class="card-title">Quick Actions</h2>
            <p class="text-sm text-muted mb-0">Respond to student requests, review submitted proposals/reports, or monitor project progress.</p>
        </div>
        <div class="flex-wrap">
            <a href="<?= e(base_url('supervisor/requests.php')) ?>" class="btn btn-primary btn-sm">Review Requests (<?= count($pendingRequests) ?>)</a>
            <a href="<?= e(base_url('supervisor/proposals.php')) ?>" class="btn btn-accent btn-sm">Proposals &amp; Final Reports</a>
            <a href="<?= e(base_url('supervisor/projects.php')) ?>" class="btn btn-outline btn-sm">Monitor Projects</a>
            <a href="<?= e(base_url('supervisor/profile.php')) ?>" class="btn btn-outline btn-sm">Profile &amp; Backup</a>
        </div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Pending Supervisor Requests</h2>
            <a href="<?= e(base_url('supervisor/requests.php')) ?>" class="text-sm fw-600">Manage All</a>
        </div>
        <?php if (!$pendingRequests): ?>
            <div class="empty-state">No pending supervisor requests right now.</div>
        <?php else: ?>
            <?php foreach ($pendingRequests as $req): ?>
                <div style="padding: 0.8rem 0; border-bottom: 1px solid var(--border);">
                    <div class="flex-between">
                        <span class="fw-600"><?= e($req['project_title']) ?></span>
                        <span class="badge badge-primary"><?= e($req['domain']) ?></span>
                    </div>
                    <div class="text-xs text-muted mt-1">Requested by <?= e($req['student_name']) ?> • <?= e(format_date($req['created_at'])) ?></div>
                    <?php if (!empty($req['message'])): ?>
                        <p class="text-sm text-muted mt-1 mb-1"><?= e($req['message']) ?></p>
                    <?php endif; ?>
                    <a href="<?= e(base_url('supervisor/requests.php')) ?>" class="btn btn-primary btn-sm mt-1">Respond</a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Supervised Projects</h2>
            <a href="<?= e(base_url('supervisor/projects.php')) ?>" class="text-sm fw-600">View All</a>
        </div>
        <?php if (!$supervisedProjects): ?>
            <div class="empty-state">No supervised projects yet. Accept a supervisor request to begin monitoring.</div>
        <?php else: ?>
            <?php foreach (array_slice($supervisedProjects, 0, 5) as $sp): ?>
                <div style="padding: 0.8rem 0; border-bottom: 1px solid var(--border);">
                    <div class="flex-between">
                        <a href="<?= e(base_url('supervisor/project_monitor.php?id=' . (int) $sp['id'])) ?>" class="fw-600">
                            <?= e($sp['title']) ?>
                        </a>
                        <span class="badge <?= e(status_badge_class($sp['proposal_status'])) ?>">
                            Proposal: <?= e(labelize($sp['proposal_status'])) ?>
                        </span>
                    </div>
                    <div class="text-xs text-muted mt-1">
                        Lead: <?= e($sp['creator_name']) ?> • Team: <?= (int) $sp['member_count'] ?> • Tasks: <?= (int) $sp['done_tasks'] ?>/<?= (int) $sp['total_tasks'] ?>
                    </div>
                    <div class="mt-1">
                        <div class="flex-between text-xs text-muted mb-1">
                            <span>Progress</span>
                            <span><?= (int) $sp['progress_percent'] ?>%</span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill" style="width: <?= (int) $sp['progress_percent'] ?>%;"></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($recentNotifs): ?>
<div class="card mt-3">
    <div class="card-header">
        <h2 class="card-title">Recent Notifications</h2>
        <a href="<?= e(base_url('supervisor/notifications.php')) ?>" class="text-sm fw-600">View All</a>
    </div>
    <?php foreach ($recentNotifs as $n): ?>
        <div class="flex-between" style="padding: 0.65rem 0; border-bottom: 1px solid var(--border);">
            <div>
                <div class="fw-600 text-sm"><?= e($n['title']) ?></div>
                <div class="text-xs text-muted"><?= e($n['message']) ?></div>
            </div>
            <?php if (!$n['is_read']): ?><span class="badge badge-primary">New</span><?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php render_dashboard_end(); ?>
