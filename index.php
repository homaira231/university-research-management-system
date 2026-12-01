<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'layout.php';

$user = current_user();
render_head('Research Collaboration & Supervisor Portal');
?>
<header class="public-header">
    <div class="public-container flex-between">
        <a href="<?= e(base_url('index.php')) ?>" class="brand-link" style="color: var(--text);">
            <span class="brand-mark">R</span>
            <div>
                <span class="brand-title">ResearchHub</span>
                <span class="brand-sub" style="color: var(--text-muted);">Academic Research &amp; Supervisor System</span>
            </div>
        </a>
        <div class="flex-wrap">
            <?php if ($user && $user['role'] === 'student'): ?>
                <a href="<?= e(base_url('student/dashboard.php')) ?>" class="btn btn-primary btn-sm">Student Dashboard</a>
                <a href="<?= e(base_url('auth/student_register.php')) ?>" class="btn btn-outline btn-sm">Student Register</a>
                <a href="<?= e(base_url('auth/supervisor_login.php')) ?>" class="btn btn-outline btn-sm">Supervisor Login</a>
                <a href="<?= e(base_url('auth/supervisor_register.php')) ?>" class="btn btn-outline btn-sm">Supervisor Register</a>
                <a href="<?= e(base_url('auth/logout.php')) ?>" class="btn btn-outline btn-sm">Sign Out</a>
            <?php elseif ($user && $user['role'] === 'supervisor'): ?>
                <a href="<?= e(base_url('auth/student_login.php')) ?>" class="btn btn-outline btn-sm">Student Login</a>
                <a href="<?= e(base_url('auth/student_register.php')) ?>" class="btn btn-outline btn-sm">Student Register</a>
                <a href="<?= e(base_url('supervisor/dashboard.php')) ?>" class="btn btn-accent btn-sm">Supervisor Dashboard</a>
                <a href="<?= e(base_url('auth/supervisor_register.php')) ?>" class="btn btn-outline btn-sm">Supervisor Register</a>
                <a href="<?= e(base_url('auth/logout.php')) ?>" class="btn btn-outline btn-sm">Sign Out</a>
            <?php else: ?>
                <a href="<?= e(base_url('auth/student_login.php')) ?>" class="btn btn-outline btn-sm">Student Login</a>
                <a href="<?= e(base_url('auth/student_register.php')) ?>" class="btn btn-outline btn-sm">Student Register</a>
                <a href="<?= e(base_url('auth/supervisor_login.php')) ?>" class="btn btn-primary btn-sm">Supervisor Login</a>
                <a href="<?= e(base_url('auth/supervisor_register.php')) ?>" class="btn btn-accent btn-sm">Supervisor Register</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<section class="hero-section">
    <div class="hero-grid">
        <div>
            <span class="badge badge-primary" style="background: rgba(255,255,255,0.16); color: #fff; margin-bottom: 0.9rem;">
                End-to-End Research Workflow
            </span>
            <h1 class="hero-title">University Research Management System</h1>
            <p class="hero-sub">
                A unified platform for Students and Supervisors to launch research projects, discover AI-matched teammates,
                manage proposals, assign tasks, submit final reports, and deliver structured feedback.
            </p>
            <div class="flex-wrap">
                <?php if ($user && $user['role'] === 'student'): ?>
                    <a href="<?= e(base_url('student/dashboard.php')) ?>" class="btn btn-primary" style="background: #fff; color: #0f172a;">
                        Open Student Dashboard
                    </a>
                    <a href="<?= e(base_url('auth/supervisor_login.php')) ?>" class="btn btn-accent">
                        Go to Supervisor Login
                    </a>
                <?php elseif ($user && $user['role'] === 'supervisor'): ?>
                    <a href="<?= e(base_url('supervisor/dashboard.php')) ?>" class="btn btn-accent">
                        Open Supervisor Dashboard
                    </a>
                    <a href="<?= e(base_url('auth/student_login.php')) ?>" class="btn btn-primary" style="background: #fff; color: #0f172a;">
                        Go to Student Login
                    </a>
                <?php else: ?>
                    <a href="<?= e(base_url('auth/student_register.php')) ?>" class="btn btn-primary" style="background: #fff; color: #0f172a;">
                        Register as Student
                    </a>
                    <a href="<?= e(base_url('auth/supervisor_register.php')) ?>" class="btn btn-accent">
                        Register as Supervisor
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="portal-cards">
            <div class="portal-card">
                <span class="auth-badge student">Student Portal</span>
                <h3>Students</h3>
                <p>Create projects, browse research, get AI team recommendations, assign tasks, upload documents &amp; final reports.</p>
                <div class="flex-wrap">
                    <?php if ($user && $user['role'] === 'student'): ?>
                        <a href="<?= e(base_url('student/dashboard.php')) ?>" class="btn btn-primary btn-sm btn-block">Open Student Dashboard</a>
                        <a href="<?= e(base_url('student/projects.php')) ?>" class="btn btn-outline btn-sm btn-block">Browse / Create Projects</a>
                    <?php else: ?>
                        <a href="<?= e(base_url('auth/student_login.php')) ?>" class="btn btn-primary btn-sm btn-block">Student Login</a>
                        <a href="<?= e(base_url('auth/student_register.php')) ?>" class="btn btn-outline btn-sm btn-block">Create Student Account</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="portal-card">
                <span class="auth-badge supervisor">Supervisor Portal</span>
                <h3>Supervisors</h3>
                <p>Accept or reject supervisor requests, approve proposals, monitor team progress, give feedback &amp; review final reports.</p>
                <div class="flex-wrap">
                    <?php if ($user && $user['role'] === 'supervisor'): ?>
                        <a href="<?= e(base_url('supervisor/dashboard.php')) ?>" class="btn btn-accent btn-sm btn-block">Open Supervisor Dashboard</a>
                        <a href="<?= e(base_url('supervisor/requests.php')) ?>" class="btn btn-outline btn-sm btn-block">Review Requests</a>
                    <?php else: ?>
                        <a href="<?= e(base_url('auth/supervisor_login.php')) ?>" class="btn btn-accent btn-sm btn-block">Supervisor Login</a>
                        <a href="<?= e(base_url('auth/supervisor_register.php')) ?>" class="btn btn-outline btn-sm btn-block">Create Supervisor Account</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="public-container" style="padding: 2.5rem 1.5rem;">
    <h2 class="mb-2" style="font-size: 1.35rem;">Core Platform Capabilities</h2>
    <div class="grid-3">
        <div class="card">
            <h3 class="card-title mb-1">Proposal Lifecycle</h3>
            <p class="text-sm text-muted mb-0">Students create research projects, upload proposals and final reports securely, while supervisors review and approve them.</p>
        </div>
        <div class="card">
            <h3 class="card-title mb-1">AI-Based Team Recommendation</h3>
            <p class="text-sm text-muted mb-0">Smart skill and domain matching ranks compatible teammates and lets students send collaboration invitations.</p>
        </div>
        <div class="card">
            <h3 class="card-title mb-1">Tasks, Progress &amp; Feedback</h3>
            <p class="text-sm text-muted mb-0">Assign team tasks, track completion milestones, get real-time notifications, and receive supervisor feedback.</p>
        </div>
        <div class="card">
            <h3 class="card-title mb-1">Proposal Lifecycle</h3>
            <p class="text-sm text-muted mb-0">Students create research projects, upload proposals and final reports securely, while supervisors review and approve them.</p>
        </div>
    </div>
</section>
<?php render_public_end(); ?>
