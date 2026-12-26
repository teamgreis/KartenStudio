(() => {
  const authStateEl = document.getElementById('auth-state');
  const logoutBtn = document.getElementById('logout-btn');

  const form = document.getElementById('card-form');
  const submitBtn = form ? form.querySelector('button[type="submit"]') : null;
  const presetBarEl = document.getElementById('preset-bar');
  const occasionEl = document.getElementById('occasion');
  const recipientEl = document.getElementById('recipient');
  const senderEl = document.getElementById('sender');
  const messageEl = document.getElementById('message');
  const templateBarEl = document.getElementById('template-bar');
  const giftCodeEl = document.getElementById('gift_code');
  const themeEl = document.getElementById('theme');
  const fontStyleEl = document.getElementById('font_style');
  const frameStyleEl = document.getElementById('frame_style');
  const badgeTextEl = document.getElementById('badge_text');
  const effectStyleEl = document.getElementById('effect_style');
  const isFavoriteEl = document.getElementById('is_favorite');
  const expiresAtEl = document.getElementById('expires_at');
  const newCardBtn = document.getElementById('new-card-btn');
  const duplicateBtn = document.getElementById('duplicate-btn');
  const printBtn = document.getElementById('print-btn');
  const copyBtn = document.getElementById('copy-btn');
  const exportJsonBtn = document.getElementById('export-json-btn');

  const statusEl = document.getElementById('status');
  const shareBox = document.getElementById('share-box');
  const shareUrlEl = document.getElementById('share-url');
  const filterQueryEl = document.getElementById('filter-query');
  const filterOccasionEl = document.getElementById('filter-occasion');
  const filterRedeemedEl = document.getElementById('filter-redeemed');
  const recentListEl = document.getElementById('recent-list');

  const stageEl = document.getElementById('stage');
  const badgeEl = document.getElementById('badge');
  const previewRecipientEl = document.getElementById('preview-recipient');
  const previewMessageEl = document.getElementById('preview-message');
  const previewSenderEl = document.getElementById('preview-sender');
  const giftWrapEl = document.getElementById('gift-wrap');
  const previewGiftEl = document.getElementById('preview-gift');
  const giftCoverEl = document.getElementById('gift-cover');
  const expiryNoteEl = document.getElementById('expiry-note');

  const currentUser = window.INITIAL_USER && typeof window.INITIAL_USER === 'object' ? window.INITIAL_USER : null;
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
      { title: 'Neuer Anfang', text: 'Alles Gute für deinen nächsten Schritt – ich drücke dir fest die Daumen!' },
    ],
    christmas: [
      { title: 'Frohe Festtage', text: 'Frohe Weihnachten und ein paar ruhige, gemütliche Tage im Kreis deiner Liebsten. Komm gut ins neue Jahr!' },
      { title: 'Wintergruß', text: 'Lichterglanz, heiße Schokolade und entspannte Stunden – ich wünsche dir eine wunderbare Weihnachtszeit!' },
      { title: 'Jahresausklang', text: 'Danke für das gemeinsame Jahr – hab erholsame Feiertage und einen tollen Start ins neue Jahr!' },
    ],
    birthday: [
      { title: 'Alles Gute', text: 'Herzlichen Glückwunsch zum Geburtstag! Auf ein neues Lebensjahr voller guter Momente, Gesundheit und Freude.' },
      { title: 'Lass dich feiern', text: 'Alles Liebe zum Geburtstag! Heute gehört der Tag ganz dir – genieße ihn in vollen Zügen.' },
      { title: 'Ein besonderer Tag', text: 'Zu deinem Geburtstag wünsche ich dir viel Rückenwind, Gesundheit und viele schöne Überraschungen.' },
    ],
    gift: [
      { title: 'Kleiner Gutschein', text: 'Hier kommt eine kleine Überraschung für dich. Deck den Code auf und löse ihn ein, wann immer es passt!' },
      { title: 'Zeit zusammen', text: 'Ein Gutschein für eine gemeinsame Aktion oder eine kleine Freude zwischendurch – viel Spaß damit!' },
      { title: 'Wunsch-Gutschein', text: 'Ein kleiner Beitrag zu deinem nächsten Lieblingswunsch – einfach Code aufdecken und einlösen!' },
    ],
  };

  const designPresets = [
    {
      name: 'Studio Klar',
      occasion: 'greeting',
      theme: 'auto',
      font_style: 'rounded',
      frame_style: 'glass',
      effect_style: 'particles',
      badge_text: 'Grußkarte',
      message: 'Ich wollte dir einfach mal liebe Grüße da lassen – klar gestaltet und direkt geteilt.',
    },
    {
      name: 'Editorial Klassisch',
      occasion: 'birthday',
      theme: 'berry',
      font_style: 'serif',
      frame_style: 'bold',
      effect_style: 'stars',
      badge_text: 'Alles Gute',
      message: 'Herzlichen Glückwunsch zum Geburtstag! Auf ein neues Jahr voller guter Momente und Ruhe.',
    },
    {
      name: 'Gutschein Edition',
      occasion: 'gift',
      theme: 'sunset',
      font_style: 'sans',
      frame_style: 'dashed',
      effect_style: 'particles',
      badge_text: 'Gutschein',
      message: 'Ein kleiner Gutschein für dich – einfach den Code aufdecken und genießen.',
      gift_code: 'KARTE-2026',
    },
    {
      name: 'Winter & Licht',
      occasion: 'christmas',
      theme: 'forest',
      font_style: 'serif',
      frame_style: 'glass',
      effect_style: 'stars',
      badge_text: 'Frohe Tage',
      message: 'Entspannte Feiertage und ein ruhiger Start ins neue Jahr für dich und deine Liebsten.',
    },
  ];

  function setStatus(text, isError = false) {
    statusEl.textContent = text;
    statusEl.classList.toggle('error', isError);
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
    if (!currentUser) {
      authStateEl.textContent = 'Nicht eingeloggt';
      return;
    }
    const roleLabel = currentUser.role === 'admin' ? 'Admin' : 'Benutzer';
    const emailPart = currentUser.email ? ` • ${currentUser.email}` : '';
    authStateEl.textContent = `${currentUser.username} (${roleLabel}${emailPart})`;
  }

  logoutBtn.addEventListener('click', async () => {
    try {
      await fetch('ks_auth.php', {
        method: 'POST',
        headers: csrfHeaders({ 'Content-Type': 'application/json' }),
        body: JSON.stringify({ action: 'logout' }),
      });
    } finally {
      window.location.href = 'welcome.php';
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
      btn.className = 'hig-btn hig-btn-secondary template-btn';
      btn.textContent = `Vorlage: ${tpl.title}`;
      btn.addEventListener('click', () => {
        messageEl.value = tpl.text;
        renderPreview();
      });
      templateBarEl.appendChild(btn);
    }
  }

  function applyDesignPreset(preset) {
    occasionEl.value = preset.occasion;
    if (themeEl) themeEl.value = preset.theme;
    if (fontStyleEl) fontStyleEl.value = preset.font_style;
    if (frameStyleEl) frameStyleEl.value = preset.frame_style;
    if (effectStyleEl) effectStyleEl.value = preset.effect_style;
    if (badgeTextEl) badgeTextEl.value = preset.badge_text || '';
    if (preset.message) messageEl.value = preset.message;
    if (typeof preset.gift_code === 'string' && !giftCodeEl.value.trim()) {
      giftCodeEl.value = preset.gift_code;
      giftCoverEl.classList.remove('revealed');
    }
    renderTemplates();
    renderPreview();
    setStatus(`Preset „${preset.name}“ angewendet.`);
  }

  function renderPresets() {
    if (!presetBarEl) return;
    presetBarEl.textContent = '';

    for (const preset of designPresets) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'hig-btn hig-btn-secondary template-btn';
      btn.textContent = preset.name;
      btn.addEventListener('click', () => applyDesignPreset(preset));
      presetBarEl.appendChild(btn);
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
    const chosenFont = fontStyleEl ? fontStyleEl.value : 'sans';
    const chosenFrame = frameStyleEl ? frameStyleEl.value : 'soft';
    const customBadge = badgeTextEl ? badgeTextEl.value.trim() : '';

    stageEl.dataset.occasion = occasion;
    stageEl.dataset.theme = chosenTheme;
    stageEl.dataset.font = chosenFont;
    stageEl.dataset.frame = chosenFrame;

    badgeEl.textContent = customBadge || labels[occasion];
    previewRecipientEl.textContent = recipient;
    previewMessageEl.textContent = message;
    previewSenderEl.textContent = `Von ${sender}`;

    if (giftCode) {
      giftWrapEl.hidden = false;
      previewGiftEl.textContent = currentCardRedeemed ? `${giftCode} (Eingelöst)` : giftCode;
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
    if (fontStyleEl) fontStyleEl.value = c.font_style || 'sans';
    if (frameStyleEl) frameStyleEl.value = c.frame_style || 'soft';
    if (badgeTextEl) badgeTextEl.value = c.badge_text || '';
    if (effectStyleEl) effectStyleEl.value = c.effect_style || 'particles';
    if (isFavoriteEl) isFavoriteEl.checked = asDuplicate ? false : Number(c.is_favorite || 0) === 1;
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

    const query = (filterQueryEl ? filterQueryEl.value : '').trim().toLowerCase();
    const selectedOccasion = filterOccasionEl ? filterOccasionEl.value : 'all';
    const selectedRedeemed = filterRedeemedEl ? filterRedeemedEl.value : 'all';

    const filtered = allUserCards.filter((item) => {
      if (selectedOccasion !== 'all' && item.occasion !== selectedOccasion) return false;
      const hasGift = Boolean(item.gift_code && String(item.gift_code).trim() !== '');
      const isRedeemed = Number(item.redeemed || 0) === 1;
      if (selectedRedeemed === 'redeemed' && (!hasGift || !isRedeemed)) return false;
      if (selectedRedeemed === 'open' && (!hasGift || isRedeemed)) return false;
      if (!query) return true;
      const haystack = [item.id, item.recipient, item.sender, item.occasion, item.gift_code, item.owner_username]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();
      return haystack.includes(query);
    });

    if (filtered.length === 0) {
      const empty = document.createElement('li');
      empty.className = 'recent-meta';
      empty.textContent = allUserCards.length === 0
        ? 'Noch keine Karten gespeichert.'
        : 'Keine Karten passend zum Filter gefunden.';
      recentListEl.appendChild(empty);
      return;
    }

    for (const item of filtered) {
      const isRedeemed = Number(item.redeemed || 0) === 1;
      const isFav = Number(item.is_favorite || 0) === 1;
      const li = document.createElement('li');
      li.className = 'recent-item';

      const info = document.createElement('div');
      const title = document.createElement('div');
      title.className = 'recent-title';
      title.textContent = `${isFav ? '★ ' : ''}${labels[item.occasion] || labels.greeting} für ${item.recipient || 'Unbekannt'}`;

      const meta = document.createElement('div');
      meta.className = 'recent-meta';
      const parts = [`ID: ${item.id}`];
      if (isAdminUser() && item.owner_username) parts.push(`User: ${item.owner_username}`);
      if (item.sender) parts.push(`Von: ${item.sender}`);
      if (item.expires_at) parts.push(`Bis: ${item.expires_at}`);
      if (item.gift_code) parts.push(`${item.gift_code} (${isRedeemed ? 'Eingelöst' : 'Offen'})`);
      meta.textContent = parts.join(' • ');

      info.appendChild(title);
      info.appendChild(meta);

      const actions = document.createElement('div');
      actions.className = 'recent-actions';

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'hig-btn hig-btn-secondary';
      editBtn.style.padding = '6px 10px';
      editBtn.style.fontSize = '0.82rem';
      editBtn.textContent = 'Bearbeiten';
      editBtn.addEventListener('click', async () => {
        const res = await fetch(`api.php?id=${encodeURIComponent(item.id)}`);
        const data = await res.json();
        if (!res.ok || !data.card) {
          setStatus(data.error || 'Karte konnte nicht geladen werden.', true);
          return;
        }
        applyCardToEditor(data.card, { asDuplicate: false });
        setEditingCard(data.card.id);
        setStatus(`Bearbeite Karte ${data.card.id}.`);
        window.scrollTo({ top: 0, behavior: 'smooth' });
      });

      if (item.gift_code) {
        const redeemBtn = document.createElement('button');
        redeemBtn.type = 'button';
        redeemBtn.className = 'hig-btn hig-btn-secondary';
        redeemBtn.style.padding = '6px 10px';
        redeemBtn.style.fontSize = '0.82rem';
        redeemBtn.textContent = isRedeemed ? 'Als offen markieren' : 'Einlösen';
        redeemBtn.addEventListener('click', async () => {
          const r = await fetch(`api.php?id=${encodeURIComponent(item.id)}`, {
            method: 'PUT',
            headers: csrfHeaders({ 'Content-Type': 'application/json' }),
            body: JSON.stringify({ redeemed: isRedeemed ? 0 : 1 }),
          });
          const d = await r.json();
          if (!r.ok) {
            setStatus(d.error || 'Statuswechsel fehlgeschlagen.', true);
            return;
          }
          if (editingCardId === item.id) {
            currentCardRedeemed = !isRedeemed;
            renderPreview();
          }
          setStatus(`Gutschein-Status für ${item.id} aktualisiert.`);
          await loadMyCards();
        });
        actions.appendChild(redeemBtn);
      }

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'hig-btn hig-btn-danger';
      delBtn.style.padding = '6px 10px';
      delBtn.style.fontSize = '0.82rem';
      delBtn.textContent = 'Löschen';
      delBtn.addEventListener('click', async () => {
        const delRes = await fetch(`api.php?id=${encodeURIComponent(item.id)}`, {
          method: 'DELETE',
          headers: csrfHeaders(),
        });
        const delData = await delRes.json();
        if (!delRes.ok || !delData.deleted) {
          setStatus(delData.error || 'Löschen fehlgeschlagen.', true);
          return;
        }
        if (editingCardId === item.id) setEditingCard(null);
        setStatus(`Karte ${item.id} gelöscht.`);
        await loadMyCards();
      });

      actions.appendChild(editBtn);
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
      const url = isAdminUser() ? 'api.php?mine=1&all=1' : 'api.php?mine=1';
      const res = await fetch(url);
      const data = await res.json();
      if (res.ok && Array.isArray(data.cards)) {
        allUserCards = data.cards;
        renderFilteredCards();
      }
    } catch {
      // Ignorieren bei kurzem Netzwerkfehler
    }
  }

  if (exportJsonBtn) {
    exportJsonBtn.addEventListener('click', () => {
      const blob = new Blob([JSON.stringify(allUserCards, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `kartenstudio-export-${getTodayIso()}.json`;
      a.click();
      URL.revokeObjectURL(url);
      setStatus(`${allUserCards.length} Karten als JSON exportiert.`);
    });
  }

  if (filterQueryEl) filterQueryEl.addEventListener('input', renderFilteredCards);
  if (filterOccasionEl) filterOccasionEl.addEventListener('change', renderFilteredCards);
  if (filterRedeemedEl) filterRedeemedEl.addEventListener('change', renderFilteredCards);

  giftCoverEl.addEventListener('click', () => {
    giftCoverEl.classList.add('revealed');
  });

  [occasionEl, recipientEl, senderEl, messageEl, giftCodeEl, themeEl, fontStyleEl, frameStyleEl, badgeTextEl, effectStyleEl, expiresAtEl].forEach((el) => {
    if (!el) return;
    el.addEventListener('input', () => {
      if (el === giftCodeEl) {
        giftCoverEl.classList.remove('revealed');
        if (!giftCodeEl.value.trim()) currentCardRedeemed = false;
      }
      renderPreview();
    });
    el.addEventListener('change', () => {
      if (el === occasionEl) renderTemplates();
      renderPreview();
    });
  });

  async function saveCard(forceNewCopy = false) {
    const isUpdate = Boolean(editingCardId) && !forceNewCopy;
    setStatus(isUpdate ? 'Speichere Änderungen...' : 'Speichere Karte...');

    const payload = {
      occasion: occasionEl.value,
      theme: themeEl ? themeEl.value : 'auto',
      font_style: fontStyleEl ? fontStyleEl.value : 'sans',
      frame_style: frameStyleEl ? frameStyleEl.value : 'soft',
      effect_style: effectStyleEl ? effectStyleEl.value : 'particles',
      badge_text: badgeTextEl ? badgeTextEl.value.trim() : '',
      is_favorite: isFavoriteEl && isFavoriteEl.checked ? 1 : 0,
      recipient: recipientEl.value.trim(),
      sender: senderEl.value.trim(),
      message: messageEl.value.trim(),
      gift_code: giftCodeEl.value.trim(),
      expires_at: expiresAtEl.value.trim() || null,
      redeemed: forceNewCopy ? 0 : (currentCardRedeemed ? 1 : 0),
    };

    try {
      const endpoint = isUpdate ? `api.php?id=${encodeURIComponent(editingCardId)}` : 'api.php';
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
      const url = new URL(window.location.href);
      url.searchParams.set('id', card.id);
      window.history.replaceState({}, '', url.toString());
      shareUrlEl.value = url.toString();
      shareBox.classList.add('visible');
      setStatus(isUpdate ? `Karte ${card.id} aktualisiert.` : `Karte gespeichert (ID: ${card.id}).`);
      await loadMyCards();
    } catch {
      setStatus('Netzwerkfehler beim Speichern.', true);
    }
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    await saveCard(false);
  });

  if (duplicateBtn) {
    duplicateBtn.addEventListener('click', async () => {
      await saveCard(true);
    });
  }

  newCardBtn.addEventListener('click', () => {
    form.reset();
    if (themeEl) themeEl.value = 'auto';
    if (fontStyleEl) fontStyleEl.value = 'sans';
    if (frameStyleEl) frameStyleEl.value = 'soft';
    if (effectStyleEl) effectStyleEl.value = 'particles';
    setEditingCard(null);
    currentCardRedeemed = false;
    giftCoverEl.classList.remove('revealed');
    shareBox.classList.remove('visible');
    shareUrlEl.value = '';
    setStatus('');
    renderTemplates();
    renderPreview();
  });

  printBtn.addEventListener('click', () => window.print());

  copyBtn.addEventListener('click', async () => {
    if (!shareUrlEl.value) return;
    try {
      await navigator.clipboard.writeText(shareUrlEl.value);
      setStatus('Link kopiert.');
    } catch {
      shareUrlEl.select();
      document.execCommand('copy');
      setStatus('Link markiert.');
    }
  });

  const canvas = document.getElementById('particles');
  const ctx = canvas.getContext('2d');
  const dots = Array.from({ length: 24 }, (_, i) => ({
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

    const effect = effectStyleEl ? effectStyleEl.value : 'particles';
    if (effect !== 'none') {
      ctx.fillStyle = stageEl.dataset.occasion === 'christmas' || effect === 'stars'
        ? 'rgba(255, 255, 255, 0.78)'
        : 'rgba(255, 240, 175, 0.45)';

      for (const d of dots) {
        d.y += d.speed;
        d.x += d.drift;
        if (d.y > 105) { d.y = -5; d.x = (d.x + 31) % 100; }
        if (d.x > 102) d.x = -2;
        if (d.x < -2) d.x = 102;
        ctx.beginPath();
        ctx.arc((d.x / 100) * w, (d.y / 100) * h, d.r, 0, Math.PI * 2);
        ctx.fill();
      }
    }
    requestAnimationFrame(tick);
  }
  requestAnimationFrame(tick);

  if (window.INITIAL_CARD && typeof window.INITIAL_CARD === 'object') {
    applyCardToEditor(window.INITIAL_CARD, { asDuplicate: false });
    if (currentUser && (Number(window.INITIAL_CARD.user_id) === Number(currentUser.id) || isAdminUser())) {
      setEditingCard(window.INITIAL_CARD.id);
    }
  }

  syncSubmitButtonLabel();
  renderAuthUi();
  renderPresets();
  renderTemplates();
  renderPreview();
  loadMyCards();
})();