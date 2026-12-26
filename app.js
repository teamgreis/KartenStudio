(() => {
  const authStateEl = document.getElementById('auth-state');
  const authStatusEl = document.getElementById('auth-status');
  const loggedOutControls = document.getElementById('logged-out-controls');
  const loggedInControls = document.getElementById('logged-in-controls');
  const authUsernameEl = document.getElementById('auth-username');
  const authPasswordEl = document.getElementById('auth-password');
  const loginBtn = document.getElementById('login-btn');
  const registerBtn = document.getElementById('register-btn');
  const logoutBtn = document.getElementById('logout-btn');

  const form = document.getElementById('card-form');
  const submitBtn = form ? form.querySelector('button[type="submit"]') : null;
  const occasionEl = document.getElementById('occasion');
  const recipientEl = document.getElementById('recipient');
  const senderEl = document.getElementById('sender');
  const messageEl = document.getElementById('message');
  const templateBarEl = document.getElementById('template-bar');
  const giftCodeEl = document.getElementById('gift_code');
  const themeEl = document.getElementById('theme');
  const expiresAtEl = document.getElementById('expires_at');
  const newCardBtn = document.getElementById('new-card-btn');
  const printBtn = document.getElementById('print-btn');
  const copyBtn = document.getElementById('copy-btn');

  const statusEl = document.getElementById('status');
  const shareBox = document.getElementById('share-box');
  const shareUrlEl = document.getElementById('share-url');
  const filterQueryEl = document.getElementById('filter-query');
  const filterOccasionEl = document.getElementById('filter-occasion');
  const filterRedeemedEl = document.getElementById('filter-redeemed');
  const recentListEl = document.getElementById('recent-list');

  const adminPanelEl = document.getElementById('admin-panel');
  const adminStatsEl = document.getElementById('admin-stats');
  const adminStatusEl = document.getElementById('admin-status');
  const adminUsersListEl = document.getElementById('admin-users-list');
  const adminCardsListEl = document.getElementById('admin-cards-list');

  const stageEl = document.getElementById('stage');
  const badgeEl = document.getElementById('badge');
  const previewRecipientEl = document.getElementById('preview-recipient');
  const previewMessageEl = document.getElementById('preview-message');
  const previewSenderEl = document.getElementById('preview-sender');
  const giftWrapEl = document.getElementById('gift-wrap');
  const previewGiftEl = document.getElementById('preview-gift');
  const giftCoverEl = document.getElementById('gift-cover');
  const expiryNoteEl = document.getElementById('expiry-note');

  let currentUser = window.INITIAL_USER && typeof window.INITIAL_USER === 'object' ? window.INITIAL_USER : null;
  const csrfToken = typeof window.CSRF_TOKEN === 'string' ? window.CSRF_TOKEN : '';
  let allUserCards = [];
  let editingCardId = null;
  let currentCardRedeemed = false;

  function csrfHeaders(extraHeaders = {}) {
    return {
      ...extraHeaders,
      'X-CSRF-Token': csrfToken,
    };
  }

  function isAdminUser() {
    return Boolean(currentUser && currentUser.role === 'admin');
  }

  const labels = {
    greeting: 'Grußkarte',
    christmas: 'Weihnachtskarte',
    birthday: 'Geburtstagskarte',
    gift: 'Geschenk- / Gutscheinkarte',
  };

  const templatesByOccasion = {
    greeting: [
      { title: 'Herzliche Grüße', text: 'Ich wollte dir einfach mal zwischendurch liebe Grüße da lassen und dir einen richtig entspannten Tag wünschen!' },
      { title: 'Danke dir', text: 'Vielen Dank für deine Unterstützung und die gemeinsame Zeit – das bedeutet mir wirklich viel.' },
    ],
    christmas: [
      { title: 'Frohe Festtage', text: 'Frohe Weihnachten und ein paar ruhige, gemütliche Tage im Kreis deiner Liebsten. Komm gut ins neue Jahr!' },
      { title: 'Wintergruß', text: 'Lichterglanz, heiße Schokolade und entspannte Stunden – ich wünsche dir eine wunderbare Weihnachtszeit!' },
    ],
    birthday: [
      { title: 'Alles Gute', text: 'Herzlichen Glückwunsch zum Geburtstag! Auf ein neues Lebensjahr voller guter Momente, Gesundheit und Freude.' },
      { title: 'Lass dich feiern', text: 'Alles Liebe zum Geburtstag! Heute gehört der Tag ganz dir – genieße ihn in vollen Zügen.' },
    ],
    gift: [
      { title: 'Kleiner Gutschein', text: 'Hier kommt eine kleine Überraschung für dich. Deck den Code auf und löse ihn ein, wann immer es passt!' },
      { title: 'Zeit zusammen', text: 'Ein Gutschein für eine gemeinsame Aktion oder eine kleine Freude zwischendurch – viel Spaß damit!' },
    ],
  };

  function setStatus(text, isError = false) {
    statusEl.textContent = text;
    statusEl.classList.toggle('error', isError);
  }

  function setAuthStatus(text, isError = false) {
    authStatusEl.textContent = text;
    authStatusEl.classList.toggle('error', isError);
  }

  function setAdminStatus(text, isError = false) {
    if (!adminStatusEl) return;
    adminStatusEl.textContent = text;
    adminStatusEl.classList.toggle('error', isError);
  }

  function syncSubmitButtonLabel() {
    if (!submitBtn) return;
    submitBtn.textContent = editingCardId ? 'Änderungen speichern' : 'In Datenbank speichern';
  }

  function setEditingCard(cardId) {
    editingCardId = cardId || null;
    syncSubmitButtonLabel();
  }

  function renderAuthUi() {
    if (currentUser) {
      const roleLabel = currentUser.role === 'admin' ? 'Admin' : 'Benutzer';
      authStateEl.textContent = `Eingeloggt als ${currentUser.username} (${roleLabel}, ID #${currentUser.id})`;
      loggedOutControls.hidden = true;
      loggedInControls.hidden = false;
    } else {
      authStateEl.textContent = 'Nicht eingeloggt – zum Speichern und Verwalten bitte einloggen oder registrieren.';
      loggedOutControls.hidden = false;
      loggedInControls.hidden = true;
    }
    if (adminPanelEl) {
      adminPanelEl.hidden = !isAdminUser();
    }
  }

  async function loadAdminDashboard() {
    if (!adminPanelEl) return;
    if (!isAdminUser()) {
      adminPanelEl.hidden = true;
      return;
    }

    adminPanelEl.hidden = false;
    try {
      const res = await fetch('admin.php');
      const data = await res.json();
      if (!res.ok) {
        setAdminStatus(data.error || 'Admin-Daten konnten nicht geladen werden.', true);
        return;
      }

      const st = data.stats || {};
      if (adminStatsEl) {
        adminStatsEl.textContent =
          `Benutzer: ${st.users ?? 0} • Karten: ${st.cards ?? 0} • Eingelöste Gutscheine: ${st.redeemed_gifts ?? 0} • ` +
          `Integrität: ${st.integrity ?? 'ok'} • FK-Fehler: ${st.fk_violations ?? 0}`;
      }

      if (adminUsersListEl) {
        adminUsersListEl.textContent = '';
        for (const u of (data.users || [])) {
          const li = document.createElement('li');
          li.className = 'recent-item';

          const info = document.createElement('div');
          const t = document.createElement('div');
          t.className = 'recent-title';
          t.textContent = `${u.username} (#${u.id})`;
          const m = document.createElement('div');
          m.className = 'recent-meta';
          m.textContent = `Rolle: ${u.role} • Karten: ${u.card_count}`;
          info.appendChild(t);
          info.appendChild(m);

          const actions = document.createElement('div');
          actions.className = 'recent-actions';
          const roleBtn = document.createElement('button');
          roleBtn.type = 'button';
          roleBtn.className = 'btn-secondary';
          roleBtn.textContent = u.role === 'admin' ? 'Auf User setzen' : 'Zum Admin machen';
          roleBtn.addEventListener('click', async () => {
            const nextRole = u.role === 'admin' ? 'user' : 'admin';
            const r = await fetch('admin.php', {
              method: 'POST',
              headers: csrfHeaders({ 'Content-Type': 'application/json' }),
              body: JSON.stringify({ action: 'set_user_role', user_id: Number(u.id), role: nextRole }),
            });
            const d = await r.json();
            if (!r.ok) {
              setAdminStatus(d.error || 'Rollenwechsel fehlgeschlagen.', true);
              return;
            }
            setAdminStatus(`Rolle für ${u.username} auf ${nextRole} gesetzt.`);
            await loadAdminDashboard();
          });

          actions.appendChild(roleBtn);
          li.appendChild(info);
          li.appendChild(actions);
          adminUsersListEl.appendChild(li);
        }
      }

      if (adminCardsListEl) {
        adminCardsListEl.textContent = '';
        for (const c of (data.cards || [])) {
          const li = document.createElement('li');
          li.className = 'recent-item';

          const info = document.createElement('div');
          const t = document.createElement('div');
          t.className = 'recent-title';
          t.textContent = `Karte ${c.id} (${c.recipient || '–'})`;
          const m = document.createElement('div');
          m.className = 'recent-meta';
          m.textContent = `Owner: ${c.username || c.user_id} • Anlass: ${c.occasion} • Eingelöst: ${Number(c.redeemed) === 1 ? 'Ja' : 'Nein'}`;
          info.appendChild(t);
          info.appendChild(m);

          const actions = document.createElement('div');
          actions.className = 'recent-actions';

          const editBtn = document.createElement('button');
          editBtn.type = 'button';
          editBtn.className = 'btn-secondary';
          editBtn.textContent = 'In Editor laden';
          editBtn.addEventListener('click', () => {
            applyCardToEditor(c, { asDuplicate: false });
            setEditingCard(c.id);
            setAdminStatus(`Karte ${c.id} in den Editor geladen – über „Änderungen speichern“ sicher in SQLite schreiben.`);
            window.scrollTo({ top: 0, behavior: 'smooth' });
          });

          const delBtn = document.createElement('button');
          delBtn.type = 'button';
          delBtn.className = 'btn-danger';
          delBtn.textContent = 'Löschen';
          delBtn.addEventListener('click', async () => {
            const r = await fetch('admin.php', {
              method: 'POST',
              headers: csrfHeaders({ 'Content-Type': 'application/json' }),
              body: JSON.stringify({ action: 'delete_card', id: c.id }),
            });
            const d = await r.json();
            if (!r.ok) {
              setAdminStatus(d.error || 'Löschen fehlgeschlagen.', true);
              return;
            }
            setAdminStatus(`Karte ${c.id} aus SQLite gelöscht.`);
            await loadAdminDashboard();
            await loadMyCards();
          });

          actions.appendChild(editBtn);
          actions.appendChild(delBtn);
          li.appendChild(info);
          li.appendChild(actions);
          adminCardsListEl.appendChild(li);
        }
      }
    } catch {
      setAdminStatus('Netzwerkfehler im Admin-Dashboard.', true);
    }
  }

  async function sendAuthAction(action) {
    const username = authUsernameEl.value.trim();
    const password = authPasswordEl.value;
    setAuthStatus('');

    try {
      const res = await fetch('ks_auth.php', {
        method: 'POST',
        headers: csrfHeaders({ 'Content-Type': 'application/json' }),
        body: JSON.stringify({ action, username, password }),
      });
      const data = await res.json();
      if (!res.ok) {
        setAuthStatus(data.error || 'Aktion fehlgeschlagen.', true);
        return;
      }

      currentUser = data.user || null;
      authPasswordEl.value = '';
      renderAuthUi();
      setAuthStatus(currentUser ? `Willkommen, ${currentUser.username}!` : 'Ausgeloggt.');
      await loadMyCards();
      await loadAdminDashboard();
    } catch {
      setAuthStatus('Netzwerkfehler bei ks_auth.php.', true);
    }
  }

  loginBtn.addEventListener('click', () => sendAuthAction('login'));
  registerBtn.addEventListener('click', () => sendAuthAction('register'));
  logoutBtn.addEventListener('click', async () => {
    try {
      await fetch('ks_auth.php', {
        method: 'POST',
        headers: csrfHeaders({ 'Content-Type': 'application/json' }),
        body: JSON.stringify({ action: 'logout' }),
      });
    } finally {
      currentUser = null;
      allUserCards = [];
      currentCardRedeemed = false;
      setEditingCard(null);
      renderAuthUi();
      setAuthStatus('Du wurdest ausgeloggt.');
      renderFilteredCards();
      renderPreview();
    }
  });

  function getTodayIso() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  function renderTemplates() {
    if (!templateBarEl) return;
    templateBarEl.textContent = '';

    const occasion = occasionEl.value in templatesByOccasion ? occasionEl.value : 'greeting';
    const items = templatesByOccasion[occasion];

    for (const tpl of items) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'template-btn';
      btn.textContent = `Vorlage: ${tpl.title}`;
      btn.addEventListener('click', () => {
        messageEl.value = tpl.text;
        renderPreview();
      });
      templateBarEl.appendChild(btn);
    }
  }

  function renderPreview() {
    const occasion = occasionEl.value in labels ? occasionEl.value : 'greeting';
    const recipient = recipientEl.value.trim() || 'Für dich';
    const sender = senderEl.value.trim() || 'Absender';
    const message = messageEl.value.trim() || 'Deine persönliche Nachricht erscheint hier live.';
    const giftCode = giftCodeEl.value.trim();
    const expiresAt = expiresAtEl.value.trim();
    const chosenTheme = themeEl && themeEl.value !== 'auto' ? themeEl.value : occasion;

    stageEl.dataset.occasion = occasion;
    stageEl.dataset.theme = chosenTheme;
    badgeEl.textContent = labels[occasion];
    previewRecipientEl.textContent = recipient;
    previewMessageEl.textContent = message;
    previewSenderEl.textContent = `Von ${sender}`;

    if (giftCode) {
      giftWrapEl.hidden = false;
      previewGiftEl.textContent = currentCardRedeemed
        ? `${giftCode} (Eingelöst)`
        : giftCode;
    } else {
      giftWrapEl.hidden = true;
      previewGiftEl.textContent = '';
    }

    const notes = [];
    let isExpired = false;

    if (expiresAt) {
      isExpired = expiresAt < getTodayIso();
      notes.push(isExpired ? `Abgelaufen am ${expiresAt}` : `Gültig bis ${expiresAt}`);
    }

    if (giftCode && currentCardRedeemed) {
      notes.push('Gutschein bereits eingelöst');
    }

    if (notes.length > 0) {
      expiryNoteEl.hidden = false;
      expiryNoteEl.classList.toggle('expired', isExpired);
      expiryNoteEl.textContent = notes.join(' • ');
    } else {
      expiryNoteEl.hidden = true;
      expiryNoteEl.classList.remove('expired');
      expiryNoteEl.textContent = '';
    }
  }

  function applyCardToEditor(c, options = {}) {
    const { asDuplicate = false } = options;

    occasionEl.value = c.occasion || 'greeting';
    if (themeEl) themeEl.value = c.theme || 'auto';
    recipientEl.value = c.recipient || '';
    senderEl.value = c.sender || '';
    messageEl.value = c.message || '';
    giftCodeEl.value = c.gift_code || '';
    expiresAtEl.value = c.expires_at || '';
    currentCardRedeemed = asDuplicate ? false : Number(c.redeemed || 0) === 1;
    giftCoverEl.classList.remove('revealed');
    renderTemplates();
    renderPreview();
  }

  function renderFilteredCards() {
    recentListEl.textContent = '';

    if (!currentUser) {
      const info = document.createElement('li');
      info.className = 'recent-meta';
      info.textContent = 'Logge dich oben ein, um deine eigenen Karten zu sehen, zu bearbeiten und zu löschen.';
      recentListEl.appendChild(info);
      return;
    }

    const query = (filterQueryEl ? filterQueryEl.value : '').trim().toLowerCase();
    const selectedOccasion = filterOccasionEl ? filterOccasionEl.value : 'all';
    const selectedRedeemed = filterRedeemedEl ? filterRedeemedEl.value : 'all';

    const filtered = allUserCards.filter((item) => {
      if (selectedOccasion !== 'all' && item.occasion !== selectedOccasion) {
        return false;
      }

      const hasGift = Boolean(item.gift_code && String(item.gift_code).trim() !== '');
      const isRedeemed = Number(item.redeemed || 0) === 1;

      if (selectedRedeemed === 'redeemed' && (!hasGift || !isRedeemed)) {
        return false;
      }
      if (selectedRedeemed === 'open' && (!hasGift || isRedeemed)) {
        return false;
      }

      if (!query) {
        return true;
      }
      const haystack = [item.id, item.recipient, item.sender, item.occasion, item.gift_code]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();
      return haystack.includes(query);
    });

    if (filtered.length === 0) {
      const empty = document.createElement('li');
      empty.className = 'recent-meta';
      empty.textContent = allUserCards.length === 0
        ? 'Du hast noch keine Karten gespeichert.'
        : 'Keine Karten passend zum Filter gefunden.';
      recentListEl.appendChild(empty);
      return;
    }

    for (const item of filtered) {
      const isRedeemed = Number(item.redeemed || 0) === 1;
      const li = document.createElement('li');
      li.className = 'recent-item';

      const info = document.createElement('div');
      const title = document.createElement('div');
      title.className = 'recent-title';
      const occLabel = labels[item.occasion] || labels.greeting;
      title.textContent = `${occLabel} für ${item.recipient || 'Unbekannt'}`;

      const meta = document.createElement('div');
      meta.className = 'recent-meta';
      const parts = [`ID: ${item.id}`];
      if (item.sender) parts.push(`Von: ${item.sender}`);
      if (item.expires_at) parts.push(`Bis: ${item.expires_at}`);
      if (item.gift_code) parts.push(`${item.gift_code} (${isRedeemed ? 'Eingelöst' : 'Offen'})`);
      meta.textContent = parts.join(' • ');

      info.appendChild(title);
      info.appendChild(meta);

      const actions = document.createElement('div');
      actions.className = 'recent-actions';

      if (item.gift_code) {
        const redeemBtn = document.createElement('button');
        redeemBtn.type = 'button';
        redeemBtn.className = 'btn-secondary';
        redeemBtn.textContent = isRedeemed ? 'Offen setzen' : 'Einlösen';
        redeemBtn.addEventListener('click', async () => {
          try {
            const res = await fetch(
              `api.php?id=${encodeURIComponent(item.id)}&toggle_redeemed=1`,
              {
                method: 'PUT',
                headers: csrfHeaders(),
              }
            );
            const data = await res.json();
            if (!res.ok || !data.card) {
              setStatus(data.error || 'Status konnte nicht geändert werden.', true);
              return;
            }

            if (editingCardId === item.id || new URL(window.location.href).searchParams.get('id') === item.id) {
              currentCardRedeemed = Number(data.card.redeemed || 0) === 1;
              renderPreview();
            }

            setStatus(
              Number(data.card.redeemed || 0) === 1
                ? `Gutschein von Karte ${item.id} als eingelöst markiert.`
                : `Gutschein von Karte ${item.id} wieder als offen markiert.`
            );
            await loadMyCards();
            await loadAdminDashboard();
          } catch {
            setStatus('Netzwerkfehler beim Ändern des Einlöse-Status.', true);
          }
        });
        actions.appendChild(redeemBtn);
      }

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn-secondary';
      editBtn.textContent = 'Bearbeiten';
      editBtn.addEventListener('click', async () => {
        try {
          const res = await fetch(`api.php?id=${encodeURIComponent(item.id)}`);
          const data = await res.json();
          if (!res.ok || !data.card) {
            setStatus(data.error || 'Karte konnte nicht zum Bearbeiten geladen werden.', true);
            return;
          }

          applyCardToEditor(data.card, { asDuplicate: false });
          setEditingCard(data.card.id);

          const url = new URL(window.location.href);
          url.searchParams.set('id', data.card.id);
          window.history.replaceState({}, '', url.toString());
          shareUrlEl.value = url.toString();
          shareBox.classList.add('visible');
          setStatus(`Bearbeite Karte ${data.card.id}.`);
          window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch {
          setStatus('Netzwerkfehler beim Laden der Karte.', true);
        }
      });

      const dupBtn = document.createElement('button');
      dupBtn.type = 'button';
      dupBtn.className = 'btn-secondary';
      dupBtn.textContent = 'Duplizieren';
      dupBtn.addEventListener('click', async () => {
        try {
          const res = await fetch(`api.php?id=${encodeURIComponent(item.id)}`);
          const data = await res.json();
          if (!res.ok || !data.card) {
            setStatus(data.error || 'Karte konnte nicht zum Duplizieren geladen werden.', true);
            return;
          }

          applyCardToEditor(data.card, { asDuplicate: true });
          setEditingCard(null);

          const url = new URL(window.location.href);
          url.searchParams.delete('id');
          window.history.replaceState({}, '', url.toString());
          shareBox.classList.remove('visible');
          shareUrlEl.value = '';
          setStatus(`Kopie von Karte ${item.id} im Editor geladen – klicke auf „In Datenbank speichern“ für eine neue ID.`);
          window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch {
          setStatus('Netzwerkfehler beim Duplizieren der Karte.', true);
        }
      });

      const openBtn = document.createElement('button');
      openBtn.type = 'button';
      openBtn.className = 'btn-secondary';
      openBtn.textContent = 'Öffnen';
      openBtn.addEventListener('click', () => {
        const nextUrl = new URL(window.location.href);
        nextUrl.searchParams.set('id', item.id);
        window.location.href = nextUrl.toString();
      });

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn-danger';
      delBtn.textContent = 'Löschen';
      delBtn.addEventListener('click', async () => {
        try {
          const delRes = await fetch(`api.php?id=${encodeURIComponent(item.id)}`, {
            method: 'DELETE',
            headers: csrfHeaders(),
          });
          const delData = await delRes.json();
          if (!delRes.ok || !delData.deleted) {
            setStatus(delData.error || 'Löschen fehlgeschlagen.', true);
            return;
          }

          if (editingCardId === item.id) {
            setEditingCard(null);
            currentCardRedeemed = false;
          }

          const currentUrl = new URL(window.location.href);
          if (currentUrl.searchParams.get('id') === item.id) {
            currentUrl.searchParams.delete('id');
            window.history.replaceState({}, '', currentUrl.toString());
            shareBox.classList.remove('visible');
          }

          setStatus(`Karte ${item.id} gelöscht.`);
          await loadMyCards();
          await loadAdminDashboard();
        } catch {
          setStatus('Netzwerkfehler beim Löschen.', true);
        }
      });

      actions.appendChild(editBtn);
      actions.appendChild(dupBtn);
      actions.appendChild(openBtn);
      actions.appendChild(delBtn);

      li.appendChild(info);
      li.appendChild(actions);
      recentListEl.appendChild(li);
    }
  }

  async function loadMyCards() {
    if (!currentUser) {
      allUserCards = [];
      renderFilteredCards();
      return;
    }

    try {
      const res = await fetch('api.php?mine=1');
      const data = await res.json();
      if (!res.ok || !Array.isArray(data.cards)) {
        return;
      }

      allUserCards = data.cards;
      renderFilteredCards();
    } catch {
      // Ignorieren bei kurzem Netzwerkfehler
    }
  }

  if (filterQueryEl) {
    filterQueryEl.addEventListener('input', renderFilteredCards);
  }
  if (filterOccasionEl) {
    filterOccasionEl.addEventListener('change', renderFilteredCards);
  }
  if (filterRedeemedEl) {
    filterRedeemedEl.addEventListener('change', renderFilteredCards);
  }

  giftCoverEl.addEventListener('click', () => {
    giftCoverEl.classList.add('revealed');
  });

  [occasionEl, recipientEl, senderEl, messageEl, giftCodeEl, themeEl, expiresAtEl].forEach((el) => {
    if (!el) return;
    el.addEventListener('input', () => {
      if (el === giftCodeEl) {
        giftCoverEl.classList.remove('revealed');
        if (!giftCodeEl.value.trim()) {
          currentCardRedeemed = false;
        }
      }
      renderPreview();
    });
    el.addEventListener('change', () => {
      if (el === occasionEl) {
        renderTemplates();
      }
      renderPreview();
    });
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const isUpdate = Boolean(editingCardId);
    setStatus(isUpdate ? 'Speichere Änderungen in der Datenbank...' : 'Speichere Karte in der Datenbank...');

    const payload = {
      occasion: occasionEl.value,
      theme: themeEl ? themeEl.value : 'auto',
      recipient: recipientEl.value.trim(),
      sender: senderEl.value.trim(),
      message: messageEl.value.trim(),
      gift_code: giftCodeEl.value.trim(),
      expires_at: expiresAtEl.value.trim() || null,
      redeemed: currentCardRedeemed ? 1 : 0,
    };

    try {
      const endpoint = isUpdate
        ? `api.php?id=${encodeURIComponent(editingCardId)}`
        : 'api.php';

      const res = await fetch(endpoint, {
        method: isUpdate ? 'PUT' : 'POST',
        headers: csrfHeaders({ 'Content-Type': 'application/json' }),
        body: JSON.stringify(payload),
      });

      const data = await res.json();
      if (!res.ok) {
        setStatus(data.error || 'Speichern fehlgeschlagen.', true);
        return;
      }

      const card = data.card;
      setEditingCard(card.id);
      currentCardRedeemed = Number(card.redeemed || 0) === 1;

      const url = new URL(window.location.href);
      url.searchParams.set('id', card.id);
      window.history.replaceState({}, '', url.toString());

      shareUrlEl.value = url.toString();
      shareBox.classList.add('visible');
      setStatus(
        isUpdate
          ? `Karte ${card.id} in Datenbank aktualisiert.`
          : `Karte in Datenbank gespeichert (ID: ${card.id}).`
      );
      await loadMyCards();
      await loadAdminDashboard();
    } catch {
      setStatus('Netzwerkfehler beim Verbinden mit api.php.', true);
    }
  });

  newCardBtn.addEventListener('click', () => {
    form.reset();
    if (themeEl) themeEl.value = 'auto';
    setEditingCard(null);
    currentCardRedeemed = false;
    giftCoverEl.classList.remove('revealed');
    shareBox.classList.remove('visible');
    shareUrlEl.value = '';
    setStatus('');

    const url = new URL(window.location.href);
    url.searchParams.delete('id');
    window.history.replaceState({}, '', url.toString());
    renderTemplates();
    renderPreview();
  });

  printBtn.addEventListener('click', () => {
    window.print();
  });

  copyBtn.addEventListener('click', async () => {
    if (!shareUrlEl.value) return;
    try {
      await navigator.clipboard.writeText(shareUrlEl.value);
      setStatus('Link in die Zwischenablage kopiert.');
    } catch {
      shareUrlEl.select();
      document.execCommand('copy');
      setStatus('Link markiert – bitte mit Strg+C kopieren.');
    }
  });

  const canvas = document.getElementById('particles');
  const ctx = canvas.getContext('2d');
  const dots = Array.from({ length: 28 }, (_, i) => ({
    x: (i * 37) % 100,
    y: (i * 53) % 100,
    r: 1.5 + (i % 3),
    speed: 0.12 + (i % 4) * 0.05,
    drift: ((i % 5) - 2) * 0.04,
  }));

  function resizeCanvas() {
    const rect = stageEl.getBoundingClientRect();
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.max(1, Math.floor(rect.width * dpr));
    canvas.height = Math.max(1, Math.floor(rect.height * dpr));
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }

  window.addEventListener('resize', resizeCanvas);
  resizeCanvas();

  function tick() {
    const w = canvas.clientWidth;
    const h = canvas.clientHeight;
    ctx.clearRect(0, 0, w, h);

    const isChristmas = stageEl.dataset.occasion === 'christmas';
    ctx.fillStyle = isChristmas ? 'rgba(255, 255, 255, 0.75)' : 'rgba(255, 240, 175, 0.45)';

    for (const d of dots) {
      d.y += d.speed;
      d.x += d.drift;
      if (d.y > 105) {
        d.y = -5;
        d.x = (d.x + 31) % 100;
      }
      if (d.x > 102) d.x = -2;
      if (d.x < -2) d.x = 102;

      ctx.beginPath();
      ctx.arc((d.x / 100) * w, (d.y / 100) * h, d.r, 0, Math.PI * 2);
      ctx.fill();
    }

    requestAnimationFrame(tick);
  }

  requestAnimationFrame(tick);

  if (window.INITIAL_CARD && typeof window.INITIAL_CARD === 'object') {
    const c = window.INITIAL_CARD;
    applyCardToEditor(c, { asDuplicate: false });
    if (currentUser && (Number(c.user_id) === Number(currentUser.id) || isAdminUser())) {
      setEditingCard(c.id);
    }

    const url = new URL(window.location.href);
    url.searchParams.set('id', c.id);
    window.history.replaceState({}, '', url.toString());
    shareUrlEl.value = url.toString();
    shareBox.classList.add('visible');
    setStatus(`Gespeicherte Karte aus Datenbank geladen (ID: ${c.id}).`);
  }

  syncSubmitButtonLabel();
  renderAuthUi();
  renderTemplates();
  renderPreview();
  loadMyCards();
  loadAdminDashboard();
})();