(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const el = (tag, cls, html) => { const e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; };
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const wait = ms => new Promise(r => setTimeout(r, calm ? 0 : ms));

  /* ---------- Shared helpers ---------- */
  const svg = d => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  const ICON = {
    folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2.5h8a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
    doc: '<path d="M7 3h7l5 5v12a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M14 3v5h5"/>',
    upload: '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
    back: '<path d="m14 6-6 6 6 6"/>',
    user: '<circle cx="12" cy="8" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
    chev: '<path d="m6 9 6 6 6-6"/>',
    flow: '<path d="M10 6h10M10 12h10M10 18h10"/><path d="m3.5 6 1.3 1.3L7.2 5M3.5 12l1.3 1.3L7.2 11M3.5 18l1.3 1.3L7.2 17"/>'
  };
  const boot = JSON.parse(document.getElementById('boot').textContent);
  const me = boot.user;
  let settings = boot.settings;
  let firm = settings.general.firm;
  const who = kind => el('div', 'who ' + kind, kind === 'you'
    ? '<span class="av you">' + svg(ICON.user) + '</span>You'
    : '<span class="av ai holo" aria-hidden="true"><span>ARM</span></span>' + esc(firm) + ' assistant');
  const plural = (n, w) => n + ' ' + w + (n === 1 ? '' : 's');
  const esc = v => String(v).replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch]));
  const DAY = 86400000;
  const ago = n => new Date(Date.now() - n * DAY);
  const startOf = d => new Date(d).setHours(0, 0, 0, 0);
  const daysAgo = d => Math.round((startOf(new Date()) - startOf(d)) / DAY);
  const pad2 = n => String(n).padStart(2, '0');
  const dateIn = (d, f) => f === 'dmy' ? pad2(d.getDate()) + '/' + pad2(d.getMonth() + 1) + '/' + d.getFullYear()
    : f === 'iso' ? d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate())
    : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  const timeIn = (d, f) => f === '24' ? pad2(d.getHours()) + ':' + pad2(d.getMinutes()) : ((d.getHours() % 12) || 12) + ':' + pad2(d.getMinutes()) + ' ' + (d.getHours() < 12 ? 'AM' : 'PM');
  const fmtDate = d => dateIn(new Date(d), settings.general.datefmt);
  const clock = d => timeIn(d, settings.general.timefmt);
  const relDay = d => { const n = daysAgo(d); return n <= 0 ? 'Today' : n === 1 ? 'Yesterday' : fmtDate(d); };
  const groupOf = d => { const n = daysAgo(d); return n <= 0 ? 'Today' : n === 1 ? 'Yesterday' : n <= 7 ? 'Previous 7 days' : 'Earlier'; };
  const sizeOf = b => b < 1048576 ? Math.max(b ? 1 : 0, Math.round(b / 1024)) + ' KB' : b < 1073741824 ? (b / 1048576).toFixed(1) + ' MB' : (b / 1073741824).toFixed(1) + ' GB';

  /* ---------- The firm's cases and the person's chats, both kept on the server ---------- */
  let seq = 100;
  const cases = [];
  let casesState = 'loading';     /* loading, ready or failed */
  let tplSaved = '', tplTimer = 0;
  const caseFile = f => ({ id: f.id, name: f.name, size: sizeOf(f.size), added: new Date(f.added), ready: true, pages: f.pages || 0, kind: f.kind });
  /* What the server keeps of a case. A bundle row points to its file by id, not by the object on this screen. */
  const keepKey = (k, v) => k === 'src' ? undefined : v;
  const casePayload = c => ({ name: c.name, client: c.client, authority: c.authority, number: c.number, flow: JSON.stringify(c.flow || null, keepKey), bundles: JSON.stringify(c.bundles || [], keepKey) });
  const snapshot = c => JSON.stringify(casePayload(c));
  /* A short message at the foot of the screen, for something that went wrong away from where the person is looking. */
  let toastTimer = 0;
  function toast(text, stay) {
    const box = $('#toast');
    clearTimeout(toastTimer);
    box.textContent = text; box.hidden = !text;
    if (text && !stay) toastTimer = setTimeout(() => { box.hidden = true; }, 9000);
  }
  /* The person's chats, newest first. Titles come first; the questions of a chat are fetched when it is opened. */
  const chats = [];
  /* A long chat is split: its earlier part is archived, kept with the chat, and can be opened again. */
  const allTurns = c => (c.archive || []).reduce((list, part) => list.concat(part.turns), []).concat(c.turns);
  function chatFiles(c) {
    const out = [];
    const take = (turns, part) => turns.forEach(t => t.used.forEach(u => (u.type === 'folder' ? u.files || [] : [u]).forEach(a => {
      if (a.type !== 'upload') return;
      const had = out.find(x => x.a.id === a.id);
      if (had) had.part = part; else out.push({ a: a, part: part });
    })));
    (c.archive || []).forEach((part, i) => take(part.turns, 'Archived part ' + (i + 1)));
    take(c.turns, 'Current part');
    return out;
  }
  let current = null;
  let attachments = [];
  let panelOpen = true;

  /* ---------- Views ---------- */
  const views = { home: $('#view-home'), chat: $('#view-chat'), search: $('#view-search'), kb: $('#view-kb'), 'case': $('#view-case'), settings: $('#view-settings') };
  const composer = $('#composer'), fineprint = $('.fineprint');
  const thread = $('#thread'), input = $('#q'), send = $('#send');
  const titleInput = $('#chat-title');

  function show(name) {
    Object.keys(views).forEach(k => { views[k].hidden = k !== name; });
    const railName = name === 'chat' ? 'home' : name;
    $$('.rail button').forEach(b => {
      if (b.dataset.view === railName) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current');
    });
    if (name === 'home') { $('#slot-home').append(composer, fineprint); renderHomeSide(); }
    if (name === 'chat') $('#slot-chat').append(composer, fineprint);
    const side = name === 'home' || name === 'chat';
    document.body.classList.toggle('can-panel', side);
    document.body.classList.toggle('has-panel', side && panelOpen);
    closeScope(); closeMenu();
  }

  /* The list of chats beside Home and the open chat, newest first. */
  function renderPanel() {
    const box = $('#panel-list'); box.innerHTML = '';
    ['Today', 'Yesterday', 'Previous 7 days', 'Earlier'].forEach(g => {
      const list = chats.filter(c => groupOf(c.at) === g);
      if (!list.length) return;
      const sec = el('section', 'p-group'); const h = el('h2'); h.textContent = g; const ul = el('ul', 'p-list');
      list.forEach(c => {
        const li = el('li'); const b = el('button'); b.type = 'button'; b.dataset.chat = c.id;
        b.textContent = c.title; b.title = c.title;
        if (c === current) b.setAttribute('aria-current', 'true');
        if (c.busy) b.classList.add('is-busy');
        li.append(b); ul.append(li);
      });
      sec.append(h, ul); box.append(sec);
    });
    if (!chats.length) box.append(el('p', 'p-empty', 'No chats yet. Ask a question to start one.'));
  }

  function newChat() {
    current = null;
    thread.innerHTML = '';
    suggest([]);
    clearAttached();
    renderPanel(); renderQueue(); sync();
    show('home');
    window.scrollTo(0, 0);
    input.focus();
  }

  /* Fetches the questions, answers and files of a chat the first time they are needed. */
  function loadChat(c) {
    if (c.loaded) return Promise.resolve();
    if (!c.loading) c.loading = getJson('/chats/' + c.id).then(d => {
      c.turns = d.turns.map(turnOf);
      c.archive = d.archive.map(p => ({ at: new Date(p.at), turns: p.turns.map(turnOf) }));
      c.long = d.long;
      c.loaded = true;
    }).finally(() => { c.loading = null; });
    return c.loading;
  }
  /* Says, under the last answer, that the next question will start a new part. */
  function longNote(c) {
    $$('.long-note', thread).forEach(x => x.remove());
    if (c.long) thread.append(el('p', 'turn-note long-note', 'This chat has grown long. Your next question starts a new part: the earlier questions and their files are archived, kept for reading but no longer sent to Claude. To keep using a file, attach it again from Files.'));
  }

  /* Resume: put a past chat back on screen, ready for the next question. */
  async function openChat(c) {
    current = c;
    thread.innerHTML = '';
    suggest([]);
    titleInput.value = c.title;
    renderPanel();
    show('chat');
    if (!c.loaded) {
      thread.append(el('p', 'thread-wait', 'Opening the chat…'));
      try { await loadChat(c); } catch (err) {
        if (current === c) thread.innerHTML = '<p class="thread-wait">This chat could not be opened. Check the connection, then open it again.</p>';
        return;
      }
      if (current !== c) return;
      thread.innerHTML = '';
    }
    archiveBars(c);
    /* A turn whose answer is being written keeps its moving parts; one this page has not followed yet is picked up here. */
    c.turns.forEach(t => {
      if (t.live) { thread.append(t.live.turn); t.live.shown(); }
      else if (t.working && !c.busy) watch(c, t);
      else renderTurn(t);
    });
    const last = c.turns[c.turns.length - 1];
    if (last && !c.busy && !(c.queue || []).length) suggest(readAnswer(last.answer).next);
    longNote(c);
    syncChatFiles(); renderQueue(); sync();
    window.scrollTo(0, document.documentElement.scrollHeight);
    input.focus({ preventScroll: true });
  }

  $$('.rail button[data-view]').forEach(b => b.addEventListener('click', () => {
    const v = b.dataset.view;
    if (v === 'home') { newChat(); return; }
    show(v); window.scrollTo(0, 0);
    if (v === 'search') { renderHistory(); $('#search-input').focus(); }
    if (v === 'kb') { kbView = { name: 'list' }; renderKb(); }
    if (v === 'case') { caseView = { name: 'list' }; renderCases(); }
    if (v === 'settings') { previewDate(); renderLog(); }
  }));
  $('#new-chat').addEventListener('click', newChat);

  /* ---------- Chat title: click, type, done. The new name is saved on the server. ---------- */
  let titleBefore = '';
  titleInput.addEventListener('focus', () => { titleBefore = titleInput.value; });
  titleInput.addEventListener('input', () => {
    const v = titleInput.value.trim();
    if (current && v) { current.title = v; renderPanel(); }
  });
  titleInput.addEventListener('blur', () => {
    if (!current) return;
    titleInput.value = current.title;
    if (current.id && current.title !== titleBefore) {
      const c = current, old = titleBefore;
      sendJson('PATCH', '/chats/' + c.id, { title: c.title }).catch(() => {
        c.title = old; renderPanel();
        if (current === c) titleInput.value = old;
        toast('The new name could not be saved, so the chat keeps its old name. Check the connection, then try again.');
      });
    }
  });
  titleInput.addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); titleInput.blur(); }
    if (e.key === 'Escape' && current) { current.title = titleBefore; renderPanel(); titleInput.blur(); }
  });

  /* ---------- Reading an answer ----------
     Claude writes Markdown, marks each statement of law with its source number like [1], and adds
     <source>, <draft> and <next> tags. The format is set in app/Assistant/SystemPrompt.php: change the two together. */
  function inline(text, refs) {
    const keep = [];
    let out = esc(text).replace(/`([^`\n]+)`/g, (m, code) => { keep.push('<code>' + code + '</code>'); return '\u0001' + (keep.length - 1) + '\u0001'; });
    out = out.replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
    out = out.replace(/\*\*([^*\n]+?)\*\*/g, '<strong>$1</strong>').replace(/(^|[^*\w])\*([^*\s][^*\n]*?)\*(?![*\w])/g, '$1<em>$2</em>');
    if (refs) out = out.replace(/\s*\[(\d{1,3})\]/g, (m, n) => '<button type="button" class="ref" data-n="' + n + '" aria-label="Source ' + n + '">' + n + '</button>');
    return out.replace(/\u0001(\d+)\u0001/g, (m, i) => keep[+i]);
  }
  const LI = /^(\s*)([-*+]|\d{1,3}[.)])\s+(.*)$/;
  const isRule = l => /^\s*([-*_])(\s*\1){2,}\s*$/.test(l);
  const isTableRow = l => /^\s*\|.*\|\s*$/.test(l);
  const cells = l => l.trim().replace(/^\||\|$/g, '').split('|').map(x => x.trim());
  const startsBlock = l => /^(#{1,4}\s|```|\s*>)/.test(l) || LI.test(l) || isRule(l) || isTableRow(l);
  function listHtml(items) {
    let html = ''; const stack = [];
    items.forEach(it => {
      while (stack.length > 1 && it.indent < stack[stack.length - 1].indent) html += '</li></' + stack.pop().tag + '>';
      if (!stack.length || it.indent > stack[stack.length - 1].indent) {
        const tag = it.ordered ? 'ol' : 'ul';
        html += '<' + tag + (it.ordered && it.start > 1 ? ' start="' + it.start + '"' : '') + '>';
        stack.push({ indent: it.indent, tag: tag });
      } else html += '</li>';
      html += '<li>' + it.html;
    });
    while (stack.length) html += '</li></' + stack.pop().tag + '>';
    return html;
  }
  /* Markdown to a list of blocks: { kind, html }. Text is escaped first, so nothing in an answer runs as markup. */
  function mdBlocks(src) {
    const lines = src.split('\n'), out = [];
    let i = 0, m;
    while (i < lines.length) {
      const line = lines[i];
      if (!line.trim()) { i++; continue; }
      if (/^```/.test(line)) {
        const buf = []; i++;
        while (i < lines.length && !/^```/.test(lines[i])) buf.push(lines[i++]);
        i++; out.push({ kind: 'pre', html: '<pre>' + esc(buf.join('\n')) + '</pre>' }); continue;
      }
      if ((m = /^(#{1,4})\s+(.*)$/.exec(line))) { out.push({ kind: 'head', html: '<h3>' + inline(m[2].replace(/\s+#+\s*$/, ''), true) + '</h3>' }); i++; continue; }
      if (isRule(line)) { i++; continue; }
      if (isTableRow(line) && i + 1 < lines.length && /^\s*\|?[\s:|-]*-[\s:|-]*\|?\s*$/.test(lines[i + 1])) {
        const head = cells(line), rows = []; i += 2;
        while (i < lines.length && isTableRow(lines[i])) rows.push(cells(lines[i++]));
        out.push({ kind: 'table', html: '<div class="md-table"><table><thead><tr>' + head.map(h => '<th>' + inline(h, true) + '</th>').join('') + '</tr></thead><tbody>' +
          rows.map(r => '<tr>' + head.map((h, k) => '<td>' + inline(r[k] || '', true) + '</td>').join('') + '</tr>').join('') + '</tbody></table></div>' });
        continue;
      }
      if (/^\s*>/.test(line)) {
        const buf = [];
        while (i < lines.length && /^\s*>/.test(lines[i])) buf.push(lines[i++].replace(/^\s*>\s?/, ''));
        out.push({ kind: 'quote', html: '<blockquote>' + buf.map(x => inline(x, true)).join('<br>') + '</blockquote>' }); continue;
      }
      if (LI.test(line)) {
        const items = [];
        while (i < lines.length) {
          if ((m = LI.exec(lines[i]))) {
            items.push({ indent: m[1].length, ordered: /\d/.test(m[2]), start: parseInt(m[2], 10) || 1, html: inline(m[3], true) }); i++;
          } else if (lines[i].trim() && /^\s{2,}/.test(lines[i]) && items.length) {
            items[items.length - 1].html += '<br>' + inline(lines[i].trim(), true); i++;
          } else if (!lines[i].trim() && i + 1 < lines.length && LI.test(lines[i + 1])) { i++; }
          else break;
        }
        out.push({ kind: 'list', html: listHtml(items) }); continue;
      }
      const buf = [];
      while (i < lines.length && lines[i].trim() && !(buf.length && startsBlock(lines[i]))) buf.push(lines[i++]);
      out.push({ kind: 'p', html: '<p>' + buf.map(x => inline(x.trim(), true)).join('<br>') + '</p>' });
    }
    return out;
  }
  /* A document is kept as written: numbered paragraphs stay numbered, line breaks stay, "^ " centres a line. */
  function draftHtml(src) {
    return src.split(/\n\s*\n/).map(par => {
      let lines = par.split('\n').filter(x => x.trim());
      if (!lines.length) return '';
      const centred = lines.every(x => /^\^\s?/.test(x));
      lines = lines.map(x => x.replace(/^\^\s?/, '').replace(/^#{1,4}\s+(.*)$/, '**$1**'));
      return '<p' + (centred ? ' class="c"' : '') + '>' + lines.map(x => inline(x, false)).join('<br>') + '</p>';
    }).join('');
  }
  const TAGS = ['<source', '<draft', '<next', '</source>', '</draft>', '</next>'];
  /* Splits what Claude wrote into the answer text, the documents, the sources and the follow-up questions.
     live = the answer is still arriving, so a half-written tag at the end is held back. */
  function readAnswer(raw, live) {
    const out = { parts: [], sources: {}, next: [] };
    let text = String(raw || '').replace(/\r/g, '');
    text = text.replace(/<source\s+([^>]*)>([\s\S]*?)<\/source>/g, (m, attrs, body) => {
      const attr = name => (new RegExp('\\b' + name + '="([^"]*)"').exec(attrs) || [])[1] || '';
      if (attr('n')) out.sources[attr('n')] = { kind: attr('kind'), cite: attr('cite') || body.trim(), sum: attr('cite') ? body.trim() : '' };
      return '';
    });
    text = text.replace(/<next>([\s\S]*?)(<\/next>|$)/, (m, body, end) => {
      if (end) out.next = body.split('\n').map(x => x.replace(/^\s*(?:[-*]|\d+[.)])\s*/, '').trim()).filter(Boolean).slice(0, 3);
      return '';
    });
    if (live) {
      text = text.replace(/<source\s[^>]*>[^<]*$/, '');
      const at = text.lastIndexOf('<');
      if (at >= 0 && !text.slice(at).includes('>')) {
        const head = text.slice(at).split(/\s/)[0];
        if (TAGS.some(t => t.startsWith(head) || head.startsWith(t))) text = text.slice(0, at);
      }
    }
    const re = /<draft(?:\s+title="([^"]*)")?\s*>([\s\S]*?)(<\/draft>|$)/g;
    let last = 0, m;
    while ((m = re.exec(text))) {
      if (text.slice(last, m.index).trim()) out.parts.push({ text: text.slice(last, m.index) });
      out.parts.push({ draft: { title: (m[1] || 'Draft').trim(), md: m[2].trim() } });
      last = re.lastIndex;
      if (!m[3]) break;
    }
    if (text.slice(last).trim()) out.parts.push({ text: text.slice(last) });
    return out;
  }
  /* Which provision read in the law library a source line cites: the law by its title, the provision by its number,
     so that "section 7" is not taken for section 74 or 7A. */
  function lawOfCite(cite, reads) {
    /* The library names a law with its number in brackets at the end, "Contracts Act 1950 (Act 136)"; a source leaves that out. */
    const bare = name => {
      let t = String(name || '').trim().toLowerCase(), depth = 0;
      if (t.endsWith(')')) for (let i = t.length - 1; i >= 0; i--) {
        if (t[i] === ')') depth++; else if (t[i] === '(' && --depth === 0) { t = t.slice(0, i).trim(); break; }
      }
      return t;
    };
    const low = cite.toLowerCase(), named = (reads || []).filter(r => bare(r.title) && low.includes(bare(r.title)));
    /* A source that says it is from the law library but words the title its own way is matched by the number alone,
       where the answer read one law only. */
    const one = !named.length && low.includes('(law library') && new Set((reads || []).map(r => r.law)).size === 1;
    let best = null;
    (named.length ? named : one ? reads : []).forEach(r => {
      const full = String(r.title || '').toLowerCase(), short = bare(r.title);
      const at = !named.length ? Math.max(0, low.indexOf(',')) : low.includes(full) ? low.indexOf(full) + full.length : low.indexOf(short) + short.length;
      const rest = low.slice(at).split('(law library')[0];
      /* A long Schedule is kept in parts; a source names the Schedule, not the part. */
      const parts = String(r.number).toLowerCase().replace(/\s*\(part \d+\)$/, '').match(/[a-z]+|\d+[a-z]*/g) || [];
      if (!parts.length) return;
      const re = new RegExp('(?<![0-9])' + parts.map(x => x === 'o' ? '(?:o|order|aturan)' : x === 'r' ? '(?:r|rule|kaedah)' : x).join('[\\s.,()]*') + '(?![0-9]|[a-z](?![a-z]))');
      const m = re.exec(rest);
      if (m && (!best || m.index < best.at)) best = { at: m.index, law: r.law, n: r.number };
    });
    return best;
  }
  /* Which file of this chat, or of a case folder imported into it, a source line names, and the page it gives. */
  function fileOfCite(cite) {
    if (!current) return null;
    const low = cite.toLowerCase(), pool = chatFiles(current).map(f => ({ id: f.a.id, name: f.a.name }));
    current.turns.concat(...(current.archive || []).map(part => part.turns)).forEach(t => (t.used || []).forEach(u => {
      const c = u.type === 'folder' ? cases.find(x => x.id === u.caseId) : null;
      if (c) c.files.forEach(f => { if (f.id) pool.push({ id: f.id, name: f.name }); });
    }));
    const hit = pool.filter(f => f.name && low.includes(f.name.toLowerCase())).sort((x, y) => y.name.length - x.name.length)[0];
    if (!hit) return null;
    const page = /(?:page|p\.|halaman|muka surat|m\/s)\s*(\d+)/i.exec(cite);
    return '/chats/files/' + hit.id + (page && /\.pdf$/i.test(hit.name) ? '#page=' + page[1] : '');
  }
  /* A source beside the answer. One that cites a provision read in the law library opens that provision;
     one that cites a file opens the file, at the page where the source gives one. */
  function noteEl(src, n, t) {
    const note = el('div', 'note'); note.dataset.n = n; note.tabIndex = 0;
    const law = lawOfCite(src.cite, t && t.library), file = !law && src.kind === 'Your file' ? fileOfCite(src.cite) : null;
    const cite = law ? '<button type="button" class="cite-link" data-lawref="' + esc(law.law) + '" data-n="' + esc(law.n) + '" title="Open this provision">' + esc(src.cite) + '</button>'
      : file ? '<a class="cite-link" href="' + esc(file) + '" target="_blank" rel="noopener" title="Open this file">' + esc(src.cite) + '</a>' : esc(src.cite);
    note.innerHTML = '<span class="num">' + esc(n) + '</span><div><p class="cite">' + cite + '</p>' + (src.kind ? '<p class="kind' + (src.kind === 'Your file' ? ' yours' : '') + '">' + esc(src.kind) + '</p>' : '') + '</div>' +
      (src.sum ? '<div class="more"><p class="sum">' + esc(src.sum) + '</p></div>' : '');
    return note;
  }
  /* Draws the answer of a turn: each paragraph with its sources beside it, then any document. */
  function paintAnswer(turn, t, live) {
    $$('.blk.ans, .turn-note, .usage', turn).forEach(x => x.remove());
    /* An answer that was stopped can end in the middle of a tag, as one still being written does. */
    const a = readAnswer(t.answer, live || t.stopped), shown = {};
    const block = (html, full) => { const b = el('div', 'blk ans' + (full ? ' full' : '')); if (html != null) b.append(el('div', 'txt', html)); turn.append(b); return b; };
    a.parts.forEach(p => {
      if (p.draft) { block(null, true).append(draftEl(p.draft)); return; }
      /* A heading stays with the paragraph under it. */
      const groups = [];
      mdBlocks(p.text).forEach((b, k, all) => {
        if (k && all[k - 1].kind === 'head') groups[groups.length - 1] += b.html; else groups.push(b.html);
      });
      groups.forEach(html => {
        const blk = block(html), notes = el('aside', 'notes');
        $$('.ref', blk).forEach(r => {
          const n = r.dataset.n;
          if (shown[n] || !a.sources[n]) return;
          shown[n] = true; notes.append(noteEl(a.sources[n], n, t));
        });
        if (notes.children.length) notes.setAttribute('aria-label', 'Sources for this paragraph');
        blk.append(notes);
      });
    });
    const unused = Object.keys(a.sources).filter(n => !shown[n]);
    if (unused.length && !live) {
      const blk = block('<p class="src-more">Also relied on:</p>'), notes = el('aside', 'notes');
      unused.forEach(n => notes.append(noteEl(a.sources[n], n, t)));
      blk.append(notes);
    }
    if (live) return a;
    (t.changes || []).forEach(ch => block(null, true).append(changesEl(t, ch)));
    if ((t.library || []).length) block(null, true).append(libraryEl(t.library));
    if (t.bank && ((t.bank.read || []).length || (t.bank.added || []).length)) block(null, true).append(bankEl(t.bank));
    if (t.usage) turn.append(el('p', 'usage', esc(usageText(t.usage))));
    if (t.cut) turn.append(el('p', 'turn-note', 'The answer reached the length limit and stops here. Ask for the rest in a new question.'));
    if (t.stopped) turn.append(el('p', 'turn-note', t.answer.trim() ? 'You stopped this answer here, before it was finished.' : 'You stopped this answer before anything was written.'));
    if (t.error) { const p = el('p', 'turn-note is-error'); p.setAttribute('role', 'alert'); p.textContent = t.error; turn.append(p); }
    return a;
  }

  /* Draws one question and its answer, and returns the element. */
  function paintUsed(turn, t) {
    const old = $('.q-attached', turn); if (old) old.remove();
    if (!t.used.length) return;
    const r = el('div', 'q-attached'); t.used.forEach(a => r.append(chipEl(a)));
    $('.question', turn).after(r);
  }
  function renderTurn(t, live, into) {
    const turn = el('article', 'turn' + (live ? ' enter' : ''));
    const q = el('div', 'blk'); const qin = el('div'); const h = el('h2', 'question'); h.textContent = t.text; qin.append(who('you'), h);
    q.append(qin);
    turn.append(q, who('ai'));
    paintUsed(turn, t);
    (into || thread).append(turn);
    if (!live) paintAnswer(turn, t, false);
    return turn;
  }

  /* Suggested next questions for the latest answer, kept right above the question box. */
  function suggest(list) {
    const box = $('#suggest'); box.innerHTML = '';
    (list || []).forEach(x => { const b = el('button', 'chip'); b.type = 'button'; b.textContent = x; b.dataset.ask = x; box.append(b); });
  }

  /* ---------- Talking to the server ---------- */
  const csrf = ($('meta[name="csrf-token"]') || {}).content || '';
  /* A reply that is not what was asked for means the session has ended: go back to the sign-in page. */
  function signedOut(res) { return res.status === 401 || res.status === 419 || res.redirected; }
  async function getJson(url) {
    const res = await fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
    if (signedOut(res)) { location.reload(); throw new Error('signed out'); }
    if (!res.ok) throw new Error('HTTP ' + res.status);
    return res.json();
  }
  /* Many hosts refuse PUT, PATCH and DELETE before they reach the app, so every change is sent as POST and names what it really is. */
  async function sendJson(method, url, body) {
    const headers = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf };
    if (method !== 'POST') { headers['X-HTTP-Method-Override'] = method; body = Object.assign({ _method: method }, body); }
    const res = await fetch(url, { method: 'POST', credentials: 'same-origin', body: JSON.stringify(body), headers: headers });
    if (signedOut(res)) { location.reload(); throw new Error('signed out'); }
    if (!res.ok) throw new Error('HTTP ' + res.status);
    return res.json();
  }
  /* Like sendJson, but hands back the server's answer either way, for a form that shows what was wrong. */
  async function callJson(method, url, body) {
    const headers = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf };
    if (method !== 'POST') { headers['X-HTTP-Method-Override'] = method; body = Object.assign({ _method: method }, body); }
    let res;
    try { res = await fetch(url, { method: 'POST', credentials: 'same-origin', body: JSON.stringify(body), headers: headers }); }
    catch (err) { return { ok: false, status: 0, data: {} }; }
    if (signedOut(res)) { location.reload(); return { ok: false, status: 401, data: {} }; }
    let data = {};
    try { data = await res.json(); } catch (err) { /* not JSON: the caller's own words are used */ }
    return { ok: res.ok, status: res.status, data: data || {} };
  }
  /* The first thing the server said was wrong, or the words given when it said nothing useful. */
  const firstError = (r, fallback) => {
    const errs = r.data && r.data.errors;
    if (errs && Object.keys(errs).length) return errs[Object.keys(errs)[0]][0];
    return r.data && r.data.message && (r.status === 403 || r.status === 409 || r.status === 422) ? r.data.message : fallback;
  };
  /* Reads the pieces of an answer as the server sends them. */
  async function readEvents(res, on) {
    const reader = res.body.getReader(), dec = new TextDecoder();
    let buf = '';
    for (;;) {
      const step = await reader.read();
      if (step.done) break;
      buf += dec.decode(step.value, { stream: true });
      let at;
      while ((at = buf.indexOf('\n\n')) >= 0) {
        const part = buf.slice(0, at); buf = buf.slice(at + 2);
        const ev = /^event: (.+)$/m.exec(part), data = /^data: (.+)$/m.exec(part);
        if (ev && data) on(ev[1], JSON.parse(data[1]));
      }
    }
  }
  const fileOf = f => ({ type: 'upload', id: f.id, name: f.name, size: sizeOf(f.size), added: new Date(f.added), thumb: f.kind === 'image' ? '/chats/files/' + f.id : '', kept: true });
  /* Files that came with a case folder are shown as one chip for the folder. */
  function usedOf(files) {
    const used = [], folders = {};
    (files || []).forEach(f => {
      if (!f.folder) { used.push(fileOf(f)); return; }
      if (!folders[f.folder]) used.push(folders[f.folder] = { type: 'folder', name: f.folder, count: 0, files: [] });
      folders[f.folder].files.push(fileOf(f)); folders[f.folder].count++;
    });
    return used;
  }
  const turnOf = t => ({ id: t.id, text: t.text, used: usedOf(t.files), answer: t.answer || '', error: t.error || null, cut: !!t.cut, usage: t.usage || null, changes: t.changes || null, bank: t.bank || null, library: t.library || null,
    /* working: the answer is being written on the server right now; doing: what the assistant last said it was working on. */
    working: !!t.working, doing: t.doing || [], asked: t.asked ? new Date(t.asked) : null, stopped: !!t.stopped });
  /* The tokens an answer used and what they cost, in a sentence. The cost is worked out on the server from the list price. */
  const count = n => Number(n).toLocaleString('en-MY');
  const money = v => v < 0.1 ? v.toFixed(4) : v.toFixed(2);
  function usageText(u) {
    return 'Tokens used: ' + count(u.input) + ' read' + (u.cached ? ' (' + count(u.cached) + ' of them reused from earlier in this chat, at a lower price)' : '') +
      ', ' + count(u.output) + ' written.' +
      (u.usd == null ? '' : ' Cost: about US$' + money(u.usd) + (u.myr == null ? '' : ' (RM ' + money(u.myr) + ')') + '.');
  }
  async function loadChats() {
    try {
      const rows = await getJson('/chats');
      rows.forEach(r => chats.push({ id: r.id, title: r.title, at: new Date(r.at), turns: [], archive: [], loaded: false, questions: r.questions, archived: r.archived, files: r.files, working: !!r.working }));
    } catch (err) {
      $('#panel-list').innerHTML = '<p class="p-empty">Your chats could not be loaded. Check the connection, then reload the page.</p>';
      return;
    }
    restoreQueues();
    renderPanel();
    /* An answer that was being written when the page was opened is followed to its end, whichever chat is on screen.
       A question that was waiting in line when the page was reloaded is sent once nothing is in its way. */
    chats.filter(c => c.working || (c.queue || []).length).forEach(c => loadChat(c).then(() => {
      const t = c.turns[c.turns.length - 1];
      if (t && t.working) { if (!c.busy) watch(c, t); } else flush(c);
    }, () => {}));
  }

  /* ---------- Asking ----------
     An answer is written on the server whether or not this page is watching. The page follows it live when it
     asked the question itself. After a reload, or when the connection dropped, it asks every two seconds how far
     the answer has got. While a chat is being answered, further questions wait in line under it: Enter keeps a
     question waiting, and Ctrl+Enter stops the answer being written and sends the question at once. */
  const filesOf = t => t.used.reduce((n, a) => n + (a.type === 'folder' ? a.count : 1), 0);

  /* The moving part of a turn while its answer is being written: the status line with its clock, and above it the
     lines of what the assistant has worked on. The turn is drawn off screen when its chat is not the open one. */
  function liveTurn(chat, t, began) {
    const turn = renderTurn(t, true, current === chat ? null : el('div'));
    const speaker = $('.who.ai', turn), status = el('div', 'status', '<i></i><span></span><time></time>');
    const steps = el('ol', 'thought'); steps.setAttribute('aria-label', 'What the assistant has worked on so far');
    const say = text => { status.children[1].textContent = text; };
    const up = () => status.parentNode === turn;
    const near = () => current === chat && window.innerHeight + window.scrollY > document.body.scrollHeight - 160;
    speaker.classList.add('is-working');
    turn.append(steps, status);
    let titled = false, frame = 0;
    const fileCount = filesOf(t);
    const slow = setTimeout(() => { if (!titled && !chat.stopping) say(fileCount > 5 ? 'Reading the files and working out the answer. With this many files it can take several minutes.' : 'Working out the answer. A hard question can take a minute or more.'); }, 4000);
    /* How long the wait has been, so a long silence does not look like a stall. */
    const start = began || Date.now();
    const tick = () => {
      const sec = Math.max(0, Math.round((Date.now() - start) / 1000));
      if (sec >= 5) status.lastChild.textContent = Math.floor(sec / 60) + ':' + String(sec % 60).padStart(2, '0');
    };
    const clock = setInterval(tick, 1000); tick();
    const paint = () => { frame = 0; if (current !== chat) return; paintAnswer(turn, t, true); if (up()) turn.append(steps, status); };
    /* A new line of what the assistant is doing; the earlier lines stay above it. */
    const note = line => {
      if (titled) { steps.append(el('li', '', esc(status.children[1].textContent))); while (steps.children.length > 8) steps.firstChild.remove(); }
      titled = true; say(line);
      if (near()) status.scrollIntoView({ block: 'nearest' });
    };
    const live = {
      turn: turn, say: say,
      /* A short line from the assistant saying what it is working on. Once the answer is being written these
         are shown only while it has stopped writing to use one of its tools. */
      thinking(line) { if (line && !(t.answer && !up())) note(line); },
      /* The assistant used one of its tools. */
      tool(line) { if (!up()) { steps.innerHTML = ''; titled = false; turn.append(steps, status); } note(line); },
      /* A piece of the answer arrived. */
      wrote() { clearTimeout(slow); if (up()) { status.remove(); steps.remove(); } if (!frame) frame = requestAnimationFrame(paint); },
      /* How far the answer has got, as the server tells a page that was not there when it started. */
      polled(d) {
        clearTimeout(slow);
        t.answer = d.answer || '';
        const lines = t.answer ? [] : (d.doing || []);
        steps.innerHTML = ''; lines.slice(0, -1).forEach(x => steps.append(el('li', '', esc(x))));
        titled = lines.length > 0;
        if (!chat.stopping) say(t.answer ? 'Writing the answer' : lines.length ? lines[lines.length - 1] : 'Working out the answer');
        paint(); if (!up()) turn.append(steps, status);
      },
      /* The chat was opened again while the answer is still being written. */
      shown() { paint(); },
      end() {
        clearTimeout(slow); clearInterval(clock); cancelAnimationFrame(frame);
        status.remove(); steps.remove(); speaker.classList.remove('is-working');
        t.live = null; chat.live = null;
      }
    };
    t.live = live; chat.live = live;
    return live;
  }
  /* The finished turn as the server gives it. */
  function takeTurn(chat, t, d) {
    t.id = d.id; t.answer = d.answer; t.error = d.error; t.cut = d.cut; t.stopped = !!d.stopped; t.working = false; chat.long = d.long;
    if (d.files) t.used = usedOf(d.files);
    t.usage = d.usage || null;
    t.changes = d.changes || null;
    t.library = d.library || null;
    t.bank = d.bank || null;
    if (t.bank && (t.bank.added || []).length) { bank = null; bankState = 'idle'; }
  }
  /* The answer is there, or has failed: draw it as it stands, then send the next question that was waiting. */
  function settle(chat, t, live) {
    const turn = live.turn;
    live.end();
    chat.busy = false; chat.stopping = false;
    paintUsed(turn, t);
    const a = paintAnswer(turn, t, false);
    const waiting = (chat.queue || []).some(x => !x.held);
    if (current === chat) {
      suggest(waiting ? [] : a.next);
      longNote(chat);
      syncChatFiles();
    }
    if ((current !== chat || views.chat.hidden) && !waiting && chats.includes(chat)) toast(t.error ? 'The question in “' + chat.title + '” was not answered.' : 'The answer in “' + chat.title + '” is ready.');
    renderPanel(); sync();
    flush(chat);
  }
  /* Follows an answer that is being written without this page: after a reload, or when the connection dropped. */
  async function watch(chat, t, live) {
    chat.busy = true;
    live = live || liveTurn(chat, t, t.asked ? t.asked.getTime() : 0);
    if (!t.live) { t.live = live; chat.live = live; }
    live.polled({ answer: t.answer, doing: t.doing });
    renderPanel(); renderQueue(); sync();
    let misses = 0;
    for (;;) {
      await new Promise(r => setTimeout(r, 2000));
      if (!chats.includes(chat)) { live.end(); chat.busy = false; return; }
      let d = null;
      try { d = await getJson('/chats/' + chat.id + '/turns/' + t.id); misses = 0; } catch (err) { misses++; }
      if (d && !d.working) { takeTurn(chat, t, d); break; }
      if (d) { t.doing = d.doing; live.polled(d); }
      else if (misses > 2 && !chat.stopping) live.say('The server cannot be reached right now. The answer is still being written there; this page keeps trying.');
    }
    /* What the answer changed in a case is fetched, since this page did not see it happen. */
    if ((t.changes || []).length) loadCases();
    settle(chat, t, live);
  }

  async function ask(text, opt) {
    opt = opt || {};
    text = text.trim();
    const sent = opt.sent || attachments.slice();
    if (!text || sent.some(a => a.busy)) return;
    const used = sent.filter(a => a.id), folders = sent.filter(a => a.type === 'folder' && a.caseId);
    let chat = opt.chat || current;
    const fresh = !chat;
    if (fresh) {
      chat = current = { id: null, title: text.length > 70 ? text.slice(0, 69).trimEnd() + '…' : text, turns: [], archive: [], loaded: true, questions: 0, files: 0 };
      thread.innerHTML = '';
    } else {
      chats.splice(chats.indexOf(chat), 1);
    }
    chat.busy = true;
    chat.at = new Date();
    chats.unshift(chat);
    const t = { text: text, used: used.concat(folders).map(a => Object.assign({}, a, { kept: true })), answer: '', error: null, cut: false };
    chat.turns.push(t);
    chat.questions++;
    logEvent('Chat', 'Asked a question', chat.title);
    /* The box keeps the cursor, so the next question can be typed while this one is being answered. */
    if (!opt.queued) { show('chat'); input.value = ''; clearAttached(true); input.focus({ preventScroll: true }); }
    if (current === chat) { titleInput.value = chat.title; syncChatFiles(); suggest([]); $$('.long-note', thread).forEach(x => x.remove()); }
    sync(); renderPanel(); renderQueue();

    const live = liveTurn(chat, t);
    const fileCount = filesOf(t);
    live.say(fileCount ? 'Sending the question and ' + plural(fileCount, 'file') + ' to the assistant' : 'Reading the question');
    if (current === chat && !views.chat.hidden) live.turn.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
    let finished = false, sentBack = '';

    try {
      /* The assistant may change a case's workflow or the firm's templates, so what this screen has not saved yet goes first. */
      await Promise.all(cases.filter(c => c.timer).map(saveCase).concat(saveTplNow()));
      const res = await fetch('/chats/ask', { method: 'POST', credentials: 'same-origin', body: JSON.stringify({ text: text, chat_id: chat.id, file_ids: used.map(a => a.id), case_ids: folders.map(a => a.caseId),
        /* Of a folder where only some files were ticked, just those go. */
        case_files: folders.filter(a => a.only).reduce((m, a) => { m[a.caseId] = a.only; return m; }, {}) }),
        headers: { 'Accept': 'application/json, text/event-stream', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf } });
      if (res.status === 422) {
        const bad = await res.json();
        const errs = bad.errors || {};
        sentBack = (errs.text || errs.file_ids || errs.case_ids || errs.case_files || [])[0] || 'The question could not be sent. Shorten it, then ask again.';
        finished = true;
      } else if (signedOut(res) || !(res.headers.get('content-type') || '').includes('text/event-stream')) {
        if (res.ok || signedOut(res)) { location.reload(); return; }
        t.error = 'The server could not take the question (error ' + res.status + '). Ask again in a moment.';
        finished = true;
      } else {
        await readEvents(res, (event, data) => {
          if (event === 'start') {
            chat.id = data.chat.id; chat.title = data.chat.title; t.id = data.question;
            if (data.archived) {
              chat.long = false;
              /* The chat had grown long: the earlier questions are now an archived part. */
              chat.archive.push({ at: new Date(), turns: chat.turns.splice(0, chat.turns.length - 1) });
              chat.archived = true;
              logEvent('Chat', 'Archived the earlier part of a chat', chat.title);
              if (current === chat) { thread.innerHTML = ''; archiveBars(chat); thread.append(live.turn); }
            }
            if (current === chat) titleInput.value = chat.title;
            renderPanel();
            keepQueues();
            /* Ctrl+Enter was pressed before the server had named the chat. */
            if (chat.stopping) sendStop(chat);
          } else if (event === 'thinking') {
            if (!chat.stopping) live.thinking(data.title);
          } else if (event === 'workflow' || event === 'notes' || event === 'library' || event === 'files' || event === 'guides' || event === 'bank' || event === 'templates' || event === 'bundles' || event === 'cases' || event === 'folder') {
            /* The assistant used one of its tools: it changed a case's workflow or notes (the case as it now stands,
               or one line saying what was changed), looked something up in the law library, opened a file, or read a guide. */
            if (data.cases) { takeCases(data.cases); return; }
            /* The firm's templates as they now stand, after the assistant changed them. */
            if (data.templates) { takeTemplates(data.templates); return; }
            if (data.line) live.tool((event === 'workflow' ? 'Workflow: ' : event === 'notes' ? 'Case notes: ' : event === 'templates' ? 'Templates: ' : event === 'bundles' ? 'Bundles: ' : event === 'cases' ? 'Cases: ' : event === 'folder' ? 'Case folder: ' : '') + data.line);
          } else if (event === 'text') {
            t.answer += data.text;
            live.wrote();
          } else if (event === 'done') {
            takeTurn(chat, t, data);
            finished = true;
          }
        });
      }
    } catch (err) {
      if (!t.id) { t.error = 'The server could not be reached. Check the connection, then ask again.'; finished = true; }
    }

    if (sentBack) {
      /* The server did not take the question: it goes back where it came from, with the reason. */
      live.end(); chat.busy = false; chat.stopping = false;
      chat.turns.pop(); chat.questions--; live.turn.remove();
      if (fresh) { chats.splice(chats.indexOf(chat), 1); if (current === chat) { current = null; show('home'); } }
      renderPanel();
      if (opt.queued && (current !== chat || input.value.trim() || attachments.length)) {
        /* It was waiting in line and the question box is in use: it goes back to the head of the line. */
        chat.queue.unshift({ text: text, sent: sent, held: sentBack });
        if (current !== chat) toast('A question waiting in “' + chat.title + '” was not sent. Open the chat to see why.');
        renderQueue(); sync();
        return;
      }
      attachments = sent; renderAttached(); setNote([sentBack]);
      input.value = text; renderQueue(); sync(); input.focus();
      return;
    }
    chat.files = (chat.files || 0) + fileCount;
    /* The connection went before the answer finished. The server is still writing it, so the page follows it from there. */
    if (!finished) { watch(chat, t, live); return; }
    settle(chat, t, live);
  }

  /* ---------- Questions waiting in line ---------- */
  function sendStop(chat) {
    sendJson('POST', '/chats/' + chat.id + '/stop', {}).catch(() => {
      chat.stopping = false;
      toast('The answer could not be stopped. Your question is sent when it has finished.');
    });
  }
  /* Stops the answer being written in a chat. What was written stays, and the next question in line is sent. */
  function stopAnswer(chat) {
    if (!chat.busy || chat.stopping) return;
    chat.stopping = true;
    if (chat.live) chat.live.say('Stopping this answer');
    if (chat.id) sendStop(chat);
  }
  /* Sends the next question in line, unless the server sent it back and it is waiting to be looked at. */
  function flush(chat) {
    renderQueue();
    if (chat.busy || !chat.queue || !chat.queue.length || chat.queue[0].held) return;
    const item = chat.queue.shift();
    ask(item.text, { chat: chat, sent: item.sent, queued: true });
  }
  /* A question from the box or from a suggestion. With now, the answer being written is stopped to make way for it. */
  function submit(text, now) {
    text = text.trim();
    if (!text || attachments.some(a => a.busy)) return;
    const chat = current;
    if (!chat || !chat.busy) { ask(text); return; }
    chat.queue = chat.queue || [];
    chat.queue[now ? 'unshift' : 'push']({ text: text, sent: attachments.slice() });
    input.value = ''; clearAttached(true); suggest([]);
    renderQueue(); sync();
    if (now) stopAnswer(chat);
  }
  /* The questions waiting in line are kept in this browser tab, so that reloading the page does not lose them.
     They are sent by the page, so they go only while the app is open in this tab. */
  const QUEUES = 'arm-queues-' + me.id;
  let queuesRead = false;
  function keepQueues() {
    if (!queuesRead) return;
    const rows = chats.filter(c => c.id && (c.queue || []).length).map(c => ({ id: c.id, queue: c.queue.map(item => ({
      text: item.text, held: item.held || null,
      sent: item.sent.filter(a => a.type === 'folder' || a.id).map(a => a.type === 'folder'
        ? { type: 'folder', caseId: a.caseId, name: a.name, count: a.count, only: a.only, of: a.of }
        : { type: 'upload', id: a.id, name: a.name, size: a.size, added: a.added, thumb: a.thumb ? '/chats/files/' + a.id : '', kept: !!a.kept })
    })) }));
    try { if (rows.length) sessionStorage.setItem(QUEUES, JSON.stringify(rows)); else sessionStorage.removeItem(QUEUES); } catch (err) { /* no room, or storage is off: the line then lasts until the page is reloaded */ }
  }
  function restoreQueues() {
    let rows = [];
    queuesRead = true;
    try { rows = JSON.parse(sessionStorage.getItem(QUEUES) || '[]'); } catch (err) { rows = []; }
    rows.forEach(r => {
      const c = chats.find(x => x.id === r.id);
      if (c && Array.isArray(r.queue)) c.queue = r.queue.map(item => ({ text: String(item.text || ''), held: item.held || null,
        sent: (item.sent || []).map(a => a.type === 'upload' ? Object.assign(a, { added: new Date(a.added) }) : a) })).filter(item => item.text.trim());
    });
  }
  const queueBox = $('#queue');
  function renderQueue() {
    keepQueues();
    const list = current && current.queue || [];
    queueBox.innerHTML = '';
    list.forEach((item, i) => {
      const li = el('li', 'queued' + (item.held ? ' is-held' : ''));
      const text = el('span', 'queued-text'); text.textContent = item.text;
      const n = item.sent.reduce((k, a) => k + (a.type === 'folder' ? a.count : 1), 0);
      li.append(el('span', 'tag ' + (item.held ? 'solid' : 'soft'), item.held ? 'Not sent' : 'Waiting'), text);
      if (n) li.append(el('small', '', esc(plural(n, 'file'))));
      li.append(el('span', 'queued-acts',
        iconBtn('queue', 'now', 'up', current.busy ? 'Send now and stop the answer being written' : 'Send now', i) +
        iconBtn('queue', 'edit', 'edit', 'Put back in the question box', i) +
        iconBtn('queue', 'drop', 'bin', 'Remove this question', i)));
      if (item.held) { const why = el('p', 'queued-why'); why.textContent = item.held; li.append(why); }
      queueBox.append(li);
    });
    queueBox.hidden = !list.length;
  }
  queueBox.addEventListener('click', e => {
    const b = e.target.closest('[data-queue]'); if (!b || !current || !current.queue) return;
    const chat = current, i = +b.dataset.id, item = chat.queue[i]; if (!item) return;
    if (b.dataset.queue === 'edit' && (input.value.trim() || attachments.length)) { toast('Send or clear what is in the question box first.'); return; }
    chat.queue.splice(i, 1);
    if (b.dataset.queue === 'now') {
      item.held = null; chat.queue.unshift(item);
      if (chat.busy) { renderQueue(); stopAnswer(chat); } else flush(chat);
      return;
    }
    if (b.dataset.queue === 'edit') { attachments = item.sent; renderAttached(); input.value = item.text; input.focus(); }
    else item.sent.forEach(dropUpload);
    renderQueue(); sync();
    /* With the question that was sent back out of the way, the ones behind it can go. */
    flush(chat);
  });

  composer.addEventListener('submit', e => { e.preventDefault(); submit(input.value, false); });
  /* Enter sends, or keeps the question waiting while an answer is being written. Ctrl+Enter (Cmd+Enter on a Mac) sends it at once. */
  input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); submit(input.value, e.ctrlKey || e.metaKey); } });
  let linedWas = false;
  function sync() {
    const lined = !!(current && current.busy);
    send.disabled = !input.value.trim() || attachments.some(a => a.busy);
    if (lined !== linedWas) {
      linedWas = lined;
      input.placeholder = lined ? 'Type your next question. Enter keeps it waiting, Ctrl+Enter sends it now.' : 'Type your question';
      send.setAttribute('aria-label', lined ? 'Keep this question waiting' : 'Send question');
    }
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 192) + 'px';
  }
  input.addEventListener('input', sync);

  document.addEventListener('click', e => {
    const a = e.target.closest('[data-ask]'); if (a) { submit(a.dataset.ask, false); return; }
    const o = e.target.closest('[data-chat]');
    if (o) { const c = chats.find(x => x.id === +o.dataset.chat); if (c && c !== current) openChat(c); else if (c) show('chat'); return; }
    const d = e.target.closest('[data-d]'); if (d) { draftAction(d); return; }
    const w = e.target.closest('[data-w]'); if (w) { workflowAction(w); return; }
    const r = e.target.closest('.ref');
    if (r) {
      const note = $('.note[data-n="' + r.dataset.n + '"]', r.closest('.turn'));
      if (note) { note.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'nearest' }); note.focus({ preventScroll: true }); }
    }
  });

  /* A claim, its marker and its margin note light up together. */
  function light(e, on) {
    const t = e.target.closest && e.target.closest('[data-n]'); if (!t) return;
    const turn = t.closest('.turn'); if (!turn) return;
    $$('[data-n="' + t.dataset.n + '"]', turn).forEach(x => x.classList.toggle('is-lit', on));
  }
  thread.addEventListener('mouseover', e => light(e, true));
  thread.addEventListener('mouseout', e => light(e, false));
  thread.addEventListener('focusin', e => light(e, true));
  thread.addEventListener('focusout', e => light(e, false));

  /* ---------- Scope note ---------- */
  const scope = $('#scope'), pop = $('#scope-pop');
  function closeScope() { pop.hidden = true; scope.setAttribute('aria-expanded', 'false'); }
  scope.addEventListener('click', e => { e.stopPropagation(); closeMenu(); const open = pop.hidden; pop.hidden = !open; scope.setAttribute('aria-expanded', String(open)); });
  document.addEventListener('click', e => { if (!pop.hidden && !pop.contains(e.target)) closeScope(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeScope(); });

  /* ---------- Attachments: chips above the question ---------- */
  const file = $('#file'), slot = $('#attached-slot');
  /* A file of a question that was asked opens in a new tab; one still waiting to be sent can be removed. */
  function chipEl(a, onRemove) {
    const open = !onRemove && a.id;
    const chip = el(open ? 'a' : 'span', 'attached' + (a.busy ? ' is-busy' : ''), a.thumb ? '' : svg(a.type === 'folder' ? ICON.folder : ICON.doc));
    if (open) { chip.href = '/chats/files/' + a.id; chip.target = '_blank'; chip.rel = 'noopener'; chip.title = 'Open ' + a.name; }
    if (a.thumb) { const im = el('img'); im.src = a.thumb; im.alt = ''; chip.append(im); }
    const name = el('span'); name.textContent = a.busy ? 'Uploading ' + a.name + '…' : a.type === 'folder' ? a.name + ', ' + (a.only ? a.count + ' of ' : '') + plural(a.only ? a.of : a.count, 'file') : a.name;
    chip.append(name);
    if (onRemove) {
      const x = el('button'); x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', 'Remove ' + a.name);
      x.addEventListener('click', onRemove); chip.append(x);
    }
    return chip;
  }
  /* Takes an upload back off the server. A file that is already part of a chat stays with it. */
  function dropUpload(a) {
    a.removed = true;
    if (a.id && !a.kept) sendJson('DELETE', '/chats/files/' + a.id, {}).catch(() => {});
  }
  function renderAttached() {
    slot.innerHTML = '';
    attachments.forEach(a => slot.append(chipEl(a, () => { attachments.splice(attachments.indexOf(a), 1); dropUpload(a); renderAttached(); sync(); })));
  }
  function addAttachment(a) {
    if (!attachments.some(x => x.type === a.type && x.name === a.name)) attachments.push(a);
    renderAttached(); sync();
  }
  /* sent = the files went with a question, so they stay on the server. */
  function clearAttached(sent) {
    if (!sent) attachments.forEach(dropUpload);
    attachments = []; renderAttached(); file.value = ''; setNote([]);
  }

  /* Files reach a question three ways: the + button, a paste, or a drop. The same limits apply to each,
     and the server checks them again. Each file is uploaded at once, so it is ready when the question is sent. */
  const set = document.body.dataset;
  const TYPES = (set.fileTypes || '').split(',');
  const MAX_FILES = +set.filesMax || 10, MB = 1048576;
  const PDF_MB = +set.pdfMb || 30, OTHER_MB = +set.otherMb || 10;
  const LIMITS = 'A PDF can be up to ' + PDF_MB + ' MB, other files up to ' + OTHER_MB + ' MB.';
  const KINDS = 'Attach PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG or JPG files.';
  const attachNote = $('#attach-note');
  let notes = [];
  function setNote(list) { notes = list; attachNote.textContent = notes.join(' '); attachNote.hidden = !notes.length; }
  let pasted = 0;
  function attachFiles(list) {
    const wrongType = [], tooBig = [], msg = []; let overCount = false;
    Array.from(list).forEach(f => {
      const ext = (f.name.includes('.') ? f.name.split('.').pop() : '').toLowerCase();
      const isImage = /^image\/(png|jpeg)$/.test(f.type);
      const name = isImage && /^image\.\w+$/i.test(f.name) ? 'Pasted image ' + (++pasted) + '.' + ext : f.name;
      if (!TYPES.includes(ext)) wrongType.push(f.name);
      else if (f.size > (ext === 'pdf' ? PDF_MB : OTHER_MB) * MB) tooBig.push(f.name);
      else if (attachments.some(a => a.type === 'upload' && a.name === name)) msg.push('“' + name + '” is already attached.');
      else if (attachments.filter(a => a.type === 'upload').length >= MAX_FILES) overCount = true;
      else upload(f, name, isImage);
    });
    const quote = names => names.map(n => '“' + n + '”').join(', ');
    if (wrongType.length) msg.push('Not added: ' + quote(wrongType) + '. ' + KINDS);
    if (tooBig.length) msg.push('Not added: ' + quote(tooBig) + '. ' + LIMITS);
    if (overCount) msg.push('A question takes up to ' + MAX_FILES + ' files, so the rest were left out.');
    setNote(msg);
  }
  async function upload(f, name, isImage) {
    const a = { type: 'upload', name: name, size: sizeOf(f.size), added: new Date(), thumb: isImage ? URL.createObjectURL(f) : '', busy: true };
    attachments.push(a); renderAttached(); sync();
    const body = new FormData(); body.append('file', f, name);
    let problem = '';
    try {
      const res = await fetch('/chats/files', { method: 'POST', credentials: 'same-origin', body: body, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
      if (signedOut(res)) { location.reload(); return; }
      if (res.status === 201) a.id = (await res.json()).id;
      else if (res.status === 422) problem = (((await res.json()).errors || {}).file || [])[0] || '“' + name + '” was not added.';
      else if (res.status === 413) problem = '“' + name + '” was not added. It is larger than the server accepts.';
      else problem = '“' + name + '” was not added: the server had a problem (error ' + res.status + '). Try again.';
    } catch (err) {
      problem = '“' + name + '” was not added: the server could not be reached. Check the connection, then try again.';
    }
    a.busy = false;
    if (a.removed) { dropUpload(a); return; }
    if (problem) { attachments.splice(attachments.indexOf(a), 1); setNote(notes.concat(problem)); }
    else logEvent('Files', 'Uploaded a file', name);
    renderAttached(); sync();
  }
  file.addEventListener('change', () => { attachFiles(file.files); file.value = ''; });

  const canAttach = () => !views.home.hidden || !views.chat.hidden;
  const hasFiles = e => !!e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files');
  document.addEventListener('paste', e => {
    const data = e.clipboardData;
    if (!data || !data.files.length || !canAttach()) return;
    if (data.getData('text/plain').trim()) return;   /* text copied from Word or Excel: paste it as text */
    e.preventDefault();
    attachFiles(data.files);
    input.focus();
  });
  let dragDepth = 0;
  document.addEventListener('dragenter', e => {
    if (!hasFiles(e)) return;
    e.preventDefault(); dragDepth++;
    if (canAttach()) composer.classList.add('is-drop');
  });
  document.addEventListener('dragover', e => {
    if (!hasFiles(e)) return;
    e.preventDefault(); e.dataTransfer.dropEffect = canAttach() ? 'copy' : 'none';
  });
  document.addEventListener('dragleave', e => {
    if (!hasFiles(e)) return;
    dragDepth = Math.max(0, dragDepth - 1);
    if (!dragDepth) composer.classList.remove('is-drop');
  });
  document.addEventListener('drop', e => {
    if (!hasFiles(e)) return;
    e.preventDefault(); dragDepth = 0; composer.classList.remove('is-drop');
    if (canAttach()) { attachFiles(e.dataTransfer.files); input.focus(); }
  });

  /* ---------- The + menu ---------- */
  const menu = $('#attach-menu'), attachBtn = $('#attach');
  function menuItem(icon, label, sub, onClick) {
    const b = el('button', null, svg(icon)); b.type = 'button';
    const l = el('span', 'label'); l.textContent = label; b.append(l);
    if (sub) { const x = el('span', 'sub'); x.textContent = sub; b.append(x); }
    b.addEventListener('click', e => { e.stopPropagation(); onClick(); });
    return b;
  }
  function menuHead(text) { const p = el('p', 'menu-head'); p.textContent = text; return p; }
  function openMenu() {
    menu.innerHTML = '';
    menu.append(menuItem(ICON.upload, 'Upload files', '', () => { closeMenu(); file.click(); }));
    menu.append(menuItem(ICON.folder, 'Import case folder', '', () => { closeMenu(); openPicker(); }));
    menu.append(el('p', 'menu-foot', 'PDF, Word, Excel, PowerPoint, CSV, text, PNG or JPG. Up to ' + MAX_FILES + ' files a question. ' + LIMITS + ' You can also paste a picture or drop files onto the box. A case folder brings every document in it.'));
    menu.hidden = false; attachBtn.setAttribute('aria-expanded', 'true');
    $('button', menu).focus();
  }
  function closeMenu() { menu.hidden = true; attachBtn.setAttribute('aria-expanded', 'false'); }
  attachBtn.addEventListener('click', e => { e.stopPropagation(); closeScope(); if (menu.hidden) openMenu(); else closeMenu(); });
  document.addEventListener('click', e => { if (!menu.hidden && !menu.contains(e.target)) closeMenu(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { closeMenu(); attachBtn.focus(); } });

  /* ---------- My knowledge base: cases, their files, and chat uploads ---------- */
  const kbBody = $('#kb-body'), kbFile = $('#kb-file');
  let kbView = { name: 'list' };
  let uploadTarget = null;
  let kbNotes = [];       /* what went wrong with the last upload, shown in the case folder */
  const state = f => f.ready ? '<span class="state"><i></i>Ready</span>' : '<span class="state reading"><i></i>Uploading</span>';
  const FOLDER_KINDS = 'A case folder takes PDF, Word (.docx), Excel (.xlsx), PowerPoint (.pptx), CSV, TXT, MD, PNG and JPG files. Save other files in one of these forms first.';
  const notReady = () => casesState === 'ready' ? '' : '<p class="empty">' + (casesState === 'failed' ? 'The cases could not be loaded. Check the connection, then reload the page.' : 'Loading the cases…') + '</p>';

  function renderKb() {
    if (kbView.name === 'law') { renderLaw(); return; }
    const card = '<div class="card kb-card"><div class="card-pad">', end = '</div></div>';
    const c = kbView.name === 'case' ? cases.find(x => x.id === kbView.id) : null;
    if (c) {
      const ready = c.files.filter(f => f.id).length;
      kbBody.innerHTML =
        '<nav class="crumbs" aria-label="Breadcrumb"><button type="button" class="link" data-act="back">My knowledge base</button><span aria-hidden="true">/</span><span>' + esc(c.name) + '</span></nav>' +
        '<h1 class="view-title">' + esc(c.name) + '</h1>' + card +
        '<div class="card-head"><div><dl class="facts">' +
          '<div><dt>Client</dt><dd>' + esc(c.client || 'Not set') + '</dd></div>' +
          '<div><dt>Case number</dt><dd>' + esc(c.number || 'Not set') + '</dd></div>' +
          '<div><dt>Court or authority</dt><dd>' + esc(c.authority || 'Not set') + '</dd></div>' +
          '<div><dt>Files</dt><dd>' + c.files.length + '</dd></div>' +
        '</dl></div>' +
        '<div class="kb-actions"><button type="button" class="btn-solid" data-act="case-upload">Upload files</button>' +
        '<button type="button" class="btn tall" data-act="case-chat"' + (ready ? '' : ' disabled') + '>Start a chat with this case</button>' +
        '<button type="button" class="btn tall" data-act="case-open">Open the case workflow</button></div></div>' +
        (kbNotes.length ? '<div class="turn-note is-error" role="alert">' + kbNotes.map(n => '<p>' + esc(n) + '</p>').join('') + '</div>' : '') +
        (c.files.length
          ? '<table class="tbl band"><thead><tr><th>File</th><th class="opt">Added</th><th class="opt">Size</th><th>Ready for chat</th><th class="acts">Action</th></tr></thead><tbody>' +
            c.files.map(f => '<tr><td class="main">' + (f.id ? '<a class="file-link" href="/chats/files/' + f.id + '" target="_blank" rel="noopener">' + esc(f.name) + '</a>' : esc(f.name)) + '</td>' +
              '<td class="tight opt">' + relDay(f.added) + '</td><td class="tight opt">' + esc(f.size) + '</td><td class="tight">' + state(f) + '</td>' +
              '<td class="acts">' + iconBtn('act', 'file-del', 'bin', 'Delete ' + esc(f.name), f.id || 0, !f.id) + '</td></tr>').join('') +
            '</tbody></table>'
          : '<p class="empty">No files yet. Upload the documents for this case, several at a time if you like.</p>') + end;
      return;
    }
    const ch = kbView.name === 'chat' ? chats.find(x => x.id === kbView.id) : null;
    if (ch) {
      const files = chatFiles(ch);
      kbBody.innerHTML =
        '<nav class="crumbs" aria-label="Breadcrumb"><button type="button" class="link" data-act="back">My knowledge base</button><span aria-hidden="true">/</span><span>Chat folders</span><span aria-hidden="true">/</span><span>' + esc(ch.title) + '</span></nav>' +
        '<h1 class="view-title">' + esc(ch.title) + '</h1>' + card +
        '<div class="card-head"><div><h2>Files in this chat</h2><p>The images and files from this chat. They stay here even after the earlier part of the chat is archived.</p></div>' +
        '<button type="button" class="btn-solid" data-chat="' + ch.id + '">Open this chat</button></div>' +
        (files.length ? fileTable(files, false, true) : '<p class="empty">This chat has no files.</p>') + end;
      return;
    }
    const fileCount = k => k.loaded ? chatFiles(k).length : k.files;
    const withFiles = chats.filter(k => k.id && fileCount(k));
    kbView = { name: 'list' };
    const head = '<h1 class="view-title">My knowledge base</h1>' +
      '<p class="view-sub">What the assistant works from: the documents of each case, the text of the law, the firm’s own way of drafting, and the court decisions it relies on.</p>' +
      '<div class="card kb-card">' + kbTabs() + '<div class="card-pad">';
    /* The tabs say how much each part holds, so all four are fetched as soon as the screen opens. */
    loadLaws(); loadGuides(); loadBank();
    if (kbTab === 'laws') { kbBody.innerHTML = head + lawsHtml() + end; narrowLaws(); return; }
    if (kbTab === 'guides') { kbBody.innerHTML = head + guidesHtml() + end; return; }
    if (kbTab === 'bank') { kbBody.innerHTML = head + bankHtml() + end; narrowBank(); return; }
    kbBody.innerHTML = head +
      '<div class="card-head"><div><h2>Case folders</h2><p>Every case registered under Case has a folder here for its documents. In a chat, import the folder and the assistant reads it directly, with no second upload.</p></div>' +
      '<button type="button" class="btn-solid" data-act="upload"' + (casesState === 'ready' ? '' : ' disabled') + '>Upload files</button></div>' +
      '<div class="kb-split"><div class="kb-main">' +
      (notReady() || (cases.length
        ? '<table class="tbl band"><thead><tr><th>Case</th><th class="opt">Case number</th><th class="opt2">Court or authority</th><th>Files</th><th class="opt">Last updated</th><th class="acts">Action</th></tr></thead><tbody>' +
          cases.map(k => '<tr><td class="main"><button type="button" class="link" data-case="' + k.id + '">' + esc(k.name) + '</button><span class="row-sub">' + esc(k.client || 'Client not set') + '</span></td>' +
            '<td class="tight opt">' + esc(k.number || 'Not set') + '</td><td class="opt2">' + esc(k.authority || 'Not set') + '</td>' +
            '<td class="tight">' + k.files.length + '</td><td class="tight opt">' + relDay(k.updated) + '</td>' +
            '<td class="acts">' + iconBtn('act', 'case-del', 'bin', 'Delete ' + esc(k.name), k.id) + '</td></tr>').join('') +
          '</tbody></table>'
        : '<p class="empty">No case folders yet. Register a case under Case, then add its documents here.</p>')) +
      '</div><aside class="kb-side"><h3>Chat folders</h3>' +
      '<p>Every image and file pasted or uploaded in a chat is kept in that chat’s folder. Open the chat to use them again.</p>' +
      (withFiles.length
        ? '<table class="tbl"><thead><tr><th>Chat</th><th>Files</th><th class="opt">Last updated</th></tr></thead><tbody>' +
          withFiles.map(k => '<tr><td><button type="button" class="link" data-chatfolder="' + k.id + '">' + esc(k.title) + '</button><span class="row-sub">' + plural(k.questions, 'question') + (k.archived ? ', earlier part archived' : '') + '</span></td>' +
            '<td class="tight">' + fileCount(k) + '</td><td class="tight opt">' + relDay(k.at) + '</td></tr>').join('') +
          '</tbody></table>'
        : '<p class="empty">Nothing yet. Paste an image or drop a file into a chat, and its folder appears here.</p>') +
      '</aside></div>' + end;
  }

  /* Sends files to a case folder, one after another. Each shows as Uploading until the server has checked and kept it.
     Gives back the files that were kept. */
  function uploadToCase(c, list) {
    const wrong = [], big = [], good = [];
    Array.from(list).forEach(f => {
      const ext = (f.name.includes('.') ? f.name.split('.').pop() : '').toLowerCase();
      if (!TYPES.includes(ext)) wrong.push(f.name);
      else if (f.size > (ext === 'pdf' ? PDF_MB : OTHER_MB) * MB) big.push(f.name);
      else good.push(f);
    });
    const quote = names => names.map(n => '“' + n + '”').join(', ');
    kbNotes = [];
    if (wrong.length) kbNotes.push('Not added: ' + quote(wrong) + '. ' + FOLDER_KINDS);
    if (big.length) kbNotes.push('Not added: ' + quote(big) + '. ' + LIMITS);
    const items = good.map(f => ({ name: f.name, size: sizeOf(f.size), added: new Date(), ready: false, raw: f }));
    c.files = items.concat(c.files); c.updated = new Date();
    if (cases.includes(c)) { cases.splice(cases.indexOf(c), 1); cases.unshift(c); }
    if (!views.kb.hidden) renderKb();
    return items.reduce((before, item) => before.then(() => sendCaseFile(c, item)), Promise.resolve()).then(() => items.filter(i => i.id));
  }
  async function sendCaseFile(c, item) {
    const body = new FormData(); body.append('file', item.raw, item.name); delete item.raw;
    let problem = '';
    try {
      const res = await fetch('/cases/' + c.id + '/files', { method: 'POST', credentials: 'same-origin', body: body, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
      if (signedOut(res)) { location.reload(); return; }
      if (res.status === 201) Object.assign(item, caseFile(await res.json()));
      else if (res.status === 422) problem = (((await res.json()).errors || {}).file || [])[0] || '“' + item.name + '” was not added.';
      else if (res.status === 413) problem = '“' + item.name + '” was not added. It is larger than the server accepts.';
      else problem = '“' + item.name + '” was not added: the server had a problem (error ' + res.status + '). Try again.';
    } catch (err) {
      problem = '“' + item.name + '” was not added: the server could not be reached. Check the connection, then try again.';
    }
    if (problem) { const i = c.files.indexOf(item); if (i > -1) c.files.splice(i, 1); kbNotes.push(problem); }
    else logEvent('Files', 'Uploaded a file', c.name + ': ' + item.name);
    if (!views.kb.hidden) renderKb();
  }
  function addFiles(c, files) {
    kbView = { name: 'case', id: c.id };
    uploadToCase(c, files);
    if (!views.kb.hidden) renderKb();
  }

  const caseDlg = $('#case-dialog'), caseForm = $('#case-form');
  const dlg = $('#folder-dialog'), fname = $('#folder-name');
  let pending = [];

  kbBody.addEventListener('click', e => {
    const m = e.target.closest('[data-m]'); if (m) { memoryAction(m); return; }
    const open = e.target.closest('[data-case]');
    if (open) { kbNotes = []; kbView = { name: 'case', id: +open.dataset.case }; renderKb(); window.scrollTo(0, 0); return; }
    const folder = e.target.closest('[data-chatfolder]');
    if (folder) {
      const id = +folder.dataset.chatfolder, c = chats.find(x => x.id === id);
      kbView = { name: 'chat', id: id }; window.scrollTo(0, 0);
      if (!c || c.loaded) { renderKb(); return; }
      kbBody.innerHTML = '<p class="thread-wait">Opening the folder…</p>';
      const still = () => kbView.name === 'chat' && kbView.id === id;
      loadChat(c).then(() => { if (still()) renderKb(); }, () => { if (still()) kbBody.innerHTML = '<p class="thread-wait">The folder could not be opened. Check the connection, then try again.</p>'; });
      return;
    }
    const act = e.target.closest('[data-act]'); if (!act) return;
    const a = act.dataset.act, c = cases.find(x => x.id === kbView.id);
    if (a === 'back') { kbNotes = []; kbView = { name: 'list' }; renderKb(); }
    if (a === 'case-del') { deleteCase(cases.find(x => x.id === +act.dataset.id)); return; }
    if (a === 'file-del' && c) {
      const f = c.files.find(x => x.id === +act.dataset.id); if (!f) return;
      askConfirm('Delete “' + f.name + '”?', 'The file is removed from the folder of “' + c.name + '”. A chat that already used it keeps its copy. This cannot be undone.', async () => {
        try { await sendJson('DELETE', '/cases/' + c.id + '/files/' + f.id, {}); }
        catch (err) { toast('“' + f.name + '” could not be deleted. Check the connection, then try again.'); return; }
        const i = c.files.indexOf(f); if (i > -1) c.files.splice(i, 1);
        c.updated = new Date();
        attachments.forEach(x => {
          if (x.type !== 'folder' || x.caseId !== c.id) return;
          if (x.only) { x.only = x.only.filter(id => id !== f.id); x.count = x.only.length; x.of = c.files.length; } else x.count = c.files.length;
        });
        attachments = attachments.filter(x => !(x.type === 'folder' && x.caseId === c.id && !x.count)); renderAttached(); sync();
        logEvent('Files', 'Deleted a file', c.name + ': ' + f.name);
        if (!views.kb.hidden) renderKb();
      });
      return;
    }
    if (a === 'case-open' && c) openCase(c.id);
    if (a === 'upload') { uploadTarget = null; kbFile.click(); }
    if (a === 'case-upload' && c) { uploadTarget = c.id; kbFile.click(); }
    if (a === 'case-chat' && c) { newChat(); addAttachment({ type: 'folder', caseId: c.id, name: c.name, count: c.files.filter(f => f.id).length }); }
  });

  kbFile.addEventListener('change', () => {
    const files = Array.from(kbFile.files);
    kbFile.value = '';
    if (!files.length) return;
    const target = cases.find(x => x.id === uploadTarget);
    if (target) { addFiles(target, files); return; }
    /* Uploaded from the main list: ask which case folder the files belong to. */
    pending = files;
    $('#folder-title').textContent = 'Save ' + plural(files.length, 'file') + ' to a case folder';
    const list = $('#picked'); list.innerHTML = '';
    files.forEach(i => { const li = el('li'); const n = el('span'); n.textContent = i.name; const m = el('span', 'row-meta'); m.textContent = sizeOf(i.size); li.append(n, m); list.append(li); });
    const ex = $('#existing'); ex.innerHTML = '';
    if (cases.length) {
      ex.append('Or add to an existing case:');
      cases.forEach(k => { const b = el('button', 'chip'); b.type = 'button'; b.textContent = k.name; b.addEventListener('click', () => { fname.value = k.name; fname.focus(); }); ex.append(b); });
    }
    fname.value = '';
    $('#folder-error').hidden = true;
    dlg.showModal(); fname.focus();
  });

  $('#folder-form').addEventListener('submit', async e => {
    e.preventDefault();
    const name = fname.value.trim(), err = $('#folder-error'), go = $('button[type="submit"]', e.currentTarget);
    if (!name) { fname.focus(); return; }
    let c = cases.find(x => x.name.toLowerCase() === name.toLowerCase());
    if (!c) {
      /* A new name registers a new case, with no client or workflow yet. */
      go.disabled = true; err.hidden = true;
      try { c = reviveCase(await sendJson('POST', '/cases', { name: name })); cases.unshift(c); }
      catch (x) { err.textContent = 'The case folder could not be made. Check the connection, then try again.'; err.hidden = false; go.disabled = false; return; }
      go.disabled = false;
      logEvent('Case', 'Registered a case', c.name);
    }
    const files = pending; pending = [];
    dlg.close();
    addFiles(c, files);
  });
  $('#folder-cancel').addEventListener('click', () => { pending = []; dlg.close(); });

  caseForm.addEventListener('submit', async e => {
    e.preventDefault();
    const v = id => $('#' + id).value.trim(), err = $('#case-error'), go = $('button[type="submit"]', caseForm);
    if (!v('case-client') || !v('case-name')) return;
    const c = { name: v('case-name'), client: v('case-client'), authority: v('case-authority'), number: v('case-number'), updated: new Date(), files: [], bundles: [] };
    const t = templates.find(x => x.id === +$('#case-tpl').value);
    if (t) startFlow(c, t);
    go.disabled = true; err.hidden = true;
    try { const made = await sendJson('POST', '/cases', casePayload(c)); c.id = made.id; c.owner = made.owner; c.people = made.people || []; }
    catch (x) { err.textContent = 'The case could not be saved. Check the connection, then try again.'; err.hidden = false; go.disabled = false; return; }
    go.disabled = false;
    c.saved = snapshot(c);
    cases.unshift(c);
    logEvent('Case', 'Registered a case', c.name + (t ? ', workflow ' + t.name : ''));
    caseDlg.close();
    openCase(c.id);
  });
  $('#case-cancel').addEventListener('click', () => caseDlg.close());

  /* ---------- Chat history: titles are matched here at once, the questions inside are searched on the server ---------- */
  let historyAsk = 0, historyTimer = 0;
  function drawHistory(hits, raw) {
    const box = $('#history'), empty = $('#search-empty');
    const all = chats.filter(c => c.id).length;
    const filesOf = c => c.loaded ? chatFiles(c).length : c.files;
    let rows = '';
    ['Today', 'Yesterday', 'Previous 7 days', 'Earlier'].forEach(g => {
      const list = hits.filter(c => groupOf(c.at) === g);
      if (!list.length) return;
      rows += '<tr class="grp"><th colspan="5" scope="colgroup">' + g + '</th></tr>' + list.map(c => {
        const at = new Date(c.at), near = g === 'Today' || g === 'Yesterday';
        return '<tr><td class="main"><button type="button" class="link" data-chat="' + c.id + '">' + esc(c.title) + '</button>' +
          (c.archived ? '<span class="row-sub">Earlier part archived</span>' : '') + '</td>' +
          '<td class="tight opt">' + c.questions + '</td><td class="tight opt">' + (filesOf(c) || 'None') + '</td>' +
          '<td class="tight">' + (near ? clock(at) : fmtDate(at)) + '</td>' +
          '<td class="acts">' + iconBtn('chat', c.id, 'edit', 'Open ' + esc(c.title), c.id) +
          '<button type="button" class="icon-btn" data-del="' + c.id + '" aria-label="Delete ' + esc(c.title) + '" title="Delete this chat">' + svg(GLYPH.bin) + '</button></td></tr>';
      }).join('');
    });
    box.innerHTML = rows ? '<table class="tbl band hist-tbl"><thead><tr><th>Chat</th><th class="opt">Questions</th><th class="opt">Files</th><th>Last asked</th><th class="acts">Action</th></tr></thead><tbody>' + rows + '</tbody></table>' : '';
    $('#search-count').textContent = !all ? '' : raw ? hits.length + ' of ' + plural(all, 'chat') : plural(all, 'chat');
    empty.hidden = !!hits.length;
    if (!hits.length) empty.textContent = chats.length
      ? 'No past chat matches “' + raw + '”. Try a word from the question you asked.'
      : 'No chats yet. Ask a question on Home to start one.';
  }
  function renderHistory() {
    const raw = $('#search-input').value.trim(), term = raw.toLowerCase(), mine = ++historyAsk;
    clearTimeout(historyTimer);
    const byTitle = chats.filter(c => c.id && (!term || c.title.toLowerCase().includes(term)));
    /* With no title match, wait for the server's answer before saying nothing was found. */
    if (!term || byTitle.length) drawHistory(byTitle, raw);
    if (!term) return;
    historyTimer = setTimeout(async () => {
      try {
        const ids = (await getJson('/chats?q=' + encodeURIComponent(raw))).map(r => r.id);
        if (mine === historyAsk) drawHistory(chats.filter(c => ids.includes(c.id)), raw);
      } catch (err) { /* the title matches stay on screen */ }
    }, 250);
  }
  $('#search-input').addEventListener('input', renderHistory);
  $('#search-new').addEventListener('click', () => newChat());

  /* ---------- Home: beside the question, the next step of each case, the most pressing first ---------- */
  function renderHomeSide() {
    const box = $('#home-side');
    const head = '<div class="hs-head"><h2>Due next</h2><button type="button" data-h="cases">All cases</button></div>';
    if (casesState !== 'ready') { box.innerHTML = head + '<p class="hs-note">' + (casesState === 'failed' ? 'The cases could not be loaded. Check the connection, then reload the page.' : 'Loading the cases…') + '</p>'; return; }
    if (!cases.length) { box.innerHTML = head + '<p class="hs-note">No case is registered yet. Register one under Case, and its next step and deadline appear here.</p>'; return; }
    const rows = cases.filter(c => c.id).map(c => {
      const f = c.flow, st = f ? nextStep(f) : null, d = st ? dueOf(f, st) : null, late = !!st && overdue(f, st);
      /* Overdue first, then the nearest deadline, then steps with no date, then cases with nothing open. */
      return { c: c, f: f, st: st, late: late, rank: late ? 0 : d && d.date ? 1 : st ? 2 : f ? 4 : 3, when: d && d.date ? +new Date(d.date) : 0 };
    }).sort((x, y) => x.rank - y.rank || x.when - y.when);
    const shown = rows.slice(0, 6), late = rows.filter(r => r.late).length;
    box.innerHTML = head +
      '<p class="hs-sub">' + (late ? '<span>' + plural(late, 'case') + ' overdue.</span> ' : '') + '<span>The next step of each case, the most pressing first.</span></p><ul class="hs-list">' +
      shown.map(r => {
        const ready = r.c.files.filter(x => x.id).length;
        return '<li><button type="button" class="hs-case" data-h="open" data-id="' + r.c.id + '"><span class="hs-name">' + esc(r.c.name) + '</span>' +
          '<span class="hs-step">' + (r.st ? esc(r.st.name) : r.f ? 'All steps done' : 'No workflow chosen yet') + '</span>' +
          (r.st ? '<span class="hs-due">' + (r.late ? '<b>Overdue</b>' : '') + esc(dueText(r.f, r.st)) + '</span>' : '') + '</button>' +
          '<button type="button" class="hs-ask" data-h="ask" data-id="' + r.c.id + '" aria-label="Ask about ' + esc(r.c.name) + '" title="Ask about this case"' + (ready ? '' : ' disabled') + '>' + svg(ICON.folder) + '</button></li>';
      }).join('') + '</ul>' +
      (rows.length > shown.length ? '<p class="hs-more">' + (rows.length - shown.length) + ' more under Case.</p>' : '');
  }
  $('#home-side').addEventListener('click', e => {
    const b = e.target.closest('[data-h]'); if (!b) return;
    const c = cases.find(x => x.id === +b.dataset.id);
    if (b.dataset.h === 'cases') { caseView = { name: 'list' }; show('case'); renderCases(); window.scrollTo(0, 0); }
    if (b.dataset.h === 'open' && c) openCase(c.id);
    if (b.dataset.h === 'ask' && c) { newChat(); addAttachment({ type: 'folder', caseId: c.id, name: c.name, count: c.files.filter(f => f.id).length }); input.focus(); }
  });

  /* ---------- Drafts: copy, download as a Word file, fold away ---------- */
  function draftEl(d) {
    const box = el('div', 'draft'); box.draft = d;
    box.innerHTML = '<div class="draft-head">' + svg(ICON.doc) + '<span class="draft-title">' + esc(d.title) + '</span>' +
      '<button type="button" data-d="copy">Copy</button><button type="button" data-d="download">Download</button>' +
      '<button type="button" class="d-toggle" data-d="toggle" aria-expanded="true" aria-label="Show or hide the draft">' + svg(ICON.chev) + '</button></div>' +
      '<div class="draft-body legal" tabindex="0" role="group" aria-label="' + esc(d.title) + '">' + draftHtml(d.md) + '</div>';
    return box;
  }
  function flash(btn, text) {
    if (!btn.dataset.label) btn.dataset.label = btn.textContent;
    btn.textContent = text;
    clearTimeout(btn.timer);
    btn.timer = setTimeout(() => { btn.textContent = btn.dataset.label; }, 1600);
  }
  async function draftAction(btn) {
    const box = btn.closest('.draft'), body = $('.draft-body', box), d = box.draft;
    if (btn.dataset.d === 'toggle') {
      btn.setAttribute('aria-expanded', String(!box.classList.toggle('is-closed')));
    } else if (btn.dataset.d === 'copy') {
      try { await navigator.clipboard.writeText(body.innerText); flash(btn, 'Copied'); }
      catch (err) {
        box.classList.remove('is-closed');
        const r = document.createRange(); r.selectNodeContents(body);
        const sel = getSelection(); sel.removeAllRanges(); sel.addRange(r);
        flash(btn, document.execCommand('copy') ? 'Copied' : 'Press Ctrl+C');
      }
    } else {
      /* A Word file: opens in Word with the headings centred and the paragraphs spaced. */
      const page = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">' +
        '<head><meta charset="utf-8"><title>' + esc(d.title) + '</title><style>body{font-family:"Times New Roman",serif;font-size:12pt;line-height:1.5}p{margin:0 0 10pt}.c{text-align:center}</style></head>' +
        '<body>' + body.innerHTML + '</body></html>';
      const url = URL.createObjectURL(new Blob(['\ufeff', page], { type: 'application/msword' }));
      const a = el('a'); a.href = url; a.download = d.title.replace(/[\\/:*?"<>|]+/g, ' ').trim().slice(0, 120) + '.doc';
      document.body.append(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 2000);
      flash(btn, 'Downloaded');
      logEvent('Chat', 'Downloaded a draft', d.title);
    }
  }

  /* ---------- What an answer changed in a case's workflow ----------
     The assistant can add, change and delete steps when it is asked to. Each answer that did so lists its changes here,
     case by case, and they can be undone as long as nobody has changed that workflow since. */
  function changesEl(t, ch) {
    const box = el('div', 'draft wf' + (ch.undone ? ' is-undone' : '')); box.turn = t;
    if (ch.kind === 'templates') {
      /* The firm's workflow templates, which only the people who look after the settings can open. */
      box.innerHTML = '<div class="draft-head">' + svg(ICON.flow) + '<span class="wf-title">' + (ch.undone ? 'Template changes undone' : 'Workflow templates changed') + '</span>' +
        (me.manage ? '<button type="button" data-w="open" data-kind="templates" data-id="0">Open the templates</button>' : '') +
        (ch.undone ? '' : '<button type="button" data-w="undo" data-kind="templates" data-id="0">Undo</button>') + '</div>' +
        '<ul class="wf-lines">' + ch.lines.map(l => '<li>' + esc(l) + '</li>').join('') + '</ul>' +
        '<p class="wf-note">' + (ch.undone ? 'Undone. The templates are as they were before this answer.' : 'Saved in Settings, Templates. Cases that have already started are not changed.') + '</p>';
      return box;
    }
    if (ch.kind === 'case') {
      /* A case the assistant registered. Undoing it takes the case out of the register again. */
      box.innerHTML = '<div class="draft-head">' + svg(ICON.folder) + '<span class="wf-title">' + (ch.undone ? 'Registration undone: ' : 'Case registered: ') + esc(ch.name) + '</span>' +
        (ch.undone ? '' : '<button type="button" data-w="open" data-kind="case" data-id="' + ch.case + '">Open the case</button>' +
          '<button type="button" data-w="undo" data-kind="case" data-id="' + ch.case + '">Undo</button>') + '</div>' +
        '<ul class="wf-lines">' + ch.lines.map(l => '<li>' + esc(l) + '</li>').join('') + '</ul>' +
        '<p class="wf-note">' + (ch.undone ? 'Undone. The case is no longer in the register, and its documents are back in this chat.' : 'Check the client, the role and the workflow on the Case screen. This chat is now about the case.') + '</p>';
      return box;
    }
    if (ch.kind === 'files') {
      /* Files the assistant took out of a case folder. They are kept for a while, so they can be put back. */
      box.innerHTML = '<div class="draft-head">' + svg(ICON.folder) + '<span class="wf-title">' + (ch.undone ? 'Files put back: ' : 'Files removed: ') + esc(ch.name) + '</span>' +
        '<button type="button" data-w="open" data-kind="files" data-id="' + ch.case + '">Open the case folder</button>' +
        (ch.undone ? '' : '<button type="button" data-w="undo" data-kind="files" data-id="' + ch.case + '">Undo</button>') + '</div>' +
        '<ul class="wf-lines">' + ch.lines.map(l => '<li>' + esc(l) + '</li>').join('') + '</ul>' +
        '<p class="wf-note">' + (ch.undone ? 'Undone. The files are back in the case folder.' : 'Kept for 30 days, so the files can be put back until then. A chat that already used a file keeps its copy.') + '</p>';
      return box;
    }
    if (ch.kind === 'filed') {
      /* Documents of the chat that the assistant put in the folder of a case. */
      box.innerHTML = '<div class="draft-head">' + svg(ICON.folder) + '<span class="wf-title">' + (ch.undone ? 'Filing undone: ' : 'Put in the case folder: ') + esc(ch.name) + '</span>' +
        '<button type="button" data-w="open" data-kind="filed" data-id="' + ch.case + '">Open the case folder</button>' +
        (ch.undone ? '' : '<button type="button" data-w="undo" data-kind="filed" data-id="' + ch.case + '">Undo</button>') + '</div>' +
        '<ul class="wf-lines">' + ch.lines.map(l => '<li>' + esc(l) + '</li>').join('') + '</ul>' +
        '<p class="wf-note">' + (ch.undone ? 'Undone. The documents are out of the case folder again and stay in this chat.' : 'The documents are now kept with the case, and stay in this chat too.') + '</p>';
      return box;
    }
    if (ch.kind === 'bundles') {
      box.innerHTML = '<div class="draft-head">' + svg(ICON.doc) + '<span class="wf-title">' + (ch.undone ? 'Bundle changes undone: ' : 'Bundles changed: ') + esc(ch.name) + '</span>' +
        '<button type="button" data-w="open" data-kind="bundles" data-id="' + ch.case + '">Open the bundles</button>' +
        (ch.undone ? '' : '<button type="button" data-w="undo" data-kind="bundles" data-id="' + ch.case + '">Undo</button>') + '</div>' +
        '<ul class="wf-lines">' + ch.lines.map(l => '<li>' + esc(l) + '</li>').join('') + '</ul>' +
        '<p class="wf-note">' + (ch.undone ? 'Undone. The bundles are as they were before this answer.' : 'No row is ticked as checked. Check each row against its document, then mark the bundle as final.') + '</p>';
      return box;
    }
    const notes = ch.kind === 'notes', kind = notes ? 'notes' : 'workflow';
    box.innerHTML = '<div class="draft-head">' + svg(notes ? ICON.doc : ICON.flow) + '<span class="wf-title">' +
      (notes ? (ch.undone ? 'Case notes undone: ' : 'Case notes saved: ') : (ch.undone ? 'Workflow changes undone: ' : 'Workflow changed: ')) + esc(ch.name) + '</span>' +
      '<button type="button" data-w="open" data-kind="' + kind + '" data-id="' + ch.case + '">' + (notes ? 'Open the notes' : 'Open the case') + '</button>' +
      (ch.undone ? '' : '<button type="button" data-w="undo" data-kind="' + kind + '" data-id="' + ch.case + '">Undo</button>') + '</div>' +
      '<ul class="wf-lines">' + ch.lines.map(l => '<li>' + esc(l) + '</li>').join('') + '</ul>' +
      (ch.undone ? '<p class="wf-note">' + (notes ? 'Undone. The notes are as they were before this answer.' : 'Undone. The workflow is as it was before this answer.') + '</p>' : '');
    return box;
  }
  /* Cases the server sent because their workflow changed: they replace this screen's copies. */
  function takeCases(list) {
    (list || []).forEach(k => {
      const i = cases.findIndex(x => x.id === k.id);
      /* A case the assistant has just registered is new to this screen. */
      if (i < 0) { cases.push(reviveCase(k)); return; }
      clearTimeout(cases[i].timer);
      cases.splice(i, 1, reviveCase(k));
    });
    if (!views['case'].hidden) renderCases();
    if (!views.kb.hidden) renderKb();
  }
  /* The firm's templates as the server sent them, because the assistant changed them or a change was undone:
     they replace this screen's copy, so that a later change here does not put the old list back. */
  function takeTemplates(list) {
    if (!Array.isArray(list)) return;
    clearTimeout(tplTimer);
    templates.splice(0, templates.length, ...list);
    templates.forEach(t => { seq = Math.max(seq, t.id); t.steps = t.steps || []; t.steps.forEach(st => { st.outcomes = st.outcomes || []; stepSeq = Math.max(stepSeq, st.id); }); });
    tplSaved = JSON.stringify(templates);
    if (!views.settings.hidden && !tplBody.hidden) renderTemplates();
  }
  function workflowAction(btn) {
    const box = btn.closest('.wf'), t = box.turn, id = +btn.dataset.id, chat = current, kind = btn.dataset.kind || 'workflow', notes = kind === 'notes';
    if (kind === 'templates') {
      if (btn.dataset.w === 'open') { $('.rail button[data-view="settings"]').click(); selectTab($('#tab-templates')); return; }
      if (!chat || !t.id) return;
      askConfirm('Undo these template changes?', 'The firm’s workflow templates go back to how they were before this answer. Cases that have already started are not changed.', async () => {
        const r = await callJson('POST', '/chats/' + chat.id + '/turns/' + t.id + '/undo', { case: 0, kind: 'templates' });
        if (!r.ok) { toast(firstError(r, 'The changes could not be undone. Check the connection, then try again.')); return; }
        t.changes = r.data.changes; takeTemplates(r.data.templates);
        if (current === chat && box.isConnected) paintAnswer(box.closest('.turn'), t, false);
        toast('The template changes were undone.');
      }, 'Undo changes');
      return;
    }
    if (kind === 'case' && btn.dataset.w === 'undo') {
      const made = (t.changes || []).find(x => x.case === id && x.kind === 'case');
      if (!made || !chat || !t.id) return;
      askConfirm('Undo this registration?', '“' + made.name + '” is taken out of the register, with its workflow, bundles and notes. The documents stay in this chat.', async () => {
        const r = await callJson('POST', '/chats/' + chat.id + '/turns/' + t.id + '/undo', { case: id, kind: 'case' });
        if (!r.ok) { toast(firstError(r, 'The registration could not be undone. Check the connection, then try again.')); return; }
        t.changes = r.data.changes;
        (r.data.removed || []).forEach(gone => {
          const i = cases.findIndex(c => c.id === gone);
          if (i < 0) return;
          clearTimeout(cases[i].timer);
          if (caseView.id === gone) caseView = { name: 'list' };
          cases.splice(i, 1);
        });
        if (!views['case'].hidden) renderCases();
        if (!views.kb.hidden) renderKb();
        if (current === chat && box.isConnected) paintAnswer(box.closest('.turn'), t, false);
        toast('The registration was undone.');
      }, 'Undo registration');
      return;
    }
    if (kind === 'files' || kind === 'filed') {
      if (!cases.some(c => c.id === id)) { toast('This case is no longer in the register.'); return; }
      if (btn.dataset.w === 'open') { kbNotes = []; show('kb'); kbView = { name: 'case', id: id }; renderKb(); window.scrollTo(0, 0); return; }
    }
    if (kind === 'filed') {
      const put = (t.changes || []).find(x => x.case === id && x.kind === 'filed');
      if (!put || !chat || !t.id) return;
      askConfirm('Take these documents out of the folder?', plural(put.lines.length, 'document') + ' that this answer put in the folder of “' + put.name + '” ' + (put.lines.length === 1 ? 'leaves' : 'leave') + ' it again. ' + (put.lines.length === 1 ? 'It stays' : 'They stay') + ' in this chat.', async () => {
        const r = await callJson('POST', '/chats/' + chat.id + '/turns/' + t.id + '/undo', { case: id, kind: 'filed' });
        if (!r.ok) { toast(firstError(r, 'The documents could not be taken out. Check the connection, then try again.')); return; }
        t.changes = r.data.changes; takeCases(r.data.cases);
        if (current === chat && box.isConnected) paintAnswer(box.closest('.turn'), t, false);
        toast('The documents are out of the case folder again.');
      }, 'Take out');
      return;
    }
    if (kind === 'files') {
      const gone = (t.changes || []).find(x => x.case === id && x.kind === 'files');
      if (!gone || !chat || !t.id) return;
      askConfirm('Put these files back?', plural(gone.lines.length, 'file') + ' that this answer removed ' + (gone.lines.length === 1 ? 'goes' : 'go') + ' back into the folder of “' + gone.name + '”.', async () => {
        const r = await callJson('POST', '/chats/' + chat.id + '/turns/' + t.id + '/undo', { case: id, kind: 'files' });
        if (!r.ok) { toast(firstError(r, 'The files could not be put back. Check the connection, then try again.')); return; }
        t.changes = r.data.changes; takeCases(r.data.cases);
        if (current === chat && box.isConnected) paintAnswer(box.closest('.turn'), t, false);
        toast('The files are back in the case folder.');
      }, 'Put back');
      return;
    }
    if (btn.dataset.w === 'open') {
      if (!cases.some(c => c.id === id)) { toast('This case is no longer in the register.'); return; }
      openCase(id);
      if (notes || kind === 'bundles') { caseView.tab = kind; renderCases(); }
      return;
    }
    if (kind === 'bundles') {
      const done = (t.changes || []).find(x => x.case === id && x.kind === 'bundles');
      if (!done || !chat || !t.id) return;
      askConfirm('Undo these bundle changes?', 'The bundles of “' + done.name + '” go back to how they were before this answer. The documents stay in the case folder.', async () => {
        const r = await callJson('POST', '/chats/' + chat.id + '/turns/' + t.id + '/undo', { case: id, kind: 'bundles' });
        if (!r.ok) { toast(firstError(r, 'The changes could not be undone. Check the connection, then try again.')); return; }
        t.changes = r.data.changes; takeCases(r.data.cases);
        if (current === chat && box.isConnected) paintAnswer(box.closest('.turn'), t, false);
        toast('The bundle changes were undone.');
      }, 'Undo changes');
      return;
    }
    const ch = (t.changes || []).find(x => x.case === id && (x.kind || 'workflow') === kind);
    if (!ch || !chat || !t.id) return;
    askConfirm(notes ? 'Undo these notes?' : 'Undo these workflow changes?', notes
      ? 'The notes of “' + ch.name + '” go back to how they were before this answer. Nothing else about the case changes.'
      : 'The workflow of “' + ch.name + '” goes back to how it was before this answer. Nothing else about the case changes.', async () => {
      const r = await callJson('POST', '/chats/' + chat.id + '/turns/' + t.id + '/undo', { case: id, kind: kind });
      if (!r.ok) { toast(firstError(r, 'The changes could not be undone. Check the connection, then try again.')); return; }
      t.changes = r.data.changes; takeCases(r.data.cases);
      if (current === chat && box.isConnected) paintAnswer(box.closest('.turn'), t, false);
      toast(notes ? 'The notes were undone.' : 'The workflow changes were undone.');
    }, 'Undo changes');
  }

  /* ---------- The firm's memories: case notes, the law library, the drafting guides ----------
     The assistant works from these in every chat, and the people of the firm read and correct them here. */
  const TOPICS = [['facts', 'Facts'], ['parties', 'Parties'], ['dates', 'Key dates'], ['position', 'Position and strategy'], ['decisions', 'Decisions and instructions'], ['open', 'Open points']];
  const topicName = k => (TOPICS.find(t => t[0] === k) || [k, k])[1];

  /* The Notes tab of a case. */
  function notesHtml(c) {
    const notes = c.notes || [];
    let html = '<div class="card-head sub"><div><h3>Case notes</h3><p>What is worth knowing about this case from one chat to the next. The assistant reads these notes each time the case is brought into a chat' +
      (settings.ai.casenotes ? ', and adds to them as it learns about the case' : '') + '. Correct anything that is wrong: the assistant takes the notes as the firm’s record.</p></div>' +
      '<button type="button" class="btn-solid" data-c="note-add">Add note</button></div>';
    if (!notes.length) return html + '<p class="empty">' + (settings.ai.casenotes ? 'No notes yet. Start a chat with this case and the assistant notes its key points, or add a note yourself.' : 'No notes yet. Add the key points of this case, so every chat about it starts from them.') + '</p>';
    html += '<table class="tbl band"><thead><tr><th>Topic</th><th>Note</th><th class="opt">Written by</th><th class="opt">Date</th><th class="acts">Action</th></tr></thead><tbody>';
    TOPICS.forEach(t => notes.filter(n => n.topic === t[0]).forEach(n => {
      html += '<tr><td class="tight">' + esc(t[1]) + '</td><td class="main note-text">' + esc(n.text) + '</td>' +
        '<td class="tight opt">' + (n.by === 'assistant' ? 'The assistant' : esc(n.who || '')) + '</td><td class="tight opt">' + relDay(new Date(n.at)) + '</td>' +
        '<td class="acts">' + iconBtn('c', 'note-edit', 'edit', 'Change this note', n.id) + iconBtn('c', 'note-del', 'bin', 'Delete this note', n.id) + '</td></tr>';
    }));
    return html + '</tbody></table>';
  }
  const noteDlg = $('#note-dialog');
  let noteFor = null;
  function openNote(c, n) {
    noteFor = { c: c, id: n ? n.id : null };
    $('#note-title').textContent = n ? 'Change this case note' : 'Add a case note';
    $('#note-topic').innerHTML = options(TOPICS, n ? n.topic : 'facts');
    $('#note-text').value = n ? n.text : '';
    showErr('#note-error', '');
    noteDlg.showModal(); $('#note-text').focus();
  }
  $('#note-cancel').addEventListener('click', () => noteDlg.close());
  $('#note-form').addEventListener('submit', async e => {
    e.preventDefault();
    const c = noteFor.c, id = noteFor.id;
    const r = await callJson(id ? 'PUT' : 'POST', '/cases/' + c.id + '/notes' + (id ? '/' + id : ''), { topic: $('#note-topic').value, text: $('#note-text').value.trim() });
    if (!r.ok) { showErr('#note-error', firstError(r, 'The note could not be saved. Check the connection, then try again.')); return; }
    c.notes = r.data.notes; c.updated = new Date(r.data.updated);
    noteDlg.close(); renderCases();
    toast(id ? 'The note was changed.' : 'The note was added.');
  });
  function deleteNote(c, id) {
    const n = (c.notes || []).find(x => x.id === id); if (!n) return;
    askConfirm('Delete this note?', 'The note is removed from “' + c.name + '”, and the assistant no longer reads it. This cannot be undone.', async () => {
      const r = await callJson('DELETE', '/cases/' + c.id + '/notes/' + id, {});
      if (!r.ok) { toast(firstError(r, 'The note could not be deleted. Check the connection, then try again.')); return; }
      c.notes = r.data.notes; c.updated = new Date(r.data.updated);
      if (!views['case'].hidden) renderCases();
    });
  }

  /* The provisions an answer read in the law library, law by law. Each opens the text it read. */
  function libraryEl(reads) {
    const box = el('div', 'lib'), by = {};
    reads.forEach(r => { (by[r.law] = by[r.law] || { title: r.title, items: [] }).items.push(r); });
    box.innerHTML = '<p class="lib-title">Read in the firm’s law library</p>' + Object.keys(by).map(slug =>
      '<div class="lib-row"><span>' + esc(by[slug].title) + '</span>' + by[slug].items.map(r =>
        '<button type="button" class="chip" data-lawref="' + esc(slug) + '" data-n="' + esc(r.number) + '" title="' + esc(r.heading || r.cite) + '">' + esc(r.cite) + '</button>').join('') + '</div>').join('');
    return box;
  }

  /* ----- The law library ----- */
  const PLACES = ['Federal', 'Sabah', 'Sarawak'];
  let kbTab = 'folders';
  let laws = null, lawFiles = 0, lawState = 'idle', lawFind = { q: '', place: '', hits: null, busy: false };
  let lawOpen = null;      /* the law on the screen, with the list of its provisions */
  const dayText = iso => { const d = new Date(iso + 'T00:00:00'); return fmtDate(d); };
  const asAtText = l => l.asAtText || (l.asAt ? dayText(l.asAt) : 'No date given');
  const KB_TABS = [['folders', 'Case folders'], ['laws', 'Law library'], ['guides', 'Drafting guides'], ['bank', 'Case law']];
  /* What each part of the knowledge base holds, and what in it still waits for a lawyer. */
  function kbCounts() {
    const wait = st => ['–', st === 'failed' ? 'Could not be loaded' : 'Loading…'];
    const open = list => { const n = list.filter(x => !x.checkedBy).length; return n ? n + ' not checked yet' : 'All checked by the firm'; };
    const changed = laws ? laws.filter(l => l.check === 'changed').length : 0;
    return {
      folders: casesState === 'ready' ? [cases.length, plural(cases.reduce((n, k) => n + k.files.length, 0), 'file')] : wait(casesState),
      laws: laws ? [laws.length, changed ? changed + ' changed at the publisher' : 'Federal, Sabah and Sarawak'] : wait(lawState),
      guides: guides ? [guides.length, guides.length ? open(guides) : 'None yet'] : wait(guideState),
      bank: bank ? [bank.length, bank.length ? open(bank) : 'None yet'] : wait(bankState),
    };
  }
  function kbTabs() {
    const n = kbCounts();
    return '<div class="kb-tiles" role="tablist" aria-label="Parts of the knowledge base">' +
      KB_TABS.map(t => '<button type="button" role="tab" data-m="tab" data-id="' + t[0] + '" aria-selected="' + (kbTab === t[0]) + '">' +
        '<span class="kt-name">' + t[1] + '</span><b class="kt-num">' + n[t[0]][0] + '</b><span class="kt-sub">' + esc(n[t[0]][1]) + '</span></button>').join('') + '</div>';
  }
  /* A part that finished loading while another tab is open only changes its count, so nothing being typed is lost. */
  function kbLoaded(tab) {
    if (views.kb.hidden || kbView.name !== 'list') return;
    if (kbTab === tab) { renderKb(); return; }
    const bar = $('.kb-tiles', kbBody); if (bar) bar.outerHTML = kbTabs();
  }
  function loadLaws(again) {
    if (lawState === 'loading' || (laws && !again)) return;
    lawState = 'loading';
    getJson('/laws').then(d => { laws = d.laws; lawFiles = d.files; lawState = 'ready'; }, () => { lawState = 'failed'; })
      .then(() => kbLoaded('laws'));
  }
  const hitsHtml = hits => hits.length
    ? '<ul class="law-hits">' + hits.map(h => '<li><button type="button" class="link" data-m="prov" data-id="' + esc(h.law) + '" data-n="' + esc(h.number) + '">' +
        esc(h.title + ', ' + h.cite + (h.heading ? ': ' + h.heading : '')) + '</button><p>' + esc(h.snippet) + '</p></li>').join('') + '</ul>'
    : '<p class="empty">Nothing in the library matches these words. Try fewer words, or the words the law itself uses.</p>';
  function lawsHtml() {
    const top = '<div class="card-head"><div><h2>Law library</h2><p>' + (laws && laws.length
      ? 'The text of ' + plural(laws.length, 'law') + ' kept on the firm’s server: Federal Acts, the laws of Sabah and the laws of Sarawak. The assistant reads a provision here before it says what the provision provides. Each text is current to the date shown beside it, so check for later amendments before you rely on it.'
      : 'Federal Acts, the laws of Sabah and the laws of Sarawak, kept on the firm’s server.') + '</p></div></div>';
    return top + lawsBody();
  }
  const lawChecked = l => l.check === 'unknown' ? 'Could not be checked' : l.check && l.checked ? fmtDate(new Date(l.checked)) : 'Not checked yet';
  function lawsBody() {
    if (lawState === 'failed') return '<p class="empty">The law library could not be loaded. Check the connection, then open this tab again.</p>';
    if (!laws) return '<p class="empty">Loading the law library…</p>';
    const update = canManage && lawFiles > laws.length
      ? '<div class="flow-add"><div><b>' + (laws.length ? 'New laws came with the last update' : 'The laws are not in the library yet') + '</b><span>' + plural(lawFiles, 'law') + ' came with the application and ' + laws.length + ' are in the library. Putting them in takes a minute or two.</span></div><button type="button" class="btn tall" data-m="import">Update the library</button></div>' : '';
    if (!laws.length) return update || '<p class="empty">The law library is empty. Ask an admin to update it here.</p>';
    const shown = laws.filter(l => !lawFind.place || l.place === lawFind.place);
    let html = update +
      '<form class="law-find" id="law-find"><input type="search" id="law-q" value="' + esc(lawFind.q) + '" placeholder="Type a law’s name to find it, or words to search the text" aria-label="Find a law or search the text">' +
      '<select id="law-place" aria-label="Place">' + options([['', 'All places']].concat(PLACES.map(p => [p, p])), lawFind.place) + '</select>' +
      '<button type="submit" class="btn-solid"' + (lawFind.busy ? ' disabled' : '') + '>Search the text</button>' +
      (lawFind.hits ? '<button type="button" class="btn tall" data-m="find-clear">Show the list of laws</button>' : '') + '</form>';
    if (lawFind.busy) return html + '<p class="empty">Searching the library…</p>';
    if (lawFind.hits) return html + hitsHtml(lawFind.hits);
    return html + '<table class="tbl band" id="law-table"><thead><tr><th>Law</th><th class="opt">Place</th><th class="opt">Provisions</th><th>Text as at</th><th class="opt2">Checked at the publisher</th></tr></thead><tbody>' +
      shown.map(l => '<tr data-name="' + esc((l.title + ' ' + l.number).toLowerCase()) + '"><td class="main"><button type="button" class="link" data-m="law" data-id="' + esc(l.slug) + '">' + esc(l.title) + '</button><span class="row-sub">' + esc(l.number || l.kind) + '</span></td>' +
        '<td class="tight opt">' + esc(l.place) + '</td><td class="tight opt">' + l.pieces + '</td><td class="tight">' + esc(asAtText(l)) + (l.check === 'changed' ? '<span class="tag warn" title="' + esc(l.checkNote || '') + '">Changed at the publisher</span>' : '') + '</td><td class="tight opt2">' + lawChecked(l) + '</td></tr>').join('') +
      '</tbody></table><p class="empty" id="law-none" hidden>No law in the library has this name. Press Search the text to look for the words inside the laws.</p>';
  }
  /* Typing narrows the list of laws by name, without redrawing it. */
  function narrowLaws() {
    const table = $('#law-table'); if (!table) return;
    const words = lawFind.q.toLowerCase().split(/\s+/).filter(Boolean);
    let n = 0;
    $$('tbody tr', table).forEach(tr => { const on = words.every(w => tr.dataset.name.includes(w)); tr.hidden = !on; if (on) n++; });
    $('#law-none').hidden = n > 0; table.hidden = n === 0;
  }
  async function searchLaws(law) {
    const q = lawFind.q.trim(); if (!q) return;
    lawFind.busy = true; renderKb();
    let hits = null;
    try { hits = await getJson('/laws/search?q=' + encodeURIComponent(q) + (law ? '&law=' + encodeURIComponent(law) : lawFind.place ? '&place=' + encodeURIComponent(lawFind.place) : '')); }
    catch (err) { toast('The library could not be searched. Check the connection, then try again.'); }
    lawFind.busy = false;
    if (hits) { if (law && lawOpen && lawOpen.slug === law) lawOpen.hits = hits; else lawFind.hits = hits; }
    if (!views.kb.hidden) renderKb();
  }
  function showLaw(slug) {
    show('kb'); kbTab = 'laws'; kbView = { name: 'law', slug: slug }; lawFind.q = '';
    if (!lawOpen || lawOpen.slug !== slug) {
      lawOpen = null;
      getJson('/laws/' + encodeURIComponent(slug)).then(d => { lawOpen = d; }, () => { lawOpen = { slug: slug, failed: true }; })
        .then(() => { if (!views.kb.hidden && kbView.name === 'law' && kbView.slug === slug) renderKb(); });
    }
    renderKb(); window.scrollTo(0, 0);
  }
  function renderLaw() {
    const l = lawOpen && lawOpen.slug === kbView.slug ? lawOpen : null;
    const crumbs = '<nav class="crumbs" aria-label="Breadcrumb"><button type="button" class="link" data-act="back">My knowledge base</button><span aria-hidden="true">/</span><span>Law library</span>' + (l && !l.failed ? '<span aria-hidden="true">/</span><span>' + esc(l.title) + '</span>' : '') + '</nav>';
    const card = '<div class="card kb-card"><div class="card-pad kb-law">';
    if (!l) { kbBody.innerHTML = crumbs + card + '<p class="thread-wait">Opening the law…</p></div></div>'; return; }
    if (l.failed) { kbBody.innerHTML = crumbs + card + '<p class="thread-wait">The law could not be opened. Check the connection, then try again.</p></div></div>'; return; }
    let html = crumbs + '<h1 class="view-title">' + esc(l.title) + '</h1>' + card + '<dl class="facts">' +
      '<div><dt>Number</dt><dd>' + esc(l.number || 'Not set') + '</dd></div><div><dt>Place</dt><dd>' + esc(l.place) + '</dd></div>' +
      '<div><dt>Text as at</dt><dd>' + esc(asAtText(l)) + '</dd></div><div><dt>Provisions</dt><dd>' + l.provisions.length + '</dd></div></dl>' +
      '<p class="kb-hint">' + esc('Copied from ' + l.source + (l.fetched ? ' on ' + dayText(l.fetched) : '') + '.' + (l.edition ? ' ' + l.edition + '.' : '')) + '</p>' +
      '<p class="kb-hint">A copy for reference, not the Gazette text. Amendments made after the date above are not in it.</p>' +
      (l.check === 'changed' ? '<p class="kb-hint"><span class="tag warn" style="margin-left:0">Changed at the publisher</span> ' + esc(l.checkNote || '') + '</p>'
        : l.check === 'same' && l.checked ? '<p class="kb-hint">' + esc('Checked against the publisher’s website on ' + fmtDate(new Date(l.checked)) + ': the file this text was taken from is still the one published.') + '</p>' : '') +
      '<form class="law-find" id="law-find"><input type="search" id="law-q" value="' + esc(lawFind.q) + '" placeholder="Search the text of this law" aria-label="Search the text of this law">' +
      '<button type="submit" class="btn-solid"' + (lawFind.busy ? ' disabled' : '') + '>Search the text</button>' +
      (l.hits ? '<button type="button" class="btn tall" data-m="find-clear">Show all provisions</button>' : '') + '</form>';
    if (lawFind.busy) html += '<p class="empty">Searching this law…</p>';
    else if (l.hits) html += hitsHtml(l.hits);
    else {
      let part = null, open = false;
      l.provisions.forEach(p => {
        if (p.part !== part || !open) { html += (open ? '</ul>' : '') + (p.part ? '<h2 class="law-part">' + esc(p.part) + '</h2>' : '') + '<ul class="law-list">'; part = p.part; open = true; }
        html += '<li><button type="button" data-m="prov" data-id="' + esc(l.slug) + '" data-n="' + esc(p.number) + '"><b>' + esc(p.cite) + '</b><span>' + esc(p.heading || '') + '</span></button></li>';
      });
      html += open ? '</ul>' : '';
    }
    kbBody.innerHTML = html + '</div></div>';
  }
  /* One provision, in a dialog: its text as the library holds it, with the date the text is current to. */
  const lawDlg = $('#law-dialog');
  let lawShown = null;
  async function openProvision(slug, n) {
    let d;
    try { d = await getJson('/laws/' + encodeURIComponent(slug) + '/provision?n=' + encodeURIComponent(n)); }
    catch (err) { toast('This provision could not be opened. The library may have been updated since the answer was written.'); return; }
    lawShown = d;
    $('#law-title').textContent = d.title + ', ' + d.cite;
    $('#law-meta').textContent = [d.heading, d.part].filter(Boolean).join('. ');
    $('#law-meta').hidden = !d.heading && !d.part;
    $('#law-text').textContent = d.text;
    $('#law-source').textContent = (d.asAt ? 'Text as at ' + asAtText(d) + '.' : 'The source gives no date for this text.') + ' A copy for reference from ' + d.source + '. Check for later amendments before you rely on it.';
    $('#law-prev').disabled = !d.before; $('#law-next').disabled = !d.after;
    if (!lawDlg.open) lawDlg.showModal();
    $('#law-text').scrollTop = 0;
  }
  $('#law-close').addEventListener('click', () => lawDlg.close());
  $('#law-prev').addEventListener('click', () => { if (lawShown && lawShown.before) openProvision(lawShown.law, lawShown.before); });
  $('#law-next').addEventListener('click', () => { if (lawShown && lawShown.after) openProvision(lawShown.law, lawShown.after); });
  $('#law-whole').addEventListener('click', () => { lawDlg.close(); if (lawShown) showLaw(lawShown.law); });
  document.addEventListener('click', e => { const r = e.target.closest('[data-lawref]'); if (r) openProvision(r.dataset.lawref, r.dataset.n); });

  /* ----- The firm's drafting guides ----- */
  let guides = null, guideState = 'idle';
  function loadGuides() {
    if (guideState === 'loading' || guides) return;
    guideState = 'loading';
    getJson('/guides').then(d => { guides = d; guideState = 'ready'; }, () => { guideState = 'failed'; })
      .then(() => kbLoaded('guides'));
  }
  const checkedText = g => g.checkedBy ? 'Checked by ' + g.checkedBy + ', ' + fmtDate(new Date(g.checkedAt)) : 'Not checked by the firm yet';
  function guidesHtml() {
    let html = '<div class="card-head"><div><h2>Drafting guides</h2><p>How this firm writes each kind of document: what to check first, the structure, the style and the mistakes to avoid. The assistant reads the guide before it drafts that kind of document. The guides that came with the application are a starting draft that no lawyer has checked' +
      (canManage ? ': read each one, correct it to the firm’s practice and save it.' : '; an admin can correct them to the firm’s practice.') + '</p></div>' +
      (canManage ? '<button type="button" class="btn-solid" data-m="guide-add">Add guide</button>' : '') + '</div>';
    if (guideState === 'failed') return html + '<p class="empty">The drafting guides could not be loaded. Check the connection, then open this tab again.</p>';
    if (!guides) return html + '<p class="empty">Loading the drafting guides…</p>';
    if (!guides.length) return html + '<p class="empty">No drafting guides yet.' + (canManage ? ' Add the first one: how the firm writes a letter of demand, for example.' : '') + '</p>';
    return html + '<table class="tbl band"><thead><tr><th>Guide</th><th class="opt">Checked</th>' + (canManage ? '<th class="acts">Action</th>' : '') + '</tr></thead><tbody>' +
      guides.map(g => '<tr><td class="main"><button type="button" class="link" data-m="guide" data-id="' + g.id + '">' + esc(g.title) + '</button><span class="row-sub">' + esc(g.when || '') + '</span></td>' +
        '<td class="tight opt">' + (g.checkedBy ? esc(checkedText(g)) : '<span class="tag soft">Not checked yet</span>') + '</td>' +
        (canManage ? '<td class="acts">' + iconBtn('m', 'guide-edit', 'edit', 'Change ' + esc(g.title), g.id) + iconBtn('m', 'guide-del', 'bin', 'Delete ' + esc(g.title), g.id) + '</td>' : '') + '</tr>').join('') +
      '</tbody></table>';
  }
  const guideDlg = $('#guide-dialog');
  let guideFor = null;
  /* Shows a guide to read, or with edit the form to change it (or to write a new one). */
  function openGuide(g, edit) {
    guideFor = g;
    $('#guide-title').textContent = !g ? 'Add a drafting guide' : edit ? 'Change this drafting guide' : g.title;
    $('#guide-state').textContent = !g ? 'The assistant reads this guide before it drafts a document of this kind.' : edit ? checkedText(g) + '.' : [g.when, checkedText(g) + '.'].filter(Boolean).join(' ');
    $('#guide-read').hidden = edit; $('#guide-fields').hidden = !edit;
    $('#guide-save').hidden = !edit; $('#guide-edit').hidden = edit || !canManage;
    $('#guide-cancel').textContent = edit ? 'Cancel' : 'Close';
    ['#guide-name', '#guide-body'].forEach(id => { $(id).required = edit; });
    if (edit) { $('#guide-name').value = g ? g.title : ''; $('#guide-when').value = g ? g.when : ''; $('#guide-body').value = g ? g.body : ''; }
    else $('#guide-read').innerHTML = mdBlocks(g.body).map(b => b.html).join('');
    showErr('#guide-error', '');
    if (!guideDlg.open) guideDlg.showModal();
    if (edit) $('#guide-name').focus(); else $('#guide-read').scrollTop = 0;
  }
  $('#guide-cancel').addEventListener('click', () => guideDlg.close());
  $('#guide-edit').addEventListener('click', () => openGuide(guideFor, true));
  $('#guide-form').addEventListener('submit', async e => {
    e.preventDefault();
    if ($('#guide-fields').hidden) return;
    const g = guideFor;
    const r = await callJson(g ? 'PUT' : 'POST', '/guides' + (g ? '/' + g.id : ''), { title: $('#guide-name').value.trim(), when: $('#guide-when').value.trim(), body: $('#guide-body').value.trim() });
    if (!r.ok) { showErr('#guide-error', firstError(r, 'The guide could not be saved. Check the connection, then try again.')); return; }
    if (g) guides.splice(guides.indexOf(g), 1, r.data); else guides.push(r.data);
    guideDlg.close(); renderKb();
    toast(g ? 'The guide was saved, and is recorded as checked by you.' : 'The guide was added.');
  });
  /* ----- The firm's case bank: the court decisions it relies on ----- */
  const BANK_SIDES = [['both', 'Either side'], ['plaintiff', 'Plaintiff or claimant'], ['defendant', 'Defendant or respondent']];
  const sideText = s => (BANK_SIDES.find(x => x[0] === s) || BANK_SIDES[0])[1];
  let bank = null, bankState = 'idle', bankFind = { q: '', side: '', checked: '' };
  function loadBank() {
    if (bankState === 'loading' || bank) return Promise.resolve();
    bankState = 'loading';
    return getJson('/authorities').then(d => { bank = d; bankState = 'ready'; }, () => { bankState = 'failed'; })
      .then(() => kbLoaded('bank'));
  }
  const bankLine = c => [c.citation, c.court, !c.citation && c.year ? c.year : ''].filter(Boolean).join(', ');
  const bankChecked = c => c.checkedBy ? 'Checked by ' + c.checkedBy + ', ' + fmtDate(new Date(c.checkedAt)) : c.byAssistant ? 'Added by the assistant and not checked yet' : 'Added by ' + c.addedBy + ' and not checked yet';
  const mayDeleteCase = c => canManage || !c.checkedBy;
  function bankHtml() {
    let html = '<div class="card-head"><div><h2>Case law</h2><p>The court decisions this firm relies on, each with the point it is used for and the side it helps. The assistant searches here before it cites case law, and says which cases a lawyer has checked. A case it adds from its own knowledge is marked as not checked: read it in the law report, correct the entry, then tick it as checked.</p></div>' +
      '<button type="button" class="btn-solid" data-m="bank-add">Add a case</button></div>';
    if (bankState === 'failed') return html + '<p class="empty">The case bank could not be loaded. Check the connection, then open this tab again.</p>';
    if (!bank) return html + '<p class="empty">Loading the case bank…</p>';
    if (!bank.length) return html + '<p class="empty">No cases yet. Add the decisions the firm relies on most, or ask the assistant about a point of law: the cases it relies on are added here for you to check.</p>';
    const open = bank.filter(c => !c.checkedBy).length;
    html += '<form class="law-find" id="bank-find"><input type="search" id="bank-q" value="' + esc(bankFind.q) + '" placeholder="Type a party’s name, a citation or a point of law" aria-label="Find a case">' +
      '<select id="bank-fside" aria-label="Side it helps">' + options([['', 'Both sides'], ['plaintiff', 'For the plaintiff'], ['defendant', 'For the defendant']], bankFind.side) + '</select>' +
      '<select id="bank-fchecked" aria-label="Checked or not">' + options([['', 'Checked or not'], ['yes', 'Checked'], ['no', 'Not checked (' + open + ')']], bankFind.checked) + '</select></form>';
    return html + '<table class="tbl band" id="bank-table"><thead><tr><th>Case</th><th class="opt">Point</th><th class="opt2">Helps</th><th class="opt">Checked</th><th class="acts">Action</th></tr></thead><tbody>' +
      bank.map(c => '<tr data-text="' + esc([c.name, c.citation, c.court, c.issue, c.holding, c.notes].join(' ').toLowerCase()) + '" data-side="' + c.side + '" data-checked="' + (c.checkedBy ? 'yes' : 'no') + '">' +
        '<td class="main"><button type="button" class="link" data-m="bank" data-id="' + c.id + '">' + esc(c.name) + '</button><span class="row-sub">' + esc(bankLine(c)) + '</span></td>' +
        '<td class="opt">' + esc(c.issue) + '</td><td class="tight opt2">' + sideText(c.side) + '</td>' +
        '<td class="tight opt">' + (c.checkedBy ? esc('Checked by ' + c.checkedBy) : '<span class="tag soft">Not checked yet</span>') + '</td>' +
        '<td class="acts">' + iconBtn('m', 'bank-edit', 'edit', 'Change or check ' + esc(c.name), c.id) + (mayDeleteCase(c) ? iconBtn('m', 'bank-del', 'bin', 'Delete ' + esc(c.name), c.id) : '') + '</td></tr>').join('') +
      '</tbody></table><p class="empty" id="bank-none" hidden>No case matches. Clear the search, or add the case.</p>';
  }
  /* Shows only the cases that hold every word typed and fit the side and the checked filter. */
  function narrowBank() {
    const table = $('#bank-table'); if (!table) return;
    const words = bankFind.q.toLowerCase().split(/\s+/).filter(Boolean);
    let n = 0;
    $$('tbody tr', table).forEach(tr => {
      const on = words.every(w => tr.dataset.text.includes(w)) && (!bankFind.side || tr.dataset.side === bankFind.side || tr.dataset.side === 'both') && (!bankFind.checked || tr.dataset.checked === bankFind.checked);
      tr.hidden = !on; if (on) n++;
    });
    $('#bank-none').hidden = n > 0; table.hidden = n === 0;
  }
  const bankDlg = $('#bank-dialog');
  let bankFor = null;
  const bankPart = (title, text) => text ? '<h3>' + title + '</h3>' + esc(text).split(/\n{2,}/).map(p => '<p>' + p.replace(/\n/g, '<br>') + '</p>').join('') : '';
  /* Shows a case to read, or with edit the form to change it, check it, or add a new one. */
  function openBank(c, edit) {
    bankFor = c;
    if (!$('#bank-side').options.length) $('#bank-side').innerHTML = options(BANK_SIDES, 'both');
    $('#bank-title').textContent = !c ? 'Add a case' : edit ? 'Change or check this case' : c.name;
    $('#bank-state').textContent = !c ? 'The assistant finds this case when it searches the bank for the point.' : bankChecked(c) + '.';
    $('#bank-read').hidden = edit; $('#bank-fields').hidden = !edit;
    $('#bank-save').hidden = !edit; $('#bank-edit').hidden = edit;
    $('#bank-cancel').textContent = edit ? 'Cancel' : 'Close';
    ['#bank-name', '#bank-issue', '#bank-holding'].forEach(id => { $(id).required = edit; });
    if (edit) {
      $('#bank-name').value = c ? c.name : ''; $('#bank-cite').value = c ? c.citation : ''; $('#bank-year').value = c && c.year ? c.year : '';
      $('#bank-court').value = c ? c.court : ''; $('#bank-side').value = c ? c.side : 'both'; $('#bank-issue').value = c ? c.issue : '';
      $('#bank-holding').value = c ? c.holding : ''; $('#bank-passages').value = c ? c.passages : ''; $('#bank-notes').value = c ? c.notes : '';
      $('#bank-checked').checked = !!(c && c.checkedBy);
    } else {
      $('#bank-read').innerHTML = (c.checkedBy ? '' : '<p><strong>Not checked yet.</strong> The name, the citation and what the case decided may be wrong until a lawyer has read it in the law report.</p>') +
        (bankLine(c) ? '<p>' + esc(bankLine(c)) + '</p>' : '') + bankPart('Point it is used for', c.issue) + bankPart('Helps', sideText(c.side)) + bankPart('What the court decided', c.holding) +
        bankPart('Passages from the report', c.passages) + bankPart('Notes on using it', c.notes);
    }
    showErr('#bank-error', '');
    if (!bankDlg.open) bankDlg.showModal();
    if (edit) $('#bank-name').focus(); else $('#bank-read').scrollTop = 0;
  }
  $('#bank-cancel').addEventListener('click', () => bankDlg.close());
  $('#bank-edit').addEventListener('click', () => openBank(bankFor, true));
  $('#bank-form').addEventListener('submit', async e => {
    e.preventDefault();
    if ($('#bank-fields').hidden) return;
    const c = bankFor, was = !!(c && c.checkedBy);
    const r = await callJson(c ? 'PUT' : 'POST', '/authorities' + (c ? '/' + c.id : ''), {
      name: $('#bank-name').value.trim(), citation: $('#bank-cite').value.trim(), year: $('#bank-year').value.trim() || null, court: $('#bank-court').value.trim(),
      side: $('#bank-side').value, issue: $('#bank-issue').value.trim(), holding: $('#bank-holding').value.trim(), passages: $('#bank-passages').value.trim(),
      notes: $('#bank-notes').value.trim(), checked: $('#bank-checked').checked });
    if (!r.ok) { showErr('#bank-error', firstError(r, 'The case could not be saved. Check the connection, then try again.')); return; }
    if (!bank) bank = [];
    if (c && bank.indexOf(c) > -1) bank.splice(bank.indexOf(c), 1, r.data); else bank.push(r.data);
    bankDlg.close(); if (!views.kb.hidden) renderKb();
    toast(r.data.checkedBy && !was ? 'The case was saved, and is recorded as checked by you.' : c ? 'The case was saved.' : 'The case was added.');
  });
  /* The cases an answer read in the case bank, and the ones it added there. Each opens its entry. */
  function bankEl(used) {
    const box = el('div', 'lib');
    const row = (label, list) => list.length ? '<div class="lib-row"><span class="lib-label">' + label + '</span>' + list.map(c =>
      '<button type="button" class="chip" data-bankref="' + c.id + '" title="' + esc([c.citation, c.checked ? 'Checked' : 'Not checked yet'].filter(Boolean).join('. ')) + '">' + esc(c.name) + '</button>').join('') + '</div>' : '';
    const read = (used.read || []).filter(c => !(used.added || []).some(a => a.id === c.id));
    box.innerHTML = '<p class="lib-title">The firm’s case bank</p>' + row('Checked by the firm', read.filter(c => c.checked)) + row('In the bank, not checked yet', read.filter(c => !c.checked)) +
      row('Added by this answer, to be checked', used.added || []);
    return box;
  }
  document.addEventListener('click', async e => {
    const r = e.target.closest('[data-bankref]'); if (!r) return;
    await loadBank();
    const c = (bank || []).find(x => x.id === +r.dataset.bankref);
    if (c) openBank(c, false); else toast(bankState === 'failed' ? 'The case bank could not be loaded. Check the connection, then try again.' : 'This case is no longer in the case bank.');
  });

  /* What the tabs, the law library, the drafting guides and the case bank do when something in them is pressed. */
  function memoryAction(btn) {
    const a = btn.dataset.m, id = btn.dataset.id;
    const kase = (bank || []).find(x => x.id === +id);
    if (a === 'bank-add') { openBank(null, true); return; }
    if (a === 'bank' && kase) { openBank(kase, false); return; }
    if (a === 'bank-edit' && kase) { openBank(kase, true); return; }
    if (a === 'bank-del' && kase) {
      askConfirm('Delete “' + kase.name + '”?', 'The assistant no longer finds this case in the bank. This cannot be undone.', async () => {
        const r = await callJson('DELETE', '/authorities/' + kase.id, {});
        if (!r.ok) { toast(firstError(r, 'The case could not be deleted. Check the connection, then try again.')); return; }
        bank.splice(bank.indexOf(kase), 1);
        if (!views.kb.hidden) renderKb();
      });
      return;
    }
    if (a === 'tab') { kbTab = id; lawFind = { q: '', place: '', hits: null, busy: false }; renderKb(); return; }
    if (a === 'law') { showLaw(id); return; }
    if (a === 'prov') { openProvision(id, btn.dataset.n); return; }
    if (a === 'find-clear') { lawFind.hits = null; lawFind.q = ''; if (lawOpen) lawOpen.hits = null; renderKb(); return; }
    if (a === 'import') {
      btn.disabled = true; btn.textContent = 'Updating the library…';
      callJson('POST', '/laws/import', {}).then(r => {
        if (!r.ok) { toast(firstError(r, 'The library could not be updated. Try again, or run “php artisan laws:import” on the server.')); btn.disabled = false; btn.textContent = 'Update the library'; return; }
        laws = r.data.laws; lawFiles = Math.max(lawFiles, laws.length);
        toast('The law library now holds ' + plural(laws.length, 'law') + '.');
        if (!views.kb.hidden) renderKb();
      });
      return;
    }
    const g = (guides || []).find(x => x.id === +id);
    if (a === 'guide-add') openGuide(null, true);
    if (a === 'guide' && g) openGuide(g, false);
    if (a === 'guide-edit' && g) openGuide(g, true);
    if (a === 'guide-del' && g) askConfirm('Delete “' + g.title + '”?', 'The assistant no longer has this guide when it drafts. This cannot be undone.', async () => {
      const r = await callJson('DELETE', '/guides/' + g.id, {});
      if (!r.ok) { toast(firstError(r, 'The guide could not be deleted. Check the connection, then try again.')); return; }
      guides.splice(guides.indexOf(g), 1);
      if (!views.kb.hidden) renderKb();
    });
  }
  kbBody.addEventListener('submit', e => {
    if (e.target.id === 'bank-find') { e.preventDefault(); return; }
    if (e.target.id !== 'law-find') return;
    e.preventDefault();
    lawFind.q = $('#law-q').value;
    searchLaws(kbView.name === 'law' ? kbView.slug : null);
  });
  kbBody.addEventListener('input', e => {
    if (e.target.id === 'law-q') { lawFind.q = e.target.value; if (kbView.name === 'list') narrowLaws(); }
    if (e.target.id === 'bank-q') { bankFind.q = e.target.value; narrowBank(); }
  });
  kbBody.addEventListener('change', e => {
    if (e.target.id === 'law-place') { lawFind.place = e.target.value; lawFind.hits = null; renderKb(); }
    if (e.target.id === 'bank-fside') { bankFind.side = e.target.value; narrowBank(); }
    if (e.target.id === 'bank-fchecked') { bankFind.checked = e.target.value; narrowBank(); }
  });

  /* ---------- Import case folders: tick the cases to bring into the chat, or open one and tick its files ---------- */
  const pickDlg = $('#pick-dialog'), pickBody = $('#pick-body');
  const hasFolder = () => attachments.some(a => a.type === 'folder');
  const pickFiles = k => k.files.filter(f => f.id);
  /* A case folder as it is attached to a question. ids: the files that were ticked, or nothing for every file. */
  function folderPick(k, ids) {
    const all = pickFiles(k).length, a = { type: 'folder', caseId: k.id, name: k.name, count: all };
    if (ids && ids.length < all) { a.only = ids; a.count = ids.length; a.of = all; }
    return a;
  }
  /* The ticked files of each case, by case id, and the files the current part of the chat already holds. */
  let pickSel = {}, pickHeld = new Set();
  function pickSync() {
    const on = cases.filter(k => pickSel[k.id] && pickSel[k.id].size), files = on.reduce((n, k) => n + pickSel[k.id].size, 0);
    $('#pick-count').textContent = on.length ? plural(on.length, 'folder') + ', ' + plural(files, 'file') + ' selected' : 'No folder selected';
    $('#pick-clear').disabled = !on.length;
    $('#pick-ok').disabled = !on.length && !hasFolder();
  }
  /* The tick of a folder and its count follow the files ticked in it: all, some or none. */
  function pickPaint(k) {
    const n = pickSel[k.id].size, all = pickFiles(k).length, box = $('#pk-' + k.id);
    box.checked = n > 0 && n === all; box.indeterminate = n > 0 && n < all;
    $('#pkn-' + k.id).textContent = !all ? 'No files yet' : n && n < all ? n + ' of ' + all : all;
  }
  function pickFileList(k) {
    return '<ul class="pick-files">' + pickFiles(k).map(f =>
      '<li><label class="check"><input type="checkbox" data-case="' + k.id + '" value="' + f.id + '"' + (pickSel[k.id].has(f.id) ? ' checked' : '') + '>' +
      '<span><span class="pf-name">' + esc(f.name) + '</span><small>' + [f.pages ? plural(f.pages, 'page') : '', esc(f.size || ''), relDay(f.added)].filter(Boolean).map(x => '<span>' + x + '</span>').join('') + '</small></span></label>' +
      (pickHeld.has(f.id) ? '<span class="tag soft">Already in this chat</span>' : '') +
      '<a class="file-link" href="/chats/files/' + f.id + '" target="_blank" rel="noopener" aria-label="Open ' + esc(f.name) + '">Open</a></li>').join('') + '</ul>';
  }
  function openPicker() {
    pickSel = {}; pickHeld = new Set();
    (current ? current.turns : []).forEach(t => t.used.forEach(u => (u.type === 'folder' ? u.files || [] : [u]).forEach(a => { if (a.id) pickHeld.add(a.id); })));
    cases.forEach(k => {
      const a = attachments.find(x => x.type === 'folder' && x.caseId === k.id), ids = pickFiles(k).map(f => f.id);
      pickSel[k.id] = new Set(!a ? [] : a.only ? a.only.filter(id => ids.includes(id)) : ids);
    });
    pickBody.innerHTML = cases.length
      ? '<table class="tbl"><thead><tr><th aria-label="Select"></th><th>Case</th><th class="opt">Case number</th><th>Files</th><th class="opt">Last updated</th><th aria-label="Choose files"></th></tr></thead><tbody>' +
        cases.map(k => {
          const has = pickFiles(k).length;
          return '<tr><td><input type="checkbox" id="pk-' + k.id + '" value="' + k.id + '"' + (has ? '' : ' disabled') + '></td>' +
            '<td><label for="pk-' + k.id + '">' + esc(k.name) + '</label><span class="row-sub">' + esc(k.client || 'Client not set') + '</span></td>' +
            '<td class="tight opt">' + esc(k.number || 'Not set') + '</td><td class="tight" id="pkn-' + k.id + '"></td><td class="tight opt">' + relDay(k.updated) + '</td>' +
            '<td class="acts">' + (has ? '<button type="button" class="btn pick-toggle" data-pick="' + k.id + '" aria-expanded="false" aria-controls="pkf-' + k.id + '"><span>Choose files</span>' + svg(ICON.chev) + '</button>' : '') + '</td></tr>' +
            '<tr class="pick-sub" id="pkf-' + k.id + '" hidden><td></td><td colspan="5"></td></tr>';
        }).join('') + '</tbody></table>'
      : '<p class="empty">' + (casesState === 'ready' ? 'No cases yet. Register a case under Case first, then add its documents in My knowledge base.' : casesState === 'failed' ? 'The cases could not be loaded. Check the connection, then reload the page.' : 'Loading the cases…') + '</p>';
    cases.forEach(pickPaint);
    pickSync();
    pickDlg.showModal();
  }
  pickBody.addEventListener('change', e => {
    const i = e.target; if (i.type !== 'checkbox') return;
    const k = cases.find(x => x.id === +(i.dataset.case || i.value)); if (!k) return;
    if (i.dataset.case) { if (i.checked) pickSel[k.id].add(+i.value); else pickSel[k.id].delete(+i.value); }
    else {
      pickSel[k.id] = new Set(i.checked ? pickFiles(k).map(f => f.id) : []);
      $$('input[data-case="' + k.id + '"]', pickBody).forEach(x => { x.checked = i.checked; });
    }
    pickPaint(k); pickSync();
  });
  /* Opens a folder in place, to show its files. The list is drawn the first time it is opened. */
  pickBody.addEventListener('click', e => {
    const b = e.target.closest('[data-pick]'); if (!b) return;
    const k = cases.find(x => x.id === +b.dataset.pick), row = $('#pkf-' + b.dataset.pick); if (!k || !row) return;
    const open = row.hidden;
    if (open && !row.lastChild.children.length) row.lastChild.innerHTML = pickFileList(k);
    row.hidden = !open;
    b.setAttribute('aria-expanded', String(open));
    b.firstChild.textContent = open ? 'Hide files' : 'Choose files';
  });
  $('#pick-clear').addEventListener('click', () => {
    cases.forEach(k => { pickSel[k.id] = new Set(); pickPaint(k); });
    $$('input[data-case]', pickBody).forEach(i => { i.checked = false; });
    pickSync();
  });
  $('#pick-cancel').addEventListener('click', () => pickDlg.close());
  $('#pick-form').addEventListener('submit', e => {
    e.preventDefault();
    attachments = attachments.filter(a => a.type !== 'folder');
    cases.filter(k => pickSel[k.id] && pickSel[k.id].size).forEach(k => attachments.push(folderPick(k, pickFiles(k).map(f => f.id).filter(id => pickSel[k.id].has(id)))));
    renderAttached(); sync();
    pickDlg.close();
    input.focus();
  });

  /* ---------- Side panel ---------- */
  $('#panel-new').addEventListener('click', newChat);
  $('#panel-toggle').addEventListener('click', e => {
    panelOpen = !panelOpen;
    e.currentTarget.setAttribute('aria-pressed', String(panelOpen));
    document.body.classList.toggle('has-panel', panelOpen && document.body.classList.contains('can-panel'));
  });

  /* ---------- Archived parts: a bar at the top of the chat that opens the earlier questions in place ---------- */
  function archiveBars(c) {
    (c.archive || []).forEach((part, i) => {
      const wrap = el('div', 'arch');
      const row = el('div', 'blk'); const bar = el('button', 'arch-bar'); bar.type = 'button'; bar.setAttribute('aria-expanded', 'false');
      bar.innerHTML = svg('<path d="M4 5h16v4H4z"/><path d="M6 9v10h12V9M10 13h4"/>') +
        '<span class="a-main"><span class="a-title">Archived part ' + (i + 1) + '</span><span class="a-sub">' + plural(part.turns.length, 'question') + ', archived ' + fmtDate(part.at) + '. Kept for reference.</span></span>' +
        '<span class="a-act">Open</span>';
      const body = el('div', 'arch-body'); body.hidden = true;
      bar.addEventListener('click', () => {
        const open = body.hidden;
        if (open && !body.children.length) {
          part.turns.forEach(t => renderTurn(t, false, body));
          body.append(el('p', 'arch-end', 'End of archived part ' + (i + 1) + '.'));
        }
        body.hidden = !open;
        bar.setAttribute('aria-expanded', String(open));
        $('.a-act', bar).textContent = open ? 'Close' : 'Open';
      });
      row.append(bar); wrap.append(row, body); thread.append(wrap);
    });
  }

  /* ---------- Files of a chat: listed in the chat and in its folder, ready to attach again ---------- */
  function fileTable(files, canAttach, band) {
    return '<table class="tbl' + (band ? ' band' : '') + '"><thead><tr><th>File</th><th class="opt">Added</th><th class="opt">Size</th><th>Part of the chat</th>' + (canAttach ? '<th></th>' : '') + '</tr></thead><tbody>' +
      files.map((f, i) => '<tr><td>' + (f.a.thumb ? '<img src="' + f.a.thumb + '" alt="">' : '') + '<a class="file-link" href="/chats/files/' + f.a.id + '" target="_blank" rel="noopener">' + esc(f.a.name) + '</a></td>' +
        '<td class="tight opt">' + (f.a.added ? relDay(f.a.added) : '') + '</td><td class="tight opt">' + esc(f.a.size || '') + '</td><td class="tight">' + f.part + '</td>' +
        (canAttach ? '<td class="tight"><button type="button" class="btn" data-again="' + i + '">Attach again</button></td>' : '') + '</tr>').join('') +
      '</tbody></table>';
  }
  const filesBtn = $('#chat-files'), filesDlg = $('#files-dialog');
  function syncChatFiles() {
    const n = current ? chatFiles(current).length : 0;
    filesBtn.hidden = !n;
    filesBtn.textContent = 'Files (' + n + ')';
  }
  filesBtn.addEventListener('click', () => {
    $('#files-body').innerHTML = fileTable(chatFiles(current), true);
    filesDlg.showModal();
  });
  $('#files-close').addEventListener('click', () => filesDlg.close());
  $('#files-body').addEventListener('click', e => {
    const b = e.target.closest('[data-again]'); if (!b) return;
    addAttachment(Object.assign({}, chatFiles(current)[+b.dataset.again].a));
    filesDlg.close();
    input.focus();
  });

  /* ---------- Workflow templates: the checklist a kind of case follows ---------- */
  const SECTIONS = ['Civil', 'Criminal', 'Conveyancing', 'Family', 'Probate', 'Corporate', 'Any'];
  const sectionName = x => x === 'Any' ? 'Any type of matter' : x;
  const SIDES = { applicant: 'Applicant side (plaintiff, petitioner, purchaser)', respondent: 'Respondent side (defendant, vendor)', any: 'Either side' };
  const DOC_TYPES = ['Court document', 'Correspondence', 'Contract', 'Evidence'];
  const LEVELS = { sub: 'Subordinate Court', high: 'High Court', coa: 'Court of Appeal' };

  /* Working days, set under Settings, General. A due date never lands on a day off. */
  const config = { weekend: [6, 0], holidays: [] };
  const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const isOff = d => config.weekend.includes(d.getDay()) || config.holidays.includes(iso(d));
  function addMonths(d, n) {
    const r = new Date(d), day = r.getDate();
    r.setDate(1); r.setMonth(r.getMonth() + n);
    r.setDate(Math.min(day, new Date(r.getFullYear(), r.getMonth() + 1, 0).getDate()));
    return r;
  }
  function addSla(base, st) {
    let d = addMonths(base, st.months || 0), left = st.days || 0;
    if (st.workdays) while (left > 0) { d = new Date(d.getTime() + DAY); if (!isOff(d)) left--; }
    else d = new Date(d.getTime() + left * DAY);
    while (isOff(d)) d = new Date(d.getTime() + DAY);
    return d;
  }
  const hasSla = st => !!(st.months || st.days);
  const slaLen = st => [st.months ? plural(st.months, 'month') : '', st.days ? plural(st.days, st.workdays ? 'working day' : 'day') : ''].filter(Boolean).join(' and ');

  let stepSeq = 0;
  const newStep = o => Object.assign({ id: ++stepSeq, stage: '', name: '', guide: '', months: 0, days: 0, workdays: false, from: 'start',
    optional: false, needFile: false, attach: '', docType: '', outcomes: [], judgment: false, appeal: false, form: '' }, o);

  /* ---------- Documents a step generates ----------
     A step can carry the text of a document, with fields in curly brackets that are filled from the case when it is generated.
     The text below is the built-in letter of appointment: a draft for the firm to check and change under Settings, Templates. */
  /* Each field with the words that stand in the document, as a blank to write in, when the register cannot fill it. */
  const FORM_FIELDS = [['client', 'nama anak guam'], ['firm', 'nama firma'], ['firm_address', 'alamat firma'], ['firm_phone', 'no. telefon firma'], ['firm_email', 'e-mel firma'],
    ['case', 'nama kes'], ['case_number', 'no. kes'], ['court', 'mahkamah'], ['role', 'peranan anak guam'], ['lawyer', 'nama peguam'], ['date', 'tarikh']];
  const ENGAGEMENT_FORM = [
    '# SURAT PELANTIKAN DAN WARAN UNTUK BERTINDAK',
    '# (ENGAGEMENT LETTER / WARRANT TO ACT)',
    '',
    'Tarikh: {date}',
    '',
    'Kepada:',
    '{firm}',
    '{firm_address}',
    '',
    'Tuan/Puan,',
    '',
    'PERKARA: {case}',
    'No. kes: {case_number}',
    'Mahkamah / pihak berkuasa: {court}',
    '',
    '1. Saya/Kami, {client} (No. K/P / No. Pendaftaran Syarikat: [                    ]) yang beralamat di [                                                            ], dengan ini melantik dan memberi kuasa kepada Tetuan {firm} untuk bertindak bagi pihak saya/kami sebagai {role} dalam perkara di atas.',
    '',
    '2. Tetuan {firm} diberi kuasa untuk mengambil segala langkah yang perlu dalam perkara ini, termasuk menyediakan, menandatangani dan memfailkan dokumen, hadir di mahkamah atau di hadapan pihak berkuasa yang berkenaan, berunding dengan pihak lawan, dan menerima serahan dokumen bagi pihak saya/kami.',
    '',
    '3. Saya/Kami mengesahkan bahawa maklumat dan dokumen yang diberikan kepada Tetuan {firm} adalah benar dan lengkap setakat pengetahuan saya/kami, dan saya/kami akan memaklumkan sebarang perubahan dengan segera.',
    '',
    '4. Yuran guaman dan perbelanjaan: [                                                            ]. Deposit permulaan: RM [               ].',
    '',
    '5. Pelantikan ini berkuat kuasa dari tarikh surat ini sehingga perkara di atas selesai, atau sehingga ditamatkan secara bertulis oleh mana-mana pihak.',
    '',
    'Ditandatangani oleh:',
    '',
    '',
    '______________________________',
    'Nama: {client}',
    'No. K/P / No. Pendaftaran Syarikat:',
    'Tarikh:',
    '',
    'Diterima oleh:',
    '',
    '',
    '______________________________',
    '{lawyer}',
    'bagi pihak Tetuan {firm}',
    'Tarikh:'
  ].join('\n');
  /* The text a step generates: its own, or the built-in letter for a step that is named after it and has none. */
  const formOf = st => (st.form || '').trim() || (/engagement letter|warrant to act|surat pelantikan|waran (untuk )?bertindak/i.test(st.name || '') ? ENGAGEMENT_FORM : '');
  /* What each field stands for in this case. A field the register cannot fill is left as a blank to write in. */
  function formValues(c) {
    const g = settings.general, f = c.flow || {}, d = new Date();
    const place = [g.addr, [g.postcode, g.city].filter(Boolean).join(' '), g.state].map(x => (x || '').trim()).filter(Boolean).join(', ');
    return { client: c.client, firm: firm, firm_address: place, firm_phone: g.phone, firm_email: g.email, 'case': c.name, case_number: c.number, court: c.authority,
      role: f.role, lawyer: g.person, date: pad2(d.getDate()) + '.' + pad2(d.getMonth() + 1) + '.' + d.getFullYear() };
  }
  function fillDoc(text, c) {
    const v = formValues(c);
    return text.replace(/\{([a-z_]+)\}/g, (m, k) => !(k in v) ? m : (v[k] || '').trim() || '[' + (FORM_FIELDS.find(x => x[0] === k) || [k, k])[1] + ']');
  }
  /* Downloads the step's document as a Word file, with the names of this case filled in. Lines that start with # are centred headings. */
  function makeForm(c, st) {
    const text = fillDoc(formOf(st), c);
    if (!text) return;
    const body = text.split('\n').map(l => /^#\s?/.test(l) ? '<p class="c"><b>' + esc(l.replace(/^#\s?/, '')) + '</b></p>' : '<p>' + (esc(l) || '&nbsp;') + '</p>').join('');
    const title = (st.name + (c.client ? ' - ' + c.client : '')).replace(/[\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 120);
    const page = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">' +
      '<head><meta charset="utf-8"><title>' + esc(title) + '</title><style>body{font-family:"Times New Roman",serif;font-size:12pt;line-height:1.5}p{margin:0;white-space:pre-wrap}.c{text-align:center}</style></head>' +
      '<body>' + body + '</body></html>';
    const url = URL.createObjectURL(new Blob(['\ufeff', page], { type: 'application/msword' }));
    const a = el('a'); a.href = url; a.download = title + '.doc';
    document.body.append(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
    logEvent('Case', 'Generated a document', c.name + ': ' + st.name);
    const blanks = (text.match(/\[[^\]]*\]/g) || []).length;
    toast('“' + title + '.doc” was downloaded with the names of this case filled in.' + (blanks ? ' Fill in the blanks left in square brackets.' : '') + (st.needFile ? ' Then attach the signed copy to mark the step done.' : ''));
  }

  /* A copy of some steps with fresh ids, keeping the links between them (counted from, opens, skips). */
  function cloneSteps(steps) {
    const map = {};
    const out = steps.map(st => { const c = Object.assign({}, st, { id: ++stepSeq }); map[st.id] = c.id; return c; });
    out.forEach(st => {
      if (st.from !== 'start') st.from = map[st.from] || 'start';
      st.outcomes = st.outcomes.map(o => ({ name: o.name, opens: o.opens.map(i => map[i]).filter(Boolean), skips: o.skips.map(i => map[i]).filter(Boolean) }));
    });
    return out;
  }
  /* rows: [stage, step, options]. Options use short keys: k (a name other rows can point to), d and m (days and months allowed),
     wd (working days only), after (key of the step the time is counted from), opt, attach, type, judgment, appeal,
     out: [[outcome, keys it opens, keys it skips]]. */
  function makeTemplate(info, rows) {
    const keys = {}, opts = [];
    const steps = rows.map(r => {
      const o = r[2] || {};
      const st = newStep({ stage: r[0], name: r[1], guide: o.guide || '', months: o.m || 0, days: o.d || 0, workdays: !!o.wd, optional: !!o.opt,
        needFile: !!o.attach, attach: o.attach || '', docType: o.type || '', judgment: !!o.judgment, appeal: !!o.appeal });
      if (o.k) keys[o.k] = st.id;
      opts.push(o); return st;
    });
    const idOf = k => { if (!keys[k]) console.error('Template "' + info.name + '": no step with key ' + k); return keys[k]; };
    steps.forEach((st, i) => {
      const o = opts[i];
      if (o.after) st.from = idOf(o.after);
      st.outcomes = (o.out || []).map(x => ({ name: x[0], opens: (x[1] || []).map(idOf), skips: (x[2] || []).map(idOf) }));
    });
    return Object.assign({ id: ++seq, active: true, desc: '', steps: steps }, info);
  }

  const CD = 'Court document', CO = 'Correspondence', CT = 'Contract', EV = 'Evidence';
  const OPENING = [
    ['Pembukaan Fail', 'Semakan Konflik (Conflict Check)', { d: 3, guide: 'Semak nama pihak lawan dan klien sedia ada dalam pangkalan data.' }],
    ['Pembukaan Fail', 'KYC / CDD (AMLA)', { d: 7, guide: 'Rekod dan simpan salinan IC / Pasport / No. Pendaftaran Syarikat (SSM).' }],
    ['Pembukaan Fail', 'Engagement Letter / Warrant to Act', { d: 7, guide: 'Jana, dapatkan tandatangan dan muat naik surat pelantikan.', attach: 'Engagement Letter / Warrant to Act yang telah ditandatangani', type: CT }],
    ['Pembukaan Fail', 'Buka lejar akaun klien (Deposit / Retainer)', { opt: true, guide: 'Rekod deposit atau retainer yang diterima, jika ada.' }]
  ];
  const closing = keep => [
    ['Penutupan Fail', 'Invois muktamad & penyelarasan akaun', { guide: 'Keluarkan invois muktamad, semak disbursement dan pulangkan baki deposit klien (jika ada).' }],
    ['Penutupan Fail', 'Serah dokumen asal kepada klien', { guide: 'Geran / perjanjian asal / perintah bermeterai, berserta rekod akuan terima.', attach: 'Akuan terima dokumen asal yang ditandatangani klien', type: CO }],
    ['Penutupan Fail', 'Hantar Surat Tutup Fail & tukar status kes kepada Closed', { guide: 'Notis rasmi penamatan tugasan kepada klien.', attach: 'Surat Tutup Fail yang dihantar', type: CO }],
    ['Penutupan Fail', 'Arkib fail', { guide: keep || 'Simpan fail sekurang-kurangnya 6 tahun (Aturan 18.01 Majlis Peguam).' }]
  ];
  const TRIAL = [
    ['Pengurusan Kes (PTCM)', 'Ikatan Pliding & Ikatan Dokumen Bersama', { guide: 'Boleh dijana daripada folder kes di tab Bundles.' }],
    ['Pengurusan Kes (PTCM)', 'Fakta Dipersetujui & Isu Untuk Dibicarakan', {}],
    ['Pengurusan Kes (PTCM)', 'Pernyataan Saksi', {}]
  ];

  const templates = [
    makeTemplate({ name: 'Litigasi Sivil - Plaintif', desc: 'Anak guam menyaman (Plaintif).', section: 'Civil', side: 'applicant', role: 'Plaintif' }, OPENING.concat([
      ['Pra-Tindakan', 'Carian SSM / Insolvensi / Tanah', { attach: 'Hasil carian SSM / Insolvensi / Tanah', type: EV }],
      ['Pra-Tindakan', 'Hantar Surat Tuntutan (LOD)', { k: 'lod', attach: 'Salinan Surat Tuntutan (LOD) yang dihantar & bukti penghantaran (AR Kad / e-mel)', type: CO }],
      ['Pra-Tindakan', 'Tempoh LOD tamat - semak respon', { d: 14, after: 'lod', guide: 'Lazimnya 7 atau 14 hari dari tarikh LOD.' }],
      ['Pemfailan', 'Failkan Writ Saman & Pernyataan Tuntutan (atau Saman Pemula & Afidavit)', { guide: 'Melalui e-Filing.', attach: 'Writ / Saman Pemula & Pernyataan Tuntutan yang dimeteraikan', type: CD }],
      ['Penyerahan', 'Serah dokumen bermeterai kepada Defendan', { k: 'serve', attach: 'Bukti penyerahan (akuan terima / AR Kad)', type: CD }],
      ['Penyerahan', 'Failkan Afidavit Penyampaian', { attach: 'Afidavit Penyampaian yang difailkan', type: CD }],
      ['Respon Defendan', 'Semak Memorandum Kehadiran Defendan', { d: 14, after: 'serve', guide: 'Jika tiada kehadiran selepas 14 hari, failkan JID.',
        out: [['Defendan hadir', ['defence', 'reply'], ['jid']], ['Defendan gagal hadir', ['jid'], ['defence', 'reply']]] }],
      ['Respon Defendan', 'Failkan Penghakiman Ingkar Kehadiran (JID)', { k: 'jid', opt: true, guide: 'Hanya jika Defendan gagal hadir.', attach: 'Penghakiman Ingkar Kehadiran (JID) yang dimeteraikan', type: CD }],
      ['Respon Defendan', 'Terima Pernyataan Pembelaan', { k: 'defence', opt: true }],
      ['Respon Defendan', 'Failkan Jawapan kepada Pembelaan', { k: 'reply', opt: true, d: 14, after: 'defence', attach: 'Jawapan kepada Pembelaan yang difailkan', type: CD }],
      ['Interlokutori', 'Permohonan interlokutori (jika ada)', { opt: true, guide: 'Cth: Penghakiman Terus (A.14), Pembatalan (A.18 k.19), Injunksi, Penzahiran Dokumen.' }]
    ], TRIAL, [
      ['Mediasi', 'Mediasi (jika diarahkan / dipersetujui)', { opt: true, guide: 'Rekod tarikh mediasi dan keputusan (Selesai / Gagal, terus ke bicara).',
        out: [['Selesai (penyelesaian dicapai)', [], ['trial', 'submit', 'judgment', 'appeal', 'enforce']], ['Gagal - teruskan ke bicara', [], []]] }],
      ['Perbicaraan', 'Perbicaraan penuh (Trial)', { k: 'trial', guide: 'Rekod tarikh bicara dan pemeriksaan saksi.' }],
      ['Perbicaraan', 'Penghujahan Bertulis & Lisan', { k: 'submit' }],
      ['Keputusan', 'Keputusan / Penghakiman', { k: 'judgment', judgment: true, guide: 'Rekod keputusan mahkamah dan muat naik draf / perintah bermeterai.', attach: 'Perintah / penghakiman bermeterai', type: CD,
        out: [['Menang', ['enforce'], ['appeal']], ['Kalah', ['appeal'], ['enforce']], ['Menang sebahagian', ['appeal', 'enforce'], []], ['Penghakiman persetujuan', ['enforce'], ['appeal']]] }],
      ['Pasca-Penghakiman', 'Failkan Notis Rayuan (jika tidak berpuas hati)', { k: 'appeal', opt: true, appeal: true, d: 14, after: 'judgment',
        guide: 'Lazimnya 14 hari (Mahkamah Rendah) atau 1 bulan (Mahkamah Tinggi) dari tarikh keputusan. Semak had masa sebenar.', attach: 'Notis Rayuan yang difailkan', type: CD }],
      ['Pasca-Penghakiman', 'Penguatkuasaan penghakiman', { k: 'enforce', opt: true, guide: 'WSS, Garnishee, Saman Penghutang Penghakiman, Kebankrapan / Penggulungan. Guna “Add stage” untuk menambah langkah Penguatkuasaan Penghakiman.' }]
    ], closing('Simpan fail sekurang-kurangnya 6 tahun (12 tahun jika penghakiman belum dikuatkuasakan) (Aturan 18.01 Majlis Peguam).'))),

    makeTemplate({ name: 'Litigasi Sivil - Defendan', desc: 'Anak guam disaman (Defendan).', section: 'Civil', side: 'respondent', role: 'Defendan' }, OPENING.concat([
      ['Respon', 'Terima Writ & Pernyataan Tuntutan, rekod tarikh serahan', { k: 'writ', attach: 'Salinan Writ & Pernyataan Tuntutan yang diterima', type: CD }],
      ['Respon', 'Failkan Memorandum Kehadiran', { k: 'moa', d: 14, after: 'writ', attach: 'Memorandum Kehadiran yang difailkan', type: CD }],
      ['Respon', 'Failkan Pernyataan Pembelaan (dan Tuntutan Balas, jika ada)', { d: 14, after: 'moa', attach: 'Pernyataan Pembelaan yang difailkan', type: CD }],
      ['Respon', 'Terima Jawapan Plaintif', { opt: true }],
      ['Interlokutori', 'Permohonan interlokutori (jika ada)', { opt: true, guide: 'Cth: Pembatalan tuntutan, jaminan kos, penzahiran dokumen.' }]
    ], TRIAL, [
      ['Mediasi', 'Mediasi (jika diarahkan / dipersetujui)', { opt: true, guide: 'Rekod tarikh mediasi dan keputusan.',
        out: [['Selesai (penyelesaian dicapai)', [], ['trial', 'submit', 'judgment', 'appeal', 'comply']], ['Gagal - teruskan ke bicara', [], []]] }],
      ['Perbicaraan', 'Perbicaraan penuh (Trial)', { k: 'trial', guide: 'Rekod tarikh bicara dan pemeriksaan saksi.' }],
      ['Perbicaraan', 'Penghujahan Bertulis & Lisan', { k: 'submit' }],
      ['Keputusan', 'Keputusan / Penghakiman', { k: 'judgment', judgment: true, guide: 'Rekod keputusan mahkamah dan muat naik perintah bermeterai.', attach: 'Perintah / penghakiman bermeterai', type: CD,
        out: [['Menang (tuntutan ditolak)', [], ['appeal', 'comply']], ['Kalah', ['appeal', 'comply'], []], ['Menang sebahagian', ['appeal', 'comply'], []], ['Penghakiman persetujuan', ['comply'], ['appeal']]] }],
      ['Pasca-Penghakiman', 'Failkan Notis Rayuan (jika tidak berpuas hati)', { k: 'appeal', opt: true, appeal: true, d: 14, after: 'judgment', guide: 'Semak had masa sebenar.', attach: 'Notis Rayuan yang difailkan', type: CD }],
      ['Pasca-Penghakiman', 'Patuhi penghakiman atau mohon penggantungan pelaksanaan', { k: 'comply', opt: true }]
    ], closing())),

    makeTemplate({ name: 'Conveyancing / Hartanah', desc: 'Jual beli hartanah, pinjaman dan pendaftaran.', section: 'Conveyancing', side: 'any', role: 'Penjual / Pembeli / Bank' }, OPENING.concat([
      ['Carian', 'Carian rasmi hak milik tanah', { attach: 'Hasil carian rasmi', type: EV }],
      ['Carian', 'Carian kebankrapan / penggulungan pihak-pihak', { attach: 'Hasil carian', type: EV }],
      ['Perjanjian', 'Sediakan draf Perjanjian Jual Beli (SPA)', {}],
      ['Perjanjian', 'Tandatangan SPA & bayaran deposit', { k: 'spa', attach: 'SPA yang ditandatangani', type: CT }],
      ['Perjanjian', 'Penyeteman SPA', { attach: 'Sijil setem', type: EV }],
      ['Kelulusan', 'Mohon kebenaran pindah milik Pihak Berkuasa Negeri', { opt: true, guide: 'Jika hak milik mempunyai sekatan kepentingan.' }],
      ['Pinjaman', 'Terima Surat Tawaran & sediakan dokumen pinjaman', { opt: true }],
      ['Pinjaman', 'Tandatangan & penyeteman dokumen pinjaman', { opt: true, attach: 'Dokumen pinjaman yang ditandatangani', type: CT }],
      ['Pindah Milik', 'Tandatangan Borang 14A & taksiran duti setem', { attach: 'Borang 14A & notis taksiran', type: EV }],
      ['Pindah Milik', 'Serah pindah milik & gadaian untuk pendaftaran', { attach: 'Resit serahan pejabat tanah', type: EV }],
      ['Penyempurnaan', 'Pelepasan baki harga belian', {}],
      ['Penyempurnaan', 'Serahan milikan kosong & kunci', {}],
      ['Penyempurnaan', 'Ekstrak hak milik berdaftar kepada pembeli / bank', { attach: 'Hak milik berdaftar', type: EV }]
    ], closing())),

    makeTemplate({ name: 'Keluarga - Sivil (Bukan Islam)', desc: 'Perceraian sivil: petisyen atau petisyen bersama.', section: 'Family', side: 'any', role: 'Pempetisyen / Responden' }, OPENING.concat([
      ['Pra-Pemfailan', 'Semak syarat petisyen & rujukan badan pendamai', { guide: 'Tempoh perkahwinan, domisil dan pengecualian rujukan.' }],
      ['Pemfailan', 'Failkan Petisyen Perceraian / Petisyen Bersama', { attach: 'Petisyen yang difailkan', type: CD }],
      ['Penyerahan', 'Serah petisyen kepada Responden', { opt: true, guide: 'Tidak perlu bagi petisyen bersama.' }],
      ['Pendengaran', 'Pendengaran petisyen & Dekri Nisi', { k: 'nisi', attach: 'Dekri Nisi bermeterai', type: CD }],
      ['Dekri Mutlak', 'Mohon Dekri Nisi dijadikan mutlak', { m: 3, after: 'nisi', guide: 'Semak tempoh sebenar yang ditetapkan mahkamah.', attach: 'Sijil Dekri Mutlak', type: CD }]
    ], closing())),

    makeTemplate({ name: 'Keluarga - Syariah', desc: 'Cerai, fasakh, taklik, hadanah, nafkah, harta sepencarian.', section: 'Family', side: 'any', role: 'Plaintif / Defendan' }, OPENING.concat([
      ['Pemfailan', 'Failkan Saman & Pernyataan Tuntutan di Mahkamah Syariah', { attach: 'Saman & Pernyataan Tuntutan yang difailkan', type: CD }],
      ['Penyerahan', 'Serah saman kepada Defendan', { attach: 'Bukti penyerahan', type: CD }],
      ['Sulh', 'Majlis Sulh', { opt: true, out: [['Selesai (perjanjian persetujuan direkod)', [], ['shtrial']], ['Gagal - teruskan ke bicara', [], []]] }],
      ['Perbicaraan', 'Sebutan & perbicaraan', { k: 'shtrial' }],
      ['Keputusan', 'Perintah mahkamah', { attach: 'Perintah bermeterai', type: CD }]
    ], closing())),

    makeTemplate({ name: 'Probet - Ada Wasiat', desc: 'Permohonan Geran Probet di Mahkamah Tinggi.', section: 'Probate', side: 'applicant', role: 'Wasi (Executor)' }, OPENING.concat([
      ['Dokumen', 'Dapatkan wasiat asal & sijil kematian', { attach: 'Wasiat asal & sijil kematian', type: EV }],
      ['Dokumen', 'Senarai aset & liabiliti si mati', {}],
      ['Pemfailan', 'Failkan Saman Pemula & Afidavit permohonan Geran Probet', { attach: 'Saman Pemula & Afidavit yang difailkan', type: CD }],
      ['Pendengaran', 'Pendengaran permohonan', {}],
      ['Geran', 'Cabutan Geran Probet', { attach: 'Geran Probet bermeterai', type: CD }],
      ['Pentadbiran', 'Kumpul aset & jelaskan hutang si mati', {}],
      ['Pentadbiran', 'Agih harta kepada benefisiari', { attach: 'Akuan terima benefisiari', type: CO }]
    ], closing())),

    makeTemplate({ name: 'Probet - Tiada Wasiat (Surat Kuasa Mentadbir)', desc: 'Surat Kuasa Mentadbir di Mahkamah Tinggi / Amanah Raya / Pusaka Kecil.', section: 'Probate', side: 'applicant', role: 'Pentadbir' }, OPENING.concat([
      ['Dokumen', 'Sijil kematian & senarai waris', { attach: 'Sijil kematian & senarai waris', type: EV }],
      ['Dokumen', 'Senarai aset & liabiliti si mati', {}],
      ['Dokumen', 'Tentukan forum permohonan', { guide: 'Mahkamah Tinggi, Pusaka Kecil atau Amanah Raya, mengikut jenis dan nilai harta.' }],
      ['Pemfailan', 'Failkan permohonan Surat Kuasa Mentadbir', { attach: 'Permohonan yang difailkan', type: CD }],
      ['Pemfailan', 'Penjamin / bon pentadbiran', { opt: true }],
      ['Pendengaran', 'Pendengaran permohonan', {}],
      ['Geran', 'Cabutan Surat Kuasa Mentadbir', { attach: 'Surat Kuasa Mentadbir bermeterai', type: CD }],
      ['Pentadbiran', 'Kumpul aset & jelaskan hutang si mati', {}],
      ['Pentadbiran', 'Agih harta mengikut undang-undang', { attach: 'Akuan terima waris', type: CO }]
    ], closing())),

    makeTemplate({ name: 'Litigasi Jenayah - Pembelaan', desc: 'Pendakwa Raya lwn Tertuduh.', section: 'Criminal', side: 'respondent', role: 'Tertuduh' }, OPENING.concat([
      ['Siasatan', 'Tangkapan / Reman / Kertas Siasatan (IP)', {}],
      ['Pertuduhan', 'Pertuduhan di mahkamah & jaminan (Bail)', { attach: 'Kertas pertuduhan', type: CD }],
      ['Pengurusan Kes', 'Pengurusan kes & serahan dokumen (Seksyen 51A KTJ)', {}],
      ['Pengurusan Kes', 'Surat Representasi (jika memohon gugur / pinda pertuduhan)', { opt: true }],
      ['Perbicaraan', 'Pengakuan bersalah ATAU perbicaraan penuh', { out: [['Mengaku bersalah', [], []], ['Bicara penuh', [], []]] }],
      ['Keputusan', 'Mitigasi & hukuman', { k: 'sentence' }],
      ['Rayuan', 'Failkan Notis Rayuan (jika ada)', { opt: true, d: 14, after: 'sentence', guide: '14 hari dari tarikh keputusan / hukuman.', attach: 'Notis Rayuan yang difailkan', type: CD }]
    ], closing())),

    makeTemplate({ name: 'Korporat & Komersial', desc: 'Rundingan, due diligence, perjanjian dan penyeteman.', section: 'Corporate', side: 'any', role: 'Pihak Berkontrak' }, OPENING.concat([
      ['Skop', 'Terima arahan & term sheet', {}],
      ['Due Diligence', 'Carian SSM & semakan korporat', { attach: 'Hasil carian SSM', type: EV }],
      ['Due Diligence', 'Laporan due diligence', { opt: true, attach: 'Laporan due diligence', type: CO }],
      ['Perjanjian', 'Sediakan draf perjanjian', {}],
      ['Perjanjian', 'Rundingan & semakan draf', {}],
      ['Perjanjian', 'Tandatangan perjanjian', { attach: 'Perjanjian yang ditandatangani', type: CT }],
      ['Perjanjian', 'Penyeteman perjanjian', { attach: 'Sijil setem', type: EV }],
      ['Penyempurnaan', 'Syarat terdahulu dipenuhi & penyempurnaan', { opt: true }]
    ], closing())),

    makeTemplate({ name: 'Penguatkuasaan Penghakiman (Peringkat Tambahan)', desc: 'Tambah kepada workflow litigasi selepas penghakiman dengan butang “Add stage”. Semak tempoh dan borang dengan Kaedah-Kaedah Mahkamah 2012.', section: 'Any', side: 'any', role: '' }, [
      ['Penilaian', 'Carian aset penghutang penghakiman', { attach: 'Hasil carian aset', type: EV }],
      ['Penilaian', 'Pilih kaedah penguatkuasaan', { out: [
        ['Writ Penyitaan & Penjualan (WSS)', ['w1', 'w2', 'w3'], ['g1', 'g2', 'g3', 'j1', 'j2', 'j3', 'b1', 'b2', 'b3']],
        ['Garnishee', ['g1', 'g2', 'g3'], ['w1', 'w2', 'w3', 'j1', 'j2', 'j3', 'b1', 'b2', 'b3']],
        ['Saman Penghutang Penghakiman (JDS)', ['j1', 'j2', 'j3'], ['w1', 'w2', 'w3', 'g1', 'g2', 'g3', 'b1', 'b2', 'b3']],
        ['Kebankrapan / Penggulungan', ['b1', 'b2', 'b3'], ['w1', 'w2', 'w3', 'g1', 'g2', 'g3', 'j1', 'j2', 'j3']]] }],
      ['WSS', 'Failkan Writ Penyitaan & Penjualan', { k: 'w1', attach: 'WSS yang dimeteraikan', type: CD }],
      ['WSS', 'Penyitaan oleh bailif', { k: 'w2' }],
      ['WSS', 'Lelongan & agihan hasil jualan', { k: 'w3' }],
      ['Garnishee', 'Failkan permohonan garnishee', { k: 'g1', attach: 'Permohonan garnishee yang difailkan', type: CD }],
      ['Garnishee', 'Serah Perintah Garnishee Nisi', { k: 'g2' }],
      ['Garnishee', 'Perintah Garnishee Mutlak', { k: 'g3', attach: 'Perintah mutlak bermeterai', type: CD }],
      ['JDS', 'Failkan Saman Penghutang Penghakiman', { k: 'j1', attach: 'JDS yang dimeteraikan', type: CD }],
      ['JDS', 'Pemeriksaan penghutang penghakiman', { k: 'j2' }],
      ['JDS', 'Perintah bayaran ansuran', { k: 'j3', attach: 'Perintah bermeterai', type: CD }],
      ['Kebankrapan / Penggulungan', 'Notis Kebankrapan / notis tuntutan berkanun', { k: 'b1', attach: 'Notis yang diserahkan', type: CD }],
      ['Kebankrapan / Penggulungan', 'Failkan petisyen pemiutang', { k: 'b2', attach: 'Petisyen yang difailkan', type: CD }],
      ['Kebankrapan / Penggulungan', 'Perintah kebankrapan / penggulungan', { k: 'b3', attach: 'Perintah bermeterai', type: CD }],
      ['Kutipan', 'Rekod kutipan & penyelesaian penuh', {}]
    ])
  ];

  const GLYPH = {
    edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
    copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
    bin: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
    up: '<path d="M12 19V5M6 11l6-6 6 6"/>',
    down: '<path d="M12 5v14M6 13l6 6 6-6"/>',
    check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
    phone: '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17.5h2"/>',
    power: '<path d="M12 4v8"/><path d="M7.500 6.800a7 7 0 1 0 9 0"/>',
    people: '<circle cx="9" cy="8" r="3.200"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16 5.200a3.200 3.200 0 0 1 0 5.600M17.500 14.500A6 6 0 0 1 21 20"/>'
  };
  const iconBtn = (attr, act, icon, label, id, off) => '<button type="button" class="icon-btn" data-' + attr + '="' + act + '" data-id="' + id + '" aria-label="' + label + '" title="' + label + '"' + (off ? ' disabled' : '') + '>' + svg(GLYPH[icon]) + '</button>';
  const options = (list, sel) => list.map(o => '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(sel) ? ' selected' : '') + '>' + esc(o[1]) + '</option>').join('');
  const nameIn = (steps, id) => { const x = steps.find(y => y.id === id); return x ? x.name : ''; };
  const fromText = (steps, st) => 'after ' + (st.from !== 'start' && nameIn(steps, st.from) ? '“' + nameIn(steps, st.from) + '”' : 'the workflow starts');
  const gatesOf = (steps, st) => { const g = []; steps.forEach(x => x.outcomes.forEach(o => { if (o.opens.includes(st.id)) g.push({ step: x, out: o }); })); return g; };
  const stepTags = st => (st.optional ? '<span class="tag soft">Optional</span>' : '') + (st.needFile ? '<span class="tag">Attachment required</span>' : '') + (formOf(st) ? '<span class="tag soft">Generates a document</span>' : '') +
    (st.judgment ? '<span class="tag">Records the judgment</span>' : '') + (st.appeal ? '<span class="tag">Appeal deadline from judgment</span>' : '');
  const names = (steps, ids) => ids.map(i => nameIn(steps, i)).filter(Boolean).map(esc).join(', ');
  const outcomeLine = (steps, o) => '<span class="s-line"><b>' + esc(o.name) + ':</b> ' +
    ([o.opens.length ? 'opens ' + names(steps, o.opens) : '', o.skips.length ? 'skips ' + names(steps, o.skips) : ''].filter(Boolean).join('. ') || 'continues as planned') + '</span>';

  const confirmDlg = $('#confirm-dialog');
  let confirmFn = null;
  function askConfirm(title, text, fn, label) {
    $('#confirm-title').textContent = title; $('#confirm-text').textContent = text;
    $('#confirm-yes').textContent = label || 'Delete';
    confirmFn = fn; confirmDlg.showModal();
  }
  $('#confirm-no').addEventListener('click', () => confirmDlg.close());
  $('#confirm-yes').addEventListener('click', () => { confirmDlg.close(); if (confirmFn) confirmFn(); confirmFn = null; });

  const tplBody = $('#tpl-body');
  let tplView = { name: 'list' };
  function renderTemplates() {
    queueTplSave();
    const t = tplView.name === 'one' ? templates.find(x => x.id === tplView.id) : null;
    if (!t) {
      tplView = { name: 'list' };
      tplBody.innerHTML =
        '<div class="card-head"><div><h2>Workflow templates</h2><p>Checklists by type of matter and the side the firm acts for, with the time allowed for each step. Editing a template does not change cases that have already started. Weekend days and public holidays are set under General.</p></div>' +
        '<button type="button" class="btn-solid" data-t="new">New template</button></div>' +
        (templates.length
          ? '<table class="tbl band"><thead><tr><th>Template</th><th class="opt">Type of matter</th><th class="opt">Client’s role</th><th>Steps</th><th>Status</th><th class="acts">Action</th></tr></thead><tbody>' +
            templates.map(k => '<tr><td class="main"><button type="button" class="link" data-t="open" data-id="' + k.id + '">' + esc(k.name) + '</button><span class="row-sub">' + esc(k.desc) + '</span></td>' +
              '<td class="tight opt">' + esc(sectionName(k.section)) + '</td><td class="opt">' + esc(k.role || 'Not set') + '<span class="row-sub">' + esc(SIDES[k.side]) + '</span></td>' +
              '<td class="tight">' + k.steps.length + '</td><td class="tight">' + (k.active ? '<span class="state"><i></i>Active</span>' : '<span class="state off"><i></i>Inactive</span>') + '</td>' +
              '<td class="acts">' + iconBtn('t', 'open', 'edit', 'Edit ' + esc(k.name), k.id) + iconBtn('t', 'copy', 'copy', 'Duplicate ' + esc(k.name), k.id) + iconBtn('t', 'del', 'bin', 'Delete ' + esc(k.name), k.id) + '</td></tr>').join('') +
            '</tbody></table>'
          : '<p class="empty">No templates yet. Create one, then add the steps a case of that kind follows.</p>');
      return;
    }
    tplBody.innerHTML =
      '<div class="card-head"><div><h2>' + esc(t.name) + '</h2><p>Changes apply to cases that start this workflow from now on.</p></div>' +
      '<button type="button" class="btn tall" data-t="back">Back to templates</button></div>' +
      '<form class="set-grid tpl-form" id="tpl-form" novalidate autocomplete="off">' +
        '<div class="f wide"><label for="t-name">Name <span class="req" aria-hidden="true">*</span></label><input id="t-name" type="text" required value="' + esc(t.name) + '"></div>' +
        '<div class="f"><label for="t-section">Suggest for type of matter</label><select id="t-section">' + options(SECTIONS.map(x => [x, sectionName(x)]), t.section) + '</select></div>' +
        '<div class="f"><label for="t-side">We act for</label><select id="t-side">' + options(Object.keys(SIDES).map(x => [x, SIDES[x]]), t.side) + '</select></div>' +
        '<div class="f wide"><label for="t-role">Client’s role</label><input id="t-role" type="text" value="' + esc(t.role || '') + '"><p class="help">A new case is offered this workflow when its type of matter and the side we act for match. “Any type of matter” makes it a stage that can be added to a running case.</p></div>' +
        '<div class="f wide"><label for="t-desc">Description</label><input id="t-desc" type="text" value="' + esc(t.desc) + '"></div>' +
        '<label class="tg wide"><span><span class="t-name">Active</span><span class="t-help">Can be chosen on cases.</span></span><input type="checkbox" class="switch" id="t-active"' + (t.active ? ' checked' : '') + '></label>' +
        '<div class="tpl-save wide"><button type="submit" class="btn-solid">Save details</button><span class="set-status" role="status"></span></div>' +
      '</form><div id="tpl-steps"></div>';
    renderSteps(t);
  }
  function renderSteps(t) {
    queueTplSave();
    const last = t.steps.length - 1;
    $('#tpl-steps').innerHTML =
      '<div class="card-head sub"><h3>Steps (' + t.steps.length + ')</h3><button type="button" class="btn-solid" data-t="add-step">Add step</button></div>' +
      (t.steps.length
        ? '<table class="tbl band"><thead><tr><th>#</th><th class="opt">Stage</th><th>Step</th><th class="opt">Time allowed</th><th class="acts">Action</th></tr></thead><tbody>' +
          t.steps.map((st, i) => {
            const gates = gatesOf(t.steps, st);
            return '<tr><td class="tight">' + (i + 1) + '</td><td class="tight opt">' + esc(st.stage || 'No stage') + '</td>' +
            '<td>' + esc(st.name) + '<span class="tags">' + stepTags(st) + '</span>' +
              (st.guide ? '<span class="s-line">' + esc(st.guide) + '</span>' : '') +
              (st.attach ? '<span class="s-line">Attach: ' + esc(st.attach) + (st.docType ? ' (' + esc(st.docType) + ')' : '') + '</span>' : '') +
              st.outcomes.map(o => outcomeLine(t.steps, o)).join('') +
              (gates.length ? '<span class="s-line">Waits until: ' + gates.map(g => esc(g.step.name) + ' → ' + esc(g.out.name)).join('; ') + '</span>' : '') + '</td>' +
            '<td class="opt">' + (st.appeal ? 'Appeal deadline<span class="row-sub">14 days from a Subordinate Court judgment, 1 month from the High Court or Court of Appeal</span>'
              : hasSla(st) ? esc(slaLen(st)) + '<span class="row-sub">' + esc(fromText(t.steps, st)) + '</span>' : '<span class="row-sub">No deadline</span>') + '</td>' +
            '<td class="acts">' + iconBtn('t', 'up', 'up', 'Move up', st.id, i === 0) + iconBtn('t', 'down', 'down', 'Move down', st.id, i === last) + iconBtn('t', 'edit-step', 'edit', 'Edit step', st.id) + iconBtn('t', 'del-step', 'bin', 'Delete step', st.id) + '</td></tr>';
          }).join('') + '</tbody></table>'
        : '<p class="empty">No steps yet. Add the first step of this workflow.</p>');
  }

  /* The step form. Outcomes are edited as a small list: a name, the steps it opens and the steps it skips. */
  const stepDlg = $('#step-dialog'), outBox = $('#st-outs');
  let stepEdit = null, outDraft = [], others = [];
  const countText = n => n ? plural(n, 'step') : 'none';
  function renderOuts() {
    const list = (o, i, kind) => '<details><summary>' + (kind === 'opens' ? 'Opens' : 'Skips') + ' <span data-count="' + kind + '">' + countText(o[kind].length) + '</span></summary><div class="out-list">' +
      (others.length ? others.map(x => '<label class="check"><input type="checkbox" data-o="' + kind + '" value="' + x.id + '"' + (o[kind].includes(x.id) ? ' checked' : '') + '><span>' + esc(x.name) + '</span></label>').join('') : '<p class="hint">Add the other steps first.</p>') +
      '</div></details>';
    outBox.innerHTML = outDraft.map((o, i) => '<div class="out-card" data-i="' + i + '"><div class="out-top">' +
      '<input type="text" class="out-name" value="' + esc(o.name) + '" placeholder="For example, Defendan hadir" aria-label="Outcome ' + (i + 1) + '">' +
      '<button type="button" class="icon-btn" data-o="del" aria-label="Remove this outcome" title="Remove this outcome">' + svg(GLYPH.bin) + '</button></div>' +
      list(o, i, 'opens') + list(o, i, 'skips') + '</div>').join('');
  }
  outBox.addEventListener('input', e => {
    const card = e.target.closest('.out-card'); if (!card) return;
    const o = outDraft[+card.dataset.i], k = e.target.dataset.o;
    if (e.target.classList.contains('out-name')) { o.name = e.target.value; return; }
    if (k !== 'opens' && k !== 'skips') return;
    const id = +e.target.value;
    o[k] = e.target.checked ? o[k].concat(id) : o[k].filter(x => x !== id);
    $('[data-count="' + k + '"]', e.target.closest('details')).textContent = countText(o[k].length);
  });
  outBox.addEventListener('click', e => {
    const b = e.target.closest('[data-o="del"]'); if (!b) return;
    outDraft.splice(+b.closest('.out-card').dataset.i, 1); renderOuts();
  });
  $('#st-add-out').addEventListener('click', () => { outDraft.push({ name: '', opens: [], skips: [] }); renderOuts(); const n = $$('.out-name', outBox); n[n.length - 1].focus(); });

  function openStep(t, st) {
    stepEdit = st || null;
    others = t.steps.filter(x => x !== st);
    outDraft = st ? st.outcomes.map(o => ({ name: o.name, opens: o.opens.slice(), skips: o.skips.slice() })) : [];
    $('#step-title').textContent = st ? 'Edit step' : 'Add a step';
    $('#step-save').textContent = st ? 'Save step' : 'Add step';
    $('#st-stages').innerHTML = Array.from(new Set(t.steps.map(x => x.stage).filter(Boolean))).map(x => '<option value="' + esc(x) + '">').join('');
    $('#st-from').innerHTML = options([['start', 'The day the workflow starts']].concat(others.map(x => [x.id, 'After: ' + x.name])), st ? st.from : 'start');
    $('#st-doctype').innerHTML = options([['', 'Not set']].concat(DOC_TYPES.map(x => [x, x])), st ? st.docType : '');
    $('#st-stage').value = st ? st.stage : (t.steps.length ? t.steps[t.steps.length - 1].stage : '');
    $('#st-name').value = st ? st.name : '';
    $('#st-guide').value = st ? st.guide : '';
    $('#st-months').value = st && st.months ? st.months : '';
    $('#st-days').value = st && st.days ? st.days : '';
    $('#st-workdays').checked = !!(st && st.workdays);
    $('#st-optional').checked = !!(st && st.optional);
    $('#st-needfile').checked = !!(st && st.needFile);
    $('#st-attach').value = st ? st.attach : '';
    $('#st-form').value = st ? formOf(st) : '';
    $('#st-judgment').checked = !!(st && st.judgment);
    $('#st-appeal').checked = !!(st && st.appeal);
    $('#st-name-err').hidden = true;
    renderOuts();
    stepDlg.showModal(); stepDlg.scrollTop = 0; $('#st-name').focus();
  }
  $('#step-cancel').addEventListener('click', () => stepDlg.close());
  $('#step-form').addEventListener('submit', e => {
    e.preventDefault();
    const t = templates.find(x => x.id === tplView.id); if (!t) return;
    const name = $('#st-name').value.trim();
    if (!name) { $('#st-name-err').hidden = false; $('#st-name').focus(); return; }
    const from = $('#st-from').value, num = id => Math.max(0, parseInt($(id).value, 10) || 0);
    const data = {
      stage: $('#st-stage').value.trim(), name: name, guide: $('#st-guide').value.trim(),
      months: num('#st-months'), days: num('#st-days'), workdays: $('#st-workdays').checked, from: from === 'start' ? 'start' : +from,
      optional: $('#st-optional').checked, needFile: $('#st-needfile').checked || !!$('#st-attach').value.trim(), attach: $('#st-attach').value.trim(), docType: $('#st-doctype').value,
      judgment: $('#st-judgment').checked, appeal: $('#st-appeal').checked, form: $('#st-form').value.replace(/\r\n?/g, '\n').trim(),
      outcomes: outDraft.filter(o => o.name.trim()).map(o => ({ name: o.name.trim(), opens: o.opens.slice(), skips: o.skips.filter(i => !o.opens.includes(i)) }))
    };
    if (stepEdit) Object.assign(stepEdit, data); else t.steps.push(newStep(data));
    logEvent('Settings', stepEdit ? 'Changed a workflow step' : 'Added a workflow step', t.name + ': ' + name);
    stepDlg.close(); renderSteps(t);
  });

  tplBody.addEventListener('click', e => {
    const b = e.target.closest('[data-t]'); if (!b) return;
    const a = b.dataset.t, id = +b.dataset.id;
    const t = templates.find(x => x.id === (tplView.name === 'one' ? tplView.id : id));
    if (a === 'back') { tplView = { name: 'list' }; renderTemplates(); }
    if (a === 'new') {
      const n = { id: ++seq, name: 'New template', desc: '', section: SECTIONS[0], side: 'applicant', role: '', active: false, steps: [] };
      templates.push(n); tplView = { name: 'one', id: n.id }; renderTemplates(); $('#t-name').select();
    }
    if (a === 'open') { tplView = { name: 'one', id: id }; renderTemplates(); window.scrollTo(0, 0); }
    if (a === 'copy') {
      const src = templates.find(x => x.id === id);
      templates.splice(templates.indexOf(src) + 1, 0, Object.assign({}, src, { id: ++seq, name: src.name + ' (copy)', steps: cloneSteps(src.steps) }));
      logEvent('Settings', 'Duplicated a workflow template', src.name); renderTemplates();
    }
    if (a === 'del') {
      const d = templates.find(x => x.id === id);
      askConfirm('Delete “' + d.name + '”?', 'Cases that already follow this workflow keep their steps. This cannot be undone.', () => {
        templates.splice(templates.indexOf(d), 1); logEvent('Settings', 'Deleted a workflow template', d.name); renderTemplates();
      });
    }
    if (!t || tplView.name !== 'one') return;
    const st = t.steps.find(x => x.id === id), i = t.steps.indexOf(st);
    if (a === 'add-step') openStep(t, null);
    if (a === 'edit-step') openStep(t, st);
    if (a === 'up' && i > 0) { t.steps.splice(i - 1, 0, t.steps.splice(i, 1)[0]); renderSteps(t); }
    if (a === 'down' && i > -1 && i < t.steps.length - 1) { t.steps.splice(i + 1, 0, t.steps.splice(i, 1)[0]); renderSteps(t); }
    if (a === 'del-step') askConfirm('Delete the step “' + st.name + '”?', 'Other steps stop pointing to it: their time is counted from the start of the workflow, and outcomes no longer open or skip it.', () => {
      t.steps.splice(t.steps.indexOf(st), 1);
      t.steps.forEach(x => {
        if (x.from === st.id) x.from = 'start';
        x.outcomes.forEach(o => { o.opens = o.opens.filter(k => k !== st.id); o.skips = o.skips.filter(k => k !== st.id); });
      });
      logEvent('Settings', 'Deleted a workflow step', t.name + ': ' + st.name); renderSteps(t);
    });
  });
  tplBody.addEventListener('submit', e => {
    e.preventDefault();
    const t = templates.find(x => x.id === tplView.id), name = $('#t-name'), status = $('.set-status', tplBody);
    setError(name, name.value.trim() ? '' : 'Enter a name for the template.');
    if (!name.value.trim()) { status.textContent = 'Not saved. Fix the marked field first.'; name.focus(); return; }
    Object.assign(t, { name: name.value.trim(), section: $('#t-section').value, side: $('#t-side').value, role: $('#t-role').value.trim(), desc: $('#t-desc').value.trim(), active: $('#t-active').checked });
    logEvent('Settings', 'Changed a workflow template', t.name);
    queueTplSave();
    $('.card-head h2', tplBody).textContent = t.name;
    status.textContent = 'Saved';
  });

  /* Working days (Settings, General): held until Save changes, like the rest of that form. */
  let holDraft = [];
  function renderHolidays() {
    $('#s-hol-list').innerHTML = holDraft.length
      ? holDraft.map(d => '<span class="attached">' + fmtDate(new Date(d + 'T00:00')) + '<button type="button" data-hol="' + d + '" aria-label="Remove ' + d + '">×</button></span>').join('')
      : '<span class="help">No public holidays added yet.</span>';
  }
  $('#s-hol-add').addEventListener('click', () => {
    const v = $('#s-hol-date').value; if (!v) { $('#s-hol-date').focus(); return; }
    if (!holDraft.includes(v)) holDraft = holDraft.concat(v).sort();
    $('#s-hol-date').value = ''; renderHolidays();
    $('#s-hol-date').dispatchEvent(new Event('change', { bubbles: true }));
  });
  $('#s-hol-list').addEventListener('click', e => {
    const b = e.target.closest('[data-hol]'); if (!b) return;
    holDraft = holDraft.filter(d => d !== b.dataset.hol); renderHolidays();
    $('#s-hol-date').dispatchEvent(new Event('change', { bubbles: true }));
  });
  function applyWorkdays() {
    config.weekend = $('#s-weekend').value === 'fri' ? [5, 6] : [6, 0];
    config.holidays = holDraft.slice();
    saveSetting('workdays', { weekend: $('#s-weekend').value, holidays: config.holidays });
  }
  renderHolidays();

  /* ---------- Cases: the register, the workflow each case follows, and its bundles ---------- */
  /* A case takes a copy of its template's steps, so later edits to the template leave it alone. */
  const liveSteps = (t, when) => cloneSteps(t.steps).map(st => Object.assign(st, { t0: when, done: null, skipped: false, skipBy: 0, outcome: '', level: '', file: '' }));
  function startFlow(c, t, when) {
    const at = when || new Date();
    c.flow = { tpl: t.name, role: t.role, side: t.side, started: at, judgment: null, added: [], steps: liveSteps(t, at) };
  }
  /* A step that an outcome opens waits until that outcome is chosen. */
  function waiting(f, st) {
    if (st.done || st.skipped) return false;
    const g = gatesOf(f.steps, st);
    return g.length > 0 && !g.some(x => x.step.done && x.step.outcome === x.out.name);
  }
  const isOpen = (f, st) => !st.done && !st.skipped && !waiting(f, st);
  function dueOf(f, st) {
    if (st.appeal && f.judgment) return { date: addSla(f.judgment.date, f.judgment.level === 'sub' ? { days: 14 } : { months: 1 }), appeal: true };
    if (!hasSla(st)) return null;
    const src = st.from === 'start' ? null : f.steps.find(x => x.id === st.from);
    if (!src) return { date: addSla(st.t0, st) };
    return src.done ? { date: addSla(src.done, st) } : { wait: src.name };
  }
  const overdue = (f, st) => { const d = dueOf(f, st); return !!(d && d.date && isOpen(f, st) && daysAgo(d.date) > 0); };
  const nextStep = f => f.steps.find(st => isOpen(f, st)) || null;
  const progress = f => { const live = f.steps.filter(st => !st.skipped && !waiting(f, st)); return { done: live.filter(st => st.done).length, total: live.length }; };
  function dueText(f, st) {
    const d = dueOf(f, st);
    return !d ? 'No deadline' : d.wait ? slaLen(st) + ' after “' + d.wait + '”' : 'Due ' + fmtDate(d.date);
  }
  const meter = pr => '<div class="meter" role="img" aria-label="' + pr.done + ' of ' + pr.total + ' steps done"><i style="width:' + (pr.total ? Math.round(pr.done / pr.total * 100) : 0) + '%"></i></div>';

  /* Bundles of documents: built from the case folder, checked by a lawyer, then generated. */
  const BUNDLES = { idb: 'Ikatan Dokumen Bersama', pliding: 'Ikatan Pliding', own: 'Ikatan Dokumen', autoriti: 'Ikatan Autoriti' };
  let bundleSeq = 0, rowSeq = 0;
  const tidyName = n => n.replace(/\.[a-z0-9]+$/i, '').replace(/[_-]+/g, ' ').trim();
  const bundleTitle = b => BUNDLES[b.type] + (b.vol.trim() ? ' (' + b.vol.trim() + ')' : '');
  function newBundle(c) {
    const resp = c.flow && c.flow.side === 'respondent';
    return { id: ++bundleSeq, type: 'idb', vol: 'Jilid 1', court: c.authority || '', number: c.number || '', p1: resp ? '' : c.client, p2: resp ? c.client : '', start: 1, rows: [], generated: null };
  }
  /* A row starts with what is known about its file: a description from the name, the date it was added, and the page count
     where the PDF states it. A lawyer corrects and ticks each row. */
  function addRows(b, files) {
    b.rows = b.rows.concat(files.map(f => ({ id: ++rowSeq, fileId: f.id, file: f.name, desc: tidyName(f.name), date: iso(f.added), part: '', pages: f.pages || 1, checked: false })));
    b.generated = null; groupParts(b);
  }
  const partRank = r => r.part ? 'ABC'.indexOf(r.part) : 3;
  function groupParts(b) { if (b.type === 'idb') b.rows.sort((x, y) => partRank(x) - partRank(y)); }
  function pageRanges(b) {
    let p = Math.max(1, parseInt(b.start, 10) || 1);
    return b.rows.map(r => { const n = Math.max(1, parseInt(r.pages, 10) || 1), a = p; p += n; return [a, p - 1]; });
  }

  /* ---------- Cases on the server ----------
     The server keeps each case with its workflow and bundles, as this screen builds them. A change is saved a moment after it is made. */
  function reviveCase(k) {
    const c = { id: k.id, name: k.name, client: k.client || '', authority: k.authority || '', number: k.number || '', updated: new Date(k.updated),
      files: (k.files || []).map(caseFile), flow: k.flow || null, bundles: k.bundles || [], notes: k.notes || [], owner: k.owner || null, people: k.people || [] };
    const f = c.flow;
    if (f) {
      f.started = new Date(f.started); f.added = f.added || []; f.steps = f.steps || [];
      if (f.judgment) f.judgment.date = new Date(f.judgment.date);
      f.steps.forEach(st => { st.t0 = new Date(st.t0); st.done = st.done ? new Date(st.done) : null; st.outcomes = st.outcomes || []; stepSeq = Math.max(stepSeq, st.id); });
    }
    c.bundles.forEach(b => {
      b.generated = b.generated ? new Date(b.generated) : null; b.rows = b.rows || [];
      bundleSeq = Math.max(bundleSeq, b.id);
      b.rows.forEach(r => { rowSeq = Math.max(rowSeq, r.id); });
    });
    c.saved = snapshot(c);
    return c;
  }
  async function saveSetting(key, value) {
    try { await sendJson('PUT', '/settings/firm/' + key, { value: JSON.stringify(value) }); return true; }
    catch (err) { toast('The ' + (key === 'templates' ? 'workflow templates' : 'working days') + ' could not be saved. Check the connection, then save again.'); return false; }
  }
  /* Templates are saved as one list, a moment after any change to them. */
  function queueTplSave() {
    if (casesState !== 'ready') return;
    clearTimeout(tplTimer);
    tplTimer = setTimeout(async () => {
      const now = JSON.stringify(templates);
      if (now !== tplSaved && await saveSetting('templates', templates)) tplSaved = now;
    }, 600);
  }
  /* Saves a change to the templates that is still waiting, without the wait. */
  async function saveTplNow() {
    clearTimeout(tplTimer);
    const now = JSON.stringify(templates);
    if (casesState === 'ready' && now !== tplSaved && await saveSetting('templates', templates)) tplSaved = now;
  }
  let saveWarned = false;
  function queueSave(c) {
    if (!c || !c.id || !cases.includes(c) || snapshot(c) === c.saved) return;
    clearTimeout(c.timer);
    c.timer = setTimeout(() => saveCase(c), 500);
  }
  async function saveCase(c) {
    clearTimeout(c.timer); c.timer = 0;
    if (!cases.includes(c)) return;
    if (c.saving) { c.again = true; return; }
    const body = casePayload(c), now = JSON.stringify(body);
    if (now === c.saved) return;
    c.saving = true;
    try {
      await sendJson('PUT', '/cases/' + c.id, body);
      c.saved = now;
      if (saveWarned) { saveWarned = false; toast(''); }
    } catch (err) {
      saveWarned = true;
      toast('Your last change to “' + c.name + '” is not saved yet. Check the connection. It will be tried again.', true);
      c.timer = setTimeout(() => saveCase(c), 6000);
    }
    c.saving = false;
    if (c.again) { c.again = false; queueSave(c); }
  }
  /* Leaving the page: send what is still waiting. */
  document.addEventListener('visibilitychange', () => { if (document.hidden) cases.forEach(c => { if (c.timer) saveCase(c); }); });

  async function loadCases() {
    try {
      const d = await getJson('/cases'), s = d.settings || {};
      if (Array.isArray(s.templates)) {
        templates.splice(0, templates.length, ...s.templates);
        templates.forEach(t => { seq = Math.max(seq, t.id); t.steps = t.steps || []; t.steps.forEach(st => { st.outcomes = st.outcomes || []; stepSeq = Math.max(stepSeq, st.id); }); });
      }
      tplSaved = JSON.stringify(templates);
      /* Until the templates are changed for the first time, the server has none: this screen works from the ones it was
         built with. They are saved once, so that the assistant can read and change them. */
      if (!Array.isArray(s.templates) && me.manage) saveSetting('templates', templates);
      if (s.workdays) {
        $('#s-weekend').value = s.workdays.weekend === 'fri' ? 'fri' : 'sat';
        holDraft = (s.workdays.holidays || []).slice(); renderHolidays();
        config.weekend = s.workdays.weekend === 'fri' ? [5, 6] : [6, 0];
        config.holidays = holDraft.slice();
      }
      cases.splice(0, cases.length, ...d.cases.map(reviveCase));
      casesState = 'ready';
    } catch (err) {
      casesState = 'failed';
    }
    if (!views['case'].hidden) renderCases();
    if (!views.kb.hidden) renderKb();
    if (!views.home.hidden) renderHomeSide();
    if (!views.settings.hidden && !tplBody.hidden) renderTemplates();
  }

  const caseBody = $('#case-body'), flowFile = $('#flow-file');
  let caseView = { name: 'list' };
  let choosing = 0;       /* id of the step waiting for its outcome */
  let fileFor = 0;        /* id of the step waiting for its document */
  function openCase(id) { caseView = { name: 'case', id: id, tab: 'flow', bundle: 0 }; choosing = 0; show('case'); renderCases(); window.scrollTo(0, 0); }
  const curCase = () => caseView.name === 'case' ? cases.find(x => x.id === caseView.id) : null;
  const curBundle = () => { const c = curCase(); return c && caseView.tab === 'bundles' ? (c.bundles || []).find(x => x.id === caseView.bundle) || null : null; };

  /* Deleting a case takes its workflow, its bundles and its case folder with it, so it is confirmed first. */
  function deleteCase(c) {
    if (!c) return;
    const parts = [];
    if (c.flow) parts.push('its workflow');
    if ((c.bundles || []).length) parts.push(plural(c.bundles.length, 'bundle'));
    if (c.files.length) parts.push('the ' + plural(c.files.length, 'file') + ' in its case folder');
    const also = parts.length > 1 ? parts.slice(0, -1).join(', ') + ' and ' + parts[parts.length - 1] : parts[0];
    askConfirm('Delete “' + c.name + '”?', (also ? 'This also deletes ' + also + '. ' : '') + 'This cannot be undone.', async () => {
      try { await sendJson('DELETE', '/cases/' + c.id, {}); }
      catch (err) { toast('“' + c.name + '” could not be deleted. Check the connection, then try again.'); return; }
      clearTimeout(c.timer);
      if (cases.includes(c)) cases.splice(cases.indexOf(c), 1);
      if (kbView.name === 'case' && kbView.id === c.id) kbView = { name: 'list' };
      attachments = attachments.filter(a => !(a.type === 'folder' && a.caseId === c.id)); renderAttached(); sync();
      logEvent('Case', 'Deleted a case', c.name);
      if (caseView.name === 'case' && caseView.id === c.id) caseView = { name: 'list' };
      renderCases();
      if (!views.kb.hidden) renderKb();
    });
  }

  function renderCases() {
    const c = curCase();
    queueSave(c);
    if (!c) {
      caseView = { name: 'list' };
      caseBody.innerHTML =
        '<h1 class="view-title">Cases</h1><div class="card"><div class="card-pad">' +
        '<div class="card-head"><div><h2>All cases</h2><p>Every case follows a workflow, so anyone in the firm can see what is done, what comes next and when it is due.</p></div>' +
        '<button type="button" class="btn-solid" data-c="register"' + (casesState === 'ready' ? '' : ' disabled') + '>Register a case</button></div>' +
        (notReady() || (cases.length
          ? '<table class="tbl band"><thead><tr><th>Case</th><th class="opt2">Case number</th><th class="opt">Workflow</th><th>Progress</th><th>Next step</th><th class="opt2">Last updated</th><th class="acts">Action</th></tr></thead><tbody>' +
            cases.map(k => {
              const f = k.flow, pr = f ? progress(f) : null, nx = f ? nextStep(f) : null;
              return '<tr><td class="main"><button type="button" class="link" data-c="open" data-id="' + k.id + '">' + esc(k.name) + '</button><span class="row-sub">' + esc(k.client || 'Client not set') + '</span></td>' +
                '<td class="tight opt2">' + esc(k.number || 'Not set') + '</td>' +
                '<td class="opt">' + (f ? esc(f.tpl) + '<span class="row-sub">' + esc(f.role || '') + '</span>' : '<span class="row-sub">No workflow</span>') + '</td>' +
                '<td>' + (f ? '<span class="cell-meter">' + pr.done + ' of ' + pr.total + ' steps' + meter(pr) + '</span>' : '<span class="row-sub">Not started</span>') + '</td>' +
                '<td>' + (nx ? esc(nx.name) + (overdue(f, nx) ? '<span class="tags"><span class="tag solid">Overdue</span></span>' : '') + '<span class="row-sub">' + esc(dueText(f, nx)) + '</span>' : f ? 'All steps done' : '<span class="row-sub">Choose a workflow</span>') + '</td>' +
                '<td class="tight opt2">' + relDay(k.updated) + '</td>' +
                '<td class="acts">' + iconBtn('c', 'open', 'edit', 'Open ' + esc(k.name), k.id) + iconBtn('c', 'del', 'bin', 'Delete ' + esc(k.name), k.id) + '</td></tr>';
            }).join('') + '</tbody></table>'
          : '<p class="empty">No cases yet. Register the first case to start its workflow.</p>')) +
        '</div></div>';
      return;
    }
    const f = c.flow, tab = caseView.tab || 'flow', bundles = c.bundles || [];
    const j = f && f.judgment;
    let html =
      '<nav class="crumbs" aria-label="Breadcrumb"><button type="button" class="link" data-c="back">Cases</button><span aria-hidden="true">/</span><span>' + esc(c.name) + '</span></nav>' +
      '<div class="card"><div class="card-pad"><div class="card-head case-top"><div><h1 class="view-title">' + esc(c.name) + '</h1>' +
      '<dl class="facts">' +
        '<div><dt>Client</dt><dd>' + esc(c.client || 'Not set') + '</dd></div>' +
        '<div><dt>Case number</dt><dd>' + esc(c.number || 'Not set') + '</dd></div>' +
        '<div><dt>Court or authority</dt><dd>' + esc(c.authority || 'Not set') + '</dd></div>' +
        '<div><dt>Workflow</dt><dd>' + esc(f ? [f.tpl].concat(f.added).join(' + ') : 'Not set') + '</dd></div>' +
        (f && f.role ? '<div><dt>Client’s role</dt><dd>' + esc(f.role) + '</dd></div>' : '') +
        (f ? '<div><dt>Started</dt><dd>' + fmtDate(f.started) + '</dd></div>' : '') +
        (j ? '<div><dt>Judgment</dt><dd>' + esc([j.result, LEVELS[j.level], fmtDate(j.date)].filter(Boolean).join(', ')) + '</dd></div>' : '') +
      '</dl></div>' +
      '<div class="kb-actions"><button type="button" class="btn tall" data-c="folder">Open case folder (' + plural(c.files.length, 'file') + ')</button>' +
      '<button type="button" class="btn tall" data-c="chat"' + (c.files.some(x => x.id) ? '' : ' disabled') + '>Start a chat with this case</button>' +
      (mayPickPeople(c) ? '<button type="button" class="btn tall" data-c="people">People on this case (' + (c.people || []).length + ')</button>' : '') +
      '<button type="button" class="btn tall" data-c="del" data-id="' + c.id + '">Delete case</button></div></div>' +
      '<div class="tabs case-tabs" role="tablist" aria-label="Parts of this case">' +
        '<button type="button" role="tab" data-c="tab" data-id="flow" aria-selected="' + (tab === 'flow') + '">Workflow</button>' +
        '<button type="button" role="tab" data-c="tab" data-id="bundles" aria-selected="' + (tab === 'bundles') + '">Bundles (' + bundles.length + ')</button>' +
        '<button type="button" role="tab" data-c="tab" data-id="notes" aria-selected="' + (tab === 'notes') + '">Notes (' + (c.notes || []).length + ')</button></div>';
    html += tab === 'bundles' ? bundlesHtml(c) : tab === 'notes' ? notesHtml(c) : flowHtml(c);
    caseBody.innerHTML = html + '</div></div>';
    const b = curBundle(); if (b) refreshBundle(c, b);
  }

  function flowHtml(c) {
    const f = c.flow, live = templates.filter(t => t.active);
    if (!f) return '<p class="empty">This case has no workflow yet. Choose a template and its steps appear here.</p>' +
      (live.length ? '<div class="flow-start"><select id="flow-pick" aria-label="Workflow template">' + options(live.filter(t => t.section !== 'Any').map(t => [t.id, t.name])) + '</select><button type="button" class="btn-solid" data-c="start">Start workflow</button></div>'
                   : '<p class="empty">There are no active templates. Add one under Settings, Templates.</p>');
    const pr = progress(f), nx = nextStep(f);
    let html = '<div class="flow-sum"><div><b>' + pr.done + ' of ' + pr.total + ' steps done</b><span>' +
      (nx ? 'Next: ' + esc(nx.name) + '. ' + esc(dueText(f, nx)) + '.' : 'Every step is done.') + '</span></div>' + meter(pr) + '</div>';
    html += '<div class="flow-add ai"><div><b>Let the assistant put this workflow in order</b><span>It reads the case folder, adds the steps this matter needs, links each document to its step and marks what the documents show is done. Its changes are listed in the chat, where you can undo them.</span></div>' +
      '<button type="button" class="btn tall" data-c="ai-flow"' + (c.files.some(x => x.id) ? '' : ' disabled') + '>Ask the assistant</button></div>';
    /* Stages, in the order their steps appear. */
    const groups = [];
    f.steps.forEach((st, i) => {
      const g = groups[groups.length - 1];
      if (g && g.name === st.stage) g.items.push([st, i]); else groups.push({ name: st.stage, items: [[st, i]] });
    });
    const left = g => g.items.filter(x => !x[0].done && !x[0].skipped).length;
    const nowGroup = groups.find(g => g.items.some(x => x[0] === nx));
    html += '<ol class="stages" aria-label="Stages of this case">' + groups.map((g, gi) =>
      '<li><button type="button" class="stage-pill' + (!left(g) ? ' done' : g === nowGroup ? ' now' : '') + '" data-c="stage" data-id="' + gi + '">' +
        esc(g.name || 'No stage') + '<span class="n">' + (g.items.length - left(g)) + '/' + g.items.length + '</span></button></li>').join('') + '</ol>';
    html += groups.map((g, gi) => '<section class="flow-stage" id="stage-' + gi + '"><h3>' + esc(g.name || 'No stage') +
      '<span>' + (g === nowGroup ? 'In progress' : left(g) ? 'To do' : 'Done') + '</span></h3>' +
      g.items.map(x => stepRow(f, x[0], x[1], x[0] === nx)).join('') + '</section>').join('');
    const extra = live.filter(t => t.section === 'Any').concat(live.filter(t => t.section !== 'Any'));
    return html + (extra.length ? '<div class="flow-add"><div><b>Add a stage</b><span>Adds the steps of another template to the end of this case, for example enforcement after judgment.</span></div>' +
      '<div class="flow-start"><select id="stage-pick" aria-label="Template to add">' + options(extra.map(t => [t.id, t.name])) + '</select><button type="button" class="btn tall" data-c="add-stage">Add stage</button></div></div>' : '');
  }
  function stepRow(f, st, i, now) {
    const wait = waiting(f, st), by = st.skipBy ? f.steps.find(x => x.id === st.skipBy) : null;
    const tags = stepTags(st) + (overdue(f, st) ? '<span class="tag solid">Overdue</span>' : '');
    const d = dueOf(f, st);
    const info = st.done ? '<b>Done ' + fmtDate(st.done) + '</b>' + (st.outcome ? 'Outcome: ' + esc(st.outcome) : '')
      : st.skipped ? '<b>Not needed</b>' + (by ? 'Outcome of “' + esc(by.name) + '”: ' + esc(by.outcome) : '')
      : wait ? '<b>Waiting</b>Opens when ' + gatesOf(f.steps, st).map(g => '“' + esc(g.step.name) + '” ends as ' + esc(g.out.name)).join(', or ')
      : '<b>' + esc(dueText(f, st)) + '</b>' + (d && d.appeal ? 'Appeal deadline from the judgment' : '');
    const acts = st.done || (st.skipped && !by) ? '<button type="button" class="btn" data-c="undo" data-id="' + st.id + '">Undo</button>'
      : st.skipped || wait ? ''
      : (formOf(st) ? '<button type="button" class="btn" data-c="make" data-id="' + st.id + '">Generate document</button>' : '') +
        '<button type="button" class="btn" data-c="done" data-id="' + st.id + '">' + (st.needFile && !st.file ? 'Attach and mark done' : 'Mark done') + '</button>' +
        (st.optional ? '<button type="button" class="btn" data-c="skip" data-id="' + st.id + '">Not needed</button>' : '');
    return '<div class="step' + (st.done ? ' done' : st.skipped ? ' skip' : wait ? ' wait' : now ? ' now' : '') + '">' +
      '<span class="node"' + (st.done ? ' aria-label="Done"' : '') + '>' + (st.done ? svg(GLYPH.check) : i + 1) + '</span>' +
      '<div><span class="s-name">' + esc(st.name) + '</span>' + (tags ? '<span class="tags">' + tags + '</span>' : '') +
        (st.guide ? '<p class="s-guide">' + esc(st.guide) + '</p>' : '') +
        (st.file ? '<p class="s-guide">Attached: ' + esc(st.file) + '</p>' : st.attach ? '<p class="s-guide">Attach: ' + esc(st.attach) + (st.docType ? ' (' + esc(st.docType) + ')' : '') + '</p>' : '') + '</div>' +
      '<div class="s-due">' + info + '</div><div class="s-act">' + acts + '</div>' +
      (choosing === st.id ? '<div class="outcomes" role="group" aria-label="Outcome of this step">' +
        (st.judgment ? '<label for="lvl-pick">Court that gave the judgment</label><select id="lvl-pick">' + options([['', 'Choose the court level']].concat(Object.keys(LEVELS).map(k => [k, LEVELS[k]])), st.level) + '</select>' : '') +
        (st.outcomes.length ? '<span>What was the outcome?</span>' + st.outcomes.map((o, n) => '<button type="button" class="btn" data-c="outcome" data-id="' + st.id + '" data-n="' + n + '">' + esc(o.name) + '</button>').join('')
                            : '<button type="button" class="btn" data-c="outcome" data-id="' + st.id + '" data-n="-1">Save and mark done</button>') +
        '<button type="button" class="link" data-c="cancel">Cancel</button></div>' : '') +
      '</div>';
  }
  /* Marking a step done: its document first, then its outcome and court level, where the step asks for them. */
  function finish(c, st) {
    const f = c.flow;
    if (st.needFile && !st.file) { fileFor = st.id; flowFile.click(); return; }
    if ((st.outcomes.length && !st.outcome) || (st.judgment && !st.level)) { choosing = st.id; renderCases(); return; }
    st.done = new Date(); c.updated = new Date(); choosing = 0;
    const o = st.outcomes.find(x => x.name === st.outcome);
    if (o) o.skips.forEach(id => { const x = f.steps.find(y => y.id === id); if (x && !x.done && !x.skipped) { x.skipped = true; x.skipBy = st.id; } });
    if (st.judgment) f.judgment = { by: st.id, date: st.done, level: st.level, result: st.outcome };
    logEvent('Case', 'Completed a step', c.name + ': ' + st.name + (st.outcome ? ' (' + st.outcome + ')' : ''));
    renderCases();
  }
  function undo(c, st) {
    const f = c.flow;
    if (st.done) {
      f.steps.forEach(x => { if (x.skipBy === st.id) { x.skipped = false; x.skipBy = 0; } });
      if (f.judgment && f.judgment.by === st.id) f.judgment = null;
    }
    st.done = null; st.skipped = false; st.skipBy = 0; st.outcome = ''; st.level = '';
    c.updated = new Date(); renderCases();
  }
  flowFile.addEventListener('change', async () => {
    const c = curCase(), file = flowFile.files[0];
    flowFile.value = '';
    const st = c && c.flow ? c.flow.steps.find(x => x.id === fileFor) : null;
    if (!st || !file) return;
    toast('Uploading “' + file.name + '” to the case folder…', true);
    const kept = await uploadToCase(c, [file]);
    if (!kept.length) { toast(kbNotes[0] || '“' + file.name + '” was not added.'); kbNotes = []; return; }
    toast('');
    st.file = kept[0].name;
    if (curCase() === c) finish(c, st); else queueSave(c);
  });

  /* ----- Bundles ----- */
  function bundlesHtml(c) {
    const bundles = c.bundles || [], b = curBundle();
    if (!b) return '<div class="card-head sub"><div><h3>Bundles of documents</h3><p>Pick documents from the case folder and put them in order. Each row gets a description, a date and its pages; you check them, and the cover and index are made with continuous page numbers.</p></div>' +
      '<button type="button" class="btn-solid" data-c="b-new">New bundle</button></div>' +
      (bundles.length
        ? '<table class="tbl band"><thead><tr><th>Bundle</th><th>Documents</th><th class="opt">Pages</th><th>Status</th><th class="acts">Action</th></tr></thead><tbody>' +
          bundles.map(k => { const r = pageRanges(k).filter(Boolean), pages = r.length ? r[r.length - 1][1] - r[0][0] + 1 : 0;
            return '<tr><td class="main"><button type="button" class="link" data-c="b-open" data-id="' + k.id + '">' + esc(bundleTitle(k)) + '</button></td>' +
              '<td class="tight">' + k.rows.length + '</td><td class="tight opt">' + pages + '</td>' +
              '<td class="tight">' + (k.generated ? '<span class="state"><i></i>Final, ' + relDay(k.generated).toLowerCase() + '</span>' : '<span class="state off"><i></i>Draft</span>') + '</td>' +
              '<td class="acts">' + iconBtn('c', 'b-open', 'edit', 'Open ' + esc(bundleTitle(k)), k.id) + iconBtn('c', 'b-del', 'bin', 'Delete ' + esc(bundleTitle(k)), k.id) + '</td></tr>'; }).join('') +
          '</tbody></table>'
        : '<p class="empty">No bundles yet. Start one and choose its documents from the case folder.</p>');
    const idb = b.type === 'idb', last = b.rows.length - 1;
    const fld = (key, label, val, help) => '<div class="f"><label for="b-' + key + '">' + label + '</label><input type="text" id="b-' + key + '" data-b="' + key + '" value="' + esc(val) + '">' + (help ? '<p class="help">' + help + '</p>' : '') + '</div>';
    return '<div class="card-head sub"><div><h3 id="b-title">' + esc(bundleTitle(b)) + '</h3><p>Nothing is filed from here. Check every row, then mark the bundle as final.</p></div>' +
      '<button type="button" class="btn tall" data-c="b-back">Back to bundles</button></div>' +
      '<div class="bundle"><div class="bundle-main">' +
        '<div class="set-grid b-grid">' +
          '<div class="f"><label for="b-type">Kind of bundle</label><select id="b-type" data-b="type">' + options(Object.keys(BUNDLES).map(k => [k, BUNDLES[k]]), b.type) + '</select></div>' +
          fld('vol', 'Volume', b.vol) + fld('court', 'Court, as it appears on the cover', b.court) + fld('number', 'Case number', b.number) +
          fld('p1', 'First party (plaintiff, petitioner)', b.p1) + fld('p2', 'Second party (defendant, respondent)', b.p2) +
        '</div>' +
        '<div class="card-head sub"><h3>Documents (' + b.rows.length + ')</h3><div class="kb-actions">' +
          '<button type="button" class="btn tall" data-c="b-sort"' + (b.rows.length > 1 ? '' : ' disabled') + '>' + (idb ? 'Sort by part, then date' : 'Sort by date') + '</button>' +
          '<button type="button" class="btn-solid" data-c="b-add">Add from case folder</button></div></div>' +
        (b.rows.length
          ? '<table class="tbl band b-rows"><thead><tr><th>No.</th><th>Document</th><th>Date</th>' + (idb ? '<th>Part</th>' : '') + '<th>Pages</th><th>In the bundle</th><th>Checked</th><th class="acts">Action</th></tr></thead><tbody>' +
            b.rows.map((r, i) => '<tr><td class="tight">' + (i + 1) + '</td>' +
                '<td class="main"><input type="text" data-b="desc" data-row="' + r.id + '" value="' + esc(r.desc) + '" aria-label="Description of document ' + (i + 1) + '"><span class="row-sub">' + esc(r.file) + '</span></td>' +
                '<td><input type="date" data-b="date" data-row="' + r.id + '" value="' + esc(r.date) + '" aria-label="Date of document ' + (i + 1) + '"></td>' +
                (idb ? '<td><select data-b="part" data-row="' + r.id + '" aria-label="Part for document ' + (i + 1) + '">' + options([['', 'Not set'], ['A', 'A'], ['B', 'B'], ['C', 'C']], r.part) + '</select></td>' : '') +
                '<td><input type="number" min="1" data-b="pages" data-row="' + r.id + '" value="' + r.pages + '" aria-label="Pages in document ' + (i + 1) + '"></td>' +
                '<td class="tight" data-range="' + r.id + '"></td>' +
                '<td><input type="checkbox" data-b="checked" data-row="' + r.id + '"' + (r.checked ? ' checked' : '') + ' aria-label="Document ' + (i + 1) + ' checked"></td>' +
                '<td class="acts">' + iconBtn('c', 'b-up', 'up', 'Move up', r.id, i === 0 || (idb && partRank(b.rows[i - 1]) !== partRank(r))) + iconBtn('c', 'b-down', 'down', 'Move down', r.id, i === last || (idb && partRank(b.rows[i + 1]) !== partRank(r))) + iconBtn('c', 'b-rm', 'bin', 'Remove', r.id) + '</td></tr>').join('') +
            '</tbody></table>' + (idb ? '<p class="help">Parts follow what is agreed with the other side, so a lawyer sets them. Rows are kept in part order: A, B, C, then rows with no part.</p>' : '')
          : '<p class="empty">No documents yet. Add them from the case folder.</p>') +
        '<div class="b-foot"><button type="button" class="btn-solid" id="b-generate" data-c="b-gen">Mark as final</button>' +
          '<button type="button" class="btn tall" data-c="b-pdf"' + (b.rows.length ? '' : ' disabled') + '>Download the whole bundle (PDF)</button>' +
          '<button type="button" class="btn tall" data-c="b-doc"' + (b.rows.length ? '' : ' disabled') + '>Download cover and index (Word)</button>' +
          '<span class="set-status" id="b-hint" role="status"></span></div>' +
        '<p class="help">The whole bundle downloads as one PDF: the cover and index, then every document in this order, with the page number at the foot of each page. It takes PDFs and pictures; save a Word or Excel file as a PDF first. The cover and index alone download as a Word file.</p>' +
      '</div><aside class="bundle-side" aria-label="Preview of the cover and index"><h3>Preview</h3><div class="paper" id="b-paper"></div></aside></div>';
  }
  /* The cover and index, as they will be printed. Used for the preview and for the Word download. */
  function bundleDoc(b) {
    const ranges = pageRanges(b), idb = b.type === 'idb';
    const dmy = v => v ? v.split('-').reverse().join('.') : '';
    const row = (r, n) => { const g = ranges[b.rows.indexOf(r)]; return '<tr><td>' + n + '</td><td>' + esc(r.desc || r.file) + '</td><td>' + dmy(r.date) + '</td><td>' + (g ? (g[0] === g[1] ? g[0] : g[0] + ' - ' + g[1]) : '') + '</td></tr>'; };
    let body = '', n = 0;
    if (idb) ['A', 'B', 'C', ''].forEach(p => {
      const rows = b.rows.filter(r => r.part === p); if (!rows.length) return;
      if (p) body += '<tr><td colspan="4" class="part">BAHAGIAN ' + p + '</td></tr>';
      body += rows.map(r => row(r, ++n)).join('');
    }); else body = b.rows.map(r => row(r, ++n)).join('');
    return '<p class="c">' + esc((b.court || '[Mahkamah]').toUpperCase()) + '</p><p class="c">' + esc(b.number ? 'NO. KES: ' + b.number : '[No. kes]') + '</p>' +
      '<p class="c">ANTARA</p><p class="c"><b>' + esc(b.p1 || '[Pihak pertama]') + '</b></p><p class="c">DAN</p><p class="c"><b>' + esc(b.p2 || '[Pihak kedua]') + '</b></p>' +
      '<p class="c title"><b>' + esc(bundleTitle(b).toUpperCase()) + '</b></p>' +
      '<p class="c"><b>INDEKS</b></p><table><thead><tr><th>Bil.</th><th>Keterangan Dokumen</th><th>Tarikh</th><th>Muka Surat</th></tr></thead><tbody>' +
      (body || '<tr><td colspan="4">Tiada dokumen lagi.</td></tr>') + '</tbody></table>';
  }
  /* After an edit: page ranges, the count still to check, and the preview, without redrawing the table (the cursor stays put). */
  function refreshBundle(c, b) {
    const ranges = pageRanges(b);
    b.rows.forEach((r, i) => { const cell = $('[data-range="' + r.id + '"]', caseBody); if (cell && ranges[i]) cell.textContent = ranges[i][0] === ranges[i][1] ? 'p. ' + ranges[i][0] : 'pp. ' + ranges[i][0] + ' to ' + ranges[i][1]; });
    const todo = b.rows.filter(r => !r.checked).length;
    const gen = $('#b-generate'), hint = $('#b-hint'); if (!gen) return;
    gen.disabled = !b.rows.length || todo > 0;
    hint.textContent = !b.rows.length ? 'Add documents first.'
      : todo ? 'Tick “Checked” on each row after checking it. ' + plural(todo, 'row') + ' left.'
      : b.generated ? 'Marked as final. Download the cover and index, then place the documents behind it in this order.'
      : 'Every row is checked. Ready to mark as final.';
    $('#b-title').textContent = bundleTitle(b);
    $('#b-paper').innerHTML = bundleDoc(b);
    queueSave(c);
  }
  function generateBundle(c, b) {
    b.generated = new Date();
    c.updated = new Date();
    logEvent('Case', 'Marked a bundle as final', c.name + ': ' + bundleTitle(b));
    renderCases();
  }
  function downloadIndex(b, btn) {
    const page = '<html><head><meta charset="utf-8"><style>body{font:12pt "Times New Roman",serif}p{margin:0 0 10pt}.c{text-align:center}.title{margin:24pt 0}' +
      'table{width:100%;border-collapse:collapse}th,td{border:1px solid #000;padding:4pt 6pt;text-align:left;vertical-align:top}.part{font-weight:bold;text-align:center}</style></head><body>' + bundleDoc(b) + '</body></html>';
    const url = URL.createObjectURL(new Blob(['\ufeff', page], { type: 'application/msword' }));
    const a = el('a'); a.href = url; a.download = bundleTitle(b) + ' - muka depan dan indeks.doc';
    document.body.append(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
    flash(btn, 'Downloaded');
  }
  /* The library that writes PDFs is large, so it is fetched the first time a bundle is joined. */
  let pdfLib = null;
  function loadPdfLib() {
    if (window.PDFLib) return Promise.resolve(window.PDFLib);
    if (!pdfLib) pdfLib = new Promise((ok, fail) => {
      const sc = el('script'); sc.src = document.body.dataset.pdflib;
      sc.onload = () => ok(window.PDFLib);
      sc.onerror = () => { pdfLib = null; fail(new Error('The PDF writer did not load')); };
      document.head.append(sc);
    });
    return pdfLib;
  }
  /* The built-in PDF fonts draw Latin letters only. Anything else becomes a question mark, so one odd character cannot stop a bundle. */
  const pdfText = t => String(t == null ? '' : t).replace(/[\u2018\u2019]/g, "'").replace(/[\u201C\u201D]/g, '"').replace(/[\u2013\u2014]/g, '-').replace(/\s+/g, ' ').replace(/[^\x20-\x7E\xA1-\xFF]/g, '?');
  /* Joins the bundle into one PDF: cover and index, then each document, numbered from the bundle's first page number. */
  async function downloadBundlePdf(c, b, btn) {
    const say = t => { const hint = $('#b-hint'); if (hint) hint.textContent = t; };
    btn.disabled = true;
    try {
      say('Getting ready.');
      const L = await loadPdfLib();
      const out = await L.PDFDocument.create();
      const plain = await out.embedFont(L.StandardFonts.TimesRoman), bold = await out.embedFont(L.StandardFonts.TimesRomanBold);
      const A4 = [595.28, 841.89], M = 64, W = A4[0] - 2 * M, black = L.rgb(0, 0, 0);

      /* Every document is read first. One that cannot go in stops the bundle: a bundle with a gap is worse than none. */
      const groups = [], problems = [];
      for (let i = 0; i < b.rows.length; i++) {
        const r = b.rows[i], f = c.files.find(x => x.id === r.fileId), name = '“' + (r.desc || r.file) + '”', made = [];
        say('Reading document ' + (i + 1) + ' of ' + b.rows.length + '.');
        if (!f) problems.push(name + ' is no longer in the case folder');
        else if (f.kind !== 'pdf' && f.kind !== 'image') problems.push(name + ' is not a PDF or a picture. Save it as a PDF, add that to the case folder and use it here');
        else {
          const res = await fetch('/chats/files/' + f.id, { credentials: 'same-origin' });
          if (!res.ok) problems.push(name + ' could not be fetched from the server');
          else {
            const bytes = await res.arrayBuffer();
            try {
              if (f.kind === 'pdf') { const src = await L.PDFDocument.load(bytes); (await out.copyPages(src, src.getPageIndices())).forEach(pg => made.push(pg)); }
              else made.push({ image: /\.png$/i.test(f.name) ? await out.embedPng(bytes) : await out.embedJpg(bytes) });
            } catch (err) {
              problems.push(name + (f.kind === 'pdf' ? ' is locked with a password or damaged. Print it to a new PDF and use that' : ' could not be read as a picture'));
            }
          }
        }
        groups.push(made);
      }
      if (problems.length) { say('The bundle was not made. ' + problems.join('. ') + '.'); return; }

      /* The index must give the real page counts, so they are taken from the documents themselves. */
      let fixed = 0;
      b.rows.forEach((r, i) => { if (+r.pages !== groups[i].length) { r.pages = groups[i].length; fixed++; } });
      const ranges = pageRanges(b), idb = b.type === 'idb';

      say('Writing the cover and index.');
      let page = out.addPage(A4), y = A4[1] - M;
      const wrap = (text, font, size, width) => {
        const lines = []; let line = '';
        pdfText(text).split(' ').forEach(w => { const t = line ? line + ' ' + w : w; if (!line || font.widthOfTextAtSize(t, size) <= width) line = t; else { lines.push(line); line = w; } });
        lines.push(line);
        return lines;
      };
      const centre = (text, font, size, gap) => {
        wrap(text, font, size, W).forEach(line => { page.drawText(line, { x: M + (W - font.widthOfTextAtSize(line, size)) / 2, y: y - size, size: size, font: font, color: black }); y -= size + 5; });
        y -= gap == null ? 8 : gap;
      };
      centre((b.court || '[Mahkamah]').toUpperCase(), plain, 12);
      centre(b.number ? 'NO. KES: ' + b.number : '[No. kes]', plain, 12, 16);
      centre('ANTARA', plain, 12); centre(b.p1 || '[Pihak pertama]', bold, 12);
      centre('DAN', plain, 12); centre(b.p2 || '[Pihak kedua]', bold, 12, 24);
      centre(bundleTitle(b).toUpperCase(), bold, 13, 22);
      centre('INDEKS', bold, 12, 10);
      const cols = [38, W - 38 - 76 - 84, 76, 84], size = 11, lead = size + 3;
      const rowOut = (cells, font, span) => {
        const widths = span ? [W] : cols, lines = cells.map((t, i) => wrap(t, font, size, widths[i] - 12));
        const h = Math.max.apply(null, lines.map(l => l.length)) * lead + 9;
        if (y - h < M) { page = out.addPage(A4); y = A4[1] - M; }
        let x = M;
        widths.forEach((w, i) => {
          page.drawRectangle({ x: x, y: y - h, width: w, height: h, borderColor: black, borderWidth: 0.75 });
          lines[i].forEach((line, k) => page.drawText(line, { x: span ? x + (w - font.widthOfTextAtSize(line, size)) / 2 : x + 6, y: y - 5 - size - k * lead, size: size, font: font, color: black }));
          x += w;
        });
        y -= h;
      };
      const dmy = v => v ? v.split('-').reverse().join('.') : '';
      rowOut(['Bil.', 'Keterangan Dokumen', 'Tarikh', 'Muka Surat'], bold);
      let n = 0;
      const line = r => { const g = ranges[b.rows.indexOf(r)]; rowOut([String(++n), r.desc || r.file, dmy(r.date), g[0] === g[1] ? String(g[0]) : g[0] + ' - ' + g[1]], plain); };
      if (idb) ['A', 'B', 'C', ''].forEach(part => {
        const rows = b.rows.filter(r => r.part === part); if (!rows.length) return;
        if (part) rowOut(['BAHAGIAN ' + part], bold, true);
        rows.forEach(line);
      }); else b.rows.forEach(line);

      say('Numbering the pages.');
      let no = Math.max(1, parseInt(b.start, 10) || 1);
      groups.forEach(made => made.forEach(item => {
        let pg;
        if (item.image) {
          pg = out.addPage(A4);
          const k = Math.min((A4[0] - 72) / item.image.width, (A4[1] - 110) / item.image.height, 1), w = item.image.width * k, h = item.image.height * k;
          pg.drawImage(item.image, { x: (A4[0] - w) / 2, y: (A4[1] - h) / 2 + 10, width: w, height: h });
        } else pg = out.addPage(item);
        /* The number sits at the foot of the page, on a white patch so it reads over a scan. */
        const label = String(no++), fs = 11, tw = bold.widthOfTextAtSize(label, fs), box = pg.getCropBox(), x = box.x + (box.width - tw) / 2, base = box.y + 18;
        pg.drawRectangle({ x: x - 5, y: base - 4, width: tw + 10, height: fs + 7, color: L.rgb(1, 1, 1) });
        pg.drawText(label, { x: x, y: base, size: fs, font: bold, color: black });
      }));

      out.setTitle(pdfText(bundleTitle(b))); out.setCreator(pdfText(firm));
      const url = URL.createObjectURL(new Blob([await out.save()], { type: 'application/pdf' }));
      const a = el('a'); a.href = url; a.download = bundleTitle(b) + '.pdf';
      document.body.append(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 5000);
      logEvent('Case', 'Downloaded a bundle as PDF', c.name + ': ' + bundleTitle(b) + ', ' + (no - Math.max(1, parseInt(b.start, 10) || 1)) + ' pages');
      if (fixed) { c.updated = new Date(); renderCases(); }
      say('Downloaded: ' + plural(no - Math.max(1, parseInt(b.start, 10) || 1), 'page') + ' after the index.' + (fixed ? ' The page count of ' + plural(fixed, 'document') + ' was corrected from the file itself, so check the index once more.' : ''));
    } catch (err) {
      say('The bundle could not be made. Check the connection, then try again.');
    } finally {
      const again = $('[data-c="b-pdf"]', caseBody); if (again) again.disabled = false;
      btn.disabled = false;
    }
  }
  caseBody.addEventListener('input', e => {
    const t = e.target, key = t.dataset.b; if (!key) return;
    const c = curCase(), b = curBundle(); if (!b) return;
    if (t.dataset.row) { const r = b.rows.find(x => x.id === +t.dataset.row); if (!r) return; r[key] = t.type === 'checkbox' ? t.checked : t.value; }
    else b[key] = t.value;
    if (key !== 'checked') b.generated = null;
    if (key === 'type' || key === 'part') {
      groupParts(b); renderCases();
      const again = t.dataset.row ? $('[data-b="part"][data-row="' + t.dataset.row + '"]', caseBody) : $('#b-type');
      if (again) again.focus();
    } else refreshBundle(c, b);
  });

  /* Choosing files from the case folder for a bundle. */
  const bfDlg = $('#bfile-dialog');
  function openBundleFiles(c, b) {
    const free = c.files.filter(f => f.id && !b.rows.some(r => r.fileId === f.id));
    $('#bfile-body').innerHTML = free.length
      ? '<table class="tbl"><thead><tr><th></th><th>File</th><th class="opt">Added</th><th class="opt">Size</th></tr></thead><tbody>' +
        free.map((f, i) => '<tr><td><input type="checkbox" id="bf-' + i + '" value="' + c.files.indexOf(f) + '" checked></td><td><label for="bf-' + i + '">' + esc(f.name) + '</label></td><td class="tight opt">' + relDay(f.added) + '</td><td class="tight opt">' + esc(f.size) + '</td></tr>').join('') + '</tbody></table>'
      : '<p class="empty">' + (c.files.length ? 'Every file in the case folder is already in this bundle.' : 'The case folder is empty. Upload the documents under My knowledge base first.') + '</p>';
    $('#bfile-add').disabled = !free.length;
    bfDlg.showModal();
  }
  $('#bfile-cancel').addEventListener('click', () => bfDlg.close());
  $('#bfile-add').addEventListener('click', () => {
    const c = curCase(), b = curBundle(); bfDlg.close(); if (!b) return;
    const picked = $$('#bfile-body input:checked').map(x => c.files[+x.value]);
    if (picked.length) addRows(b, picked);
    renderCases();
  });

  caseBody.addEventListener('click', e => {
    const btn = e.target.closest('[data-c]'); if (!btn) return;
    const a = btn.dataset.c, id = +btn.dataset.id;
    if (a === 'register') { openRegister(); return; }
    if (a === 'open') { openCase(id); return; }
    if (a === 'back') { caseView = { name: 'list' }; renderCases(); return; }
    if (a === 'del') { deleteCase(cases.find(x => x.id === id)); return; }
    const c = curCase(); if (!c) return;
    if (a === 'people') { openMembers(c); return; }
    if (a === 'note-add') { openNote(c, null); return; }
    if (a === 'note-edit') { openNote(c, (c.notes || []).find(x => x.id === id)); return; }
    if (a === 'note-del') { deleteNote(c, id); return; }
    if (a === 'tab') { caseView.tab = btn.dataset.id; caseView.bundle = 0; choosing = 0; renderCases(); return; }
    if (a === 'folder') { show('kb'); kbView = { name: 'case', id: c.id }; renderKb(); window.scrollTo(0, 0); return; }
    if (a === 'chat') { newChat(); addAttachment({ type: 'folder', caseId: c.id, name: c.name, count: c.files.filter(x => x.id).length }); return; }
    if (a === 'ai-flow') {
      /* A chat with the case folder and the question already written, for the person to read, change and send. */
      newChat(); addAttachment({ type: 'folder', caseId: c.id, name: c.name, count: c.files.filter(x => x.id).length });
      input.value = settings.general.lang === 'ms'
        ? 'Susun semula aliran kerja (workflow) kes ini berdasarkan dokumen dalam folder kes. Tambah langkah yang diperlukan tetapi belum ada, pautkan setiap dokumen kepada langkahnya, dan tandakan selesai apa yang dokumen tunjukkan sudah berlaku. Kemudian beritahu saya apa yang perlu dibuat seterusnya dan bila tarikh akhirnya.'
        : 'Put this case’s workflow in order from the documents in its folder. Add the steps this matter needs and the workflow lacks, link each document to the step it belongs to, and mark as done what the documents show has happened. Then tell me what to do next, and by when.';
      input.dispatchEvent(new Event('input')); input.focus();
      return;
    }
    if (a === 'start') {
      const t = templates.find(x => x.id === +$('#flow-pick').value);
      if (t) { startFlow(c, t); c.updated = new Date(); logEvent('Case', 'Started a workflow', c.name + ': ' + t.name); renderCases(); }
      return;
    }
    if (a === 'add-stage') {
      const t = templates.find(x => x.id === +$('#stage-pick').value);
      if (t) { c.flow.steps = c.flow.steps.concat(liveSteps(t, new Date())); c.flow.added.push(t.name); c.updated = new Date(); logEvent('Case', 'Added a stage', c.name + ': ' + t.name); renderCases(); }
      return;
    }
    if (a === 'stage') { const sec = $('#stage-' + id); if (sec) sec.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' }); return; }
    if (a === 'cancel') { choosing = 0; renderCases(); return; }
    /* bundles */
    if (a === 'b-new') { const b = newBundle(c); (c.bundles = c.bundles || []).push(b); caseView.bundle = b.id; renderCases(); return; }
    if (a === 'b-open') { caseView.bundle = id; renderCases(); return; }
    if (a === 'b-back') { caseView.bundle = 0; renderCases(); return; }
    if (a === 'b-del') { const d = c.bundles.find(x => x.id === id);
      askConfirm('Delete “' + bundleTitle(d) + '”?', 'The documents stay in the case folder. Only this bundle and its order are removed.', () => { c.bundles.splice(c.bundles.indexOf(d), 1); renderCases(); }); return; }
    const b = curBundle();
    if (b) {
      const r = b.rows.find(x => x.id === id), i = b.rows.indexOf(r);
      if (a === 'b-add') { openBundleFiles(c, b); return; }
      if (a === 'b-gen') { generateBundle(c, b); return; }
      if (a === 'b-doc') { downloadIndex(b, btn); return; }
      if (a === 'b-pdf') { downloadBundlePdf(c, b, btn); return; }
      if (a === 'b-sort') { const rank = x => (b.type === 'idb' ? (x.part || 'Z') : '') + (x.date || '9999'); b.rows.sort((x, y) => rank(x) < rank(y) ? -1 : rank(x) > rank(y) ? 1 : 0); b.generated = null; renderCases(); return; }
      if (a === 'b-up' && i > 0) { b.rows.splice(i - 1, 0, b.rows.splice(i, 1)[0]); b.generated = null; renderCases(); return; }
      if (a === 'b-down' && i > -1 && i < b.rows.length - 1) { b.rows.splice(i + 1, 0, b.rows.splice(i, 1)[0]); b.generated = null; renderCases(); return; }
      if (a === 'b-rm' && r) { b.rows.splice(i, 1); b.generated = null; renderCases(); return; }
      return;
    }
    const st = c.flow ? c.flow.steps.find(x => x.id === id) : null; if (!st) return;
    if (a === 'make') { makeForm(c, st); return; }
    if (a === 'done') finish(c, st);
    if (a === 'outcome') {
      if (st.judgment) { const lv = $('#lvl-pick'); if (!lv.value) { lv.focus(); return; } st.level = lv.value; }
      if (+btn.dataset.n > -1) st.outcome = st.outcomes[+btn.dataset.n].name;
      finish(c, st);
    }
    if (a === 'skip') { st.skipped = true; c.updated = new Date(); renderCases(); }
    if (a === 'undo') undo(c, st);
  });

  /* Register a case: the workflow is suggested from the type of matter and the side we act for. */
  function suggestTpl() {
    const sec = $('#case-section').value, side = $('#case-side').value;
    const hit = templates.find(t => t.active && t.section === sec && (t.side === side || t.side === 'any'));
    $('#case-tpl').value = hit ? hit.id : '';
    $('#case-tpl-hint').textContent = hit ? 'Suggested from the type of matter and the side we act for. You can choose another.' : 'No template matches yet. Choose one, or add the workflow later.';
  }
  function openRegister() {
    caseForm.reset();
    $('#case-section').innerHTML = options(SECTIONS.filter(x => x !== 'Any').map(x => [x, x]));
    $('#case-side').innerHTML = options(Object.keys(SIDES).filter(x => x !== 'any').map(x => [x, SIDES[x]]));
    $('#case-tpl').innerHTML = options([['', 'No workflow for now']].concat(templates.filter(t => t.active && t.section !== 'Any').map(t => [t.id, t.name])));
    suggestTpl();
    caseDlg.showModal(); $('#case-client').focus();
  }
  $('#case-section').addEventListener('change', suggestTpl);
  $('#case-side').addEventListener('change', suggestTpl);

  /* ---------- Settings: tabs ---------- */
  const tabs = $$('.tabs [role="tab"]');
  function selectTab(tab, focus) {
    tabs.forEach(t => {
      const on = t === tab;
      t.setAttribute('aria-selected', String(on)); t.tabIndex = on ? 0 : -1;
      $('#' + t.getAttribute('aria-controls')).hidden = !on;
    });
    if (focus) tab.focus();
    if (tab.id === 'tab-log') renderLog(true);
    if (tab.id === 'tab-people') renderPeople();
    if (tab.id === 'tab-security' || tab.id === 'tab-ai') loadState();
    if (tab.id === 'tab-templates') { tplView = { name: 'list' }; renderTemplates(); }
  }
  tabs.forEach((t, i) => {
    t.addEventListener('click', () => selectTab(t));
    t.addEventListener('keydown', e => {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      e.preventDefault();
      const live = tabs.filter(x => !x.hidden), at = live.indexOf(t);
      selectTab(live[(at + (e.key === 'ArrowRight' ? 1 : live.length - 1)) % live.length], true);
    });
  });

  /* ---------- Settings: forms. Each tab is saved on the server, which also decides who may change it. ---------- */
  const canManage = !!me.manage;
  const nameOf = c => c.dataset.name || (c.labels && c.labels[0] ? c.labels[0].textContent.replace('*', '').trim() : c.id);
  function setError(c, text) {
    let err = c.parentNode.querySelector('.f-err');
    if (!text) { if (err) err.remove(); c.removeAttribute('aria-invalid'); c.removeAttribute('aria-describedby'); return; }
    if (!err) { err = el('p', 'f-err'); err.id = c.id + '-err'; c.after(err); }
    err.textContent = text;
    c.setAttribute('aria-invalid', 'true'); c.setAttribute('aria-describedby', err.id);
  }
  const showErr = (sel, text) => { const p = $(sel); p.textContent = text || ''; p.hidden = !text; };
  const GROUP_OF = { 'set-general': 'general', 'set-security': 'security', 'set-ai': 'ai' };
  /* Puts the saved values into a tab's fields. A field is found by its name: "timeout" is #s-timeout. */
  function fillForm(group) {
    const v = settings[group];
    Object.keys(v).forEach(k => {
      if (k === 'draft') { const r = $('input[name="s-draft"][value="' + v[k] + '"]'); if (r) r.checked = true; return; }
      const c = $('#s-' + k); if (!c) return;
      if (c.type === 'checkbox') { c.checked = !!v[k]; return; }
      const val = v[k] == null ? '' : String(v[k]);
      /* A value set in the server's own file may not be one of the choices; it is shown as it is. */
      if (c.tagName === 'SELECT' && !Array.from(c.options).some(o => o.value === val)) c.add(new Option(k === 'archive' ? Math.round(+val * 1000).toLocaleString('en') + ' tokens (set on the server)' : k === 'timeout' ? val + ' minutes (set on the server)' : val, val));
      c.value = val;
    });
    if (group === 'general') paintLetter();
  }
  /* ---------- Settings, General: the letterhead beside the form ----------
     A sketch of the firm's details as the assistant has them for a letter, redrawn as they are typed.
     A detail that is not filled in shows in [square brackets], as it would in a draft. */
  const LETTER_NEEDS = [['firm', 'Firm name'], ['tagline', 'Line under the firm name'], ['bc', 'BC registration no.'], ['addr', 'Address'], ['postcode', 'Postcode'], ['city', 'City'], ['state', 'State'],
    ['phone', 'Phone number'], ['email', 'Email address'], ['refformat', 'The firm’s reference'], ['signatory', 'Letters are signed by'], ['signtitle', 'Title under the signature']];
  function paintLetter() {
    const sheet = $('#s-sheet'); if (!sheet) return;
    const v = k => { const c = $('#s-' + k); return c ? c.value.trim() : ''; };
    const or = (text, gap) => text ? esc(text) : '<span class="gap">[' + gap + ']</span>';
    const row = (label, text) => text ? '<dt>' + label + '</dt><dd>' + esc(text) + '</dd>' : '';
    const town = [v('postcode'), v('city')].filter(Boolean).join(' ');
    const place = [v('addr'), town, v('state')].filter(Boolean);
    const people = v('partners').split(/\n/).map(x => x.trim()).filter(Boolean);
    const now = new Date();
    const ref = v('refformat').replace(/\{year\}/gi, now.getFullYear()).replace(/\{(no|number)\}/gi, '001');
    const reach = row('Tel', v('phone')) + row('Fax', v('fax')) + row('Email', v('email')) + row('Web', v('web').replace(/^https?:\/\//, ''));
    const foot = [['BC reg. no.', v('bc')], ['SST reg. no.', v('sst')], ['TIN', v('tin')]].filter(x => x[1]).map(x => '<span>' + x[0] + ' ' + esc(x[1]) + '</span>').join('');
    sheet.innerHTML =
      '<div class="lh-name">' + or(v('firm'), 'Firm name') + '</div>' +
      '<div class="lh-tag">' + or(v('tagline'), 'Line under the firm name') + '</div>' +
      '<div class="lh-rule"></div>' +
      '<div class="lh-cols"><div>' + (place.length ? place.map(esc).join('<br>') : '<span class="gap">[Address]</span>') + '</div>' +
        '<dl>' + (reach || '<dt></dt><dd><span class="gap">[Phone number]</span></dd>') + '</dl></div>' +
      (people.length ? '<div class="lh-people">' + people.slice(0, 12).map(n => '<span>' + esc(n) + '</span>').join('') + '</div>' : '') +
      '<dl class="lh-ref"><dt>Our ref</dt><dd>' + or(ref, 'The firm’s reference') + '</dd><dt>Date</dt><dd>' + esc(dateIn(now, $('#s-datefmt').value)) + '</dd></dl>' +
      '<div class="lh-body"><i style="width:34%"></i><i></i><i></i><i style="width:88%"></i><i style="width:61%"></i></div>' +
      '<div class="lh-sign">Yours faithfully,<b>' + or(v('signatory'), 'Name of the signatory') + '</b>' + (v('signtitle') ? esc(v('signtitle')) : '<span class="gap">[Title]</span>') + '</div>' +
      '<div class="lh-foot">' + foot + '</div>';
    const missing = LETTER_NEEDS.filter(n => !v(n[0])), have = LETTER_NEEDS.length - missing.length;
    $('#s-profile').innerHTML =
      '<div class="p-line"><b>Firm profile</b><span>' + have + ' of ' + LETTER_NEEDS.length + ' details filled</span></div>' +
      '<div class="meter" role="img" aria-label="' + have + ' of ' + LETTER_NEEDS.length + ' details filled"><i style="width:' + Math.round(have / LETTER_NEEDS.length * 100) + '%"></i></div>' +
      (missing.length ? '<div class="p-missing">' + missing.map(n => '<button type="button" data-go="s-' + n[0] + '">' + n[1] + '</button>').join('') + '</div>' +
        '<p class="help">Not filled in yet. Press one to go to its field.</p>'
        : '<p class="help">The assistant has every detail a letter needs.</p>');
  }
  $('#set-general').addEventListener('input', paintLetter);
  $('#set-general').addEventListener('change', paintLetter);
  $('#s-profile').addEventListener('click', e => {
    const b = e.target.closest('[data-go]'); if (!b) return;
    const c = $('#' + b.dataset.go); c.scrollIntoView({ block: 'center', behavior: 'smooth' }); c.focus({ preventScroll: true });
  });
  function readForm(group) {
    const out = {};
    Object.keys(settings[group]).forEach(k => {
      if (k === 'draft') { const r = $('input[name="s-draft"]:checked'); out[k] = r ? r.value : 'auto'; return; }
      const c = $('#s-' + k);
      out[k] = !c ? settings[group][k] : c.type === 'checkbox' ? c.checked : c.value.trim();
    });
    return out;
  }
  /* The notice can wrap onto more lines on a phone, so the screen below it moves down by its real height. */
  const sizeBanner = () => document.documentElement.style.setProperty('--banner', $('#maint-banner').offsetHeight + 'px');
  window.addEventListener('resize', sizeBanner);
  /* What the saved settings change on the screen at once. */
  function applySettings() {
    firm = settings.general.firm;
    document.title = firm + ': Malaysian law assistant';
    $$('.fineprint').forEach(p => { p.textContent = settings.ai.note; });
    const b = $('#maint-banner'), on = !!settings.security.maint;
    b.textContent = on ? settings.security.maintmsg + (canManage ? ' Maintenance mode is on: only the people who look after the settings can ask questions.' : '') : '';
    b.hidden = !on;
    document.body.classList.toggle('has-banner', on);
    sizeBanner();
    previewDate();
    armIdle();
  }
  $$('form.set-panel').forEach(form => {
    const group = GROUP_OF[form.id], changed = new Set(), touched = new Set(), status = $('.set-status', form);
    const track = e => {
      const c = e.target;
      if (!c.matches('input, select, textarea') || c.closest('[data-own]')) return;
      changed.add(nameOf(c)); touched.add(c.id); status.textContent = 'Unsaved changes';
      if (c.getAttribute('aria-invalid')) setError(c, '');
    };
    form.addEventListener('input', track);
    form.addEventListener('change', track);
    form.addEventListener('submit', async e => {
      e.preventDefault();
      if (!canManage) return;
      let first = null;
      $$('[required], input[type="email"]', form).forEach(c => {
        const v = c.value.trim();
        const text = !v ? (c.required ? c.dataset.msg : '') : (c.type === 'email' && !/^\S+@\S+\.\S+$/.test(v) ? c.dataset.bad : '');
        setError(c, text);
        if (text && !first) first = c;
      });
      if (first) { status.textContent = 'Not saved. Fix the marked field first.'; first.focus(); return; }
      if (!changed.size) { status.textContent = 'Nothing has changed'; return; }
      status.textContent = 'Saving';
      const r = await callJson('PUT', '/settings/' + group, { value: JSON.stringify(readForm(group)), changed: Array.from(changed).join(', ') });
      if (!r.ok) {
        const errs = r.data.errors || {};
        let shown = null;
        Object.keys(errs).forEach(k => { const c = $('#s-' + k); if (c) { setError(c, errs[k][0]); shown = shown || c; } });
        status.textContent = shown ? 'Not saved. Fix the marked field first.' : 'Not saved. ' + firstError(r, 'Check the connection, then try again.');
        if (shown) shown.focus();
        return;
      }
      settings = r.data.settings;
      if (touched.has('s-weekend') || touched.has('s-hol-date')) applyWorkdays();
      fillState(r.data.state);
      applySettings();
      status.textContent = 'Saved';
      changed.clear(); touched.clear();
    });
  });

  function previewDate() {
    const d = new Date();
    $('#s-datepreview').textContent = 'Right now this shows as ' + dateIn(d, $('#s-datefmt').value) + ', ' + timeIn(d, $('#s-timefmt').value) + '.';
  }
  $('#s-datefmt').addEventListener('change', previewDate);
  $('#s-timefmt').addEventListener('change', previewDate);

  /* The figures the Security and AI tabs show: fetched when one of them is opened. */
  async function loadState() {
    if (!canManage) return;
    try { fillState(await getJson('/settings/state')); } catch (err) { /* the tabs keep "Checking." */ }
    readLawCheck();
  }
  function fillState(st) {
    if (!st) return;
    $('#s-keystate').textContent = st.connected === 'yes' ? 'Connected. The key is kept in the .env file on the server and is never shown here. Model in use: ' + st.model + '.'
      : st.connected === 'sample' ? 'This copy uses the sample assistant, not Claude. Its answers are examples only.'
      : 'Not connected. Add the Claude API key to the .env file on the server.';
    const sp = st.spend;
    $('#s-spend').textContent = !sp.answers ? 'Nothing yet this month.'
      : 'About US$' + sp.usd.toFixed(2) + (sp.myr != null ? ' (RM ' + sp.myr.toFixed(2) + ')' : '') + ' for ' + plural(sp.answers, 'answer') +
        (sp.limit ? (sp.myr != null ? ', of the RM ' + sp.limit.toLocaleString('en') + ' limit' : '. The limit is not counted until a rate is given') : '') +
        '. An estimate from list prices: the Claude Console has the bill.';
    $('#s-spend-people').innerHTML = sp.people.length < 2 ? '' :
      '<table class="tbl band slim"><thead><tr><th>Person</th><th>Answers</th><th>About</th></tr></thead><tbody>' +
      sp.people.map(p => '<tr><td>' + esc(p.name) + '</td><td class="tight">' + p.answers + '</td><td class="tight">US$' + p.usd.toFixed(2) + '</td></tr>').join('') + '</tbody></table>';
    const bk = st.backup;
    $('#s-lastbackup').textContent = bk ? relDay(new Date(bk.at)) + ', ' + clock(new Date(bk.at)) + '. ' + sizeOf(bk.size) + ', started by ' + bk.by + '.' : 'No backup has been made yet.';
    $('#s-backupget').hidden = !bk || !me.admin;
    const sg = st.storage, pct = sg.free != null && sg.used + sg.free > 0 ? Math.max(sg.used ? 1 : 0, Math.round(sg.used / (sg.used + sg.free) * 100)) : 0;
    $('#s-storage').textContent = sizeOf(sg.used) + ' in ' + plural(sg.files, 'file') + (sg.free != null ? '. ' + sizeOf(sg.free) + ' free on the server’s disk.' : '.');
    $('#s-meter').hidden = sg.free == null;
    $('#s-meter i').style.width = pct + '%';
    $('#s-meter').setAttribute('aria-label', pct + ' percent of the disk is used by the firm’s files');
  }
  /* ---------- The check of the law library against the publishers ----------
     It runs on the server, in small steps. This screen shows how far it has got and, while the app is open,
     asks the server for the next step; the server's scheduler does the same when nobody has the app open. */
  let lawCheck = null, lawCheckTimer = 0, lawCheckBusy = false;
  const aboutMinutes = sec => sec < 90 ? 'about a minute' : 'about ' + Math.round(sec / 60) + ' minutes';
  function paintLawCheck() {
    const c = lawCheck; if (!c || !canManage) return;
    const running = c.status === 'running', pct = running && c.total ? Math.round(c.done / c.total * 100) : 0;
    const rail = $('#rail-law');
    rail.hidden = !running;
    $('#rail-law-arc').setAttribute('stroke-dasharray', (56.5 * pct / 100).toFixed(1) + ' 57');
    $('#rail-law-text').textContent = 'Law check ' + pct + '%';
    const last = c.last, state = $('#s-law-state');
    if (lawCheckBusy === 'import') state.textContent = 'Putting the new law texts into the library. This takes a minute or two.';
    else if (running) state.textContent = 'Checking: ' + c.done + ' of ' + plural(c.total, 'law') + '.' + (c.by ? ' Started by ' + c.by + '.' : ' Started automatically.');
    else state.textContent = (last ? 'Last check: ' + relDay(new Date(last.at)) + ', ' + clock(new Date(last.at)) + '. ' + last.same + ' unchanged, ' + last.changed + ' changed at the publisher, ' + last.unknown + ' could not be checked.'
        : 'Not checked yet.') +
      (c.waiting ? ' ' + plural(c.waiting, 'new law text') + ' came with the application and ' + (c.waiting === 1 ? 'is' : 'are') + ' not in the library yet: Check for updates puts ' + (c.waiting === 1 ? 'it' : 'them') + ' in.' : '');
    $('#s-law-check').hidden = running; $('#s-law-check').disabled = !!lawCheckBusy;
    $('#s-law-stop').hidden = !running;
    $('#s-law-run').hidden = !running;
    $('#s-law-meter i').style.width = pct + '%';
    $('#s-law-meter').setAttribute('aria-valuenow', pct);
    $('#s-law-eta').textContent = running ? (c.eta ? aboutMinutes(c.eta).replace(/^a/, 'A') + ' left. ' : '') +
      'The publishers’ websites are asked slowly, as they request. You can carry on with other work: the check goes on, and the side bar shows how far it has got.' : '';
    const box = $('#s-law-changed');
    box.hidden = !c.changed.length;
    box.innerHTML = !c.changed.length ? '' :
      '<table class="tbl band slim"><thead><tr><th>Law changed at the publisher</th><th>What the check found</th><th></th></tr></thead><tbody>' +
      c.changed.map(l => '<tr><td>' + esc(l.label) + '</td><td>' + esc(l.note || '') +
        (l.page ? '<span class="row-sub"><a href="' + esc(l.page) + '" target="_blank" rel="noopener noreferrer">Publisher’s website</a></span>' : '') + '</td>' +
        '<td class="tight"><button type="button" class="btn" data-clear="' + esc(l.slug) + '" data-label="' + esc(l.label) + '">Clear the mark</button></td></tr>').join('') + '</tbody></table>' +
      '<p class="help">The library keeps its text of ' + (c.changed.length === 1 ? 'this law' : 'these laws') + ' until a new one arrives with an update of the application. Until then the assistant says the text may be out of date. Clear a mark once you have compared the library’s text with the publisher’s and it is still right.</p>';
  }
  function takeLawCheck(c) {
    const was = lawCheck && lawCheck.status === 'running';
    lawCheck = c; paintLawCheck();
    clearTimeout(lawCheckTimer);
    if (c.status === 'running') lawCheckTimer = setTimeout(stepLawCheck, 2500);
    else if (was && c.last) {
      toast(c.last.changed ? 'The law library has been checked: ' + plural(c.last.changed, 'law') + ' changed at the publisher. Settings, AI lists them.' : 'The law library has been checked: no law has changed at the publisher.');
      lawOpen = null;
      if (laws) loadLaws(true);
    }
  }
  async function readLawCheck() {
    if (!canManage || (lawCheck && lawCheck.status === 'running')) return;
    try { takeLawCheck(await getJson('/laws-check')); } catch (err) { if (!lawCheck) $('#s-law-state').textContent = 'The state of the check could not be read. Check the connection, then open this tab again.'; }
  }
  async function stepLawCheck() {
    const r = await callJson('POST', '/laws-check/step', {});
    if (r.ok) takeLawCheck(r.data); else lawCheckTimer = setTimeout(stepLawCheck, 8000);
  }
  $('#s-law-check').addEventListener('click', async () => {
    if (lawCheckBusy) return;
    if (lawCheck && lawCheck.waiting) {
      lawCheckBusy = 'import'; paintLawCheck();
      const got = await callJson('POST', '/laws/import', {});
      lawCheckBusy = false;
      if (!got.ok) { paintLawCheck(); toast(firstError(got, 'The new law texts could not be put into the library. Try again, or run “php artisan laws:import” on the server.')); return; }
      laws = got.data.laws; lawFiles = Math.max(lawFiles, laws.length);
    }
    lawCheckBusy = 'start'; paintLawCheck();
    const r = await callJson('POST', '/laws-check', {});
    lawCheckBusy = false;
    if (r.ok) takeLawCheck(r.data); else { paintLawCheck(); toast(firstError(r, 'The check could not be started. Check the connection, then try again.')); }
  });
  $('#s-law-stop').addEventListener('click', async () => {
    const r = await callJson('POST', '/laws-check/stop', {});
    if (r.ok) { lawCheck = null; takeLawCheck(r.data); toast('The check has been stopped. What it found so far is kept.'); }
  });
  $('#s-law-changed').addEventListener('click', e => {
    const btn = e.target.closest('[data-clear]'); if (!btn) return;
    askConfirm('Clear the mark on “' + btn.dataset.label + '”?', 'Do this once you have compared the library’s text with the publisher’s and it is still right. The assistant stops saying that this text may be out of date, and later checks compare with the publisher’s file as it is now.', async () => {
      const r = await callJson('POST', '/laws-check/clear/' + encodeURIComponent(btn.dataset.clear), {});
      if (!r.ok) { toast(firstError(r, 'The mark could not be cleared. Check the connection, then try again.')); return; }
      takeLawCheck(r.data); lawOpen = null; if (laws) loadLaws(true);
      toast('The mark on “' + btn.dataset.label + '” is cleared.');
    }, 'Clear the mark');
  });
  $('#rail-law').addEventListener('click', () => { $('.rail button[data-view="settings"]').click(); selectTab($('#tab-ai')); });
  if (canManage) readLawCheck();
  $('#s-backupnow').addEventListener('click', async e => {
    const btn = e.currentTarget;
    btn.disabled = true; $('#s-lastbackup').textContent = 'Backing up. With many files this takes a minute or two.';
    const r = await callJson('POST', '/settings/backup', {});
    btn.disabled = false;
    if (r.ok) { fillState(r.data); flash(btn, 'Backed up'); }
    else $('#s-lastbackup').textContent = firstError(r, 'The backup could not be made. Check the connection, then try again.');
  });
  $('#s-signout').addEventListener('click', () => {
    signOut('everywhere');
  });

  /* ---------- Settings: activity log, read from the server ---------- */
  /* What the server writes down by itself; the screen reports only what the server cannot see, such as a download. */
  const SERVER_LOGS = ['Asked a question', 'Archived the earlier part of a chat', 'Uploaded a file', 'Deleted a file', 'Registered a case', 'Deleted a case', 'Changed settings', 'Backup completed', 'Created new recovery codes'];
  function logEvent(type, action, detail) {
    if (SERVER_LOGS.includes(action)) return;
    callJson('POST', '/activity', { type: type, action: action, detail: String(detail || '').slice(0, 300) });
  }
  let logLines = [], logMore = false, logState = 'loading', logAsk = 0, logTimer = 0;
  const logQuery = () => '?type=' + encodeURIComponent($('#log-type').value) + '&q=' + encodeURIComponent($('#log-search').value.trim());
  function drawLog() {
    $('#log-body').innerHTML = logState === 'loading' ? '<p class="empty">Loading the log.</p>'
      : logState === 'failed' ? '<p class="empty">The log could not be loaded. Check the connection, then open this tab again.</p>'
      : logLines.length
      ? '<table class="tbl band"><thead><tr><th>When</th><th>Who</th><th class="opt">Kind</th><th>What happened</th></tr></thead><tbody>' +
        logLines.map(r => '<tr><td class="tight">' + relDay(r.at) + ', ' + clock(r.at) + '</td><td class="tight">' + esc(r.who) + '</td>' +
          '<td class="opt"><span class="tag">' + esc(r.type) + '</span></td><td>' + esc(r.action) + '<span class="row-sub">' + esc(r.detail) + '</span></td></tr>').join('') +
        '</tbody></table>' + (logMore ? '<p class="help">Showing the newest 300. Search to narrow it down, or download the log for all of it.</p>' : '')
      : '<p class="empty">No activity matches. Clear the search or choose “All activity”.</p>';
  }
  function renderLog(now) {
    const mine = ++logAsk;
    clearTimeout(logTimer);
    if (!logLines.length) { logState = 'loading'; drawLog(); }
    logTimer = setTimeout(async () => {
      try {
        const d = await getJson('/settings/log' + logQuery());
        if (mine !== logAsk) return;
        logLines = d.rows.map(r => Object.assign(r, { at: new Date(r.at) })); logMore = d.more; logState = 'ready';
      } catch (err) { if (mine !== logAsk) return; logState = 'failed'; }
      drawLog();
    }, now === true ? 0 : 250);
  }
  $('#log-search').addEventListener('input', renderLog);
  $('#log-type').addEventListener('change', renderLog);
  $('#log-download').addEventListener('click', e => {
    const a = el('a'); a.href = '/settings/log/download' + logQuery();
    document.body.append(a); a.click(); a.remove();
    flash(e.currentTarget, 'Downloading');
  });

  /* ---------- Sign out: the server ends the session ---------- */
  const user = me.email;
  let idleTimer = 0, lastPing = Date.now();
  function signOut(reason) {
    const form = $('#logout-form');
    form.elements.reason.value = reason || '';
    form.submit();
  }
  /* Any activity restarts the idle clock, and now and then tells the server the session is still in use. */
  function armIdle() {
    clearTimeout(idleTimer);
    idleTimer = setTimeout(() => signOut('idle'), +settings.security.timeout * 60000);
    if (Date.now() - lastPing > 5 * 60000) { lastPing = Date.now(); fetch('/ping', { credentials: 'same-origin' }).catch(() => {}); }
  }
  $('#rail-signout').addEventListener('click', () => signOut());
  $('#s-signout-here').addEventListener('click', () => signOut());
  ['pointerdown', 'keydown', 'wheel'].forEach(ev => window.addEventListener(ev, armIdle, { passive: true, capture: true }));

  /* ---------- A person's own sign-in: password, two-step verification, recovery codes ---------- */
  /* Asks for the password before something sensitive. fn gets the password and returns a message when it did not work. */
  const passDlg = $('#pass-dialog');
  let passFn = null;
  function askPassword(title, hint, label, fn) {
    $('#pass-title').textContent = title; $('#pass-hint').textContent = hint; $('#pass-ok').textContent = label;
    $('#pass-input').value = ''; showErr('#pass-error', '');
    passFn = fn; passDlg.showModal(); $('#pass-input').focus();
  }
  $('#pass-cancel').addEventListener('click', () => passDlg.close());
  $('#pass-form').addEventListener('submit', async e => {
    e.preventDefault();
    const pw = $('#pass-input').value;
    if (!pw) { showErr('#pass-error', 'Enter your password.'); return; }
    const bad = passFn ? await passFn(pw) : '';
    if (bad) { showErr('#pass-error', bad); $('#pass-input').select(); return; }
    passDlg.close();
  });

  const passwordDlg = $('#password-dialog');
  $('#s-password').addEventListener('click', () => {
    $('#password-form').reset(); showErr('#password-error', '');
    $('#password-hint').textContent = 'Use at least ' + settings.security.pwlen + ' characters. A few unrelated words are easier to remember than symbols.';
    passwordDlg.showModal(); $('#pw-current').focus();
  });
  $('#password-cancel').addEventListener('click', () => passwordDlg.close());
  $('#password-form').addEventListener('submit', async e => {
    e.preventDefault();
    const r = await callJson('POST', '/account/password', { current: $('#pw-current').value, password: $('#pw-new').value, password_confirmation: $('#pw-again').value });
    if (!r.ok) { showErr('#password-error', firstError(r, 'The password could not be changed. Check the connection, then try again.')); return; }
    passwordDlg.close();
    toast('Your password is changed. Your other devices were signed out.');
  });

  const twofa = $('#s-2fa'), twofaDlg = $('#twofa-dialog'), codesDlg = $('#codes-dialog');
  let recovery = [], codesPw = '';
  function paintTwofa() {
    twofa.checked = !!me.twofa;
    $('#s-codes-row').hidden = !me.twofa;
    $('#s-2fa-help').textContent = me.twofa ? 'On. Your sign-in asks for a code from the authenticator app on your phone.'
      : 'Optional. When on, your sign-in also asks for a code from an authenticator app on your phone.';
  }
  function showCodes(note) {
    $('#codes-list').innerHTML = recovery.length ? recovery.map(c => '<li>' + esc(c) + '</li>').join('') : '<li>No codes are left. Create new codes.</li>';
    $('#codes-status').textContent = note || '';
    codesDlg.showModal();
  }
  twofa.addEventListener('change', async () => {
    const want = twofa.checked;
    twofa.checked = !!me.twofa;       /* the switch moves only once the server agrees */
    if (want) {
      const r = await callJson('POST', '/account/2fa/start', {});
      if (!r.ok) { toast(firstError(r, 'Two-step verification could not be started. Check the connection, then try again.')); return; }
      /* The picture is drawn by the server from the key; nothing a person typed is in it. */
      $('#twofa-qr').innerHTML = r.data.qr || ''; $('#twofa-qr').hidden = !r.data.qr;
      $('#twofa-key').textContent = r.data.secret;
      $('#twofa-code').value = ''; showErr('#twofa-error', '');
      twofaDlg.showModal(); $('#twofa-code').focus();
      return;
    }
    askPassword('Turn off two-step verification?', 'After this, your sign-in asks for your password only.', 'Turn off', async pw => {
      const r = await callJson('POST', '/account/2fa/off', { password: pw });
      if (!r.ok) return firstError(r, 'It could not be turned off. Check the connection, then try again.');
      me.twofa = false; recovery = []; paintTwofa();
    });
  });
  $('#twofa-cancel').addEventListener('click', () => twofaDlg.close());
  $('#twofa-form').addEventListener('submit', async e => {
    e.preventDefault();
    const r = await callJson('POST', '/account/2fa/confirm', { code: $('#twofa-code').value });
    if (!r.ok) { showErr('#twofa-error', firstError(r, 'The code could not be checked. Check the connection, then try again.')); $('#twofa-code').select(); return; }
    me.twofa = true; recovery = r.data.codes; codesPw = ''; paintTwofa();
    twofaDlg.close();
    showCodes('Two-step verification is on. Save these codes now: each signs you in once if your phone is not with you.');
  });
  $('#s-codes').addEventListener('click', () => askPassword('Show recovery codes', 'Enter your password to see the codes that are left.', 'Show codes', async pw => {
    const r = await callJson('POST', '/account/2fa/codes', { password: pw });
    if (!r.ok) return firstError(r, 'The codes could not be loaded. Check the connection, then try again.');
    recovery = r.data.codes; codesPw = pw; showCodes('');
  }));
  $('#codes-close').addEventListener('click', () => { codesPw = ''; codesDlg.close(); });
  $('#codes-new').addEventListener('click', () => {
    const make = async pw => {
      const r = await callJson('POST', '/account/2fa/codes', { password: pw, new: true });
      if (!r.ok) return firstError(r, 'New codes could not be made. Check the connection, then try again.');
      recovery = r.data.codes; codesPw = pw; showCodes('New codes created. The old ones no longer work.');
    };
    if (codesPw) make(codesPw); else { codesDlg.close(); askPassword('Create new recovery codes', 'The codes you have now stop working. Enter your password to go on.', 'Create codes', make); }
  });
  $('#codes-save').addEventListener('click', e => {
    const url = URL.createObjectURL(new Blob([firm + ' recovery codes\r\nFor ' + user + '\r\n\r\n' + recovery.join('\r\n') + '\r\n'], { type: 'text/plain' }));
    const a = el('a'); a.href = url; a.download = 'Recovery codes.txt';
    document.body.append(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
    flash(e.currentTarget, 'Downloaded');
  });

  /* ---------- Settings: people. Admins add them, set their role and turn an account off. ---------- */
  const ROLE = { admin: 'Admin', partner: 'Partner', staff: 'Staff' };
  const peopleBody = $('#people-body'), personDlg = $('#person-dialog');
  let people = [], peopleState = 'loading', personEdit = null;
  async function loadPeople() {
    try { people = await getJson('/people'); peopleState = 'ready'; } catch (err) { peopleState = 'failed'; }
    if (!$('#set-people').hidden) renderPeople();
  }
  function renderPeople() {
    const head = '<div class="card-head"><div><h2>People</h2><p>Who can sign in, and what each may do. Nobody is deleted: turn an account off when someone leaves, and their name stays in the log.</p></div>' +
      '<button type="button" class="btn-solid" data-p="add">Add a person</button></div>';
    peopleBody.innerHTML = head + (peopleState === 'loading' ? '<p class="empty">Loading the people.</p>'
      : peopleState === 'failed' ? '<p class="empty">The people could not be loaded. Check the connection, then open this tab again.</p>'
      : '<table class="tbl band"><thead><tr><th>Name</th><th>Role</th><th class="opt">Two-step verification</th><th>Account</th><th class="opt">Added</th><th class="acts">Action</th></tr></thead><tbody>' +
        people.map(p => '<tr><td class="main">' + esc(p.name) + (p.id === me.id ? ' (you)' : '') + '<span class="row-sub">' + esc(p.email) + '</span></td>' +
          '<td class="tight"><span class="tag' + (p.role === 'admin' ? ' solid' : p.role === 'staff' ? ' soft' : '') + '">' + ROLE[p.role] + '</span></td>' +
          '<td class="opt tight">' + (p.twofa ? 'On' : 'Off') + '</td>' +
          '<td class="tight"><span class="state' + (p.active ? '' : ' off') + '"><i></i>' + (p.active ? 'On' : 'Turned off') + '</span></td>' +
          '<td class="opt tight">' + (p.added ? fmtDate(new Date(p.added)) : '') + '</td>' +
          '<td class="acts">' + iconBtn('p', 'edit', 'edit', 'Change ' + esc(p.name), p.id) +
            (p.twofa ? iconBtn('p', 'twofa', 'phone', 'Turn off two-step verification for ' + esc(p.name), p.id) : '') +
            iconBtn('p', 'power', 'power', (p.active ? 'Turn off the account of ' : 'Turn on the account of ') + esc(p.name), p.id, p.id === me.id) + '</td></tr>').join('') +
        '</tbody></table>');
  }
  function openPerson(p) {
    personEdit = p || null;
    $('#person-title').textContent = p ? 'Change ' + p.name : 'Add a person';
    $('#person-hint').textContent = p ? 'Leave the password empty to keep the one they have. A new password signs them out everywhere.'
      : 'They sign in with this email address and the password you set here. Tell them the password yourself: the app sends no email.';
    $('#person-name').value = p ? p.name : ''; $('#person-email').value = p ? p.email : '';
    $('#person-role').value = p ? p.role : 'staff'; $('#person-pass').value = '';
    $('#person-pass-label').textContent = p ? 'New password (optional)' : 'Password, at least ' + settings.security.pwlen + ' characters';
    $('#person-save').textContent = p ? 'Save changes' : 'Add person';
    showErr('#person-error', '');
    personDlg.showModal(); $('#person-name').focus();
  }
  async function changePerson(p, body, failed) {
    const r = await callJson('PUT', '/people/' + p.id, body);
    if (!r.ok) { toast(firstError(r, failed)); return false; }
    Object.assign(p, r.data); renderPeople();
    return true;
  }
  peopleBody.addEventListener('click', e => {
    const btn = e.target.closest('[data-p]'); if (!btn) return;
    const a = btn.dataset.p, p = people.find(x => x.id === +btn.dataset.id);
    if (a === 'add') { openPerson(null); return; }
    if (!p) return;
    if (a === 'edit') { openPerson(p); return; }
    if (a === 'twofa') askConfirm('Turn off two-step verification for ' + p.name + '?', 'Do this when their phone is lost. They then sign in with their password only, and can turn it on again themselves.',
      () => changePerson(p, { twofa_off: true }, 'It could not be turned off. Check the connection, then try again.'), 'Turn off');
    if (a === 'power') {
      if (p.active) askConfirm('Turn off the account of ' + p.name + '?', 'They are signed out everywhere and cannot sign in. Their chats and their name in the log stay. You can turn the account on again.',
        () => changePerson(p, { active: false }, 'The account could not be turned off. Check the connection, then try again.'), 'Turn off');
      else changePerson(p, { active: true }, 'The account could not be turned on. Check the connection, then try again.');
    }
  });
  $('#person-cancel').addEventListener('click', () => personDlg.close());
  $('#person-form').addEventListener('submit', async e => {
    e.preventDefault();
    const body = { name: $('#person-name').value.trim(), email: $('#person-email').value.trim(), role: $('#person-role').value };
    const pw = $('#person-pass').value;
    if (pw || !personEdit) body.password = pw;
    const r = personEdit ? await callJson('PUT', '/people/' + personEdit.id, body) : await callJson('POST', '/people', body);
    if (!r.ok) { showErr('#person-error', firstError(r, 'This could not be saved. Check the connection, then try again.')); return; }
    if (personEdit) Object.assign(personEdit, r.data); else people.push(r.data);
    people.sort((x, y) => x.name.localeCompare(y.name));
    personDlg.close(); renderPeople();
  });

  /* The people on a case. It matters while the firm limits case folders to them (Settings, Security). */
  const membersDlg = $('#members-dialog');
  let membersCase = null;
  const mayPickPeople = c => settings.security.caseaccess === 'members' && (me.admin || me.role === 'partner' || c.owner === me.id);
  function openMembers(c) {
    membersCase = c;
    $('#members-title').textContent = 'People on “' + c.name + '”';
    $('#members-hint').textContent = 'Tick the staff who work on this case. Admins, partners and whoever registered the case can always open it.';
    const staff = people.filter(p => p.role === 'staff' && p.active !== false && p.id !== c.owner);
    $('#members-list').innerHTML = staff.length
      ? staff.map(p => '<label class="check"><input type="checkbox" value="' + p.id + '"' + ((c.people || []).includes(p.id) ? ' checked' : '') + '><span>' + esc(p.name) + '</span></label>').join('')
      : '<p class="empty">There are no other staff to add. Admins add people in Settings, on the People tab.</p>';
    showErr('#members-error', '');
    membersDlg.showModal();
  }
  $('#members-cancel').addEventListener('click', () => membersDlg.close());
  $('#members-form').addEventListener('submit', async e => {
    e.preventDefault();
    const c = membersCase, ids = $$('#members-list input:checked').map(i => +i.value);
    const r = await callJson('PUT', '/cases/' + c.id + '/people', { user_ids: ids });
    if (!r.ok) { showErr('#members-error', firstError(r, 'This could not be saved. Check the connection, then try again.')); return; }
    c.people = r.data.people;
    membersDlg.close(); renderCases();
  });

  /* ---------- Deleting a chat ---------- */
  function deleteChat(c) {
    if (!c || !c.id) return;
    askConfirm('Delete “' + c.title + '”?', 'Its questions and answers are deleted for good, with the files that were uploaded only to this chat. Files in a case folder stay. This cannot be undone.', async () => {
      const r = await callJson('DELETE', '/chats/' + c.id, {});
      if (!r.ok) { toast('“' + c.title + '” could not be deleted. Check the connection, then try again.'); return; }
      if (chats.includes(c)) chats.splice(chats.indexOf(c), 1);
      if (kbView.name === 'chat' && kbView.id === c.id) kbView = { name: 'list' };
      if (current === c) newChat(); else renderPanel();
      if (!views.search.hidden) renderHistory();
      if (!views.kb.hidden) renderKb();
    });
  }
  $('#chat-delete').addEventListener('click', () => deleteChat(current));
  $('#history').addEventListener('click', e => {
    const d = e.target.closest('[data-del]'); if (!d) return;
    e.stopPropagation();
    deleteChat(chats.find(c => c.id === +d.dataset.del));
  }, true);

  /* People who may not change the firm's settings still see them, with only their own sign-in open to change. */
  if (!canManage) {
    $$('form.set-panel').forEach(form => {
      $$('.set-lock', form).forEach(p => { p.hidden = false; });
      $$('input, select, textarea, button', form).forEach(c => { if (!c.closest('[data-own]')) c.disabled = true; });
      $('.set-save', form).hidden = true;
    });
    ['tab-templates', 'tab-log'].forEach(id => { $('#' + id).hidden = true; });
  }
  if (!me.admin) $('#tab-people').hidden = true;
  Object.keys(GROUP_OF).forEach(id => fillForm(GROUP_OF[id]));
  paintTwofa();
  applySettings();
  loadPeople();

  renderPanel();
  renderKb();
  show('home');
  $('#s-who').textContent = 'Signed in as ' + user + '.';
  loadChats();
  loadCases();
  armIdle();
  input.focus();
})();
