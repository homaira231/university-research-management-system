<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = require_role('student');
$uid = (int) $user['id'];
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim($_POST['full_name'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $studentCode = trim($_POST['student_code'] ?? '');
    $semester = trim($_POST['semester'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $availability = $_POST['availability_status'] ?? 'available';
    if (!in_array($availability, ['available', 'in_team', 'busy'], true)) {
        $availability = 'available';
    }
    $skills = trim($_POST['skills'] ?? '');
    $interests = trim($_POST['research_interests'] ?? '');
    $bio = trim($_POST['bio'] ?? '');

    if ($fullName === '' || $department === '') {
        set_flash('error', 'Full name and department are required.');
    } else {
        $pdo->beginTransaction();
        try {
            $uStmt = $pdo->prepare('UPDATE users SET full_name = ?, department = ? WHERE id = ?');
            $uStmt->execute([$fullName, $department, $uid]);

            $pStmt = $pdo->prepare(
                'INSERT INTO student_profiles (user_id, student_code, semester, phone, availability_status, skills, research_interests, bio)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                 student_code = VALUES(student_code),
                 semester = VALUES(semester),
                 phone = VALUES(phone),
                 availability_status = VALUES(availability_status),
                 skills = VALUES(skills),
                 research_interests = VALUES(research_interests),
                 bio = VALUES(bio)'
            );
            $pStmt->execute([$uid, $studentCode, $semester, $phone, $availability, $skills, $interests, $bio]);

            $pdo->commit();
            set_flash('success', 'Student profile updated successfully.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', 'Failed to update profile.');
        }
        redirect('student/profile.php');
    }
}

$stmt = $pdo->prepare(
    'SELECT u.full_name, u.email, u.department, sp.*
     FROM users u
     LEFT JOIN student_profiles sp ON sp.user_id = u.id
     WHERE u.id = ? LIMIT 1'
);
$stmt->execute([$uid]);
$profile = $stmt->fetch();

render_dashboard_start('Student Profile', 'profile', $user);
?>

<div class="card" style="max-width: 820px;">
    <div class="card-header">
        <div>
            <h2 class="card-title">Manage Student Profile</h2>
            <p class="text-xs text-muted mb-0">Accurate skills and research interests improve AI-based teammate recommendations.</p>
        </div>
        <span class="badge <?= e(status_badge_class($profile['availability_status'] ?? 'available')) ?>">
            <?= e(labelize($profile['availability_status'] ?? 'available')) ?>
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
                <label class="form-label" for="email">IUBAT Email Address</label>
                <input class="form-control" id="email" value="<?= e($profile['email']) ?>" disabled>
            </div>
            <div class="form-group">
                <label class="form-label" for="department">Department *</label>
                <input class="form-control" id="department" name="department" required value="<?= e($profile['department']) ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="student_code">Student ID</label>
                <input class="form-control" id="student_code" name="student_code" value="<?= e($profile['student_code'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="semester">Semester / Year</label>
                <input class="form-control" id="semester" name="semester" value="<?= e($profile['semester'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="phone">Phone Number</label>
                <input class="form-control" id="phone" name="phone" value="<?= e($profile['phone'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label" for="availability_status">Team Availability</label>
                <select class="form-control" id="availability_status" name="availability_status">
                    <?php $av = $profile['availability_status'] ?? 'available'; ?>
                    <option value="available" <?= $av === 'available' ? 'selected' : '' ?>>Available for Team</option>
                    <option value="in_team" <?= $av === 'in_team' ? 'selected' : '' ?>>In a Team (Open to Discuss)</option>
                    <option value="busy" <?= $av === 'busy' ? 'selected' : '' ?>>Busy / Not Looking</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="skills">Technical &amp; Research Skills (comma-separated)</label>
                <input class="form-control" id="skills" name="skills" value="<?= e($profile['skills'] ?? '') ?>" placeholder="Python, TensorFlow, PHP, MySQL, LaTeX">
            </div>
            <div class="form-group full">
                <label class="form-label" for="research_interests">Research Interests</label>
                <input class="form-control" id="research_interests" name="research_interests" value="<?= e($profile['research_interests'] ?? '') ?>" placeholder="NLP, Cybersecurity, IoT, Data Mining">
            </div>
            <div class="form-group full">
                <label class="form-label" for="bio">Short Academic Bio</label>
                <textarea class="form-control" id="bio" name="bio" placeholder="Summarize your past projects, coursework, and research goals..."><?= e($profile['bio'] ?? '') ?></textarea>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Save Profile</button>
    </form>
</div>

<?php render_dashboard_end(); ?>
