<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('supervisor');
$uid = (int) $user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim($_POST['full_name'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $designation = trim($_POST['designation'] ?? 'Assistant Professor');
    $officeRoom = trim($_POST['office_room'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $maxProjects = max(1, min(30, (int) ($_POST['max_projects'] ?? 5)));
    $isAccepting = isset($_POST['is_accepting']) ? 1 : 0;
    $expertise = trim($_POST['expertise_areas'] ?? '');
    $bio = trim($_POST['bio'] ?? '');

    if ($fullName === '' || $department === '') {
        set_flash('error', 'Full name and department are required.');
    } else {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET full_name = ?, department = ? WHERE id = ?')->execute([$fullName, $department, $uid]);
            $pdo->prepare(
                'INSERT INTO supervisor_profiles (user_id, designation, office_room, phone, max_projects, is_accepting, expertise_areas, bio)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                 designation = VALUES(designation),
                 office_room = VALUES(office_room),
                 phone = VALUES(phone),
                 max_projects = VALUES(max_projects),
                 is_accepting = VALUES(is_accepting),
                 expertise_areas = VALUES(expertise_areas),
                 bio = VALUES(bio)'
            )->execute([$uid, $designation, $officeRoom, $phone, $maxProjects, $isAccepting, $expertise, $bio]);

            $pdo->commit();
            set_flash('success', 'Supervisor profile updated successfully.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', 'Failed to update profile.');
        }
        redirect('supervisor/profile.php');
    }
}

$stmt = $pdo->prepare(
    'SELECT u.full_name, u.email, u.department, sp.*
     FROM users u
     LEFT JOIN supervisor_profiles sp ON sp.user_id = u.id
     WHERE u.id = ? LIMIT 1'
);
$stmt->execute([$uid]);
$profile = $stmt->fetch();

render_dashboard_start('Supervisor Profile', 'profile', $user);
?>

<div class="grid-2" style="align-items: start;">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Supervisor Profile</h2>
            <span class="badge <?= (int) ($profile['is_accepting'] ?? 1) === 1 ? 'badge-success' : 'badge-neutral' ?>">
                <?= (int) ($profile['is_accepting'] ?? 1) === 1 ? 'Accepting Students' : 'Paused' ?>
            </span>
        </div>

        <form method="post" action="">
            <?= csrf_field() ?>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="full_name">Full Name *</label>
                    <input class="form-control" id="full_name" name="full_name" required value="<?= e($profile['full_name']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="email">Official Email</label>
                    <input class="form-control" id="email" value="<?= e($profile['email']) ?>" disabled>
                </div>
                <div class="form-group">
                    <label class="form-label" for="department">Department *</label>
                    <input class="form-control" id="department" name="department" required value="<?= e($profile['department']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="designation">Designation</label>
                    <input class="form-control" id="designation" name="designation" value="<?= e($profile['designation'] ?? 'Assistant Professor') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="office_room">Office / Room</label>
                    <input class="form-control" id="office_room" name="office_room" value="<?= e($profile['office_room'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="phone">Phone</label>
                    <input class="form-control" id="phone" name="phone" value="<?= e($profile['phone'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="max_projects">Max Concurrent Projects</label>
                    <input class="form-control" id="max_projects" name="max_projects" type="number" min="1" max="30" value="<?= (int) ($profile['max_projects'] ?? 5) ?>">
                </div>
                <div class="form-group" style="display: flex; align-items: center; gap: 0.5rem; padding-top: 1.7rem;">
                    <input type="checkbox" id="is_accepting" name="is_accepting" value="1" <?= (int) ($profile['is_accepting'] ?? 1) === 1 ? 'checked' : '' ?>>
                    <label for="is_accepting" class="fw-600 text-sm" style="margin: 0;">Accepting New Supervisor Requests</label>
                </div>
                <div class="form-group full">
                    <label class="form-label" for="expertise_areas">Expertise Areas (comma-separated)</label>
                    <input class="form-control" id="expertise_areas" name="expertise_areas" value="<?= e($profile['expertise_areas'] ?? '') ?>">
                </div>
                <div class="form-group full">
                    <label class="form-label" for="bio">Research Bio</label>
                    <textarea class="form-control" id="bio" name="bio"><?= e($profile['bio'] ?? '') ?></textarea>
                </div>
            </div>
            <button type="submit" class="btn btn-accent">Save Supervisor Profile</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Database Backup &amp; Recovery</h2>
        </div>
        <p class="text-sm text-muted">
            Download a full SQL snapshot of the <code>research_portal</code> database for safe backup and recovery.
            To restore, import the downloaded <code>.sql</code> file via phpMyAdmin or MySQL CLI.
        </p>
        <a href="<?= e(base_url('supervisor/backup.php')) ?>" class="btn btn-outline">Download SQL Database Backup</a>
    </div>
</div>

<?php render_dashboard_end(); ?>
