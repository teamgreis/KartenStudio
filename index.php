<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/CardStore.php';
require_once __DIR__ . '/Csrf.php';

session_start();

$pdo = Database::connect();
if (Database::isSetupRequired($pdo)) {
    header('Location: setup.php');
    exit;
}

$auth = new Auth($pdo);
$store = new CardStore($pdo);

$currentUser = $auth->currentUser();
if ($currentUser === null) {
    header('Location: welcome.php');
    exit;
}

$isAdmin = $auth->isAdmin($currentUser);
$cardId = $_GET['id'] ?? null;
$initialCard = is_string($cardId) && $cardId !== '' ? $store->find($cardId) : null;
$csrfToken = Csrf::token();

$initialJson = json_encode(
    $initialCard,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
$userJson = json_encode(
    $currentUser,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
$csrfJson = json_encode(
    $csrfToken,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>KartenStudio – Digitale Karten mit PHP &amp; SQLite</title>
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
    }

    .app {
      max-width: 1200px;
      margin: 0 auto;
      padding: 24px 18px 48px;
      display: grid;
      grid-template-columns: 1fr 1.15fr;
      gap: 24px;
      align-items: start;
    }

    .full-span { grid-column: 1 / -1; }

    @media (max-width: 900px) {
      .app { grid-template-columns: 1fr; }
      .full-span { grid-column: auto; }
    }

    .panel {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 20px;
      box-shadow: 0 18px 40px rgba(0, 0, 0, 0.35);
    }

    .auth-bar {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 14px;
    }

    .auth-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      align-items: center;
    }

    .link-btn {
      display: inline-block;
      padding: 9px 14px;
      border-radius: 10px;
      text-decoration: none;
      font-weight: 600;
      background: var(--accent);
      color: #fff;
    }

    h1 { margin: 0 0 6px; font-size: 1.45rem; }
    h2 { margin: 0 0 12px; font-size: 1.15rem; }
    .sub { margin: 0 0 18px; color: var(--muted); font-size: 0.92rem; }

    .field { margin-bottom: 14px; }
    label { display: block; font-size: 0.85rem; color: var(--muted); margin-bottom: 6px; }

    input[type="text"],
    input[type="search"],
    input[type="date"],
    select,
    textarea {
      width: 100%;
      background: var(--panel-2);
      border: 1px solid var(--border);
      color: var(--text);
      border-radius: 10px;
      padding: 10px 12px;
      font: inherit;
    }

    textarea { min-height: 105px; resize: vertical; }

    .row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .row-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
    @media (max-width: 720px) { .row, .row-3 { grid-template-columns: 1fr; } }

    .check-inline {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      color: var(--text);
      font-size: 0.9rem;
      cursor: pointer;
    }

    .template-bar { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }

    .template-btn {
      background: var(--panel-2);
      color: var(--muted);
      border: 1px solid var(--border);
      padding: 6px 10px;
      border-radius: 8px;
      font-size: 0.8rem;
      font-weight: 500;
    }

    .template-btn:hover { color: var(--text); border-color: rgba(255, 255, 255, 0.25); }

    .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 16px; }

    button {
      border: 0;
      border-radius: 10px;
      padding: 10px 16px;
      font: inherit;
      font-weight: 600;
      cursor: pointer;
      transition: transform 0.12s ease, background 0.15s ease;
    }

    button:active { transform: scale(0.98); }

    .btn-primary { background: var(--accent); color: #fff; }
    .btn-primary:hover { background: var(--accent-hover); }

    .btn-secondary {
      background: var(--panel-2);
      color: var(--text);
      border: 1px solid var(--border);
    }

    .btn-danger {
      background: rgba(255, 107, 107, 0.16);
      color: #ff9e9e;
      border: 1px solid rgba(255, 107, 107, 0.35);
      padding: 6px 10px;
      font-size: 0.82rem;
    }

    .status { margin-top: 12px; font-size: 0.88rem; min-height: 20px; color: #9cd6b0; }
    .status.error { color: #ff8a8a; }

    .share-box { margin-top: 12px; display: none; gap: 8px; align-items: center; }
    .share-box.visible { display: flex; }

    .stage {
      position: relative;
      overflow: hidden;
      border-radius: 20px;
      padding: 28px;
      min-height: 360px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      border: 1px solid rgba(255, 255, 255, 0.18);
      background: linear-gradient(135deg, #253b6e, #1a243d);
      transition: background 0.3s ease, border-color 0.25s ease;
    }

    .stage[data-theme="greeting"]  { background: linear-gradient(135deg, #253b6e, #1a243d); }
    .stage[data-theme="christmas"] { background: linear-gradient(135deg, #1b4d3e, #5e1924); }
    .stage[data-theme="birthday"]  { background: linear-gradient(135deg, #57276b, #243b7a); }
    .stage[data-theme="gift"]      { background: linear-gradient(135deg, #593b14, #262247); }
    .stage[data-theme="ocean"]     { background: linear-gradient(135deg, #164e63, #1e3a8a); }
    .stage[data-theme="sunset"]    { background: linear-gradient(135deg, #9a3412, #831843); }
    .stage[data-theme="forest"]    { background: linear-gradient(135deg, #14532d, #1e293b); }
    .stage[data-theme="berry"]     { background: linear-gradient(135deg, #6b21a8, #1e1b4b); }

    .stage[data-font="serif"]   { font-family: Georgia, "Times New Roman", serif; }
    .stage[data-font="mono"]    { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
    .stage[data-font="rounded"] { font-family: "Trebuchet MS", "Segoe UI", rounded, sans-serif; }

    .stage[data-frame="bold"]   { border-width: 3px; border-color: rgba(255, 255, 255, 0.42); }
    .stage[data-frame="glass"]  { box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.22), 0 20px 50px rgba(0, 0, 0, 0.45); }
    .stage[data-frame="dashed"] { border-style: dashed; border-width: 2px; border-color: rgba(255, 255, 255, 0.45); }

    #particles {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      pointer-events: none;
    }

    .card-content { position: relative; z-index: 1; }

    .badge {
      display: inline-block;
      font-size: 0.78rem;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      padding: 5px 10px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      margin-bottom: 14px;
    }

    .recipient {
      font-size: 1.5rem;
      font-weight: 700;
      margin: 0 0 12px;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }

    .message {
      font-size: 1.02rem;
      line-height: 1.55;
      margin: 0 0 18px;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }

    .gift-wrap {
      position: relative;
      display: inline-flex;
      align-items: center;
      min-width: 190px;
      min-height: 40px;
      border-radius: 12px;
      overflow: hidden;
      border: 1px dashed rgba(255, 255, 255, 0.45);
      background: rgba(0, 0, 0, 0.28);
      padding: 8px 14px;
      font-weight: 700;
      letter-spacing: 0.05em;
    }

    .gift-wrap[hidden] { display: none; }

    .gift-cover {
      position: absolute;
      inset: 0;
      background: #cfd6e8;
      color: #151924;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 0 12px;
      font-size: 0.82rem;
      font-weight: 700;
      cursor: pointer;
      user-select: none;
      transition: opacity 0.25s ease;
    }

    .gift-cover.revealed {
      opacity: 0;
      pointer-events: none;
    }

    .expiry-note {
      margin-top: 12px;
      font-size: 0.85rem;
      color: rgba(255, 255, 255, 0.85);
    }

    .expiry-note[hidden] { display: none; }
    .expiry-note.expired { color: #ffb3b3; font-weight: 600; }

    .sender {
      position: relative;
      z-index: 1;
      text-align: right;
      font-style: italic;
      color: rgba(255, 255, 255, 0.88);
      margin-top: 20px;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }

    .filter-row {
      display: grid;
      grid-template-columns: 1.6fr 1fr 1fr auto;
      gap: 12px;
      margin-bottom: 14px;
      align-items: center;
    }

    @media (max-width: 820px) { .filter-row { grid-template-columns: 1fr; } }

    .recent-list {
      list-style: none;
      margin: 0;
      padding: 0;
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
      gap: 12px;
    }

    .recent-item {
      background: var(--panel-2);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 12px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 10px;
    }

    .recent-title { font-weight: 700; margin-bottom: 4px; overflow-wrap: anywhere; }
    .recent-meta { font-size: 0.8rem; color: var(--muted); }
    .recent-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; }
  </style>
</head>
<body>
  <main class="app">
    <section id="auth-panel" class="panel full-span">
      <div class="auth-bar">
        <div>
          <h2 style="margin:0 0 4px;">Benutzerkonto</h2>
          <div id="auth-state" class="recent-meta"></div>
        </div>

        <div class="auth-actions">
          <?php if ($isAdmin): ?>
            <a href="admin_dashboard.php" class="link-btn">Eigenes Admin-Dashboard</a>
          <?php endif; ?>
          <button type="button" id="logout-btn" class="btn-secondary">Logout</button>
        </div>
      </div>
      <div id="auth-status" class="status" role="status"></div>
    </section>

    <section id="editor-panel" class="panel">
      <h1>KartenStudio</h1>
      <p class="sub">SQLite-Datenbank wird automatisch und sicher initialisiert.</p>

      <form id="card-form">
        <div class="field">
          <label for="occasion">Anlass</label>
          <select id="occasion" name="occasion">
            <option value="greeting">Grußkarte</option>
            <option value="christmas">Weihnachtskarte</option>
            <option value="birthday">Geburtstagskarte</option>
            <option value="gift">Geschenk- / Gutscheinkarte</option>
          </select>
        </div>

        <div class="row">
          <div class="field">
            <label for="recipient">Für (Empfänger)</label>
            <input id="recipient" name="recipient" type="text" maxlength="80" placeholder="z. B. Mia" required />
          </div>
          <div class="field">
            <label for="sender">Von (Absender)</label>
            <input id="sender" name="sender" type="text" maxlength="80" placeholder="z. B. Jonas" />
          </div>
        </div>

        <div class="field">
          <label for="message">Nachricht</label>
          <textarea id="message" name="message" maxlength="600" placeholder="Schreibe deine persönliche Nachricht..." required></textarea>
          <div id="template-bar" class="template-bar" aria-label="Text-Vorlagen"></div>
        </div>

        <div class="row">
          <div class="field">
            <label for="gift_code">Optionaler Gutschein- / Geschenkcode</label>
            <input id="gift_code" name="gift_code" type="text" maxlength="40" placeholder="z. B. FREIER-EINTRITT-2026" />
          </div>
          <div class="field">
            <label for="expires_at">Ablaufdatum (optional)</label>
            <input id="expires_at" name="expires_at" type="date" />
          </div>
        </div>

        <div class="row-3">
          <div class="field">
            <label for="theme">Farb-Preset</label>
            <select id="theme" name="theme">
              <option value="auto">Passend zum Anlass</option>
              <option value="ocean">Ozeanblau</option>
              <option value="sunset">Sonnenuntergang</option>
              <option value="forest">Tannengrün</option>
              <option value="berry">Beere &amp; Nacht</option>
            </select>
          </div>

          <div class="field">
            <label for="font_style">Schriftstil</label>
            <select id="font_style" name="font_style">
              <option value="sans">Modern (Sans)</option>
              <option value="serif">Klassisch (Serif)</option>
              <option value="mono">Schreibmaschine (Mono)</option>
              <option value="rounded">Weich (Rounded)</option>
            </select>
          </div>

          <div class="field">
            <label for="frame_style">Rahmen &amp; Effekt</label>
            <select id="frame_style" name="frame_style">
              <option value="soft">Dezent</option>
              <option value="bold">Kräftig</option>
              <option value="glass">Glanz</option>
              <option value="dashed">Gestrichelt</option>
            </select>
          </div>
        </div>

        <div class="row">
          <div class="field">
            <label for="badge_text">Eigener Badge-Text (optional)</label>
            <input id="badge_text" name="badge_text" type="text" maxlength="36" placeholder="z. B. VIP-Gruesse" />
          </div>
          <div class="field">
            <label for="effect_style">Partikel-Effekt</label>
            <select id="effect_style" name="effect_style">
              <option value="particles">Partikel</option>
              <option value="stars">Sterne</option>
              <option value="none">Ohne Effekt</option>
            </select>
          </div>
        </div>

        <div class="field">
          <label class="check-inline">
            <input id="is_favorite" name="is_favorite" type="checkbox" />
            Als Favorit oben anpinnen
          </label>
        </div>

        <div class="actions">
          <button type="submit" class="btn-primary">In Datenbank speichern</button>
          <button type="button" id="new-card-btn" class="btn-secondary">Neue Karte</button>
          <button type="button" id="duplicate-btn" class="btn-secondary">Als Kopie speichern</button>
          <button type="button" id="print-btn" class="btn-secondary">Drucken / PDF</button>
        </div>

        <div id="status" class="status" role="status"></div>

        <div id="share-box" class="share-box">
          <input id="share-url" type="text" readonly aria-label="Teilbarer Link" />
          <button type="button" id="copy-btn" class="btn-secondary">Kopieren</button>
        </div>
      </form>
    </section>

    <section id="preview-panel" class="panel">
      <div id="stage" class="stage" data-occasion="greeting" data-theme="greeting" data-font="sans" data-frame="soft">
        <canvas id="particles"></canvas>

        <div class="card-content">
          <div id="badge" class="badge">Grußkarte</div>
          <h2 id="preview-recipient" class="recipient">Für dich</h2>
          <p id="preview-message" class="message">Eine kleine digitale Karte, die direkt in deiner SQLite-Datenbank gespeichert wird.</p>

          <div id="gift-wrap" class="gift-wrap" hidden>
            <span id="preview-gift"></span>
            <div id="gift-cover" class="gift-cover" title="Klicken zum Aufdecken">Aufdecken</div>
          </div>

          <div id="expiry-note" class="expiry-note" hidden></div>
        </div>

        <div id="preview-sender" class="sender">Von deinem Team</div>
      </div>
    </section>

    <section id="recent-panel" class="panel full-span">
      <h2>Gespeicherte Karten</h2>
      <div class="filter-row">
        <input id="filter-query" type="search" placeholder="Suche nach Empfänger, Absender, Code oder ID..." aria-label="Karten durchsuchen" />
        <select id="filter-occasion" aria-label="Nach Anlass filtern">
          <option value="all">Alle Anlässe</option>
          <option value="greeting">Grußkarte</option>
          <option value="christmas">Weihnachtskarte</option>
          <option value="birthday">Geburtstagskarte</option>
          <option value="gift">Geschenk- / Gutscheinkarte</option>
        </select>
        <select id="filter-redeemed" aria-label="Nach Gutschein-Status filtern">
          <option value="all">Alle Gutschein-Status</option>
          <option value="open">Offene Gutscheine</option>
          <option value="redeemed">Eingelöste Gutscheine</option>
        </select>
        <button type="button" id="export-json-btn" class="btn-secondary">JSON-Export</button>
      </div>
      <ul id="recent-list" class="recent-list"></ul>
    </section>
  </main>

  <script>
    window.INITIAL_CARD = <?= $initialJson ?>;
    window.INITIAL_USER = <?= $userJson ?>;
    window.CSRF_TOKEN = <?= $csrfJson ?>;
  </script>
  <script src="app.js"></script>
</body>
</html>