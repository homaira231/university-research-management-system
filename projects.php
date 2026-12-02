<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('student');
$uid = (int) $user['id'];
$pdo = db();

// Handle Create Project
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_project') {
    verify_csrf();
    $title = trim($_POST['title'] ?? '');
    $domain = trim($_POST['domain'] ?? '');
    $requiredSkills = trim($_POST['required_skills'] ?? '');
    $abstract = trim($_POST['abstract'] ?? '');
    $proposalSummary = trim($_POST['proposal_summary'] ?? '');
    $submitMode = ($_POST['submit_mode'] ?? 'draft') === 'submitted' ? 'submitted' : 'draft';
    $preferredSupervisorId = (int) ($_POST['preferred_supervisor_id'] ?? 0);
    $supervisorNote = trim($_POST['supervisor_note'] ?? '');

    if ($title === '' || $domain === '' || $requiredSkills === '' || $abstract === '') {
        set_flash('error', 'Title, Domain, Required Skills, and Abstract are required.');
    } else {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO projects (creator_id, title, domain, abstract, required_skills, proposal_summary, proposal_status, project_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, "open")'
            );
            $stmt->execute([$uid, $title, $domain, $abstract, $requiredSkills, $proposalSummary, $submitMode]);
            $projectId = (int) $pdo->lastInsertId();

            $pm = $pdo->prepare('INSERT INTO project_members (project_id, student_id, member_role) VALUES (?, ?, "Team Lead")');
            $pm->execute([$projectId, $uid]);

            $supMsg = '';
            if ($preferredSupervisorId > 0) {
                $supChk = $pdo->prepare('SELECT id, full_name FROM users WHERE id = ? AND role = "supervisor" LIMIT 1');
                $supChk->execute([$preferredSupervisorId]);
                $supRow = $supChk->fetch();
                if ($supRow) {
                    $srIns = $pdo->prepare('INSERT INTO supervision_requests (project_id, student_id, supervisor_id, message) VALUES (?, ?, ?, ?)');
                    $srIns->execute([$projectId, $uid, $preferredSupervisorId, $supervisorNote]);
                    notify_user(
                        $preferredSupervisorId,
                        'New Supervisor Request',
                        $user['full_name'] . ' requested supervision for "' . $title . '".',
                        'supervisor/requests.php'
                    );
                    $supMsg = ' Supervisor request sent to ' . $supRow['full_name'] . '.';
                }
            }

            $pdo->commit();
            set_flash('success', 'Research project created!' . ($supMsg ?: ' You can now invite teammates or request a supervisor.'));
            redirect('student/project_view.php?id=' . $projectId);
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', 'Could not create project. Please try again.');
        }
    }
}

// Search & Filter All Projects
$search = trim($_GET['q'] ?? '');
$domainFilter = trim($_GET['domain'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(p.title LIKE ? OR p.abstract LIKE ? OR p.required_skills LIKE ? OR p.domain LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($domainFilter !== '') {
    $where[] = 'p.domain = ?';
    $params[] = $domainFilter;
}
if (in_array($statusFilter, ['open', 'in_progress', 'completed'], true)) {
    $where[] = 'p.project_status = ?';
    $params[] = $statusFilter;
}

$sql = 'SELECT p.*, creator.full_name AS creator_name, sup.full_name AS supervisor_name,
               (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id) AS member_count,
               (SELECT 1 FROM project_members pm2 WHERE pm2.project_id = p.id AND pm2.student_id = ?) AS is_member
        FROM projects p
        JOIN users creator ON creator.id = p.creator_id
        LEFT JOIN users sup ON sup.id = p.supervisor_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY p.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute(array_merge([$uid], $params));
$allProjects = $stmt->fetchAll();

$domains = $pdo->query('SELECT DISTINCT domain FROM projects ORDER BY domain ASC')->fetchAll(PDO::FETCH_COLUMN);

$availSupervisors = $pdo->query(
    'SELECT u.id, u.full_name, u.department, sp.designation, sp.expertise_areas
     FROM users u
     LEFT JOIN supervisor_profiles sp ON sp.user_id = u.id
     WHERE u.role = "supervisor" AND COALESCE(sp.is_accepting, 1) = 1
     ORDER BY u.full_name ASC'
)->fetchAll();

render_dashboard_start('Research Projects', 'projects', $user);
?>

<div class="card mb-3" id="create-project">
    <div class="card-header">
        <h2 class="card-title">Create &amp; Submit New Research Project</h2>
        <span class="badge badge-primary">Team Lead Workspace</span>
    </div>
    <form method="post" action="">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_project">
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="title">Project Title *</label>
                <input class="form-control" id="title" name="title" required placeholder="e.g. Early Disease Detection Using Deep Learning">
            </div>
            <div class="form-group">
                <label class="form-label" for="domain">Research Domain *</label>
                <input class="form-control" id="domain" name="domain" required placeholder="e.g. Artificial Intelligence, Cybersecurity, IoT">
            </div>
            <div class="form-group full">
                <label class="form-label" for="required_skills">Required Team Skills * (comma-separated, used for AI Matching)</label>
                <input class="form-control" id="required_skills" name="required_skills" required placeholder="Python, PyTorch, Data Visualization, REST API, Technical Writing">
            </div>
            <div class="form-group full">
                <label class="form-label" for="abstract">Project Abstract &amp; Objectives *</label>
                <textarea class="form-control" id="abstract" name="abstract" required placeholder="Describe the problem statement, methodology, and expected outcomes..."></textarea>
            </div>
            <div class="form-group full">
                <label class="form-label" for="proposal_summary">Initial Proposal Notes (optional)</label>
                <textarea class="form-control" id="proposal_summary" name="proposal_summary" placeholder="Timeline, dataset/resources, or scope summary for supervisor review..."></textarea>
            </div>
            <div class="form-group">
                <label class="form-label" for="preferred_supervisor_id">Request Supervisor (optional)</label>
                <select class="form-control" id="preferred_supervisor_id" name="preferred_supervisor_id">
                    <option value="0">— Select later from Supervisors page —</option>
                    <?php foreach ($availSupervisors as $as): ?>
                        <option value="<?= (int) $as['id'] ?>">
                            <?= e($as['full_name']) ?> (<?= e($as['department']) ?><?= !empty($as['expertise_areas']) ? ' • ' . e($as['expertise_areas']) : '' ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="supervisor_note">Note to Supervisor (optional)</label>
                <input class="form-control" id="supervisor_note" name="supervisor_note" placeholder="Why you are requesting this supervisor...">
            </div>
        </div>
        <div class="flex-wrap">
            <button type="submit" name="submit_mode" value="submitted" class="btn btn-primary">Create &amp; Submit Proposal</button>
            <button type="submit" name="submit_mode" value="draft" class="btn btn-outline">Save as Draft</button>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Browse &amp; Search Research Projects</h2>
        <span class="text-sm text-muted"><?= count($allProjects) ?> project(s) found</span>
    </div>

    <form method="get" action="" class="form-grid mb-2" style="grid-template-columns: 2fr 1fr 1fr auto; align-items: end;">
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="q">Search Keywords</label>
            <input class="form-control" id="q" name="q" value="<?= e($search) ?>" placeholder="Search title, skills, abstract...">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="domainFilter">Domain</label>
            <select class="form-control" id="domainFilter" name="domain">
                <option value="">All Domains</option>
                <?php foreach ($domains as $d): ?>
                    <option value="<?= e($d) ?>" <?= $domainFilter === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="statusFilter">Status</label>
            <select class="form-control" id="statusFilter" name="status">
                <option value="">All Statuses</option>
                <option value="open" <?= $statusFilter === 'open' ? 'selected' : '' ?>>Open</option>
                <option value="in_progress" <?= $statusFilter === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
            </select>
        </div>
        <div class="flex-wrap">
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="<?= e(base_url('student/projects.php')) ?>" class="btn btn-outline">Reset</a>
        </div>
    </form>

    <?php if (!$allProjects): ?>
        <div class="empty-state">No research projects match your search criteria.</div>
    <?php else: ?>
        <div class="grid-3">
            <?php foreach ($allProjects as $p): ?>
                <div class="card" style="box-shadow: none; background: var(--surface-muted);">
                    <div class="flex-between mb-1">
                        <span class="badge badge-primary"><?= e($p['domain']) ?></span>
                        <span class="badge <?= e(status_badge_class($p['project_status'])) ?>"><?= e(labelize($p['project_status'])) ?></span>
                    </div>
                    <h3 style="font-size: 1rem; margin-bottom: 0.4rem;"><?= e($p['title']) ?></h3>
                    <p class="text-xs text-muted mb-1">
                        Lead: <?= e($p['creator_name']) ?> • Team: <?= (int) $p['member_count'] ?> member(s)
                        <br>Supervisor: <?= e($p['supervisor_name'] ?: 'Unassigned') ?>
                    </p>
                    <p class="text-sm text-muted" style="margin-bottom: 0.75rem;">
                        <?= e(mb_strimwidth($p['abstract'], 0, 130, '...')) ?>
                    </p>
                    <div class="skill-tags mb-2">
                        <?php foreach (array_slice(parse_skill_tokens($p['required_skills']), 0, 5) as $sk): ?>
                            <span class="skill-tag"><?= e($sk) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($p['is_member']): ?>
                        <a href="<?= e(base_url('student/project_view.php?id=' . (int) $p['id'])) ?>" class="btn btn-primary btn-sm btn-block">Open Project Workspace</a>
                    <?php else: ?>
                        <span class="text-xs text-muted">Progress: <?= (int) $p['progress_percent'] ?>% • Proposal: <?= e(labelize($p['proposal_status'])) ?></span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php render_dashboard_end(); ?>
