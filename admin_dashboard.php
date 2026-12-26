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
if ($currentUser === null) {
    header('Location: welcome.php');
    exit;
}
if (!$auth->isAdmin($currentUser)) {
    http_response_code(403);
    echo 'Zugriff verweigert: Dieses Dashboard ist nur für Administratoren.';
    exit;
}

$csrfToken = Csrf::token();
$message = '';
$error = '';

$defaults = [
    'legal_provider' => '',
    'legal_address'  => '',
    'legal_email'    => '',
    'legal_phone'    => '',
    'legal_domain'   => '',
    'privacy_extra'  => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Csrf::verifyRequest()) {
        $error = 'Ungültiges CSRF-Token.';
    } else {
        $action = (string) ($_POST['admin_action'] ?? '');
        try {
            if ($action === 'save_legal') {
                $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
                $stmtUpsert = $pdo->prepare(
                    'INSERT INTO site_settings (setting_key, setting_value, updated_at)
                     VALUES (:k, :v, :u)
                     ON CONFLICT(setting_key) DO UPDATE SET
                       setting_value = excluded.setting_value,
                       updated_at = excluded.updated_at'
                );

                foreach (array_keys($defaults) as $key) {
                    $val = trim((string) ($_POST[$key] ?? ''));
                    if ($key === 'legal_email' && $val !== '' && filter_var($val, FILTER_VALIDATE_EMAIL) === false) {
                        throw new \InvalidArgumentException('Bitte eine gültige Kontakt-E-Mail für das Impressum eingeben.');
                    }
                    $stmtUpsert->execute([
                        ':k' => $key,
                        ':v' => $val,
                        ':u' => $now,
                    ]);
                }

                $message = 'Impressum- und Datenschutz-Einstellungen gespeichert.';
            } elseif ($action === 'set_role') {
                $targetId = (int) ($_POST['user_id'] ?? 0);
                $newRole = (string) ($_POST['role'] ?? 'user');
                if (!in_array($newRole, ['admin', 'user'], true)) {
                    throw new \InvalidArgumentException('Ungültige Rolle.');
                }
                if ($targetId === (int) $currentUser['id'] && $newRole !== 'admin') {
                    throw new \RuntimeException('Du kannst dir deine eigene Admin-Rolle nicht selbst entziehen.');
                }
                $stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                $stmt->execute([':role' => $newRole, ':id' => $targetId]);
                $message = "Rolle für Benutzer #{$targetId} auf '{$newRole}' aktualisiert.";
            } elseif ($action === 'delete_user') {
                $targetId = (int) ($_POST['user_id'] ?? 0);
                if ($targetId === (int) $currentUser['id']) {
                    throw new \RuntimeException('Du kannst deinen eigenen aktiven Admin-Account hier nicht löschen.');
                }
                $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
                $stmt->execute([':id' => $targetId]);
                $message = "Benutzer #{$targetId} (inkl. zugehöriger Karten) gelöscht.";
            } elseif ($action === 'delete_card') {
                $cardId = trim((string) ($_POST['card_id'] ?? ''));
                if ($cardId === '') {
                    throw new \InvalidArgumentException('Karten-ID fehlt.');
                }
                $stmt = $pdo->prepare('DELETE FROM cards WHERE id = :id');
                $stmt->execute([':id' => $cardId]);
                $message = "Karte '{$cardId}' gelöscht.";
            } elseif ($action === 'toggle_redeemed') {
                $cardId = trim((string) ($_POST['card_id'] ?? ''));
                $stmt = $pdo->prepare('SELECT redeemed FROM cards WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $cardId]);
                $row = $stmt->fetch();
                if ($row === false) {
                    throw new \RuntimeException('Karte nicht gefunden.');
                }
                $next = ((int) $row['redeemed'] === 1) ? 0 : 1;
                $redeemedAt = $next === 1 ? (new \DateTimeImmutable())->format('Y-m-d H:i:s') : null;
                $upd = $pdo->prepare('UPDATE cards SET redeemed = :redeemed, redeemed_at = :redeemed_at WHERE id = :id');
                $upd->execute([':redeemed' => $next, ':redeemed_at' => $redeemedAt, ':id' => $cardId]);
                $message = "Gutschein-Status für Karte '{$cardId}' aktualisiert.";
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$settings = $defaults;
$stmtSettings = $pdo->query('SELECT setting_key, setting_value FROM site_settings');
foreach ($stmtSettings->fetchAll() as $row) {
    $k = (string) ($row['setting_key'] ?? '');
    if (array_key_exists($k, $settings)) {
        $settings[$k] = (string) ($row['setting_value'] ?? '');
    }
}

$usersCount = (int) ($pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() ?: 0);
$cardsCount = (int) ($pdo->query('SELECT COUNT(*) FROM cards')->fetchColumn() ?: 0);
$redeemedCount = (int) ($pdo->query('SELECT COUNT(*) FROM cards WHERE redeemed = 1')->fetchColumn() ?: 0);
$integrity = (string) ($pdo->query('PRAGMA integrity_check')->fetchColumn() ?: 'unbekannt');

$users = $pdo->query(
    'SELECT u.id, u.username, u.email, u.role, u.created_at, COUNT(c.id) AS card_count
     FROM users u
     LEFT JOIN cards c ON c.user_id = u.id
     GROUP BY u.id
     ORDER BY u.id ASC'
)->fetchAll();

$cards = $pdo->query(
    'SELECT c.id, c.user_id, u.username, c.occasion, c.recipient, c.sender, c.gift_code, c.redeemed, c.created_at
     FROM cards c
     LEFT JOIN users u ON u.id = c.user_id
     ORDER BY c.created_at DESC
     LIMIT 200'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin-Dashboard – KartenStudio</title>
  <link rel="stylesheet" href="hig.css" />
  <style>
    .container { max-width: 1240px; margin: 0 auto; padding: 24px 20px 64px; }
    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 14px;
      margin-bottom: 22px;
    }
    .stat { padding: 18px; }
    .stat .label { color: var(--text-secondary); font-size: 0.82rem; }
    .stat .val { font-size: 1.5rem; font-weight: 700; letter-spacing: -0.02em; margin-top: 6px; }

    .panel { padding: 22px; margin-bottom: 22px; overflow-x: auto; }
    h2 { margin: 0 0 14px; font-size: 1.15rem; letter-spacing: -0.015em; }
    .sub { margin: -6px 0 16px; color: var(--text-secondary); font-size: 0.9rem; }

    .row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    @media (max-width: 720px) { .row { grid-template-columns: 1fr; } }
    .field { margin-bottom: 14px; }
    label { display: block; font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 6px; }
    .hig-textarea { min-height: 90px; resize: vertical; }

    table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
    th, td { text-align: left; padding: 11px 8px; border-bottom: 1px solid var(--hairline); }
    th { color: var(--text-secondary); font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; }

    .msg { padding: 11px 14px; border-radius: var(--radius-sm); margin-bottom: 16px; font-size: 0.9rem; }
    .msg.ok { background: rgba(48, 209, 88, 0.14); border: 1px solid rgba(48, 209, 88, 0.35); color: #8ef2a8; }
    .msg.err { background: rgba(255, 69, 58, 0.14); border: 1px solid rgba(255, 69, 58, 0.35); color: #ff9c97; }
  </style>
</head>
<body>
  <header class="hig-bar">
    <div class="hig-bar-inner">
      <div class="hig-brand">
        <span class="hig-brand-dot" aria-hidden="true"></span>
        <span>Admin-Dashboard</span>
      </div>
      <div style="font-size:0.86rem;color:var(--text-secondary);">
        <?= htmlspecialchars((string) $currentUser['username'], ENT_QUOTES, 'UTF-8') ?> • Vollzugriff
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="legal.php" class="hig-btn hig-btn-secondary">Impressum &amp; Datenschutz ansehen</a>
        <a href="index.php" class="hig-btn hig-btn-primary">Zum Editor</a>
        <a href="welcome.php" class="hig-btn hig-btn-secondary">Gastseite</a>
      </div>
    </div>
  </header>

  <div class="container">
    <?php if ($message !== ''): ?>
      <div class="msg ok"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="msg err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <section class="stats">
      <div class="hig-surface stat"><div class="label">Benutzer gesamt</div><div class="val"><?= $usersCount ?></div></div>
      <div class="hig-surface stat"><div class="label">Karten gesamt</div><div class="val"><?= $cardsCount ?></div></div>
      <div class="hig-surface stat"><div class="label">Eingelöste Gutscheine</div><div class="val"><?= $redeemedCount ?></div></div>
      <div class="hig-surface stat"><div class="label">SQLite-Integrität</div><div class="val"><?= htmlspecialchars($integrity, ENT_QUOTES, 'UTF-8') ?></div></div>
    </section>

    <section class="hig-surface panel">
      <h2>Impressum &amp; Datenschutz (Instanz-Einstellungen)</h2>
      <p class="sub">Diese Angaben werden in der SQLite-Datenbank gespeichert und auf <code>legal.php</code> angezeigt – ideal, wenn andere den Code ebenfalls nutzen.</p>

      <form method="post" action="admin_dashboard.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
        <input type="hidden" name="admin_action" value="save_legal" />

        <div class="row">
          <div class="field">
            <label for="legal_provider">Anbieter / Verantwortliche Person</label>
            <input id="legal_provider" name="legal_provider" type="text" maxlength="160" class="hig-input" value="<?= htmlspecialchars($settings['legal_provider'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Name oder Organisation" />
          </div>
          <div class="field">
            <label for="legal_email">Kontakt-E-Mail</label>
            <input id="legal_email" name="legal_email" type="email" maxlength="160" class="hig-input" value="<?= htmlspecialchars($settings['legal_email'], ENT_QUOTES, 'UTF-8') ?>" placeholder="kontakt@beispiel.de" />
          </div>
        </div>

        <div class="row">
          <div class="field">
            <label for="legal_phone">Telefon (optional)</label>
            <input id="legal_phone" name="legal_phone" type="text" maxlength="60" class="hig-input" value="<?= htmlspecialchars($settings['legal_phone'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Optional" />
          </div>
          <div class="field">
            <label for="legal_domain">Projekt / Domain (optional)</label>
            <input id="legal_domain" name="legal_domain" type="text" maxlength="160" class="hig-input" value="<?= htmlspecialchars($settings['legal_domain'], ENT_QUOTES, 'UTF-8') ?>" placeholder="z. B. https://ks.beispiel.de" />
          </div>
        </div>

        <div class="field">
          <label for="legal_address">Anschrift</label>
          <textarea id="legal_address" name="legal_address" maxlength="400" class="hig-textarea" placeholder="Straße und Hausnummer, PLZ Ort, Region/Land"><?= htmlspecialchars($settings['legal_address'], ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="field">
          <label for="privacy_extra">Zusätzliche Datenschutzhinweise für diese Instanz (optional)</label>
          <textarea id="privacy_extra" name="privacy_extra" maxlength="1500" class="hig-textarea" placeholder="z. B. Hinweise zu Backups, Hosting oder besonderen Funktionen"><?= htmlspecialchars($settings['privacy_extra'], ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <button type="submit" class="hig-btn hig-btn-primary">Rechtstexte speichern</button>
      </form>
    </section>

    <section class="hig-surface panel">
      <h2>Alle Benutzer</h2>
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Benutzername</th>
            <th>E-Mail</th>
            <th>Rolle</th>
            <th>Karten</th>
            <th>Aktionen</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td>#<?= (int) $u['id'] ?></td>
              <td><?= htmlspecialchars((string) $u['username'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string) ($u['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string) $u['role'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= (int) $u['card_count'] ?></td>
              <td style="display:flex;gap:6px;flex-wrap:wrap;">
                <form method="post" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                  <input type="hidden" name="admin_action" value="set_role" />
                  <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>" />
                  <input type="hidden" name="role" value="<?= ((string) $u['role']) === 'admin' ? 'user' : 'admin' ?>" />
                  <button type="submit" class="hig-btn hig-btn-secondary" style="padding:6px 10px;font-size:0.8rem;">
                    <?= ((string) $u['role']) === 'admin' ? 'Auf User' : 'Zum Admin' ?>
                  </button>
                </form>
                <?php if ((int) $u['id'] !== (int) $currentUser['id']): ?>
                  <form method="post" style="display:inline;" onsubmit="return confirm('Benutzer wirklich löschen?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                    <input type="hidden" name="admin_action" value="delete_user" />
                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>" />
                    <button type="submit" class="hig-btn hig-btn-danger" style="padding:6px 10px;font-size:0.8rem;">Löschen</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <section class="hig-surface panel">
      <h2>Alle Karten (systemweit)</h2>
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Besitzer</th>
            <th>Empfänger</th>
            <th>Anlass</th>
            <th>Gutschein</th>
            <th>Aktionen</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($cards as $c): ?>
            <tr>
              <td><?= htmlspecialchars((string) $c['id'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string) ($c['username'] ?? ('#' . $c['user_id'])), ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string) $c['recipient'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string) $c['occasion'], ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <?php if ((string) $c['gift_code'] !== ''): ?>
                  <?= htmlspecialchars((string) $c['gift_code'], ENT_QUOTES, 'UTF-8') ?>
                  (<?= ((int) $c['redeemed'] === 1) ? 'Eingelöst' : 'Offen' ?>)
                <?php else: ?>
                  –
                <?php endif; ?>
              </td>
              <td style="display:flex;gap:6px;flex-wrap:wrap;">
                <a href="index.php?id=<?= urlencode((string) $c['id']) ?>" class="hig-btn hig-btn-secondary" style="padding:6px 10px;font-size:0.8rem;">Öffnen</a>
                <?php if ((string) $c['gift_code'] !== ''): ?>
                  <form method="post" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                    <input type="hidden" name="admin_action" value="toggle_redeemed" />
                    <input type="hidden" name="card_id" value="<?= htmlspecialchars((string) $c['id'], ENT_QUOTES, 'UTF-8') ?>" />
                    <button type="submit" class="hig-btn hig-btn-secondary" style="padding:6px 10px;font-size:0.8rem;">Status wechseln</button>
                  </form>
                <?php endif; ?>
                <form method="post" style="display:inline;" onsubmit="return confirm('Karte wirklich löschen?');">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                  <input type="hidden" name="admin_action" value="delete_card" />
                  <input type="hidden" name="card_id" value="<?= htmlspecialchars((string) $c['id'], ENT_QUOTES, 'UTF-8') ?>" />
                  <button type="submit" class="hig-btn hig-btn-danger" style="padding:6px 10px;font-size:0.8rem;">Löschen</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</body>
</html>