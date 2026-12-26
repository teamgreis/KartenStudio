<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';

session_start();

$pdo = Database::connect();
$auth = new Auth($pdo);
$currentUser = $auth->currentUser();

$backUrl = $currentUser !== null ? 'index.php' : 'welcome.php';
$backLabel = $currentUser !== null ? 'Zurück zum Editor' : 'Zurück zur Startseite';

$defaults = [
    'legal_provider' => '',
    'legal_address'  => '',
    'legal_email'    => '',
    'legal_phone'    => '',
    'legal_domain'   => '',
    'privacy_extra'  => '',
];

$settings = $defaults;
$stmt = $pdo->query('SELECT setting_key, setting_value FROM site_settings');
foreach ($stmt->fetchAll() as $row) {
    $key = (string) ($row['setting_key'] ?? '');
    if (array_key_exists($key, $settings)) {
        $settings[$key] = (string) ($row['setting_value'] ?? '');
    }
}

$hasAnyLegalInfo = trim($settings['legal_provider'] . $settings['legal_address'] . $settings['legal_email']) !== '';
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Impressum &amp; Datenschutz – KartenStudio</title>
  <link rel="stylesheet" href="hig.css" />
  <style>
    .wrap {
      max-width: 980px;
      margin: 0 auto;
      padding: 32px 20px 64px;
      display: grid;
      gap: 20px;
    }

    .card {
      padding: 24px;
    }

    h1 {
      margin: 0 0 8px;
      font-size: 1.65rem;
      letter-spacing: -0.02em;
    }

    h2 {
      margin: 0 0 12px;
      font-size: 1.2rem;
      letter-spacing: -0.015em;
    }

    h3 {
      margin: 18px 0 8px;
      font-size: 1rem;
      color: var(--text);
    }

    p, li {
      color: var(--text-secondary);
      font-size: 0.94rem;
      line-height: 1.6;
    }

    ul {
      margin: 8px 0 14px;
      padding-left: 20px;
    }

    .missing {
      color: var(--text-tertiary);
      font-style: italic;
    }

    .toc {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-top: 14px;
    }

    .note {
      margin-top: 14px;
      padding: 12px 14px;
      border-radius: var(--radius-sm);
      background: var(--surface-subtle);
      border: 1px solid var(--hairline);
      font-size: 0.88rem;
      color: var(--text-secondary);
    }
  </style>
</head>
<body>
  <header class="hig-bar">
    <div class="hig-bar-inner">
      <div class="hig-brand">
        <span class="hig-brand-dot" aria-hidden="true"></span>
        <span>KartenStudio • Rechtliches</span>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="hig-btn hig-btn-primary">
          <?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?>
        </a>
        <?php if ($currentUser !== null && $auth->isAdmin($currentUser)): ?>
          <a href="admin_dashboard.php" class="hig-btn hig-btn-secondary">Admin-Dashboard</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="wrap">
    <section class="hig-surface card">
      <h1>Impressum &amp; Datenschutzerklärung</h1>
      <p>
        Hier findest du die Anbieterkennzeichnung, Informationen zur Verarbeitung personenbezogener Daten
        sowie Hinweise zur Nutzung von <strong>KartenStudio</strong>.
      </p>
      <div class="toc">
        <a href="#impressum" class="hig-btn hig-btn-secondary">Impressum</a>
        <a href="#datenschutz" class="hig-btn hig-btn-secondary">Datenschutz</a>
        <a href="#nutzung" class="hig-btn hig-btn-secondary">Nutzungshinweise</a>
      </div>

      <?php if (!$hasAnyLegalInfo): ?>
        <div class="note">
          Die Anbieter- und Kontaktdaten für diese Instanz wurden noch nicht im <strong>Admin-Dashboard</strong> eingetragen.
          Administratoren können sie dort jederzeit direkt pflegen.
        </div>
      <?php endif; ?>
    </section>

    <section id="impressum" class="hig-surface card">
      <h2>Impressum</h2>
      <p>Angaben gemäß den geltenden gesetzlichen Informationspflichten:</p>
      <ul>
        <li>
          <strong>Anbieter / Verantwortliche Person:</strong>
          <?php if ($settings['legal_provider'] !== ''): ?>
            <?= htmlspecialchars($settings['legal_provider'], ENT_QUOTES, 'UTF-8') ?>
          <?php else: ?>
            <span class="missing">Noch nicht im Admin-Dashboard hinterlegt</span>
          <?php endif; ?>
        </li>
        <li>
          <strong>Anschrift:</strong>
          <?php if ($settings['legal_address'] !== ''): ?>
            <?= nl2br(htmlspecialchars($settings['legal_address'], ENT_QUOTES, 'UTF-8')) ?>
          <?php else: ?>
            <span class="missing">Noch nicht im Admin-Dashboard hinterlegt</span>
          <?php endif; ?>
        </li>
        <li>
          <strong>Kontakt (E-Mail):</strong>
          <?php if ($settings['legal_email'] !== ''): ?>
            <?= htmlspecialchars($settings['legal_email'], ENT_QUOTES, 'UTF-8') ?>
          <?php else: ?>
            <span class="missing">Noch nicht im Admin-Dashboard hinterlegt</span>
          <?php endif; ?>
        </li>
        <?php if ($settings['legal_phone'] !== ''): ?>
          <li><strong>Telefon:</strong> <?= htmlspecialchars($settings['legal_phone'], ENT_QUOTES, 'UTF-8') ?></li>
        <?php endif; ?>
        <?php if ($settings['legal_domain'] !== ''): ?>
          <li><strong>Projekt / Domain:</strong> <?= htmlspecialchars($settings['legal_domain'], ENT_QUOTES, 'UTF-8') ?></li>
        <?php endif; ?>
      </ul>

      <h3>Haftung für Inhalte &amp; Links</h3>
      <p>
        Die Inhalte dieser Anwendung wurden mit Sorgfalt erstellt. Für die Richtigkeit, Vollständigkeit und Aktualität
        der Inhalte sowie für Inhalte externer Links wird – soweit gesetzlich zulässig – keine Gewähr übernommen.
        Für von Nutzern erstellte Karteninhalte sind die jeweiligen Verfasser verantwortlich.
      </p>
    </section>

    <section id="datenschutz" class="hig-surface card">
      <h2>Datenschutzerklärung</h2>
      <p>
        Der Schutz deiner Daten ist uns wichtig. Nachfolgend informieren wir darüber, welche Daten beim Betrieb
        von KartenStudio verarbeitet werden.
      </p>

      <h3>1. Verantwortlicher</h3>
      <p>
        Verantwortlich für die Datenverarbeitung ist der oben im Impressum genannte Anbieter
        <?php if ($settings['legal_provider'] !== '' || $settings['legal_email'] !== ''): ?>
          (<?= htmlspecialchars(trim($settings['legal_provider'] . ' ' . $settings['legal_email']), ENT_QUOTES, 'UTF-8') ?>)
        <?php endif; ?>.
      </p>

      <h3>2. Welche Daten verarbeitet werden</h3>
      <ul>
        <li><strong>Server- &amp; Zugriffsdaten:</strong> Beim Aufruf der Seiten erfasst der Webserver technisch notwendige Verbindungsdaten wie IP-Adresse, Zeitpunkt, angeforderte Ressource, Statuscode und Browser-/Client-Kennung (User-Agent) in Logdateien zur Stabilität und Sicherheit.</li>
        <li><strong>Kontodaten:</strong> Bei der Registrierung werden Benutzername, normalisierte E-Mail-Adresse, Passwort-Hash (keine Klartext-Passwörter), Rolle und Erstellungszeitpunkt in der SQLite-Datenbank gespeichert.</li>
        <li><strong>Karten- &amp; Gutscheindaten:</strong> Erstellte Karten (Anlass, Empfänger, Absender, Nachricht, Design-/Gestaltungsoptionen, optionaler Gutscheincode, Einlösestatus, Ablaufdatum und Zeitstempel) werden in der Datenbank gespeichert.</li>
        <li><strong>Session- &amp; Sicherheitsdaten:</strong> Für Login-Sessions und CSRF-Schutz werden Session-Cookies bzw. Session-Token verwendet.</li>
      </ul>

      <h3>3. Zweck &amp; Rechtsgrundlage</h3>
      <p>
        Die Verarbeitung erfolgt zur Bereitstellung des Nutzerkontos, zum Speichern, Anzeigen und Verwalten von Karten
        sowie zur Gewährleistung von Sicherheit, Integrität und Administration der Anwendung (Art. 6 Abs. 1 lit. b und lit. f DSGVO).
      </p>

      <h3>4. Speicherdauer &amp; Löschung</h3>
      <p>
        Kontodaten und Karten bleiben gespeichert, solange das Konto besteht oder bis Daten gelöscht werden.
        Beim Löschen eines Nutzerkontos werden verknüpfte Karten über Fremdschlüssel-Regeln mit entfernt.
        Server-Logs werden nach den jeweiligen System-/Host-Regeln rotiert.
      </p>

      <h3>5. Deine Rechte &amp; Ergänzungen</h3>
      <p>
        Du hast im Rahmen der gesetzlichen Vorgaben das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung
        der Verarbeitung, Datenübertragbarkeit sowie Widerspruch gegen die Verarbeitung und Beschwerde bei einer Aufsichtsbehörde.
      </p>

      <?php if ($settings['privacy_extra'] !== ''): ?>
        <h3>6. Zusätzliche Hinweise dieser Instanz</h3>
        <p><?= nl2br(htmlspecialchars($settings['privacy_extra'], ENT_QUOTES, 'UTF-8')) ?></p>
      <?php endif; ?>
    </section>

    <section id="nutzung" class="hig-surface card">
      <h2>Nutzungshinweise</h2>
      <ul>
        <li><strong>Sorgfältiger Umgang mit Daten:</strong> Gib in Karten und Gutscheincodes möglichst keine unnötigen sensiblen oder vertraulichen Daten Dritter ein.</li>
        <li><strong>Gutscheincodes &amp; Links:</strong> Teilbare Karten-Links und Gutscheincodes können von Personen eingesehen werden, denen du den Link oder Code weitergibst.</li>
        <li><strong>Administration:</strong> Administratoren haben Zugriff auf die systemweite Nutzer- und Kartenverwaltung zur Pflege und Moderation.</li>
      </ul>
      <div class="note">
        Diese Seite ist eine technische Vorlage für die Anwendung und ersetzt keine individuelle Rechtsberatung.
      </div>
    </section>
  </main>
</body>
</html>