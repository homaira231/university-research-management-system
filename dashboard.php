<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('student');
$uid = (int) $user['id'];
$pdo = db();

// Handle inline collaboration invite acceptance/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['collab_action'], $_POST['request_id'])) {
    verify_csrf();
    $reqId = (int) $_POST['request_id'];
    $action = $_POST['collab_action'] === 'accept' ? 'accepted' : 'rejected';

    $stmt = $pdo->prepare(
        'SELECT cr.*, p.title AS project_title FROM collaboration_requests cr
         JOIN projects p ON p.id = cr.project_id
         WHERE cr.id = ? AND cr.receiver_id = ? AND cr.status = "pending" LIMIT 1'
    );
    $stmt->execute([$reqId, $uid]);
    $req = $stmt->fetch();

    if ($req) {
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare('UPDATE collaboration_requests SET status = ?, responded_at = NOW() WHERE id = ?');
            $upd->execute([$action, $reqId]);

            if ($action === 'accepted') {
                $ins = $pdo->prepare('INSERT IGNORE INTO project_members (project_id, student_id, member_role) VALUES (?, ?, ?)');
                $ins->execute([(int) $req['project_id'], $uid, $req['proposed_role'] ?: 'Researcher']);
            }
            $pdo->commit();

            notify_user(
                (int) $req['sender_id'],
                'Collaboration Request ' . ucfirst($action),
                $user['full_name'] . ' ' . $action . ' your invitation to join "' . $req['project_title'] . '".',
                'student/project_view.php?id=' . (int) $req['project_id']
            );
            set_flash('success', 'Collaboration request ' . $action . '.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', 'Could not process collaboration request.');
        }
    }
    redirect('student/dashboard.php');
}

// My projects (creator or team member)
$projStmt = $pdo->prepare(
    'SELECT DISTINCT p.*, sup.full_name AS supervisor_name, pm.member_role
     FROM projects p
     JOIN project_members pm ON pm.project_id = p.id
     LEFT JOIN users sup ON sup.id = p.supervisor_id
     WHERE pm.student_id = ?
     ORDER BY p.updated_at DESC'
);
$projStmt->execute([$uid]);
$myProjects = $projStmt->fetchAll();

// Tasks assigned to student
$taskStmt = $pdo->prepare(
    'SELECT t.*, p.title AS project_title
     FROM tasks t
     JOIN projects p ON p.id = t.project_id
     WHERE t.assigned_to = ? AND t.status != "completed"
     ORDER BY (t.due_date IS NULL), t.due_date ASC
     LIMIT 6'
);
$taskStmt->execute([$uid]);
$pendingTasks = $taskStmt->fetchAll();

// Pending collaboration invites
$inviteStmt = $pdo->prepare(
    'SELECT cr.*, p.title AS project_title, p.domain, u.full_name AS sender_name
     FROM collaboration_requests cr
     JOIN projects p ON p.id = cr.project_id
     JOIN users u ON u.id = cr.sender_id
     WHERE cr.receiver_id = ? AND cr.status = "pending"
     ORDER BY cr.created_at DESC'
);
$inviteStmt->execute([$uid]);
$pendingInvites = $inviteStmt->fetchAll();

// Recent notifications
$notifStmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5');
$notifStmt->execute([$uid]);
$recentNotifs = $notifStmt->fetchAll();

$unreadCount = unread_notifications_count($uid);

render_dashboard_start('Student Dashboard', 'dashboard', $user);
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">My Projects</div>
        <div class="stat-value"><?= count($myProjects) ?></div>
        <div class="stat-hint">Active collaborations &amp; leads</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Open Tasks</div>
        <div class="stat-value"><?= count($pendingTasks) ?></div>
        <div class="stat-hint">Assigned to you</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Team Invites</div>
        <div class="stat-value"><?= count($pendingInvites) ?></div>
        <div class="stat-hint">Awaiting your response</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Unread Alerts</div>
        <div class="stat-value"><?= $unreadCount ?></div>
        <div class="stat-hint">Approvals &amp; feedback</div>
    </div>
</div>

<div class="card mb-3">
    <div class="flex-between">
        <div>
            <h2 class="card-title">Quick Actions</h2>
            <p class="text-sm text-muted mb-0">Start a project, discover AI-matched teammates, or request a supervisor.</p>
        </div>
        <div class="flex-wrap">
            <a href="<?= e(base_url('student/projects.php#create-project')) ?>" class="btn btn-primary btn-sm">+ New Research Project</a>
            <a href="<?= e(base_url('student/team_finder.php')) ?>" class="btn btn-accent btn-sm">AI Team Finder</a>
            <a href="<?= e(base_url('student/supervisors.php')) ?>" class="btn btn-outline btn-sm">Find Supervisor</a>
            <a href="<?= e(base_url('student/profile.php')) ?>" class="btn btn-outline btn-sm">Update Skills</a>
        </div>
    </div>
</div>

<?php if ($pendingInvites): ?>
<div class="card mb-3">
    <div class="card-header">
        <h2 class="card-title">Incoming Collaboration Invitations</h2>
        <span class="badge badge-warning"><?= count($pendingInvites) ?> Pending</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Project</th>
                    <th>Invited By</th>
                    <th>Proposed Role</th>
                    <th>Message</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pendingInvites as $inv): ?>
                <tr>
                    <td>
                        <div class="fw-600"><?= e($inv['project_title']) ?></div>
                        <div class="text-xs text-muted"><?= e($inv['domain']) ?></div>
                    </td>
                    <td><?= e($inv['sender_name']) ?></td>
                    <td><span class="badge badge-primary"><?= e($inv['proposed_role']) ?></span></td>
                    <td class="text-sm"><?= e($inv['message'] ?: '—') ?></td>
                    <td>
                        <div class="flex-wrap">
                            <form method="post" action="">
                                <?= csrf_field() ?>
                                <input type="hidden" name="request_id" value="<?= (int) $inv['id'] ?>">
                                <button type="submit" name="collab_action" value="accept" class="btn btn-success btn-sm">Accept</button>
                                <button type="submit" name="collab_action" value="reject" class="btn btn-outline btn-sm">Decline</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">My Research Projects</h2>
            <a href="<?= e(base_url('student/projects.php')) ?>" class="text-sm fw-600">Manage All</a>
        </div>
        <?php if (!$myProjects): ?>
            <div class="empty-state">
                <p>You haven't joined or created a research project yet.</p>
                <a href="<?= e(base_url('student/projects.php#create-project')) ?>" class="btn btn-primary btn-sm">Create Your First Project</a>
            </div>
        <?php else: ?>
            <?php foreach ($myProjects as $proj): ?>
                <div style="padding: 0.9rem 0; border-bottom: 1px solid var(--border);">
                    <div class="flex-between">
                        <a href="<?= e(base_url('student/project_view.php?id=' . (int) $proj['id'])) ?>" class="fw-600">
                            <?= e($proj['title']) ?>
                        </a>
                        <span class="badge <?= e(status_badge_class($proj['proposal_status'])) ?>">
                            Proposal: <?= e(labelize($proj['proposal_status'])) ?>
                        </span>
                    </div>
                    <div class="text-xs text-muted mt-1">
                        Role: <?= e($proj['member_role']) ?> • Domain: <?= e($proj['domain']) ?>
                        • Supervisor: <?= e($proj['supervisor_name'] ?: 'Not Assigned') ?>
                    </div>
                    <div class="mt-1">
                        <div class="flex-between text-xs text-muted mb-1">
                            <span>Progress</span>
                            <span><?= (int) $proj['progress_percent'] ?>%</span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill" style="width: <?= (int) $proj['progress_percent'] ?>%;"></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="flex" style="flex-direction: column; gap: 1.25rem;">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">My Pending Tasks</h2>
            </div>
            <?php if (!$pendingTasks): ?>
                <div class="empty-state">No pending tasks assigned to you.</div>
            <?php else: ?>
                <?php foreach ($pendingTasks as $task): ?>
                    <div class="flex-between" style="padding: 0.65rem 0; border-bottom: 1px solid var(--border);">
                        <div>
                            <a href="<?= e(base_url('student/project_view.php?id=' . (int) $task['project_id'])) ?>" class="fw-600 text-sm">
                                <?= e($task['title']) ?>
                            </a>
                            <div class="text-xs text-muted"><?= e($task['project_title']) ?> • Due: <?= e(format_date($task['due_date'])) ?></div>
                        </div>
                        <span class="badge <?= e(status_badge_class($task['status'])) ?>"><?= e(labelize($task['status'])) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Recent Notifications</h2>
                <a href="<?= e(base_url('student/notifications.php')) ?>" class="text-sm fw-600">View All</a>
            </div>
            <?php if (!$recentNotifs): ?>
                <div class="empty-state">No notifications yet.</div>
            <?php else: ?>
                <?php foreach ($recentNotifs as $n): ?>
                    <div style="padding: 0.6rem 0; border-bottom: 1px solid var(--border);">
                        <div class="flex-between">
                            <span class="fw-600 text-sm"><?= e($n['title']) ?></span>
                            <?php if (!$n['is_read']): ?><span class="badge badge-primary">New</span><?php endif; ?>
                        </div>
                        <div class="text-xs text-muted"><?= e($n['message']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php render_dashboard_end(); ?>
