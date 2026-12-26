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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Csrf::verifyRequest()) {
        $error = 'Ungültiges CSRF-Token.';
    } else {
        $action = (string) ($_POST['admin_action'] ?? '');
        try {
            if ($action === 'set_role') {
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
  <title>KartenStudio – Admin-Dashboard</title>
  <style>
    :root {
      --bg: #0c1018;
      --panel: #151b28;
      --panel-2: #1d2536;
      --text: #f3f6fc;
      --muted: #9aa6c2;
      --accent: #6c8cff;
      --border: rgba(255, 255, 255, 0.11);
      --radius: 16px;
    }

    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg);
      color: var(--text);
    }

    .container { max-width: 1240px; margin: 0 auto; padding: 24px 20px 64px; }
    .topbar {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      margin-bottom: 22px;
    }
    .nav-links { display: flex; gap: 10px; flex-wrap: wrap; }
    .link-btn {
      display: inline-block;
      padding: 9px 14px;
      border-radius: 10px;
      text-decoration: none;
      font-weight: 600;
      background: var(--panel-2);
      color: var(--text);
      border: 1px solid var(--border);
    }
    .link-btn.primary { background: var(--accent); border-color: transparent; color: #fff; }

    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
      gap: 14px;
      margin-bottom: 22px;
    }
    .stat {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 16px;
    }
    .stat .label { color: var(--muted); font-size: 0.82rem; }
    .stat .val { font-size: 1.4rem; font-weight: 700; margin-top: 6px; }

    .panel {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 20px;
      margin-bottom: 22px;
      overflow-x: auto;
    }

    table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
    th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--border); }
    th { color: var(--muted); font-size: 0.8rem; text-transform: uppercase; }

    button {
      border: 0;
      border-radius: 8px;
      padding: 6px 10px;
      font: inherit;
      font-size: 0.82rem;
      font-weight: 600;
      cursor: pointer;
      background: var(--panel-2);
      color: var(--text);
      border: 1px solid var(--border);
    }
    button.danger {
      background: rgba(255, 107, 107, 0.16);
      color: #ffaaaa;
      border-color: rgba(255, 107, 107, 0.35);
    }

    .msg { padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; }
    .msg.ok { background: rgba(68, 196, 130, 0.15); border: 1px solid rgba(68, 196, 130, 0.35); color: #a7f0c7; }
    .msg.err { background: rgba(255, 107, 107, 0.15); border: 1px solid rgba(255, 107, 107, 0.35); color: #ffb2b2; }
  </style>
</head>
<body>
  <div class="container">
    <div class="topbar">
      <div>
        <h1 style="margin:0;">Admin-Dashboard</h1>
        <div style="color:var(--muted);font-size:0.9rem;">Angemeldet als <?= htmlspecialchars((string) $currentUser['username'], ENT_QUOTES, 'UTF-8') ?> (Vollzugriff)</div>
      </div>
      <div class="nav-links">
        <a href="index.php" class="link-btn primary">Zum Karten-Editor</a>
        <a href="welcome.php" class="link-btn">Gastseite ansehen</a>
      </div>
    </div>

    <?php if ($message !== ''): ?>
      <div class="msg ok"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="msg err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <section class="stats">
      <div class="stat"><div class="label">Benutzer gesamt</div><div class="val"><?= $usersCount ?></div></div>
      <div class="stat"><div class="label">Karten gesamt</div><div class="val"><?= $cardsCount ?></div></div>
      <div class="stat"><div class="label">Eingelöste Gutscheine</div><div class="val"><?= $redeemedCount ?></div></div>
      <div class="stat"><div class="label">SQLite-Integrität</div><div class="val"><?= htmlspecialchars($integrity, ENT_QUOTES, 'UTF-8') ?></div></div>
    </section>

    <section class="panel">
      <h2 style="margin-top:0;">Alle Benutzer (inkl. eindeutiger E-Mail)</h2>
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
                  <button type="submit"><?= ((string) $u['role']) === 'admin' ? 'Auf User' : 'Zum Admin' ?></button>
                </form>
                <?php if ((int) $u['id'] !== (int) $currentUser['id']): ?>
                  <form method="post" style="display:inline;" onsubmit="return confirm('Benutzer wirklich löschen?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                    <input type="hidden" name="admin_action" value="delete_user" />
                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>" />
                    <button type="submit" class="danger">Löschen</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <section class="panel">
      <h2 style="margin-top:0;">Alle Karten (systemweit)</h2>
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
                <a href="index.php?id=<?= urlencode((string) $c['id']) ?>" class="link-btn" style="padding:5px 9px;font-size:0.8rem;">Öffnen</a>
                <?php if ((string) $c['gift_code'] !== ''): ?>
                  <form method="post" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                    <input type="hidden" name="admin_action" value="toggle_redeemed" />
                    <input type="hidden" name="card_id" value="<?= htmlspecialchars((string) $c['id'], ENT_QUOTES, 'UTF-8') ?>" />
                    <button type="submit">Status wechseln</button>
                  </form>
                <?php endif; ?>
                <form method="post" style="display:inline;" onsubmit="return confirm('Karte wirklich löschen?');">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" />
                  <input type="hidden" name="admin_action" value="delete_card" />
                  <input type="hidden" name="card_id" value="<?= htmlspecialchars((string) $c['id'], ENT_QUOTES, 'UTF-8') ?>" />
                  <button type="submit" class="danger">Löschen</button>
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