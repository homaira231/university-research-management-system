<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('student');
$uid = (int) $user['id'];
$pdo = db();

$projectId = (int) ($_GET['id'] ?? $_POST['project_id'] ?? 0);
if ($projectId <= 0 || !can_access_project($projectId, $user)) {
    set_flash('error', 'Project not found or you are not a team member.');
    redirect('student/projects.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_progress') {
        $percent = max(0, min(100, (int) ($_POST['progress_percent'] ?? 0)));
        $note = trim($_POST['progress_note'] ?? '');
        $projStatus = $_POST['project_status'] ?? 'in_progress';
        if (!in_array($projStatus, ['open', 'in_progress', 'completed'], true)) {
            $projStatus = 'in_progress';
        }
        $stmt = $pdo->prepare('UPDATE projects SET progress_percent = ?, progress_note = ?, project_status = ? WHERE id = ?');
        $stmt->execute([$percent, $note, $projStatus, $projectId]);

        $supId = $pdo->prepare('SELECT supervisor_id, title FROM projects WHERE id = ?');
        $supId->execute([$projectId]);
        $pInfo = $supId->fetch();
        if ($pInfo && $pInfo['supervisor_id']) {
            notify_user(
                (int) $pInfo['supervisor_id'],
                'Project Progress Updated',
                $user['full_name'] . ' updated "' . $pInfo['title'] . '" progress to ' . $percent . '%.',
                'supervisor/project_monitor.php?id=' . $projectId
            );
        }
        set_flash('success', 'Project progress updated.');
    } elseif ($action === 'update_proposal') {
        $summary = trim($_POST['proposal_summary'] ?? '');
        $submitFlag = isset($_POST['submit_proposal']) ? 'submitted' : 'draft';
        $stmt = $pdo->prepare('UPDATE projects SET proposal_summary = ?, proposal_status = ? WHERE id = ?');
        $stmt->execute([$summary, $submitFlag, $projectId]);

        if ($submitFlag === 'submitted') {
            $supStmt = $pdo->prepare('SELECT supervisor_id, title FROM projects WHERE id = ?');
            $supStmt->execute([$projectId]);
            $pInfo = $supStmt->fetch();
            if ($pInfo && $pInfo['supervisor_id']) {
                notify_user(
                    (int) $pInfo['supervisor_id'],
                    'Proposal Submitted for Review',
                    'Proposal for "' . $pInfo['title'] . '" is ready for your review.',
                    'supervisor/proposals.php'
                );
            }
        }
        set_flash('success', $submitFlag === 'submitted' ? 'Proposal submitted for supervisor review.' : 'Proposal draft saved.');
    } elseif ($action === 'upload_document') {
        $docType = $_POST['doc_type'] ?? 'research_doc';
        if (!in_array($docType, ['proposal', 'research_doc'], true)) {
            $docType = 'research_doc';
        }
        $res = handle_document_upload($_FILES['document'] ?? [], $projectId, $uid, $docType, $_POST['doc_description'] ?? '');
        if ($res['ok']) {
            set_flash('success', 'Uploaded "' . $res['original_name'] . '" successfully.');
        } else {
            set_flash('error', $res['error']);
        }
    } elseif ($action === 'submit_final_report') {
        $summary = trim($_POST['final_report_summary'] ?? '');
        $uploadOk = true;
        if (!empty($_FILES['final_report_file']['name'])) {
            $res = handle_document_upload($_FILES['final_report_file'], $projectId, $uid, 'final_report', 'Final Research Report');
            if (!$res['ok']) {
                $uploadOk = false;
                set_flash('error', $res['error']);
            }
        }
        if ($uploadOk) {
            $stmt = $pdo->prepare('UPDATE projects SET final_report_summary = ?, final_report_status = "submitted" WHERE id = ?');
            $stmt->execute([$summary, $projectId]);

            $supStmt = $pdo->prepare('SELECT supervisor_id, title FROM projects WHERE id = ?');
            $supStmt->execute([$projectId]);
            $pInfo = $supStmt->fetch();
            if ($pInfo && $pInfo['supervisor_id']) {
                notify_user(
                    (int) $pInfo['supervisor_id'],
                    'Final Research Report Submitted',
                    'Final report submitted for "' . $pInfo['title'] . '".',
                    'supervisor/proposals.php'
                );
            }
            set_flash('success', 'Final research report submitted for supervisor evaluation.');
        }
    } elseif ($action === 'create_task') {
        $title = trim($_POST['task_title'] ?? '');
        $desc = trim($_POST['task_description'] ?? '');
        $assignedTo = (int) ($_POST['assigned_to'] ?? 0);
        $priority = in_array($_POST['priority'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['priority'] : 'medium';
        $dueDate = !empty($_POST['due_date']) ? $_POST['due_date'] : null;

        if ($title === '') {
            set_flash('error', 'Task title is required.');
        } else {
            $assigneeId = ($assignedTo > 0 && is_project_member($projectId, $assignedTo)) ? $assignedTo : null;
            $stmt = $pdo->prepare(
                'INSERT INTO tasks (project_id, assigned_to, created_by, title, description, priority, due_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$projectId, $assigneeId, $uid, $title, $desc, $priority, $dueDate]);
            if ($assigneeId && $assigneeId !== $uid) {
                notify_user($assigneeId, 'New Task Assigned', 'You were assigned task "' . $title . '".', 'student/project_view.php?id=' . $projectId);
            }
            set_flash('success', 'Task created and assigned.');
        }
    } elseif ($action === 'update_task_status') {
        $taskId = (int) ($_POST['task_id'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        if (in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            $stmt = $pdo->prepare('UPDATE tasks SET status = ? WHERE id = ? AND project_id = ?');
            $stmt->execute([$status, $taskId, $projectId]);
            set_flash('success', 'Task status updated.');
        }
    } elseif ($action === 'update_member_role') {
        $memberId = (int) ($_POST['member_id'] ?? 0);
        $roleName = trim($_POST['member_role'] ?? '');
        if ($memberId > 0 && $roleName !== '') {
            $stmt = $pdo->prepare('UPDATE project_members SET member_role = ? WHERE id = ? AND project_id = ?');
            $stmt->execute([$roleName, $memberId, $projectId]);
            set_flash('success', 'Team member role updated.');
        }
    }

    redirect('student/project_view.php?id=' . $projectId);
}

$projStmt = $pdo->prepare(
    'SELECT p.*, creator.full_name AS creator_name, sup.full_name AS supervisor_name, sup.email AS supervisor_email
     FROM projects p
     JOIN users creator ON creator.id = p.creator_id
     LEFT JOIN users sup ON sup.id = p.supervisor_id
     WHERE p.id = ? LIMIT 1'
);
$projStmt->execute([$projectId]);
$project = $projStmt->fetch();

$membersStmt = $pdo->prepare(
    'SELECT pm.id AS pm_id, pm.member_role, pm.joined_at, u.id AS user_id, u.full_name, u.email, u.department, sp.skills
     FROM project_members pm
     JOIN users u ON u.id = pm.student_id
     LEFT JOIN student_profiles sp ON sp.user_id = u.id
     WHERE pm.project_id = ?
     ORDER BY pm.joined_at ASC'
);
$membersStmt->execute([$projectId]);
$members = $membersStmt->fetchAll();

$tasksStmt = $pdo->prepare(
    'SELECT t.*, assignee.full_name AS assignee_name
     FROM tasks t
     LEFT JOIN users assignee ON assignee.id = t.assigned_to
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

$srStmt = $pdo->prepare(
    'SELECT sr.*, u.full_name AS supervisor_name
     FROM supervision_requests sr
     JOIN users u ON u.id = sr.supervisor_id
     WHERE sr.project_id = ?
     ORDER BY sr.created_at DESC LIMIT 1'
);
$srStmt->execute([$projectId]);
$latestSupReq = $srStmt->fetch();

render_dashboard_start($project['title'], 'projects', $user);
?>

<div class="card mb-3">
    <div class="flex-between mb-1">
        <div class="flex-wrap">
            <span class="badge badge-primary"><?= e($project['domain']) ?></span>
            <span class="badge <?= e(status_badge_class($project['project_status'])) ?>">Project: <?= e(labelize($project['project_status'])) ?></span>
            <span class="badge <?= e(status_badge_class($project['proposal_status'])) ?>">Proposal: <?= e(labelize($project['proposal_status'])) ?></span>
            <span class="badge <?= e(status_badge_class($project['final_report_status'])) ?>">Final Report: <?= e(labelize($project['final_report_status'])) ?></span>
        </div>
        <div class="flex-wrap">
            <a href="<?= e(base_url('student/team_finder.php?project_id=' . $projectId)) ?>" class="btn btn-accent btn-sm">AI Find Teammates</a>
            <?php if (!$project['supervisor_id']): ?>
                <a href="<?= e(base_url('student/supervisors.php?project_id=' . $projectId)) ?>" class="btn btn-primary btn-sm">Request Supervisor</a>
            <?php endif; ?>
        </div>
    </div>

    <h2 style="font-size: 1.35rem; margin-bottom: 0.45rem;"><?= e($project['title']) ?></h2>
    <p class="text-sm text-muted mb-2"><?= nl2br(e($project['abstract'])) ?></p>

    <div class="flex-between text-sm">
        <div>
            <strong>Assigned Supervisor:</strong>
            <?php if ($project['supervisor_name']): ?>
                <?= e($project['supervisor_name'] . ' (' . $project['supervisor_email'] . ')') ?>
                <span class="badge badge-success">Assigned</span>
            <?php elseif ($latestSupReq && $latestSupReq['status'] === 'pending'): ?>
                Pending approval from <?= e($latestSupReq['supervisor_name']) ?>
                <span class="badge badge-warning">Pending</span>
            <?php else: ?>
                Not assigned yet — <a href="<?= e(base_url('student/supervisors.php?project_id=' . $projectId)) ?>">Request a Supervisor</a>
            <?php endif; ?>
        </div>
        <div class="skill-tags">
            <?php foreach (parse_skill_tokens($project['required_skills']) as $sk): ?>
                <span class="skill-tag"><?= e($sk) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="grid-2 mb-3">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Progress Tracking</h3>
            <span class="fw-600 text-sm"><?= (int) $project['progress_percent'] ?>%</span>
        </div>
        <div class="progress-track mb-2">
            <div class="progress-fill" style="width: <?= (int) $project['progress_percent'] ?>%;"></div>
        </div>
        <form method="post" action="">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_progress">
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="progress_percent">Completion (%)</label>
                    <input class="form-control" id="progress_percent" name="progress_percent" type="number" min="0" max="100" value="<?= (int) $project['progress_percent'] ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="project_status">Project Stage</label>
                    <select class="form-control" id="project_status" name="project_status">
                        <option value="open" <?= $project['project_status'] === 'open' ? 'selected' : '' ?>>Open / Planning</option>
                        <option value="in_progress" <?= $project['project_status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="completed" <?= $project['project_status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                    </select>
                </div>
                <div class="form-group full">
                    <label class="form-label" for="progress_note">Latest Milestone Note</label>
                    <input class="form-control" id="progress_note" name="progress_note" value="<?= e($project['progress_note']) ?>" placeholder="e.g. Completed dataset preprocessing & baseline evaluation">
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Update Progress</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Team Members &amp; Roles</h3>
            <a href="<?= e(base_url('student/team_finder.php?project_id=' . $projectId)) ?>" class="text-xs fw-600">+ Invite Member</a>
        </div>
        <?php foreach ($members as $m): ?>
            <div class="flex-between" style="padding: 0.6rem 0; border-bottom: 1px solid var(--border);">
                <div>
                    <div class="fw-600 text-sm"><?= e($m['full_name']) ?></div>
                    <div class="text-xs text-muted"><?= e($m['department']) ?> • <?= e($m['email']) ?></div>
                </div>
                <form method="post" action="" class="flex-wrap">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_member_role">
                    <input type="hidden" name="member_id" value="<?= (int) $m['pm_id'] ?>">
                    <input class="form-control" name="member_role" value="<?= e($m['member_role']) ?>" style="width: 140px; padding: 0.35rem 0.55rem; font-size: 0.82rem;">
                    <button type="submit" class="btn btn-outline btn-sm">Save</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="grid-2 mb-3">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Task Management</h3>
            <span class="badge badge-neutral"><?= count($tasks) ?> Tasks</span>
        </div>

        <form method="post" action="" class="mb-2" style="padding-bottom: 1rem; border-bottom: 1px solid var(--border);">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_task">
            <div class="form-grid">
                <div class="form-group full">
                    <label class="form-label" for="task_title">New Task Title *</label>
                    <input class="form-control" id="task_title" name="task_title" required placeholder="e.g. Implement literature review matrix">
                </div>
                <div class="form-group">
                    <label class="form-label" for="assigned_to">Assign To</label>
                    <select class="form-control" id="assigned_to" name="assigned_to">
                        <option value="0">Unassigned</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?= (int) $m['user_id'] ?>"><?= e($m['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="priority">Priority &amp; Due Date</label>
                    <div class="flex-wrap">
                        <select class="form-control" id="priority" name="priority" style="flex: 1;">
                            <option value="low">Low</option>
                            <option value="medium" selected>Medium</option>
                            <option value="high">High</option>
                        </select>
                        <input class="form-control" name="due_date" type="date" style="flex: 1;">
                    </div>
                </div>
                <div class="form-group full">
                    <input class="form-control" name="task_description" placeholder="Optional task instructions...">
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Create &amp; Assign Task</button>
        </form>

        <?php if (!$tasks): ?>
            <div class="empty-state">No tasks created yet.</div>
        <?php else: ?>
            <?php foreach ($tasks as $t): ?>
                <div style="padding: 0.7rem 0; border-bottom: 1px solid var(--border);">
                    <div class="flex-between">
                        <span class="fw-600 text-sm"><?= e($t['title']) ?></span>
                        <span class="badge <?= e(status_badge_class($t['status'])) ?>"><?= e(labelize($t['status'])) ?></span>
                    </div>
                    <div class="text-xs text-muted mt-1">
                        Assignee: <?= e($t['assignee_name'] ?: 'Unassigned') ?> • Priority: <?= e(ucfirst($t['priority'])) ?> • Due: <?= e(format_date($t['due_date'])) ?>
                    </div>
                    <form method="post" action="" class="flex-wrap mt-1">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_task_status">
                        <input type="hidden" name="task_id" value="<?= (int) $t['id'] ?>">
                        <select name="status" class="form-control" style="width: auto; padding: 0.3rem 0.55rem; font-size: 0.8rem;">
                            <option value="pending" <?= $t['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="in_progress" <?= $t['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                            <option value="completed" <?= $t['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                        </select>
                        <button type="submit" class="btn btn-outline btn-sm">Update</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Proposal &amp; Document Management</h3>
        </div>

        <form method="post" action="" class="mb-2" style="padding-bottom: 1rem; border-bottom: 1px solid var(--border);">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_proposal">
            <div class="form-group">
                <label class="form-label" for="proposal_summary">Proposal Summary</label>
                <textarea class="form-control" id="proposal_summary" name="proposal_summary" placeholder="Describe your research proposal scope, methodology, and deliverables..."><?= e($project['proposal_summary'] ?? '') ?></textarea>
            </div>
            <?php if (!empty($project['proposal_review_note'])): ?>
                <div class="alert alert-warning text-sm">
                    <strong>Supervisor Review Note:</strong> <?= e($project['proposal_review_note']) ?>
                </div>
            <?php endif; ?>
            <div class="flex-wrap">
                <button type="submit" name="submit_proposal" value="1" class="btn btn-primary btn-sm">Submit Proposal for Review</button>
                <button type="submit" class="btn btn-outline btn-sm">Save Draft</button>
            </div>
        </form>

        <form method="post" action="" enctype="multipart/form-data" class="mb-2" style="padding-bottom: 1rem; border-bottom: 1px solid var(--border);">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_document">
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="doc_type">Document Type</label>
                    <select class="form-control" id="doc_type" name="doc_type">
                        <option value="proposal">Research Proposal</option>
                        <option value="research_doc">Research Document / Dataset / Slides</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="document">File (PDF, DOCX, PPTX, TXT, ZIP - max 10MB)</label>
                    <input class="form-control" id="document" name="document" type="file" required>
                </div>
                <div class="form-group full">
                    <input class="form-control" name="doc_description" placeholder="Short description (e.g. Proposal v2, Literature Matrix)">
                </div>
            </div>
            <button type="submit" class="btn btn-accent btn-sm">Upload Document</button>
        </form>

        <?php if (!$documents): ?>
            <div class="empty-state">No documents uploaded yet.</div>
        <?php else: ?>
            <?php foreach ($documents as $doc): ?>
                <div class="flex-between" style="padding: 0.6rem 0; border-bottom: 1px solid var(--border);">
                    <div>
                        <div class="fw-600 text-sm"><?= e($doc['original_name']) ?></div>
                        <div class="text-xs text-muted">
                            <?= e(labelize($doc['doc_type'])) ?> • <?= e(format_bytes((int) $doc['file_size'])) ?> • by <?= e($doc['uploader_name']) ?>
                        </div>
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
            <h3 class="card-title">Final Research Report Submission</h3>
            <span class="badge <?= e(status_badge_class($project['final_report_status'])) ?>"><?= e(labelize($project['final_report_status'])) ?></span>
        </div>
        <?php if (!empty($project['final_report_note'])): ?>
            <div class="alert alert-warning text-sm">
                <strong>Supervisor Final Report Review:</strong> <?= e($project['final_report_note']) ?>
            </div>
        <?php endif; ?>
        <form method="post" action="" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="submit_final_report">
            <div class="form-group">
                <label class="form-label" for="final_report_summary">Final Report Executive Summary *</label>
                <textarea class="form-control" id="final_report_summary" name="final_report_summary" required placeholder="Summarize final findings, conclusions, and contributions..."><?= e($project['final_report_summary'] ?? '') ?></textarea>
            </div>
            <div class="form-group">
                <label class="form-label" for="final_report_file">Attach Final Report File (PDF/DOCX)</label>
                <input class="form-control" id="final_report_file" name="final_report_file" type="file">
            </div>
            <button type="submit" class="btn btn-success">Submit Final Report</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Supervisor Feedback</h3>
            <span class="badge badge-neutral"><?= count($feedbacks) ?> Entries</span>
        </div>
        <?php if (!$feedbacks): ?>
            <div class="empty-state">No supervisor feedback recorded yet.</div>
        <?php else: ?>
            <?php foreach ($feedbacks as $fb): ?>
                <div style="padding: 0.75rem 0; border-bottom: 1px solid var(--border);">
                    <div class="flex-between mb-1">
                        <span class="fw-600 text-sm"><?= e($fb['supervisor_name']) ?></span>
                        <span class="badge badge-primary"><?= e(labelize($fb['category'])) ?></span>
                    </div>
                    <p class="text-sm mb-1"><?= nl2br(e($fb['comment'])) ?></p>
                    <div class="text-xs text-muted"><?= e(format_date($fb['created_at'], 'M d, Y h:i A')) ?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php render_dashboard_end(); ?>
