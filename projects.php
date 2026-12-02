<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('supervisor');
$uid = (int) $user['id'];
$pdo = db();

$stmt = $pdo->prepare(
    'SELECT p.*, creator.full_name AS creator_name,
            (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.id) AS member_count,
            (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id) AS total_tasks,
            (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.status = "completed") AS done_tasks,
            (SELECT COUNT(*) FROM documents d WHERE d.project_id = p.id) AS doc_count
     FROM projects p
     JOIN users creator ON creator.id = p.creator_id
     WHERE p.supervisor_id = ?
     ORDER BY p.updated_at DESC'
);
$stmt->execute([$uid]);
$projects = $stmt->fetchAll();

render_dashboard_start('Supervised Projects', 'projects', $user);
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Project Monitoring Overview</h2>
        <span class="text-sm text-muted"><?= count($projects) ?> project(s)</span>
    </div>

    <?php if (!$projects): ?>
        <div class="empty-state">No projects are currently assigned to you.</div>
    <?php else: ?>
        <div class="grid-3">
            <?php foreach ($projects as $p): ?>
                <div class="card" style="box-shadow: none; background: var(--surface-muted);">
                    <div class="flex-between mb-1">
                        <span class="badge badge-primary"><?= e($p['domain']) ?></span>
                        <span class="badge <?= e(status_badge_class($p['project_status'])) ?>"><?= e(labelize($p['project_status'])) ?></span>
                    </div>
                    <h3 style="font-size: 1rem; margin-bottom: 0.35rem;"><?= e($p['title']) ?></h3>
                    <div class="text-xs text-muted mb-2">
                        Lead: <?= e($p['creator_name']) ?> • Team: <?= (int) $p['member_count'] ?>
                        <br>Tasks: <?= (int) $p['done_tasks'] ?>/<?= (int) $p['total_tasks'] ?> completed • Docs: <?= (int) $p['doc_count'] ?>
                    </div>
                    <div class="mb-2">
                        <div class="flex-between text-xs text-muted mb-1">
                            <span>Progress</span>
                            <span><?= (int) $p['progress_percent'] ?>%</span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill" style="width: <?= (int) $p['progress_percent'] ?>%;"></div>
                        </div>
                    </div>
                    <a href="<?= e(base_url('supervisor/project_monitor.php?id=' . (int) $p['id'])) ?>" class="btn btn-primary btn-sm btn-block">
                        Monitor &amp; Give Feedback
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php render_dashboard_end(); ?>
