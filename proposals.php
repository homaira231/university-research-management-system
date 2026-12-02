<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('supervisor');
$uid = (int) $user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['project_id'], $_POST['review_type'])) {
    verify_csrf();
    $projectId = (int) $_POST['project_id'];
    $reviewType = $_POST['review_type'];
    $note = trim($_POST['review_note'] ?? '');

    $chk = $pdo->prepare('SELECT id, title FROM projects WHERE id = ? AND supervisor_id = ? LIMIT 1');
    $chk->execute([$projectId, $uid]);
    $proj = $chk->fetch();

    if ($proj) {
        if ($reviewType === 'proposal') {
            $decision = ($_POST['decision'] ?? '') === 'approve' ? 'approved' : 'rejected';
            $pdo->prepare('UPDATE projects SET proposal_status = ?, proposal_review_note = ? WHERE id = ?')
                ->execute([$decision, $note, $projectId]);

            $mStmt = $pdo->prepare('SELECT student_id FROM project_members WHERE project_id = ?');
            $mStmt->execute([$projectId]);
            foreach ($mStmt->fetchAll(PDO::FETCH_COLUMN) as $memberUid) {
                notify_user(
                    (int) $memberUid,
                    'Research Proposal ' . ucfirst($decision),
                    $user['full_name'] . ' ' . $decision . ' the proposal for "' . $proj['title'] . '".',
                    'student/project_view.php?id=' . $projectId
                );
            }
            set_flash('success', 'Proposal marked as ' . $decision . '.');
        } elseif ($reviewType === 'final_report') {
            $decision = ($_POST['decision'] ?? '') === 'approve' ? 'approved' : 'revision_requested';
            $newProjStatus = $decision === 'approved' ? 'completed' : 'in_progress';
            $pdo->prepare('UPDATE projects SET final_report_status = ?, final_report_note = ?, project_status = ? WHERE id = ?')
                ->execute([$decision, $note, $newProjStatus, $projectId]);

            $mStmt = $pdo->prepare('SELECT student_id FROM project_members WHERE project_id = ?');
            $mStmt->execute([$projectId]);
            foreach ($mStmt->fetchAll(PDO::FETCH_COLUMN) as $memberUid) {
                notify_user(
                    (int) $memberUid,
                    'Final Report ' . labelize($decision),
                    $user['full_name'] . ' reviewed the final report for "' . $proj['title'] . '".',
                    'student/project_view.php?id=' . $projectId
                );
            }
            set_flash('success', 'Final report review saved.');
        }
    }
    redirect('supervisor/proposals.php');
}

$stmt = $pdo->prepare(
    'SELECT p.*, creator.full_name AS creator_name
     FROM projects p
     JOIN users creator ON creator.id = p.creator_id
     WHERE p.supervisor_id = ?
     ORDER BY FIELD(p.proposal_status, "submitted", "draft", "rejected", "approved"), p.updated_at DESC'
);
$stmt->execute([$uid]);
$projects = $stmt->fetchAll();

$docsByProject = [];
if ($projects) {
    $ids = array_column($projects, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $dStmt = $pdo->prepare("SELECT * FROM documents WHERE project_id IN ($placeholders) ORDER BY created_at DESC");
    $dStmt->execute($ids);
    foreach ($dStmt->fetchAll() as $doc) {
        $docsByProject[(int) $doc['project_id']][] = $doc;
    }
}

render_dashboard_start('Proposals & Final Reports', 'proposals', $user);
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Proposal &amp; Final Report Review</h2>
    </div>

    <?php if (!$projects): ?>
        <div class="empty-state">You have no supervised projects yet.</div>
    <?php else: ?>
        <?php foreach ($projects as $p): ?>
            <?php $docs = $docsByProject[(int) $p['id']] ?? []; ?>
            <div style="padding: 1.25rem 0; border-bottom: 1px solid var(--border);">
                <div class="flex-between mb-1">
                    <div>
                        <h3 style="font-size: 1.08rem; margin-bottom: 0.2rem;"><?= e($p['title']) ?></h3>
                        <div class="text-xs text-muted">Lead: <?= e($p['creator_name']) ?> • Domain: <?= e($p['domain']) ?></div>
                    </div>
                    <div class="flex-wrap">
                        <span class="badge <?= e(status_badge_class($p['proposal_status'])) ?>">Proposal: <?= e(labelize($p['proposal_status'])) ?></span>
                        <span class="badge <?= e(status_badge_class($p['final_report_status'])) ?>">Final Report: <?= e(labelize($p['final_report_status'])) ?></span>
                        <a href="<?= e(base_url('supervisor/project_monitor.php?id=' . (int) $p['id'])) ?>" class="btn btn-outline btn-sm">Monitor Workspace</a>
                    </div>
                </div>

                <div class="grid-2 mt-2">
                    <div style="background: var(--surface-muted); padding: 1rem; border-radius: var(--radius-sm); border: 1px solid var(--border);">
                        <h4 style="font-size: 0.95rem; margin-bottom: 0.45rem;">Research Proposal</h4>
                        <p class="text-sm text-muted"><?= nl2br(e($p['proposal_summary'] ?: 'No proposal summary submitted yet.')) ?></p>
                        <?php foreach ($docs as $doc): if ($doc['doc_type'] === 'proposal'): ?>
                            <div class="mb-1">
                                <a href="<?= e(base_url('download.php?id=' . (int) $doc['id'])) ?>" class="text-xs fw-600">
                                    &#128206; <?= e($doc['original_name']) ?> (<?= e(format_bytes((int) $doc['file_size'])) ?>)
                                </a>
                            </div>
                        <?php endif; endforeach; ?>

                        <form method="post" action="" class="mt-2">
                            <?= csrf_field() ?>
                            <input type="hidden" name="project_id" value="<?= (int) $p['id'] ?>">
                            <input type="hidden" name="review_type" value="proposal">
                            <div class="form-group" style="margin-bottom: 0.5rem;">
                                <input class="form-control" name="review_note" value="<?= e($p['proposal_review_note'] ?? '') ?>" placeholder="Proposal review comments...">
                            </div>
                            <div class="flex-wrap">
                                <button type="submit" name="decision" value="approve" class="btn btn-success btn-sm">Approve Proposal</button>
                                <button type="submit" name="decision" value="reject" class="btn btn-danger btn-sm">Reject Proposal</button>
                            </div>
                        </form>
                    </div>

                    <div style="background: var(--surface-muted); padding: 1rem; border-radius: var(--radius-sm); border: 1px solid var(--border);">
                        <h4 style="font-size: 0.95rem; margin-bottom: 0.45rem;">Final Research Report</h4>
                        <p class="text-sm text-muted"><?= nl2br(e($p['final_report_summary'] ?: 'Final report not submitted yet.')) ?></p>
                        <?php foreach ($docs as $doc): if ($doc['doc_type'] === 'final_report'): ?>
                            <div class="mb-1">
                                <a href="<?= e(base_url('download.php?id=' . (int) $doc['id'])) ?>" class="text-xs fw-600">
                                    &#128206; <?= e($doc['original_name']) ?> (<?= e(format_bytes((int) $doc['file_size'])) ?>)
                                </a>
                            </div>
                        <?php endif; endforeach; ?>

                        <?php if ($p['final_report_status'] !== 'not_submitted'): ?>
                            <form method="post" action="" class="mt-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="project_id" value="<?= (int) $p['id'] ?>">
                                <input type="hidden" name="review_type" value="final_report">
                                <div class="form-group" style="margin-bottom: 0.5rem;">
                                    <input class="form-control" name="review_note" value="<?= e($p['final_report_note'] ?? '') ?>" placeholder="Final report evaluation note...">
                                </div>
                                <div class="flex-wrap">
                                    <button type="submit" name="decision" value="approve" class="btn btn-success btn-sm">Approve Final Report</button>
                                    <button type="submit" name="decision" value="revision" class="btn btn-outline btn-sm">Request Revision</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php render_dashboard_end(); ?>
