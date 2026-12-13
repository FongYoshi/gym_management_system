<?php
/**
 * Split-screen layout for the public pages (login, register, forgot / reset password):
 * a dark branded panel on the left (CSS pattern, or assets/img/hero.jpg if that file exists)
 * and the form on the right. On phones the panel shrinks to a short banner above the form.
 *
 *   $bodyClass = 'auth-split-page';  require 'includes/header.php';
 *   auth_layout_start('Welcome back', 'Sign in to continue');
 *   ... form ...
 *   auth_layout_end();
 */
declare(strict_types=1);

/** $subtitle may be [member text, staff text]: it then follows the login page's Member / Staff switch. */
function auth_layout_start(string $title, string|array $subtitle, bool $wide = false): void
{
    $subtitle = is_array($subtitle)
        ? '<span class="when-member">' . e($subtitle[0]) . '</span><span class="when-staff">' . e($subtitle[1]) . '</span>'
        : e($subtitle);
    $photo = is_file(__DIR__ . '/../assets/img/hero.jpg')
        ? ' has-photo" style="--hero-photo: url(\'' . e(url('assets/img/hero.jpg')) . '\')'
        : '';
    ?>
<div class="auth-split">
    <aside class="auth-hero<?= $photo ?>">
        <a href="<?= e(url('login.php')) ?>" class="auth-brand"><span class="brand-icon" aria-hidden="true">💪</span><span class="brand-name"><?= e(APP_NAME) ?></span></a>
        <div>
            <p class="auth-headline">Better<br><span>every session.</span></p>
            <ul class="auth-features">
                <li><i class="bi bi-calendar-check"></i>Book classes in seconds</li>
                <li><i class="bi bi-card-checklist"></i>Track your membership</li>
                <li><i class="bi bi-person-badge"></i>Train with expert coaches</li>
            </ul>
        </div>
        <div class="auth-hero-foot">&copy; <?= date('Y') ?> <?= e(APP_NAME) ?></div>
    </aside>
    <section class="auth-panel">
        <button type="button" class="btn btn-outline-secondary btn-sm auth-theme-toggle" data-theme-toggle="auth-theme"
                title="Switch to Polar Night (dark mode)" aria-label="Switch to Polar Night (dark mode)"><i class="bi bi-stars"></i></button>
        <div class="auth-form<?= $wide ? ' wide' : '' ?>">
            <h1 class="h3 fw-bold mb-1"><?= e($title) ?></h1>
            <p class="text-muted mb-4"><?= $subtitle ?></p>
    <?php
}

function auth_layout_end(): void
{
    echo "        </div>\n    </section>\n</div>\n";
}
