<?php
require __DIR__ . '/_init.php';

if (is_logged_in()) {
    redirect('admin/index.php');
}

$next = auth_safe_next($_GET['next'] ?? ($_POST['next'] ?? ''));

if (is_post()) {
    csrf_require();
    $username = clean_str($_POST['username'] ?? '');
    $result   = auth_attempt_login($username, (string)($_POST['password'] ?? ''));

    if ($result['ok']) {
        redirect($next ?: 'admin/index.php');   // $next already passed the internal-path whitelist
    }

    remember_input(['username' => $username]);  // never the password
    flash_set('error', $result['message']);
    redirect('admin/login.php', $next ? ['next' => $next] : []);   // POST-redirect-GET
}

$staff_layout = 'bare';
$page_title   = 'Staff sign in';
require AUTH_ROOT . '/includes/staff_header.php';
?>
    <section class="sp-card sp-login">
      <div class="sp-login-brand">
        <img src="<?= e(asset('images/wmsu-seal.png')) ?>" alt="WMSU seal">
        <div>
          <h1 class="sp-login-title">WMSU Garment Shop</h1>
          <p class="sp-login-subtitle">Staff sign in</p>
        </div>
      </div>
      <p class="sp-login-intro">Sign in with your staff username and password.</p>

      <form method="post" action="<?= e(url('admin/login.php')) ?>" autocomplete="on">
        <?= csrf_field() ?>
        <?php if ($next): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>

        <div class="sp-field">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" value="<?= e(old('username')) ?>"
                 maxlength="50" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
        </div>
        <div class="sp-field">
          <label for="password">Password</label>
          <div class="sp-password-field">
            <input type="password" id="password" name="password" autocomplete="current-password" required>
            <button type="button" class="sp-password-toggle" data-password-toggle aria-controls="password"
                    aria-label="Show password" aria-pressed="false" hidden>
              <svg class="sp-password-icon--show" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
              <svg class="sp-password-icon--hide" viewBox="0 0 24 24" aria-hidden="true" focusable="false" hidden>
                <path d="M3 3l18 18"></path>
                <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"></path>
                <path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a14.8 14.8 0 0 1-3.1 3.8"></path>
                <path d="M6.2 6.2C3.5 8 2 12 2 12s3.5 7 10 7a10.7 10.7 0 0 0 4-.8"></path>
              </svg>
            </button>
          </div>
        </div>
        <button type="submit" class="sp-btn sp-btn-primary sp-btn-block">Sign in</button>
      </form>

      <p class="sp-login-recovery"><strong>Forgot your password?</strong> Contact your system administrator to reset it.</p>
      <p class="sp-muted sp-small"><a class="sp-link" href="<?= e(url('index.php')) ?>">← Back to the garment shop</a></p>
    </section>
<?php require AUTH_ROOT . '/includes/staff_footer.php';
