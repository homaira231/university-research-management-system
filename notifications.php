<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('supervisor');
$uid = (int) $user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (isset($_POST['mark_all'])) {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);
        set_flash('success', 'All notifications marked as read.');
    } elseif (isset($_POST['notif_id'])) {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([(int) $_POST['notif_id'], $uid]);
    }
    redirect('supervisor/notifications.php');
}

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50');
$stmt->execute([$uid]);
$notifications = $stmt->fetchAll();

render_dashboard_start('Notifications', 'notifications', $user);
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Notification Center</h2>
        <?php if ($notifications): ?>
            <form method="post" action="">
                <?= csrf_field() ?>
                <button type="submit" name="mark_all" value="1" class="btn btn-outline btn-sm">Mark All Read</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$notifications): ?>
        <div class="empty-state">You have no notifications yet.</div>
    <?php else: ?>
        <?php foreach ($notifications as $n): ?>
            <div class="flex-between" style="padding: 0.85rem 0; border-bottom: 1px solid var(--border);">
                <div>
                    <div class="flex-wrap">
                        <span class="fw-600"><?= e($n['title']) ?></span>
                        <?php if (!$n['is_read']): ?><span class="badge badge-primary">Unread</span><?php endif; ?>
                    </div>
                    <div class="text-sm text-muted mt-1"><?= e($n['message']) ?></div>
                    <div class="text-xs text-muted mt-1"><?= e(format_date($n['created_at'], 'M d, Y h:i A')) ?></div>
                </div>
                <div class="flex-wrap">
                    <?php if (!empty($n['link'])): ?>
                        <a href="<?= e(base_url($n['link'])) ?>" class="btn btn-primary btn-sm">Open</a>
                    <?php endif; ?>
                    <?php if (!$n['is_read']): ?>
                        <form method="post" action="">
                            <?= csrf_field() ?>
                            <input type="hidden" name="notif_id" value="<?= (int) $n['id'] ?>">
                            <button type="submit" class="btn btn-outline btn-sm">Mark Read</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php render_dashboard_end(); ?>
