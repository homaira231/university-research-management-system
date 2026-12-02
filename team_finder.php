<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('student');
$uid = (int) $user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verify_csrf();
    $action = $_POST['action'];

    if ($action === 'invite_student') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $receiverId = (int) ($_POST['receiver_id'] ?? 0);
        $proposedRole = trim($_POST['proposed_role'] ?? 'Researcher') ?: 'Researcher';
        $message = trim($_POST['message'] ?? '');

        if ($projectId <= 0 || $receiverId <= 0 || $receiverId === $uid || !is_project_member($projectId, $uid)) {
            set_flash('error', 'Invalid invitation details.');
        } elseif (is_project_member($projectId, $receiverId)) {
            set_flash('warning', 'This student is already a member of the project.');
        } else {
            $dup = $pdo->prepare('SELECT id FROM collaboration_requests WHERE project_id = ? AND receiver_id = ? AND status = "pending" LIMIT 1');
            $dup->execute([$projectId, $receiverId]);
            if ($dup->fetch()) {
                set_flash('warning', 'An invitation is already pending for this student.');
            } else {
                $pStmt = $pdo->prepare('SELECT title FROM projects WHERE id = ? LIMIT 1');
                $pStmt->execute([$projectId]);
                $projTitle = (string) $pStmt->fetchColumn();

                $ins = $pdo->prepare('INSERT INTO collaboration_requests (project_id, sender_id, receiver_id, proposed_role, message) VALUES (?, ?, ?, ?, ?)');
                $ins->execute([$projectId, $uid, $receiverId, $proposedRole, $message]);

                notify_user(
                    $receiverId,
                    'Team Collaboration Invitation',
                    $user['full_name'] . ' invited you to join "' . $projTitle . '" as ' . $proposedRole . '.',
                    'student/team_finder.php'
                );
                set_flash('success', 'Collaboration invitation sent!');
            }
        }
        redirect('student/team_finder.php?project_id=' . $projectId);
    } elseif ($action === 'respond_invite') {
        $reqId = (int) ($_POST['request_id'] ?? 0);
        $decision = ($_POST['decision'] ?? '') === 'accept' ? 'accepted' : 'rejected';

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
                $pdo->prepare('UPDATE collaboration_requests SET status = ?, responded_at = NOW() WHERE id = ?')->execute([$decision, $reqId]);
                if ($decision === 'accepted') {
                    $pdo->prepare('INSERT IGNORE INTO project_members (project_id, student_id, member_role) VALUES (?, ?, ?)')
                        ->execute([(int) $req['project_id'], $uid, $req['proposed_role'] ?: 'Researcher']);
                }
                $pdo->commit();
                notify_user(
                    (int) $req['sender_id'],
                    'Invitation ' . ucfirst($decision),
                    $user['full_name'] . ' ' . $decision . ' your invitation for "' . $req['project_title'] . '".',
                    'student/project_view.php?id=' . (int) $req['project_id']
                );
                set_flash('success', 'Invitation ' . $decision . '.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                set_flash('error', 'Failed to update invitation.');
            }
        }
        redirect('student/team_finder.php');
    }
}

$myProjStmt = $pdo->prepare(
    'SELECT p.* FROM projects p
     JOIN project_members pm ON pm.project_id = p.id
     WHERE pm.student_id = ?
     ORDER BY p.created_at DESC'
);
$myProjStmt->execute([$uid]);
$myProjects = $myProjStmt->fetchAll();

$selectedProjectId = (int) ($_GET['project_id'] ?? ($myProjects[0]['id'] ?? 0));
$selectedProject = null;
foreach ($myProjects as $mp) {
    if ((int) $mp['id'] === $selectedProjectId) {
        $selectedProject = $mp;
        break;
    }
}

$recommendations = $selectedProject ? compute_ai_team_recommendations($selectedProjectId, 12) : [];

$inStmt = $pdo->prepare(
    'SELECT cr.*, p.title AS project_title, p.domain, u.full_name AS sender_name
     FROM collaboration_requests cr
     JOIN projects p ON p.id = cr.project_id
     JOIN users u ON u.id = cr.sender_id
     WHERE cr.receiver_id = ?
     ORDER BY FIELD(cr.status, "pending", "accepted", "rejected"), cr.created_at DESC'
);
$inStmt->execute([$uid]);
$incomingInvites = $inStmt->fetchAll();

render_dashboard_start('AI Team Finder & Collaboration', 'team_finder', $user);
?>

<div class="card mb-3">
    <div class="flex-between">
        <div>
            <h2 class="card-title">AI-Based Team Member Recommendation</h2>
            <p class="text-sm text-muted mb-0">Ranks students by skill overlap, research domain relevance, and availability.</p>
        </div>
        <?php if ($myProjects): ?>
            <form method="get" action="" class="flex-wrap">
                <label class="text-sm fw-600" for="project_id">Project:</label>
                <select class="form-control" id="project_id" name="project_id" style="width: 260px;">
                    <?php foreach ($myProjects as $mp): ?>
                        <option value="<?= (int) $mp['id'] ?>" <?= (int) $mp['id'] === $selectedProjectId ? 'selected' : '' ?>>
                            <?= e($mp['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Analyze Match</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if (!$myProjects): ?>
    <div class="card mb-3">
        <div class="empty-state">
            <p>Create a research project first so the AI matcher can compare project requirements against student skills.</p>
            <a href="<?= e(base_url('student/projects.php#create-project')) ?>" class="btn btn-primary btn-sm">Create Research Project</a>
        </div>
    </div>
<?php elseif (!$recommendations): ?>
    <div class="card mb-3">
        <div class="empty-state">No other student candidates found yet. Ask peers to register and fill out their skills profile!</div>
    </div>
<?php else: ?>
    <div class="grid-3 mb-3">
        <?php foreach ($recommendations as $cand): ?>
            <div class="card">
                <div class="flex-between mb-1">
                    <span class="match-score-pill"><?= (int) $cand['match_score'] ?>% AI Match</span>
                    <span class="badge <?= e(status_badge_class($cand['availability_status'] ?? 'available')) ?>">
                        <?= e(labelize($cand['availability_status'] ?? 'available')) ?>
                    </span>
                </div>
                <h3 style="font-size: 1.05rem; margin-bottom: 0.2rem;"><?= e($cand['full_name']) ?></h3>
                <div class="text-xs text-muted mb-1">
                    <?= e($cand['department']) ?>
                    <?php if (!empty($cand['semester'])): ?> • <?= e($cand['semester']) ?><?php endif; ?>
                </div>
                <p class="text-xs text-muted mb-1"><?= e($cand['match_reason']) ?></p>

                <div class="skill-tags mb-2">
                    <?php foreach (parse_skill_tokens($cand['skills'] ?? '') as $sk): ?>
                        <?php $isMatched = in_array($sk, $cand['matched_skills'], true); ?>
                        <span class="skill-tag <?= $isMatched ? 'matched' : '' ?>"><?= e($sk) ?></span>
                    <?php endforeach; ?>
                </div>

                <?php if ($cand['invite_status'] === 'pending'): ?>
                    <span class="badge badge-warning">Invitation Pending</span>
                <?php else: ?>
                    <form method="post" action="">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="invite_student">
                        <input type="hidden" name="project_id" value="<?= $selectedProjectId ?>">
                        <input type="hidden" name="receiver_id" value="<?= (int) $cand['id'] ?>">
                        <div class="form-group" style="margin-bottom: 0.45rem;">
                            <input class="form-control" name="proposed_role" value="Researcher" placeholder="Proposed Role" style="padding: 0.42rem; font-size: 0.84rem;">
                        </div>
                        <div class="form-group" style="margin-bottom: 0.55rem;">
                            <input class="form-control" name="message" placeholder="Short collaboration note..." style="padding: 0.42rem; font-size: 0.84rem;">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-block">Send Collaboration Invite</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Collaboration Invitations Received</h2>
    </div>
    <?php if (!$incomingInvites): ?>
        <div class="empty-state">No collaboration invitations received yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Project</th>
                        <th>From</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($incomingInvites as $inv): ?>
                        <tr>
                            <td>
                                <div class="fw-600"><?= e($inv['project_title']) ?></div>
                                <div class="text-xs text-muted"><?= e($inv['domain']) ?></div>
                            </td>
                            <td><?= e($inv['sender_name']) ?></td>
                            <td><?= e($inv['proposed_role']) ?></td>
                            <td><span class="badge <?= e(status_badge_class($inv['status'])) ?>"><?= e(labelize($inv['status'])) ?></span></td>
                            <td>
                                <?php if ($inv['status'] === 'pending'): ?>
                                    <form method="post" action="" class="flex-wrap">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="respond_invite">
                                        <input type="hidden" name="request_id" value="<?= (int) $inv['id'] ?>">
                                        <button type="submit" name="decision" value="accept" class="btn btn-success btn-sm">Accept</button>
                                        <button type="submit" name="decision" value="reject" class="btn btn-outline btn-sm">Decline</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs text-muted"><?= e(format_date($inv['responded_at'])) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php render_dashboard_end(); ?>
