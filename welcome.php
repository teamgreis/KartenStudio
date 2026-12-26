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
  <title>Willkommen – KartenStudio</title>
  <link rel="stylesheet" href="hig.css" />
  <style>
    .wrap {
      max-width: 1160px;
      margin: 0 auto;
      padding: 36px 20px 64px;
    }

    .hero {
      display: grid;
      grid-template-columns: 1.2fr 0.92fr;
      gap: 28px;
      align-items: center;
      margin-bottom: 28px;
    }

    @media (max-width: 920px) {
      .hero { grid-template-columns: 1fr; }
    }

    .eyebrow {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 6px 12px;
      border-radius: 999px;
      background: rgba(10, 132, 255, 0.14);
      border: 1px solid rgba(10, 132, 255, 0.34);
      color: #8cc4ff;
      font-size: 0.8rem;
      font-weight: 600;
      margin-bottom: 16px;
    }

    h1 {
      margin: 0 0 12px;
      font-size: clamp(2.1rem, 4vw, 2.9rem);
      line-height: 1.12;
      letter-spacing: -0.025em;
    }

    .lead {
      margin: 0 0 24px;
      color: var(--text-secondary);
      font-size: 1.02rem;
      line-height: 1.58;
    }

    .sample-card {
      border-radius: var(--radius-xl);
      padding: 28px;
      min-height: 285px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      background: linear-gradient(135deg, #1f3d7a, #4c2369 56%, #151e36);
      border: 1px solid rgba(255, 255, 255, 0.2);
      box-shadow: var(--shadow-lg);
    }

    .auth-card { padding: 24px; }

    .seg {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px;
      padding: 4px;
      border-radius: 12px;
      background: var(--surface-strong);
      border: 1px solid var(--hairline);
      margin-bottom: 18px;
    }

    .seg button {
      border: 0;
      border-radius: 9px;
      padding: 9px;
      font: inherit;
      font-size: 0.9rem;
      font-weight: 600;
      color: var(--text-secondary);
      background: transparent;
      cursor: pointer;
    }

    .seg button.active {
      background: var(--accent);
      color: #fff;
    }

    .field { margin-bottom: 14px; }
    label { display: block; font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 6px; }

    .error {
      background: rgba(255, 69, 58, 0.14);
      border: 1px solid rgba(255, 69, 58, 0.35);
      color: #ff9c97;
      border-radius: var(--radius-sm);
      padding: 10px 12px;
      margin-bottom: 14px;
      font-size: 0.88rem;
    }

    .grid-3 {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 16px;
    }

    .tile { padding: 20px; }
    .tile h2 { margin: 0 0 8px; font-size: 1.05rem; letter-spacing: -0.015em; }
    .tile p { margin: 0; color: var(--text-secondary); font-size: 0.9rem; line-height: 1.5; }

    .footer {
      margin-top: 28px;
      padding-top: 18px;
      border-top: 1px solid var(--hairline);
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      color: var(--text-secondary);
      font-size: 0.86rem;
    }

    .footer a {
      color: var(--text-secondary);
      text-decoration: none;
    }

    .footer a:hover {
      color: var(--text);
      text-decoration: underline;
    }
  </style>
</head>
<body>
  <header class="hig-bar">
    <div class="hig-bar-inner">
      <div class="hig-brand">
        <span class="hig-brand-dot" aria-hidden="true"></span>
        <span>KartenStudio</span>
      </div>
      <div style="display:flex;align-items:center;gap:10px;">
        <a href="legal.php" class="hig-btn hig-btn-secondary" style="padding:7px 12px;font-size:0.82rem;">Impressum &amp; Datenschutz</a>
        <div class="hig-btn-secondary hig-btn" style="padding:7px 12px;font-size:0.82rem;cursor:default;">Gastzugang</div>
      </div>
    </div>
  </header>

  <div class="wrap">
    <section class="hero">
      <div>
        <span class="eyebrow">Persönliche Karten &amp; Gutscheine</span>
        <h1>Klar gestaltet. Direkt geteilt.</h1>
        <p class="lead">
          Erstelle digitale Karten für Grüße, Geburtstage, Feiertage und Gutscheine – mit Live-Vorschau,
          aufdeckbaren Codes, Ablaufdaten und sicherer Speicherung in SQLite.
        </p>

        <div class="sample-card">
          <div>
            <div style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.08em;opacity:0.82;">Beispiel-Bühne</div>
            <h2 style="margin:10px 0 8px;font-size:1.55rem;letter-spacing:-0.02em;">Für dich</h2>
            <p style="margin:0;line-height:1.56;opacity:0.94;">
              „Ein kleiner Gruß mit klarer Typografie, ruhigen Flächen und direktem Link zum Teilen.“
            </p>
          </div>
          <div style="text-align:right;font-style:italic;opacity:0.88;">Von KartenStudio</div>
        </div>
      </div>

      <div class="hig-surface auth-card">
        <div class="seg" role="tablist" aria-label="Anmeldung oder Registrierung">
          <button type="button" id="tab-login" class="<?= $mode === 'login' ? 'active' : '' ?>">Anmelden</button>
          <button type="button" id="tab-register" class="<?= $mode === 'register' ? 'active' : '' ?>">Registrieren</button>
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
              class="hig-input"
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
              class="hig-input"
              value="<?= htmlspecialchars($emailVal, ENT_QUOTES, 'UTF-8') ?>"
              placeholder="name@beispiel.de"
            />
          </div>

          <div class="field">
            <label for="password">Passwort (mind. 8 Zeichen)</label>
            <input id="password" name="password" type="password" minlength="8" maxlength="128" class="hig-input" required />
          </div>

          <button type="submit" class="hig-btn hig-btn-primary" style="width:100%;" id="submit-auth-btn">
            <?= $mode === 'register' ? 'Konto erstellen & starten' : 'Einloggen' ?>
          </button>
        </form>
      </div>
    </section>

    <section class="grid-3">
      <div class="hig-surface tile">
        <h2>Direkte Live-Vorschau</h2>
        <p>Farbwelten, Schriftarten, Rahmenstile und Textvorlagen wirken sofort auf der Karte.</p>
      </div>
      <div class="hig-surface tile">
        <h2>Gutscheine &amp; Fristen</h2>
        <p>Codes verdeckt halten, Ablaufdaten prüfen und Einlösestatus übersichtlich filtern.</p>
      </div>
      <div class="hig-surface tile">
        <h2>Klare Rollen &amp; E-Mail</h2>
        <p>Eindeutige E-Mail-Pflicht bei der Registrierung und ein eigener geschützter Admin-Bereich.</p>
      </div>
    </section>

    <footer class="footer">
      <span>KartenStudio</span>
      <div style="display:flex;gap:16px;">
        <a href="legal.php#impressum">Impressum</a>
        <a href="legal.php#datenschutz">Datenschutz</a>
        <a href="legal.php#nutzung">Nutzungshinweise</a>
      </div>
    </footer>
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