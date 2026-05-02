<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/staff_auth.php';

staff_auth_bootstrap($pdo);

$error = '';
$usernameValue = '';
$redirect = isset($_GET['redirect']) ? (string) $_GET['redirect'] : BASE_PATH . 'location/dashboard.php';
if (!str_starts_with($redirect, BASE_PATH . '')) {
    $redirect = BASE_PATH . 'location/dashboard.php';
}

if (staff_is_logged_in()) {
    header('Location: ' . staff_resolve_redirect($redirect));
    exit;
}

if (isset($_POST['login_submit'])) {
    $username = trim((string) ($_POST['username'] ?? ''));
    $usernameValue = $username;
    $password = (string) ($_POST['password'] ?? '');
    $redirect = (string) ($_POST['redirect'] ?? BASE_PATH . 'location/dashboard.php');

    if (!str_starts_with($redirect, BASE_PATH . '')) {
        $redirect = BASE_PATH . 'location/dashboard.php';
    }

    $loginResult = staff_attempt_login($pdo, $username, $password, $redirect);
    if (!empty($loginResult['success'])) {
        header('Location: ' . $loginResult['redirect']);
        exit;
    }

    $error = (string) ($loginResult['error'] ?? 'Login failed.');
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login</title>
<style>
:root {
    --page: #f3f6fb;
    --panel: #ffffff;
    --border: #d8e1ec;
    --text: #142232;
    --muted: #65758a;
    --primary: #0f6f86;
    --primary-dark: #0b4f63;
    --danger-bg: #fff1f2;
    --danger-border: #fecdd3;
    --danger-text: #9f1239;
}

* {
    box-sizing: border-box;
}

html,
body {
    min-height: 100%;
}

body {
    margin: 0;
    color: var(--text);
    background: var(--page);
    font-family: "Times New Roman", Times, serif;
}

.login-page {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
}

.login-card {
    width: min(430px, 100%);
    padding: 34px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--panel);
    box-shadow: 0 22px 44px rgba(20, 34, 50, 0.12);
}

.brand {
    display: grid;
    place-items: center;
    margin-bottom: 26px;
}

.brand-logo {
    width: auto;
    height: auto;
    border: none;
    border-radius: 0;
    display: grid;
    place-items: center;
    background: transparent;
    flex: 0 0 auto;
}

.brand-logo img {
    width: 160px;
    height: auto;
    object-fit: contain;
}

.login-copy {
    margin: 0 0 26px;
    color: var(--muted);
    font-size: 14px;
    line-height: 1.6;
}

.error {
    margin: 0 0 18px;
    padding: 12px 14px;
    border: 1px solid var(--danger-border);
    border-radius: 8px;
    background: var(--danger-bg);
    color: var(--danger-text);
    font-size: 14px;
    line-height: 1.5;
}

.form-group {
    margin-bottom: 18px;
}

.input-label {
    display: block;
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: 700;
    color: #2b3d52;
}

.form-control {
    width: 100%;
    height: 46px;
    padding: 0 13px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #ffffff;
    color: var(--text);
    font: inherit;
    font-size: 15px;
    transition: border-color 0.16s ease, box-shadow 0.16s ease;
}

.form-control:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(15, 111, 134, 0.14);
}

.form-control::placeholder {
    color: #94a3b8;
}

.password-wrap {
    position: relative;
}

.password-wrap .form-control {
    padding-right: 48px;
}

.toggle-password {
    position: absolute;
    top: 7px;
    right: 7px;
    width: 32px;
    height: 32px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: #ffffff;
    color: #5d7187;
    display: inline-grid;
    place-items: center;
    cursor: pointer;
}

.toggle-password:hover,
.toggle-password:focus {
    outline: none;
    border-color: var(--border);
    background: #f8fafc;
}

.toggle-password svg {
    width: 18px;
    height: 18px;
}

.toggle-password .icon-hide {
    display: none;
}

.toggle-password.is-visible .icon-show {
    display: none;
}

.toggle-password.is-visible .icon-hide {
    display: block;
}

.submit-button {
    width: 100%;
    height: 48px;
    margin-top: 8px;
    border: none;
    border-radius: 8px;
    color: #ffffff;
    background: var(--primary);
    font: inherit;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.16s ease, transform 0.16s ease;
}

.submit-button:hover,
.submit-button:focus {
    outline: none;
    background: var(--primary-dark);
    transform: translateY(-1px);
}

.support-note {
    margin: 18px 0 0;
    color: var(--muted);
    font-size: 13px;
    line-height: 1.5;
    text-align: center;
}

@media (max-width: 520px) {
    .login-page {
        padding: 16px;
    }

    .login-card {
        padding: 24px;
    }
}
</style>
</head>
<body>
<div class="login-page">
    <main class="login-card" aria-label="Staff login">
        <div class="brand">
            <div class="brand-logo" aria-hidden="true">
                <img src="<?php echo BASE_PATH; ?>frontenn.png" alt="">
            </div>
        </div>

       

        <?php if ($error !== ''): ?>
            <div class="error" role="alert"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">

            <div class="form-group">
                <label class="input-label" for="login_identity">Username or Email</label>
                <input
                    class="form-control"
                    id="login_identity"
                    type="text"
                    name="username"
                    placeholder="Enter username or email"
                    value="<?= htmlspecialchars($usernameValue) ?>"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>

            <div class="form-group">
                <label class="input-label" for="login_password">Password</label>
                <div class="password-wrap">
                    <input
                        class="form-control"
                        id="login_password"
                        type="password"
                        name="password"
                        placeholder="Enter password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        class="toggle-password"
                        type="button"
                        id="togglePassword"
                        aria-label="Show password"
                        aria-controls="login_password"
                        aria-pressed="false"
                    >
                        <svg class="icon-show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="icon-hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m3 3 18 18"></path>
                            <path d="M10.58 10.58a2 2 0 1 0 2.83 2.83"></path>
                            <path d="M9.88 5.09A9.77 9.77 0 0 1 12 5c7 0 11 7 11 7a18.94 18.94 0 0 1-5.08 5.69"></path>
                            <path d="M6.61 6.61A18.7 18.7 0 0 0 1 12s4 7 11 7a10.73 10.73 0 0 0 5.39-1.39"></path>
                        </svg>
                    </button>
                </div>
            </div>

            <button class="submit-button" type="submit" name="login_submit">Login</button>
        </form>

        <p class="support-note">Authorized staff access only.</p>
    </main>
</div>

<script>
const passwordInput = document.getElementById('login_password');
const togglePasswordButton = document.getElementById('togglePassword');

if (passwordInput && togglePasswordButton) {
    togglePasswordButton.addEventListener('click', function () {
        const isHidden = passwordInput.type === 'password';
        passwordInput.type = isHidden ? 'text' : 'password';
        togglePasswordButton.classList.toggle('is-visible', isHidden);
        togglePasswordButton.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        togglePasswordButton.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        passwordInput.focus();
    });
}
</script>
</body>
</html>
