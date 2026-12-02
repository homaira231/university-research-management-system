<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('student');
$uid = (int) $user['id'];
$pdo = db();

// Handle Send Supervisor Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_request') {
    verify_csrf();
    $projectId = (int) ($_POST['project_id'] ?? 0);
    $supervisorId = (int) ($_POST['supervisor_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');

    if ($projectId <= 0 || $supervisorId <= 0 || !is_project_member($projectId, $uid)) {
        set_flash('error', 'Please select a valid project you belong to.');
    } else {
        $supChk = $pdo->prepare('SELECT id, full_name FROM users WHERE id = ? AND role = "supervisor" LIMIT 1');
        $supChk->execute([$supervisorId]);
        $sup = $supChk->fetch();

        $projChk = $pdo->prepare('SELECT id, title, supervisor_id FROM projects WHERE id = ? LIMIT 1');
        $projChk->execute([$projectId]);
        $proj = $projChk->fetch();

        if (!$sup || !$proj) {
            set_flash('error', 'Invalid supervisor or project.');
        } elseif (!empty($proj['supervisor_id'])) {
            set_flash('error', 'This project already has an assigned supervisor.');
        } else {
            $dup = $pdo->prepare('SELECT id FROM supervision_requests WHERE project_id = ? AND supervisor_id = ? AND status = "pending" LIMIT 1');
            $dup->execute([$projectId, $supervisorId]);
            if ($dup->fetch()) {
                set_flash('warning', 'A pending supervisor request to this supervisor already exists for this project.');
            } else {
                $ins = $pdo->prepare('INSERT INTO supervision_requests (project_id, student_id, supervisor_id, message) VALUES (?, ?, ?, ?)');
                $ins->execute([$projectId, $uid, $supervisorId, $message]);

                notify_user(
                    $supervisorId,
                    'New Supervisor Request',
                    $user['full_name'] . ' requested supervision for "' . $proj['title'] . '".',
                    'supervisor/requests.php'
                );
                set_flash('success', 'Supervisor request sent to ' . $sup['full_name'] . '.');
            }
        }
    }
    redirect('student/supervisors.php');
}

$myOpenProjectsStmt = $pdo->prepare(
    'SELECT p.id, p.title, p.domain
     FROM projects p
     JOIN project_members pm ON pm.project_id = p.id
     WHERE pm.student_id = ? AND p.supervisor_id IS NULL
     ORDER BY p.created_at DESC'
);
$myOpenProjectsStmt->execute([$uid]);
$openProjects = $myOpenProjectsStmt->fetchAll();

$search = trim($_GET['q'] ?? '');
$supSql = 'SELECT u.id, u.full_name, u.email, u.department,
                  sp.designation, sp.expertise_areas, sp.bio, sp.office_room, sp.max_projects, sp.is_accepting,
                  (SELECT COUNT(*) FROM projects p WHERE p.supervisor_id = u.id AND p.project_status != "completed") AS active_projects
           FROM users u
           LEFT JOIN supervisor_profiles sp ON sp.user_id = u.id
           WHERE u.role = "supervisor"';
$supParams = [];
if ($search !== '') {
    $supSql .= ' AND (u.full_name LIKE ? OR u.department LIKE ? OR sp.expertise_areas LIKE ?)';
    $like = '%' . $search . '%';
    $supParams = [$like, $like, $like];
}
$supSql .= ' ORDER BY sp.is_accepting DESC, u.full_name ASC';
$supStmt = $pdo->prepare($supSql);
$supStmt->execute($supParams);
$supervisors = $supStmt->fetchAll();

$reqStmt = $pdo->prepare(
    'SELECT sr.*, p.title AS project_title, u.full_name AS supervisor_name
     FROM supervision_requests sr
     JOIN projects p ON p.id = sr.project_id
     JOIN users u ON u.id = sr.supervisor_id
     WHERE sr.student_id = ?
     ORDER BY sr.created_at DESC'
);
$reqStmt->execute([$uid]);
$sentRequests = $reqStmt->fetchAll();

$preselectedProject = (int) ($_GET['project_id'] ?? 0);

render_dashboard_start('Find & Request Supervisor', 'supervisors', $user);
?>

<div class="card mb-3">
    <div class="flex-between">
        <div>
            <h2 class="card-title">Available Faculty Supervisors</h2>
            <p class="text-sm text-muted mb-0">Filter by expertise area or department and send a supervisor request for your project.</p>
        </div>
        <form method="get" action="" class="flex-wrap">
            <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search name, dept, expertise..." style="width: 240px;">
            <button type="submit" class="btn btn-primary btn-sm">Search</button>
        </form>
    </div>
</div>

<?php if (!$openProjects): ?>
<div class="alert alert-warning flex-between">
    <span>You don't have an unassigned research project yet. Create a project first, then send a request to your preferred supervisor.</span>
    <a href="<?= e(base_url('student/projects.php#create-project')) ?>" class="btn btn-primary btn-sm">+ Create Research Project</a>
</div>
<?php endif; ?>

<?php if (!$supervisors): ?>
    <div class="empty-state mb-3">No supervisors found matching your search.</div>
<?php else: ?>
    <div class="grid-3 mb-3">
        <?php foreach ($supervisors as $sup): ?>
            <?php
                $active = (int) $sup['active_projects'];
                $max = max(1, (int) ($sup['max_projects'] ?? 5));
                $accepting = ((int) ($sup['is_accepting'] ?? 1) === 1) && ($active < $max);
            ?>
            <div class="card">
                <div class="flex-between mb-1">
                    <span class="badge <?= $accepting ? 'badge-success' : 'badge-neutral' ?>">
                        <?= $accepting ? 'Accepting Requests' : 'At Capacity / Paused' ?>
                    </span>
                    <span class="text-xs text-muted"><?= $active ?> / <?= $max ?> projects</span>
                </div>
                <h3 style="font-size: 1.05rem; margin-bottom: 0.2rem;"><?= e($sup['full_name']) ?></h3>
                <div class="text-xs text-muted mb-1">
                    <?= e($sup['designation'] ?: 'Faculty') ?> • <?= e($sup['department']) ?>
                    <?php if (!empty($sup['office_room'])): ?> • <?= e($sup['office_room']) ?><?php endif; ?>
                </div>
                <?php if (!empty($sup['expertise_areas'])): ?>
                    <div class="skill-tags mb-1">
                        <?php foreach (parse_skill_tokens($sup['expertise_areas']) as $area): ?>
                            <span class="skill-tag"><?= e($area) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <p class="text-xs text-muted mb-2"><?= e($sup['bio'] ?: 'No bio provided.') ?></p>

                <?php if ($openProjects && $accepting): ?>
                    <form method="post" action="">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="send_request">
                        <input type="hidden" name="supervisor_id" value="<?= (int) $sup['id'] ?>">
                        <div class="form-group" style="margin-bottom: 0.5rem;">
                            <select name="project_id" class="form-control" required style="font-size: 0.84rem; padding: 0.45rem;">
                                <?php foreach ($openProjects as $op): ?>
                                    <option value="<?= (int) $op['id'] ?>" <?= $preselectedProject === (int) $op['id'] ? 'selected' : '' ?>>
                                        <?= e($op['title']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group" style="margin-bottom: 0.6rem;">
                            <input class="form-control" name="message" placeholder="Brief note to supervisor..." style="font-size: 0.84rem; padding: 0.45rem;">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block">Send Supervisor Request</button>
                    </form>
                <?php elseif (!$openProjects): ?>
                    <div class="text-xs text-muted">Create an unassigned project first to send a request.</div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">My Sent Supervisor Requests</h2>
    </div>
    <?php if (!$sentRequests): ?>
        <div class="empty-state">You have not sent any supervisor requests yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Project</th>
                        <th>Supervisor</th>
                        <th>Status</th>
                        <th>Supervisor Note</th>
                        <th>Sent On</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sentRequests as $sr): ?>
                        <tr>
                            <td class="fw-600"><?= e($sr['project_title']) ?></td>
                            <td><?= e($sr['supervisor_name']) ?></td>
                            <td><span class="badge <?= e(status_badge_class($sr['status'])) ?>"><?= e(labelize($sr['status'])) ?></span></td>
                            <td class="text-sm text-muted"><?= e($sr['response_note'] ?: '—') ?></td>
                            <td class="text-xs text-muted"><?= e(format_date($sr['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php render_dashboard_end(); ?>
