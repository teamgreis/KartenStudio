<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Csrf.php';

session_start();

$pdo = Database::connect();
$auth = new Auth($pdo);
$csrfToken = Csrf::token();

if (!Database::isSetupRequired($pdo)) {
    header('Location: index.php');
    exit;
}

$error = '';
$usernameInput = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Csrf::verifyRequest()) {
        $error = 'Ungültiges oder fehlendes CSRF-Token. Bitte Seite neu laden.';
    } else {
        $usernameInput = trim((string) ($_POST['username'] ?? ''));
        $passwordInput = (string) ($_POST['password'] ?? '');
        $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

        if ($passwordInput !== $passwordConfirm) {
            $error = 'Die beiden Passwörter stimmen nicht überein.';
        } else {
            try {
                $thisOrNew = $auth->createInitialAdmin($usernameInput, $passwordInput);
                $lockPath = Database::lockFilePath();
                $lockDir = dirname($lockPath);
                if (!is_dir($lockDir) && !mkdir($lockDir, 0750, true) && !is_dir($lockDir)) {
                    throw new \RuntimeException('Lock-Verzeichnis konnte nicht erstellt werden.');
                }
                file_put_contents(
                    $lockPath,
                    json_encode([
                        'installed_at' => (new \DateTimeImmutable())->format(DATE_ATOM),
                        'admin_user'   => $thisOrNew['username'],
                    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n",
                    LOCK_EX
                );
                header('Location: index.php');
                exit;
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>KartenStudio – Ersteinrichtung</title>
  <style>
    :root {
      --bg: #0f1219;
      --panel: #171c28;
      --panel-2: #1f2636;
      --text: #f3f6fc;
      --muted: #9aa5be;
      --accent: #6c8cff;
      --accent-hover: #5878f5;
      --border: rgba(255, 255, 255, 0.1);
      --radius: 16px;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: radial-gradient(circle at top left, #1c2438, var(--bg) 55%);
      color: var(--text);
      min-height: 100vh;
      display: grid;
      place-items: center;
      padding: 24px;
    }

    .setup-card {
      width: 100%;
      max-width: 480px;
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 24px;
      box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
    }

    h1 { margin: 0 0 8px; font-size: 1.45rem; }
    p.sub { margin: 0 0 20px; color: var(--muted); font-size: 0.92rem; line-height: 1.45; }

    .field { margin-bottom: 14px; }
    label { display: block; font-size: 0.85rem; color: var(--muted); margin-bottom: 6px; }

    input[type="text"],
    input[type="password"] {
      width: 100%;
      background: var(--panel-2);
      border: 1px solid var(--border);
      color: var(--text);
      border-radius: 10px;
      padding: 10px 12px;
      font: inherit;
    }

    .error {
      background: rgba(255, 107, 107, 0.14);
      border: 1px solid rgba(255, 107, 107, 0.35);
      color: #ffaaaa;
      border-radius: 10px;
      padding: 10px 12px;
      margin-bottom: 16px;
      font-size: 0.88rem;
    }

    button {
      width: 100%;
      border: 0;
      border-radius: 10px;
      padding: 11px 16px;
      font: inherit;
      font-weight: 600;
      cursor: pointer;
      background: var(--accent);
      color: #fff;
    }

    button:hover { background: var(--accent-hover); }
  </style>
</head>
<body>
  <section class="setup-card">
    <h1>KartenStudio einrichten</h1>
    <p class="sub">
      Noch kein Administrator vorhanden. Lege jetzt deinen ersten Admin-Account an – danach wird das Setup automatisch gesperrt.
    </p>

    <?php if ($error !== ''): ?>
      <div class="error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="post" action="setup.php" id="setup-form">
      <div class="field">
        <label for="username">Admin-Benutzername</label>
        <input
          id="username"
          name="username"
          type="text"
          maxlength="32"
          required
          value="<?= htmlspecialchars($usernameInput, ENT_QUOTES, 'UTF-8') ?>"
          placeholder="z. B. admin"
        />
      </div>

      <div class="field">
        <label for="password">Passwort (mind. 8 Zeichen)</label>
        <input id="password" name="password" type="password" minlength="8" maxlength="128" required />
      </div>

      <div class="field">
        <label for="password_confirm">Passwort wiederholen</label>
        <input id="password_confirm" name="password_confirm" type="password" minlength="8" maxlength="128" required />
      </div>

      <button type="submit">Einrichtung abschließen &amp; einloggen</button>
    </form>
  </section>

  <script>
    const setupForm = document.getElementById('setup-form');
    const csrfToken = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
    if (setupForm && csrfToken) {
      setupForm.addEventListener('submit', () => {
        let hidden = setupForm.querySelector('input[name="csrf_token"]');
        if (!hidden) {
          hidden = document.createElement('input');
          hidden.type = 'hidden';
          hidden.name = 'csrf_token';
          setupForm.appendChild(hidden);
        }
        hidden.value = csrfToken;
      });
    }
  </script>
</body>
</html>