<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('supervisor');
$uid = (int) $user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_id'], $_POST['decision'])) {
    verify_csrf();
    $reqId = (int) $_POST['request_id'];
    $decision = $_POST['decision'] === 'accept' ? 'accepted' : 'rejected';
    $note = trim($_POST['response_note'] ?? '');

    $stmt = $pdo->prepare(
        'SELECT sr.*, p.title AS project_title, p.supervisor_id
         FROM supervision_requests sr
         JOIN projects p ON p.id = sr.project_id
         WHERE sr.id = ? AND sr.supervisor_id = ? AND sr.status = "pending" LIMIT 1'
    );
    $stmt->execute([$reqId, $uid]);
    $req = $stmt->fetch();

    if ($req) {
        if ($decision === 'accepted' && !empty($req['supervisor_id'])) {
            set_flash('warning', 'This project already has an assigned supervisor.');
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE supervision_requests SET status = ?, response_note = ?, responded_at = NOW() WHERE id = ?')
                    ->execute([$decision, $note, $reqId]);

                if ($decision === 'accepted') {
                    $pdo->prepare('UPDATE projects SET supervisor_id = ?, project_status = IF(project_status="open","in_progress",project_status) WHERE id = ?')
                        ->execute([$uid, (int) $req['project_id']]);

                    $pdo->prepare(
                        'UPDATE supervision_requests SET status = "rejected", response_note = "Project assigned to another supervisor.", responded_at = NOW()
                         WHERE project_id = ? AND id != ? AND status = "pending"'
                    )->execute([(int) $req['project_id'], $reqId]);
                }

                $pdo->commit();

                $mStmt = $pdo->prepare('SELECT student_id FROM project_members WHERE project_id = ?');
                $mStmt->execute([(int) $req['project_id']]);
                foreach ($mStmt->fetchAll(PDO::FETCH_COLUMN) as $memberUid) {
                    notify_user(
                        (int) $memberUid,
                        'Supervisor Request ' . ucfirst($decision),
                        $user['full_name'] . ' ' . $decision . ' your supervisor request for "' . $req['project_title'] . '".',
                        'student/project_view.php?id=' . (int) $req['project_id']
                    );
                }

                set_flash('success', 'Supervisor request ' . $decision . '.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                set_flash('error', 'Failed to process request.');
            }
        }
    }
    redirect('supervisor/requests.php');
}

$stmt = $pdo->prepare(
    'SELECT sr.*, p.title AS project_title, p.domain, p.abstract, p.required_skills, u.full_name AS student_name, u.email AS student_email
     FROM supervision_requests sr
     JOIN projects p ON p.id = sr.project_id
     JOIN users u ON u.id = sr.student_id
     WHERE sr.supervisor_id = ?
     ORDER BY FIELD(sr.status, "pending", "accepted", "rejected"), sr.created_at DESC'
);
$stmt->execute([$uid]);
$requests = $stmt->fetchAll();

render_dashboard_start('Supervisor Requests', 'requests', $user);
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Manage Supervisor Requests</h2>
        <span class="text-sm text-muted"><?= count($requests) ?> total</span>
    </div>

    <?php if (!$requests): ?>
        <div class="empty-state">No supervisor requests received yet.</div>
    <?php else: ?>
        <?php foreach ($requests as $r): ?>
            <div style="padding: 1.1rem 0; border-bottom: 1px solid var(--border);">
                <div class="flex-between mb-1">
                    <div>
                        <h3 style="font-size: 1.05rem; margin-bottom: 0.2rem;"><?= e($r['project_title']) ?></h3>
                        <div class="text-xs text-muted">
                            Requested by <?= e($r['student_name']) ?> (<?= e($r['student_email']) ?>) • Domain: <?= e($r['domain']) ?> • <?= e(format_date($r['created_at'])) ?>
                        </div>
                    </div>
                    <span class="badge <?= e(status_badge_class($r['status'])) ?>"><?= e(labelize($r['status'])) ?></span>
                </div>

                <p class="text-sm text-muted mb-1"><?= e($r['abstract']) ?></p>
                <div class="skill-tags mb-1">
                    <?php foreach (parse_skill_tokens($r['required_skills']) as $sk): ?>
                        <span class="skill-tag"><?= e($sk) ?></span>
                    <?php endforeach; ?>
                </div>
                <?php if (!empty($r['message'])): ?>
                    <div class="text-sm mb-2"><strong>Student Note:</strong> <?= e($r['message']) ?></div>
                <?php endif; ?>

                <?php if ($r['status'] === 'pending'): ?>
                    <form method="post" action="" class="flex-wrap mt-1">
                        <?= csrf_field() ?>
                        <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                        <input class="form-control" name="response_note" placeholder="Optional response note..." style="max-width: 340px;">
                        <button type="submit" name="decision" value="accept" class="btn btn-success btn-sm">Accept Request</button>
                        <button type="submit" name="decision" value="reject" class="btn btn-danger btn-sm">Reject</button>
                    </form>
                <?php else: ?>
                    <div class="flex-between mt-1">
                        <div class="text-xs text-muted">
                            <?php if (!empty($r['response_note'])): ?>
                                <strong>Your Note:</strong> <?= e($r['response_note']) ?>
                            <?php endif; ?>
                        </div>
                        <?php if ($r['status'] === 'accepted'): ?>
                            <a href="<?= e(base_url('supervisor/project_monitor.php?id=' . (int) $r['project_id'])) ?>" class="btn btn-primary btn-sm">
                                Open Monitor Workspace
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php render_dashboard_end(); ?>
