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
  <title>KartenStudio</title>
  <link rel="stylesheet" href="hig.css" />
  <style>
    .app {
      max-width: 1240px;
      margin: 0 auto;
      padding: 24px 20px 56px;
      display: grid;
      grid-template-columns: minmax(340px, 1fr) minmax(380px, 1.15fr);
      gap: 24px;
      align-items: start;
    }

    .full-span { grid-column: 1 / -1; }

    @media (max-width: 940px) {
      .app { grid-template-columns: 1fr; }
      .full-span { grid-column: auto; }
    }

    .panel {
      padding: 22px;
    }

    .user-meta {
      font-size: 0.86rem;
      color: var(--text-secondary);
    }

    .nav-group {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    h1 {
      margin: 0 0 6px;
      font-size: 1.55rem;
      letter-spacing: -0.02em;
    }

    h2 {
      margin: 0 0 14px;
      font-size: 1.15rem;
      letter-spacing: -0.015em;
    }

    .sub {
      margin: 0 0 20px;
      color: var(--text-secondary);
      font-size: 0.92rem;
      line-height: 1.45;
    }

    .field { margin-bottom: 14px; }

    label {
      display: block;
      font-size: 0.82rem;
      font-weight: 500;
      color: var(--text-secondary);
      margin-bottom: 6px;
    }

    .hig-textarea { min-height: 108px; resize: vertical; }

    .row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .row-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }

    @media (max-width: 720px) {
      .row, .row-3 { grid-template-columns: 1fr; }
    }

    .check-inline {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      color: var(--text);
      font-size: 0.9rem;
      cursor: pointer;
    }

    .template-bar {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-top: 8px;
    }

    .template-btn {
      padding: 6px 11px;
      font-size: 0.8rem;
      border-radius: 999px;
    }

    .actions {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-top: 18px;
    }

    .status {
      margin-top: 12px;
      font-size: 0.88rem;
      min-height: 20px;
      color: var(--success);
    }

    .status.error { color: var(--danger); }

    .share-box {
      margin-top: 12px;
      display: none;
      gap: 8px;
      align-items: center;
    }

    .share-box.visible { display: flex; }

    .stage {
      position: relative;
      overflow: hidden;
      border-radius: var(--radius-xl);
      padding: 30px;
      min-height: 380px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      border: 1px solid rgba(255, 255, 255, 0.2);
      background: linear-gradient(135deg, #1f3a6d, #161f36);
      box-shadow: var(--shadow-lg);
      transition: background 0.3s ease, border-color 0.25s ease;
    }

    .stage[data-theme="greeting"]  { background: linear-gradient(135deg, #1f3a6d, #161f36); }
    .stage[data-theme="christmas"] { background: linear-gradient(135deg, #164b3b, #5a1824); }
    .stage[data-theme="birthday"]  { background: linear-gradient(135deg, #522468, #1e3773); }
    .stage[data-theme="gift"]      { background: linear-gradient(135deg, #543712, #231f44); }
    .stage[data-theme="ocean"]     { background: linear-gradient(135deg, #124b63, #1a3582); }
    .stage[data-theme="sunset"]    { background: linear-gradient(135deg, #913111, #7c1740); }
    .stage[data-theme="forest"]    { background: linear-gradient(135deg, #124e2a, #192436); }
    .stage[data-theme="berry"]     { background: linear-gradient(135deg, #641ea1, #191642); }

    .stage[data-font="serif"]   { font-family: "New York", Georgia, "Times New Roman", serif; }
    .stage[data-font="mono"]    { font-family: "SF Mono", ui-monospace, Menlo, Consolas, monospace; }
    .stage[data-font="rounded"] { font-family: var(--font-system); letter-spacing: -0.01em; }

    .stage[data-frame="bold"]   { border-width: 2.5px; border-color: rgba(255, 255, 255, 0.42); }
    .stage[data-frame="glass"]  { box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.28), var(--shadow-lg); }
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
      font-size: 0.74rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      padding: 5px 11px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.15);
      backdrop-filter: blur(10px);
      margin-bottom: 16px;
    }

    .recipient {
      font-size: 1.6rem;
      font-weight: 700;
      letter-spacing: -0.02em;
      margin: 0 0 12px;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }

    .message {
      font-size: 1.04rem;
      line-height: 1.58;
      margin: 0 0 18px;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }

    .gift-wrap {
      position: relative;
      display: inline-flex;
      align-items: center;
      min-width: 196px;
      min-height: 42px;
      border-radius: 12px;
      overflow: hidden;
      border: 1px dashed rgba(255, 255, 255, 0.45);
      background: rgba(0, 0, 0, 0.3);
      padding: 8px 14px;
      font-weight: 700;
      letter-spacing: 0.05em;
    }

    .gift-wrap[hidden] { display: none; }

    .gift-cover {
      position: absolute;
      inset: 0;
      background: rgba(235, 240, 252, 0.94);
      color: #111520;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 0 12px;
      font-size: 0.82rem;
      font-weight: 700;
      cursor: pointer;
      user-select: none;
      transition: opacity 0.22s ease;
    }

    .gift-cover.revealed {
      opacity: 0;
      pointer-events: none;
    }

    .expiry-note {
      margin-top: 12px;
      font-size: 0.85rem;
      color: rgba(255, 255, 255, 0.86);
    }

    .expiry-note[hidden] { display: none; }
    .expiry-note.expired { color: #ff9c97; font-weight: 600; }

    .sender {
      position: relative;
      z-index: 1;
      text-align: right;
      font-style: italic;
      color: rgba(255, 255, 255, 0.88);
      margin-top: 22px;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }

    .filter-row {
      display: grid;
      grid-template-columns: 1.6fr 1fr 1fr auto;
      gap: 12px;
      margin-bottom: 16px;
      align-items: center;
    }

    @media (max-width: 820px) { .filter-row { grid-template-columns: 1fr; } }

    .recent-list {
      list-style: none;
      margin: 0;
      padding: 0;
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
      gap: 12px;
    }

    .recent-item {
      background: var(--surface-subtle);
      border: 1px solid var(--hairline);
      border-radius: var(--radius-md);
      padding: 14px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 12px;
    }

    .recent-title { font-weight: 600; margin-bottom: 4px; overflow-wrap: anywhere; }
    .recent-meta { font-size: 0.8rem; color: var(--text-secondary); line-height: 1.4; }
    .recent-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; }
  </style>
</head>
<body>
  <header class="hig-bar">
    <div class="hig-bar-inner">
      <div class="hig-brand">
        <span class="hig-brand-dot" aria-hidden="true"></span>
        <span>KartenStudio</span>
      </div>

      <div id="auth-state" class="user-meta"></div>

      <div class="nav-group">
        <a href="legal.php" class="hig-btn hig-btn-secondary">Impressum &amp; Datenschutz</a>
        <?php if ($isAdmin): ?>
          <a href="admin_dashboard.php" class="hig-btn hig-btn-primary">Admin-Dashboard</a>
        <?php endif; ?>
        <button type="button" id="logout-btn" class="hig-btn hig-btn-secondary">Abmelden</button>
      </div>
    </div>
  </header>

  <main class="app">
    <section id="editor-panel" class="hig-surface panel">
      <h1>Karte gestalten</h1>
      <p class="sub">Änderungen erscheinen sofort in der Vorschau und werden sicher in SQLite gespeichert.</p>

      <form id="card-form">
        <div class="field">
          <label>Design-Presets (1-Klick)</label>
          <div id="preset-bar" class="template-bar" aria-label="Design-Presets"></div>
        </div>

        <div class="field">
          <label for="occasion">Anlass</label>
          <select id="occasion" name="occasion" class="hig-select">
            <option value="greeting">Grußkarte</option>
            <option value="christmas">Weihnachtskarte</option>
            <option value="birthday">Geburtstagskarte</option>
            <option value="gift">Geschenk- / Gutscheinkarte</option>
          </select>
        </div>

        <div class="row">
          <div class="field">
            <label for="recipient">Für (Empfänger)</label>
            <input id="recipient" name="recipient" type="text" maxlength="80" class="hig-input" placeholder="z. B. Mia" required />
          </div>
          <div class="field">
            <label for="sender">Von (Absender)</label>
            <input id="sender" name="sender" type="text" maxlength="80" class="hig-input" placeholder="z. B. Jonas" />
          </div>
        </div>

        <div class="field">
          <label for="message">Nachricht</label>
          <textarea id="message" name="message" maxlength="600" class="hig-textarea" placeholder="Schreibe deine persönliche Nachricht..." required></textarea>
          <div id="template-bar" class="template-bar" aria-label="Text-Vorlagen"></div>
        </div>

        <div class="row">
          <div class="field">
            <label for="gift_code">Gutschein- / Geschenkcode (optional)</label>
            <input id="gift_code" name="gift_code" type="text" maxlength="40" class="hig-input" placeholder="z. B. FREIER-EINTRITT-2026" />
          </div>
          <div class="field">
            <label for="expires_at">Ablaufdatum (optional)</label>
            <input id="expires_at" name="expires_at" type="date" class="hig-input" />
          </div>
        </div>

        <div class="row-3">
          <div class="field">
            <label for="theme">Farbwelt</label>
            <select id="theme" name="theme" class="hig-select">
              <option value="auto">Passend zum Anlass</option>
              <option value="ocean">Ozeanblau</option>
              <option value="sunset">Sonnenuntergang</option>
              <option value="forest">Tannengrün</option>
              <option value="berry">Beere &amp; Nacht</option>
            </select>
          </div>

          <div class="field">
            <label for="font_style">Typografie</label>
            <select id="font_style" name="font_style" class="hig-select">
              <option value="sans">System (Sans)</option>
              <option value="serif">Editorial (Serif)</option>
              <option value="mono">Code (Mono)</option>
              <option value="rounded">Weich (Rounded)</option>
            </select>
          </div>

          <div class="field">
            <label for="frame_style">Rahmenstil</label>
            <select id="frame_style" name="frame_style" class="hig-select">
              <option value="soft">Dezent</option>
              <option value="bold">Kräftig</option>
              <option value="glass">Glasrand</option>
              <option value="dashed">Gestrichelt</option>
            </select>
          </div>
        </div>

        <div class="row">
          <div class="field">
            <label for="badge_text">Badge-Beschriftung (optional)</label>
            <input id="badge_text" name="badge_text" type="text" maxlength="36" class="hig-input" placeholder="z. B. Für dich" />
          </div>
          <div class="field">
            <label for="effect_style">Bühneneffekt</label>
            <select id="effect_style" name="effect_style" class="hig-select">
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
          <button type="submit" class="hig-btn hig-btn-primary">In Datenbank speichern</button>
          <button type="button" id="new-card-btn" class="hig-btn hig-btn-secondary">Neue Karte</button>
          <button type="button" id="duplicate-btn" class="hig-btn hig-btn-secondary">Als Kopie speichern</button>
          <button type="button" id="print-btn" class="hig-btn hig-btn-secondary">Drucken / PDF</button>
        </div>

        <div id="status" class="status" role="status"></div>

        <div id="share-box" class="share-box">
          <input id="share-url" type="text" readonly class="hig-input" aria-label="Teilbarer Link" />
          <button type="button" id="copy-btn" class="hig-btn hig-btn-secondary">Kopieren</button>
        </div>
      </form>
    </section>

    <section id="preview-panel" class="hig-surface panel">
      <h2>Live-Vorschau</h2>
      <div id="stage" class="stage" data-occasion="greeting" data-theme="greeting" data-font="sans" data-frame="soft">
        <canvas id="particles"></canvas>

        <div class="card-content">
          <div id="badge" class="badge">Grußkarte</div>
          <h2 id="preview-recipient" class="recipient">Für dich</h2>
          <p id="preview-message" class="message">Eine persönliche digitale Karte, direkt gespeichert in deiner SQLite-Datenbank.</p>

          <div id="gift-wrap" class="gift-wrap" hidden>
            <span id="preview-gift"></span>
            <div id="gift-cover" class="gift-cover" title="Klicken zum Aufdecken">Aufdecken</div>
          </div>

          <div id="expiry-note" class="expiry-note" hidden></div>
        </div>

        <div id="preview-sender" class="sender">Von deinem Team</div>
      </div>
    </section>

    <section id="recent-panel" class="hig-surface panel full-span">
      <h2>Gespeicherte Karten</h2>
      <div class="filter-row">
        <input id="filter-query" type="search" class="hig-input" placeholder="Suche nach Empfänger, Absender, Code oder ID..." aria-label="Karten durchsuchen" />
        <select id="filter-occasion" class="hig-select" aria-label="Nach Anlass filtern">
          <option value="all">Alle Anlässe</option>
          <option value="greeting">Grußkarte</option>
          <option value="christmas">Weihnachtskarte</option>
          <option value="birthday">Geburtstagskarte</option>
          <option value="gift">Geschenk- / Gutscheinkarte</option>
        </select>
        <select id="filter-redeemed" class="hig-select" aria-label="Nach Gutschein-Status filtern">
          <option value="all">Alle Gutschein-Status</option>
          <option value="open">Offene Gutscheine</option>
          <option value="redeemed">Eingelöste Gutscheine</option>
        </select>
        <button type="button" id="export-json-btn" class="hig-btn hig-btn-secondary">JSON-Export</button>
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