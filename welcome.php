<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Csrf.php';

session_start();

$pdo = Database::connect();
if (Database::isSetupRequired($pdo)) {
    header('Location: setup.php');
    exit;
}

$auth = new Auth($pdo);
$currentUser = $auth->currentUser();
if ($currentUser !== null) {
    header('Location: index.php');
    exit;
}

$csrfToken = Csrf::token();
$mode = (($_GET['mode'] ?? 'login') === 'register') ? 'register' : 'login';
$error = '';
$usernameVal = '';
$emailVal = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Csrf::verifyRequest()) {
        $error = 'Ungültiges CSRF-Token. Bitte Seite neu laden.';
    } else {
        $action = (string) ($_POST['auth_action'] ?? 'login');
        $mode = $action === 'register' ? 'register' : 'login';
        $usernameVal = trim((string) ($_POST['username'] ?? ''));
        $emailVal = trim((string) ($_POST['email'] ?? ''));
        $passwordVal = (string) ($_POST['password'] ?? '');

        try {
            if ($action === 'register') {
                $auth->register($usernameVal, $emailVal, $passwordVal);
            } else {
                $auth->login($usernameVal, $passwordVal);
            }
            header('Location: index.php');
            exit;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Willkommen bei KartenStudio</title>
  <style>
    :root {
      --bg: #0c1018;
      --panel: rgba(23, 28, 40, 0.92);
      --panel-2: #1f2739;
      --text: #f4f7fd;
      --muted: #9aa6c2;
      --accent: #6c8cff;
      --accent-2: #9b6cff;
      --border: rgba(255, 255, 255, 0.12);
      --radius: 18px;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at 12% 14%, rgba(108, 140, 255, 0.28), transparent 42%),
        radial-gradient(circle at 88% 22%, rgba(155, 108, 255, 0.22), transparent 45%),
        var(--bg);
    }

    .wrap {
      max-width: 1120px;
      margin: 0 auto;
      padding: 32px 20px 64px;
    }

    .hero {
      display: grid;
      grid-template-columns: 1.2fr 0.9fr;
      gap: 28px;
      align-items: center;
      margin-bottom: 36px;
    }

    @media (max-width: 900px) {
      .hero { grid-template-columns: 1fr; }
    }

    .pill {
      display: inline-block;
      padding: 6px 12px;
      border-radius: 999px;
      background: rgba(108, 140, 255, 0.16);
      border: 1px solid rgba(108, 140, 255, 0.35);
      color: #c7d4ff;
      font-size: 0.82rem;
      margin-bottom: 14px;
    }

    h1 {
      margin: 0 0 12px;
      font-size: clamp(2rem, 4vw, 2.8rem);
      line-height: 1.15;
    }

    .lead {
      margin: 0 0 22px;
      color: var(--muted);
      font-size: 1.02rem;
      line-height: 1.6;
    }

    .showcase-card {
      border-radius: 22px;
      padding: 26px;
      min-height: 290px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      background: linear-gradient(135deg, #273d74, #4b2568 55%, #192238);
      border: 1px solid rgba(255, 255, 255, 0.2);
      box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
    }

    .auth-box {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 24px;
      box-shadow: 0 20px 45px rgba(0, 0, 0, 0.35);
    }

    .tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 8px;
      margin-bottom: 18px;
    }

    .tab-btn {
      padding: 10px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--panel-2);
      color: var(--muted);
      font: inherit;
      font-weight: 600;
      cursor: pointer;
    }

    .tab-btn.active {
      background: linear-gradient(135deg, var(--accent), var(--accent-2));
      color: #fff;
      border-color: transparent;
    }

    .field { margin-bottom: 14px; }
    label { display: block; font-size: 0.85rem; color: var(--muted); margin-bottom: 6px; }

    input {
      width: 100%;
      padding: 10px 12px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--panel-2);
      color: var(--text);
      font: inherit;
    }

    .submit-btn {
      width: 100%;
      padding: 11px 16px;
      border: 0;
      border-radius: 10px;
      background: var(--accent);
      color: #fff;
      font: inherit;
      font-weight: 700;
      cursor: pointer;
    }

    .error {
      background: rgba(255, 107, 107, 0.14);
      border: 1px solid rgba(255, 107, 107, 0.35);
      color: #ffb2b2;
      border-radius: 10px;
      padding: 10px 12px;
      margin-bottom: 14px;
      font-size: 0.88rem;
    }

    .features {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
      gap: 16px;
    }

    .feature {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 18px;
    }

    .feature h2 { margin: 0 0 8px; font-size: 1.05rem; }
    .feature p { margin: 0; color: var(--muted); font-size: 0.9rem; line-height: 1.5; }
  </style>
</head>
<body>
  <div class="wrap">
    <section class="hero">
      <div>
        <span class="pill">KartenStudio • Digitale Karten &amp; Gutscheine</span>
        <h1>Gestalte Karten, die in Erinnerung bleiben.</h1>
        <p class="lead">
          Erstelle persönliche Gruß-, Geburtstags-, Weihnachts- und Gutscheinkarten mit Live-Vorschau,
          Gutscheincodes, Ablaufdaten und Druckansicht – sicher gespeichert in deiner SQLite-Datenbank.
        </p>

        <div class="showcase-card">
          <div>
            <div style="font-size:0.78rem;letter-spacing:0.08em;text-transform:uppercase;opacity:0.85;">Live-Beispiel</div>
            <h2 style="margin:10px 0 8px;font-size:1.5rem;">Für dich</h2>
            <p style="margin:0;line-height:1.55;opacity:0.94;">
              „Ein kleiner Gruß zwischendurch – mit eigenem Design, aufdeckbarem Gutscheincode und direktem Link zum Teilen.“
            </p>
          </div>
          <div style="text-align:right;font-style:italic;opacity:0.88;">Von deinem KartenStudio</div>
        </div>
      </div>

      <div class="auth-box">
        <div class="tabs">
          <button type="button" id="tab-login" class="tab-btn <?= $mode === 'login' ? 'active' : '' ?>">Anmelden</button>
          <button type="button" id="tab-register" class="tab-btn <?= $mode === 'register' ? 'active' : '' ?>">Registrieren</button>
        </div>

        <?php if ($error !== ''): ?>
          <div class="error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="post" action="welcome.php" id="guest-auth-form">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
          <input type="hidden" name="auth_action" id="auth-action-input" value="<?= htmlspecialchars($mode, ENT_QUOTES, 'UTF-8') ?>" />

          <div class="field">
            <label for="username" id="username-label"><?= $mode === 'register' ? 'Benutzername' : 'Benutzername oder E-Mail' ?></label>
            <input
              id="username"
              name="username"
              type="text"
              maxlength="160"
              required
              value="<?= htmlspecialchars($usernameVal, ENT_QUOTES, 'UTF-8') ?>"
              placeholder="<?= $mode === 'register' ? 'z. B. alex_kreativ' : 'Benutzername oder E-Mail' ?>"
            />
          </div>

          <div class="field" id="email-field" <?= $mode === 'register' ? '' : 'hidden' ?>>
            <label for="email">E-Mail-Adresse (Pflichtfeld, eindeutig)</label>
            <input
              id="email"
              name="email"
              type="email"
              maxlength="160"
              value="<?= htmlspecialchars($emailVal, ENT_QUOTES, 'UTF-8') ?>"
              placeholder="name@beispiel.de"
            />
          </div>

          <div class="field">
            <label for="password">Passwort (mind. 8 Zeichen)</label>
            <input id="password" name="password" type="password" minlength="8" maxlength="128" required />
          </div>

          <button type="submit" class="submit-btn" id="submit-auth-btn">
            <?= $mode === 'register' ? 'Konto erstellen & starten' : 'Einloggen' ?>
          </button>
        </form>
      </div>
    </section>

    <section class="features">
      <div class="feature">
        <h2>Persönliche Designs</h2>
        <p>Wähle Anlass, Farbwelt, Stil und Vorlagen und sehe jede Änderung sofort in der Vorschau.</p>
      </div>
      <div class="feature">
        <h2>Gutscheine &amp; Fristen</h2>
        <p>Füge Codes mit Aufdeck-Schutz, Ablaufdatum und Einlösestatus hinzu – übersichtlich filterbar.</p>
      </div>
      <div class="feature">
        <h2>Klar getrennte Rollen</h2>
        <p>Jedes Konto nutzt eine eindeutige E-Mail-Adresse; Administratoren erhalten einen eigenen geschützten Bereich.</p>
      </div>
    </section>
  </div>

  <script>
    const tabLogin = document.getElementById('tab-login');
    const tabRegister = document.getElementById('tab-register');
    const actionInput = document.getElementById('auth-action-input');
    const emailField = document.getElementById('email-field');
    const emailInput = document.getElementById('email');
    const usernameLabel = document.getElementById('username-label');
    const usernameInput = document.getElementById('username');
    const submitBtn = document.getElementById('submit-auth-btn');

    function setMode(nextMode) {
      const isReg = nextMode === 'register';
      actionInput.value = isReg ? 'register' : 'login';
      tabLogin.classList.toggle('active', !isReg);
      tabRegister.classList.toggle('active', isReg);
      emailField.hidden = !isReg;
      emailInput.required = isReg;
      usernameLabel.textContent = isReg ? 'Benutzername' : 'Benutzername oder E-Mail';
      usernameInput.placeholder = isReg ? 'z. B. alex_kreativ' : 'Benutzername oder E-Mail';
      submitBtn.textContent = isReg ? 'Konto erstellen & starten' : 'Einloggen';
    }

    tabLogin.addEventListener('click', () => setMode('login'));
    tabRegister.addEventListener('click', () => setMode('register'));
    setMode(actionInput.value);
  </script>
</body>
</html>