(function () {
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const el = (tag, cls, html) => { const e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; };
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const wait = ms => new Promise(r => setTimeout(r, calm ? 0 : ms));

  /* ---------- Sample replies. Design content only: the live app gets these from the API. ---------- */
  const c = (n, text) => '<span class="claim" data-n="' + n + '">' + text + '</span><button type="button" class="ref" data-n="' + n + '" aria-label="Source ' + n + '">' + n + '</button>';

  const NOTE = {
    ira20_1: { cite: 'Industrial Relations Act 1967 (Act 177), s 20(1)', kind: 'Statute',
      quote: 'Where a workman … considers that he has been dismissed without just cause or excuse by his employer, he may make representations in writing to the Director General to be reinstated …' },
    ieproject: { cite: 'I.E. Project Sdn Bhd v Tan Lee Seng [1987] 1 ILR 165', kind: 'Industrial Court award',
      sum: 'Sets out the test for performance dismissals: a warning, a fair chance to improve, and continued failure to improve.' },
    goon: { cite: 'Goon Kwee Phoy v J & P Coats (M) Bhd [1981] 2 MLJ 129', kind: 'Federal Court decision',
      quote: 'If the employer chooses to give a reason for the action taken by him, the duty of the Industrial Court will be to enquire whether that excuse or reason has or has not been made out.' },
    handbook: { cite: 'Employee handbook 2024.pdf, page 12', kind: 'Your file', yours: true,
      quote: 'A performance improvement plan of not less than three (3) months shall be issued before termination on grounds of performance.' },
    ea12: { cite: 'Employment Act 1955 (Act 265), s 12(2)', kind: 'Statute',
      sum: 'Minimum notice where the contract is silent: 4 weeks under two years of service, 6 weeks from two to under five years, 8 weeks from five years.' },
    ea13: { cite: 'Employment Act 1955 (Act 265), s 13(1)', kind: 'Statute',
      sum: 'Either party may end the contract without notice by paying the other the wages that would have been earned during the notice period.' },
    ira20_1a: { cite: 'Industrial Relations Act 1967 (Act 177), s 20(1A)', kind: 'Statute',
      quote: 'The Director General shall not entertain any representations under subsection (1) unless such representations are filed within sixty days of the dismissal …' },
    la6: { cite: 'Limitation Act 1953 (Act 254), s 6(1)(a)', kind: 'Statute',
      quote: '… the following actions shall not be brought after the expiration of six years from the date on which the cause of action accrued, that is to say: (a) actions founded on a contract or on tort …' },
    roc18: { cite: 'Rules of Court 2012, Order 18 rule 2', kind: 'Rules of Court',
      sum: 'A defendant who has entered an appearance serves the defence within 14 days after the time limited for appearing, or after the statement of claim is served, whichever is later.' },
    roc92: { cite: 'Rules of Court 2012, Order 92 rule 1', kind: 'Rules of Court',
      sum: 'Documents used in court are to be in the national language, and may be accompanied by an English translation.' },
    lo: { cite: 'Limitation Ordinance (Sabah Cap. 72) and Limitation Ordinance (Sarawak Cap. 49)', kind: 'State ordinances',
      sum: 'Sabah and Sarawak each have their own limitation periods. The Limitation Act 1953 does not apply there.' }
  };

  const REPLIES = {
    dismissal: {
      steps: ['Searching Malaysian Acts and court decisions', 'Searching your knowledge base', 'Reading 6 sources'],
      blocks: [
        { html: '<p>' + c(1, 'Yes, poor performance can justify dismissal, but only where you can show just cause or excuse.') + ' An employee who thinks the dismissal was unfair can ask to be reinstated, and it is then for the employer to prove the reason and show the process was fair.</p>', notes: ['ira20_1'] },
        { html: '<p>' + c(2, 'Before dismissing for performance, the Industrial Court generally expects three things: the employee was warned, was given a reasonable chance to improve, and still did not improve.') + ' Keep a written record of each step.</p>', notes: ['ieproject'] },
        { html: '<p>' + c(3, 'State the real reason. Once you give a reason for the dismissal, the court asks whether that reason has been made out,') + ' so a reason you cannot prove will fail.</p>', notes: ['goon'] },
        { html: '<p>' + c(4, 'Your own handbook adds a step: a performance improvement plan of at least three months before any dismissal for performance.') + ' Skipping it would weaken your position.</p>', notes: ['handbook'] },
        { html: '<p>' + c(5, 'If you go ahead, give the notice the contract requires. Where the Employment Act 1955 applies and the contract is silent, the notice cannot be shorter than the statutory minimum.') + ' ' + c(6, 'The employee then has 60 days from the dismissal to file a claim for reinstatement.') + '</p>', notes: ['ea12', 'ira20_1a'] }
      ],
      next: ['Draft a performance warning letter', 'What can the Industrial Court award?']
    },
    limitation: {
      steps: ['Searching Malaysian Acts and court decisions', 'Reading 2 sources'],
      blocks: [
        { html: '<p>' + c(1, 'In Peninsular Malaysia you have six years to sue for breach of contract.') + ' Time runs from the date the cause of action accrued. For a contract that is normally the date of the breach, not the date you found out about it.</p>', notes: ['la6'] },
        { html: '<p>' + c(2, 'Sabah and Sarawak are different. Each has its own Limitation Ordinance, with its own periods.') + ' Tell me which state the contract is connected to and I will check the period that applies.</p>', notes: ['lo'] }
      ],
      next: ['The contract is in Sabah', 'Does a part payment restart the six years?']
    },
    notice: {
      steps: ['Searching Malaysian Acts and court decisions', 'Reading 2 sources'],
      blocks: [
        { html: '<p>The notice period is whatever the employment contract says, and it must be the same for employer and employee. ' + c(1, 'If the contract says nothing, the Employment Act 1955 sets a minimum of 4, 6 or 8 weeks, depending on length of service.') + '</p>', notes: ['ea12'] },
        { html: '<p>' + c(2, 'Either side can also end the contract at once by paying wages in place of notice.') + '</p>', notes: ['ea13'] }
      ],
      next: ['Can we dismiss an employee for poor performance?']
    },
    outside: {
      steps: ['Checking the question is about Malaysian law'],
      blocks: [
        { plain: true, html: '<p>I only answer questions on Malaysian law, so I can’t advise on the law of another country.</p><p>If the employee works in Malaysia, or the contract is governed by Malaysian law, ask me about that instead.</p>' }
      ],
      next: ['What notice period applies under Malaysian law?']
    },
    defence: {
      steps: ['Reading the claim', 'Searching Malaysian Acts and court decisions', 'Writing the draft'],
      blocks: [
        { plain: true, html: '<p>Here is a first draft of the defence. Anything in square brackets needs your facts.</p>' },
        { draft: 'defence' },
        { html: '<p>' + c(1, 'Serve the defence within 14 days after the time for entering an appearance, or after the statement of claim was served, whichever is later.') + ' ' + c(2, 'In Peninsular Malaysia it is filed in Bahasa Malaysia, and an English translation may go with it.') + '</p>', notes: ['roc18', 'roc92'] }
      ],
      next: ['Discuss the defence first', 'Draft an update message to the client']
    },
    discuss: {
      steps: ['Reading the claim'],
      blocks: [
        { plain: true, html: '<p>Let’s settle the approach before I draft. Three answers will shape the defence:</p><p>1. Do you dispute owing anything at all, or only the amount?</p><p>2. Were any goods defective or short, and did you complain in writing at the time?</p><p>3. On what date were you served with the claim? The time for the defence runs from then.</p><p>Answer what you can, or tell me to draft with what is already in the case folder.</p>' }
      ],
      next: ['Draft the defence now']
    },
    lod: {
      steps: ['Searching Malaysian Acts and court decisions', 'Writing the draft'],
      blocks: [
        { plain: true, html: '<p>Here is a draft letter of demand. Anything in square brackets needs your facts.</p>' },
        { draft: 'lod' }
      ],
      next: ['Draft a defence to the claim for unpaid invoices']
    },
    clientmsg: {
      steps: ['Reading the case folder', 'Writing the draft'],
      blocks: [
        { plain: true, html: '<p>Here is an update you can send to the client by WhatsApp or email. Anything in square brackets needs your facts.</p>' },
        { draft: 'clientmsg' }
      ],
      next: ['Draft a letter of demand', 'Draft a defence to the claim for unpaid invoices']
    },
    preview: {
      steps: ['Searching Malaysian Acts and court decisions'],
      blocks: [
        { plain: true, html: '<p>This is a design preview, so only the sample questions have answers. Once the app is connected, your answer appears here with its sources in the margin.</p>' }
      ],
      next: ['Can we dismiss an employee for poor performance?', 'How long do I have to sue for breach of contract?']
    }
  };

  function pick(text) {
    const t = text.toLowerCase();
    if (/\b(singapore|indonesia|thailand|brunei|united kingdom|england|english law|american|india|australia|hong kong|philippines)\b/.test(t) && !/malaysia/.test(t)) return 'outside';
    if (/discuss|bincang/.test(t) && /defen|draft|draf|pembelaan/.test(t)) return 'discuss';
    if (/message|mesej|whatsapp|e-?mel|email/.test(t) && /draft|draf|update|kemas|client|klien|write|tulis/.test(t)) return 'clientmsg';
    if (/defen[cds]|pembelaan/.test(t)) return 'defence';
    if (/letter of demand|surat tuntutan/.test(t)) return 'lod';
    if (/poor performance|dismiss/.test(t)) return 'dismissal';
    if (/how long.*sue|limitation|time limit|breach of contract/.test(t)) return 'limitation';
    if (/notice period/.test(t)) return 'notice';
    return 'preview';
  }

  /* ---------- Shared helpers ---------- */
  const svg = d => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  const ICON = {
    folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2.5h8a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
    doc: '<path d="M7 3h7l5 5v12a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M14 3v5h5"/>',
    upload: '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
    back: '<path d="m14 6-6 6 6 6"/>',
    user: '<circle cx="12" cy="8" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
    chev: '<path d="m6 9 6 6 6-6"/>'
  };
  let firm = 'A.R Majidi & Co';
  const who = kind => el('div', 'who ' + kind, kind === 'you'
    ? '<span class="av you">' + svg(ICON.user) + '</span>You'
    : '<span class="av ai holo" aria-hidden="true"><span>ARM</span></span>' + esc(firm) + ' assistant');
  const plural = (n, w) => n + ' ' + w + (n === 1 ? '' : 's');
  const esc = v => String(v).replace(/[&<>"]/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch]));
  const DAY = 86400000;
  const ago = n => new Date(Date.now() - n * DAY);
  const startOf = d => new Date(d).setHours(0, 0, 0, 0);
  const daysAgo = d => Math.round((startOf(new Date()) - startOf(d)) / DAY);
  const fmtDate = d => d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  const relDay = d => { const n = daysAgo(d); return n <= 0 ? 'Today' : n === 1 ? 'Yesterday' : fmtDate(d); };
  const groupOf = d => { const n = daysAgo(d); return n <= 0 ? 'Today' : n === 1 ? 'Yesterday' : n <= 7 ? 'Previous 7 days' : 'Earlier'; };
  const sizeOf = b => b < 1048576 ? Math.max(1, Math.round(b / 1024)) + ' KB' : (b / 1048576).toFixed(1) + ' MB';

  /* ---------- Sample data: cases, chat uploads and past chats ---------- */
  const doc = (name, size, days) => ({ name: name, size: size, added: ago(days), ready: true });
  let seq = 100;
  const cases = [
    { id: 1, name: 'Unpaid invoices claim', client: 'Contoh Maju Sdn Bhd', authority: 'Sessions Court, Kuala Lumpur', number: 'WA-B52NCC-123-03/2026', updated: ago(0), files: [
      doc('Letter of demand, unpaid invoices.pdf', '184 KB', 0),
      doc('Statement of account, January to June.xlsx', '42 KB', 0),
      doc('Supply agreement 2023.pdf', '1.3 MB', 2) ] },
    { id: 2, name: 'Jalan Ampang tenancy', client: 'Puan Aminah (sample client)', authority: '', number: '', updated: ago(1), files: [
      doc('Tenancy agreement, Jalan Ampang.docx', '96 KB', 1),
      doc('Inventory list.pdf', '210 KB', 1) ] },
    { id: 3, name: 'Poor performance dismissal', client: 'Contoh Maju Sdn Bhd', authority: 'Industrial Court, Kuala Lumpur', number: '4/4-123/26', updated: ago(14), files: [
      doc('Employee handbook 2024.pdf', '2.1 MB', 14) ] }
  ];
  const chats = [
    { id: 1, title: 'Dismissal for poor performance', at: ago(0), turns: [
      { text: 'Can we dismiss an employee for poor performance?', used: [{ type: 'folder', name: 'Poor performance dismissal', count: 1 }], key: 'dismissal' } ] },
    { id: 2, title: 'Time limit to sue on the supply contract', at: ago(1), turns: [
      { text: 'Draft a letter of demand', used: [], key: 'lod' } ],
      archive: [ { at: ago(3), turns: [
        { text: 'How long do I have to sue for breach of contract?', used: [{ type: 'folder', name: 'Unpaid invoices claim', count: 3 }, { type: 'upload', name: 'Photo of signed delivery order.jpg', size: '142 KB', added: ago(3) }], key: 'limitation' } ] } ] },
    { id: 3, title: 'Notice period for a resignation', at: ago(5), turns: [
      { text: 'What notice period applies under Malaysian law?', used: [], key: 'notice' },
      { text: 'What is the notice period in Singapore?', used: [], key: 'outside' } ] }
  ];
  /* A long chat is split: its earlier part is archived, kept with the chat, and can be opened again. */
  const ARCHIVE_AFTER = 6;   /* stands in for the token limit in this preview */
  const allTurns = c => (c.archive || []).reduce((list, part) => list.concat(part.turns), []).concat(c.turns);
  function chatFiles(c) {
    const seen = [], out = [];
    const take = (turns, part) => turns.forEach(t => t.used.forEach(a => {
      if (a.type !== 'upload' || seen.includes(a.name)) return;
      seen.push(a.name); out.push({ a: a, part: part });
    }));
    (c.archive || []).forEach((part, i) => take(part.turns, 'Archived part ' + (i + 1)));
    take(c.turns, 'Current part');
    return out;
  }
  let current = null;
  let attachments = [];
  let panelOpen = true;

  /* Sample drafts. Design content only: the live app gets these from the API. */
  const DRAFTS = {
    defence: {
      title: 'Defence, first draft',
      file: 'Defence - unpaid invoices claim (draft).doc',
      html: `<p class="c">IN THE SESSIONS COURT AT KUALA LUMPUR<br>IN THE FEDERAL TERRITORY OF KUALA LUMPUR, MALAYSIA<br>CIVIL SUIT NO: WA-B52NCC-123-03/2026</p>
<p class="c">BETWEEN</p>
<p class="c">[PLAINTIFF’S NAME] … PLAINTIFF</p>
<p class="c">AND</p>
<p class="c">[DEFENDANT’S NAME] … DEFENDANT</p>
<p class="c"><strong>DEFENCE</strong></p>
<p>1. Save as expressly admitted below, the Defendant denies each and every allegation in the Statement of Claim as if each were set out and traversed in turn.</p>
<p>2. Paragraphs [1] and [2] of the Statement of Claim are admitted.</p>
<p>3. The Defendant admits that it entered into the supply agreement dated [date] with the Plaintiff, and will refer to its full terms at trial.</p>
<p>4. Paragraph [5] of the Statement of Claim is denied. The goods delivered under invoices [numbers] were [short / defective], in that [particulars]. The Defendant notified the Plaintiff in writing on [date].</p>
<p>5. Further or in the alternative, the Defendant has paid RM[amount] towards the invoices, which the Plaintiff has failed to credit.</p>
<p>6. The Defendant denies that it owes the Plaintiff RM[amount] or any sum, and denies that the Plaintiff is entitled to interest or to any of the relief claimed.</p>
<p>7. [If it applies] The Defendant will set off against any sum found due the loss it suffered from the defective goods, particulars of which are [particulars].</p>
<p>WHEREFORE the Defendant prays that the Plaintiff’s claim be dismissed with costs.</p>
<p>Dated [date]</p>
<p>……………………………………<br>Solicitors for the Defendant</p>
<p>This Defence is filed by Messrs A.R Majidi &amp; Co, solicitors for the Defendant, whose address for service is [address].</p>`
    },
    clientmsg: {
      title: 'Update message to the client (WhatsApp or email)',
      file: 'Client update message (draft).doc',
      html: `<p>Assalamualaikum / Salam sejahtera [nama klien],</p>
<p>Makluman terkini: draf pembelaan bagi tuntutan invois tertunggak telah siap disediakan. Kami BELUM memfailkannya.</p>
<p>Sebelum pembelaan difailkan, mohon hantar kepada kami:<br>1. Salinan invois dan nota serahan yang dipertikaikan;<br>2. Bukti bayaran yang telah dibuat (resit, slip pindahan wang atau penyata bank);<br>3. Sebarang surat atau mesej aduan kepada pembekal mengenai barang yang rosak atau tidak cukup.</p>
<p>PERINGATAN: Sekiranya pihak plaintif atau peguam mereka menghubungi tuan, atau tuan menerima sebarang dokumen mahkamah, sila hantar kepada kami dengan segera. Jangan balas sendiri.</p>
<p>Sebaik sahaja dokumen di atas kami terima, kami akan memuktamadkan pembelaan dan memaklumkan tarikh pemfailan.</p>
<p>Terima kasih.<br>A.R Majidi &amp; Co</p>`
    },
    lod: {
      title: 'Letter of demand, first draft',
      file: 'Letter of demand (draft).doc',
      html: `<p>Our ref: [reference]<br>Date: [date]</p>
<p>BY A.R. REGISTERED POST AND EMAIL</p>
<p>[Recipient’s name]<br>[Address]</p>
<p>Dear Sirs,</p>
<p><strong>DEMAND FOR PAYMENT OF RM[amount]: UNPAID INVOICES</strong></p>
<p>1. We act for [client’s name] (“our client”).</p>
<p>2. Our client supplied goods to you under the supply agreement dated [date]. Invoices [numbers], totalling RM[amount], remain unpaid although payment fell due on [date].</p>
<p>3. We are instructed to demand, and hereby demand, payment of RM[amount] within fourteen (14) days of the date of this letter.</p>
<p>4. If payment is not received in full by then, our client will start legal proceedings against you without further notice, and will claim interest and costs.</p>
<p>Yours faithfully,</p>
<p>A.R Majidi &amp; Co</p>`
    }
  };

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
    if (name === 'home') $('#slot-home').append(composer, fineprint);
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
    renderPanel();
    show('home');
    window.scrollTo(0, 0);
    input.focus();
  }

  /* Resume: put a past chat back on screen, ready for the next question. */
  function openChat(c) {
    current = c;
    thread.innerHTML = '';
    archiveBars(c);
    c.turns.forEach(t => renderTurn(t, false));
    syncChatFiles();
    titleInput.value = c.title;
    renderPanel();
    show('chat');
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

  /* ---------- Chat title: click, type, done ---------- */
  let titleBefore = '';
  titleInput.addEventListener('focus', () => { titleBefore = titleInput.value; });
  titleInput.addEventListener('input', () => {
    const v = titleInput.value.trim();
    if (current && v) { current.title = v; renderPanel(); }
  });
  titleInput.addEventListener('blur', () => { if (current) titleInput.value = current.title; });
  titleInput.addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); titleInput.blur(); }
    if (e.key === 'Escape' && current) { current.title = titleBefore; renderPanel(); titleInput.blur(); }
  });

  /* ---------- Asking ---------- */
  function noteEl(key, n) {
    const d = NOTE[key];
    const note = el('div', 'note'); note.dataset.n = n; note.tabIndex = 0;
    let body = '<p class="cite">' + d.cite + '</p><p class="kind' + (d.yours ? ' yours' : '') + '">' + d.kind + '</p>';
    let more = '';
    if (d.quote) more += '<blockquote><span>“' + d.quote + '”</span></blockquote>';
    if (d.sum) more += '<p class="sum">' + d.sum + '</p>';
    note.innerHTML = '<span class="num">' + n + '</span><div>' + body + '</div>' + (more ? '<div class="more">' + more + '</div>' : '');
    return note;
  }

  /* Draws one question and its answer. live = the answer arrives step by step; otherwise it is shown at once. */
  async function renderTurn(t, live, into) {
    const reply = REPLIES[t.key];
    const turn = el('article', 'turn' + (live ? ' enter' : ''));
    const q = el('div', 'blk'); const qin = el('div'); const h = el('h2', 'question'); h.textContent = t.text; qin.append(who('you'), h);
    if (t.used.length) { const r = el('div', 'q-attached'); t.used.forEach(a => r.append(chipEl(a))); qin.append(r); }
    q.append(qin);
    const speaker = who('ai');
    turn.append(q, speaker);
    (into || thread).append(turn);

    if (live) {
      suggest([]);
      const status = el('div', 'status', '<i></i><span></span>');
      speaker.classList.add('is-working');
      turn.append(status);
      turn.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
      const steps = reply.steps.slice();
      if (t.key !== 'outside') {
        const single = t.used.filter(a => a.type !== 'folder');
        if (single.length) steps.splice(1, 0, single.length === 1 ? 'Reading ' + single[0].name : 'Reading ' + single.length + ' attached files');
        t.used.filter(a => a.type === 'folder').forEach(a => steps.splice(1, 0, 'Reading ' + plural(a.count, 'file') + ' from “' + a.name + '”'));
      }
      for (const step of steps) { status.lastChild.textContent = step; await wait(750); }
      status.remove(); speaker.classList.remove('is-working');
    }

    let n = 0;
    for (const b of reply.blocks) {
      const blk = el('div', 'blk ans' + (b.draft ? ' full' : '') + (live ? ' enter' : ''));
      const txt = b.draft ? draftEl(b.draft) : el('div', 'txt' + (b.plain ? ' plain' : ''), b.html);
      const notes = el('aside', 'notes');
      (b.notes || []).forEach(key => notes.append(noteEl(key, ++n)));
      if (notes.children.length) notes.setAttribute('aria-label', 'Sources for this paragraph');
      if (b.draft) blk.append(txt); else blk.append(txt, notes);
      turn.append(blk);
      if (live) await wait(320);
    }
    if (!into) suggest(reply.next);
  }

  /* Suggested next questions for the latest answer, kept right above the question box. */
  function suggest(list) {
    const box = $('#suggest'); box.innerHTML = '';
    (list || []).forEach(x => { const b = el('button', 'chip'); b.type = 'button'; b.textContent = x; b.dataset.ask = x; box.append(b); });
  }

  let busy = false;
  async function ask(text) {
    text = text.trim();
    if (!text || busy) return;
    busy = true;
    const used = attachments.slice();
    if (!current) {
      current = { id: ++seq, title: text.length > 70 ? text.slice(0, 67).trimEnd() + '…' : text, at: new Date(), turns: [], archive: [] };
      thread.innerHTML = '';
    } else {
      chats.splice(chats.indexOf(current), 1);
      current.at = new Date();
    }
    chats.unshift(current);
    titleInput.value = current.title;
    const t = { text: text, used: used, key: pick(text) };
    current.turns.push(t);
    logEvent('Chat', 'Asked a question', current.title);
    if (current.turns.length > ARCHIVE_AFTER) {
      (current.archive = current.archive || []).push({ at: new Date(), turns: current.turns.splice(0, current.turns.length - 1) });
      thread.innerHTML = ''; archiveBars(current);
      logEvent('Chat', 'Archived the earlier part of a chat', current.title);
    }
    syncChatFiles();
    show('chat');
    input.value = ''; sync(); clearAttached(); renderPanel();
    await renderTurn(t, true);
    busy = false;
  }

  composer.addEventListener('submit', e => { e.preventDefault(); ask(input.value); });
  input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(input.value); } });
  function sync() {
    send.disabled = !input.value.trim();
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 192) + 'px';
  }
  input.addEventListener('input', sync);

  document.addEventListener('click', e => {
    const a = e.target.closest('[data-ask]'); if (a) { ask(a.dataset.ask); return; }
    const o = e.target.closest('[data-chat]');
    if (o) { const c = chats.find(x => x.id === +o.dataset.chat); if (c) openChat(c); return; }
    const d = e.target.closest('[data-d]'); if (d) { draftAction(d); return; }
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
  function chipEl(a, onRemove) {
    const chip = el('span', 'attached', a.thumb ? '' : svg(a.type === 'folder' ? ICON.folder : ICON.doc));
    if (a.thumb) { const im = el('img'); im.src = a.thumb; im.alt = ''; chip.append(im); }
    const name = el('span'); name.textContent = a.type === 'folder' ? a.name + ', ' + plural(a.count, 'file') : a.name;
    chip.append(name);
    if (onRemove) {
      const x = el('button'); x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', 'Remove ' + a.name);
      x.addEventListener('click', onRemove); chip.append(x);
    }
    return chip;
  }
  function renderAttached() {
    slot.innerHTML = '';
    attachments.forEach((a, i) => slot.append(chipEl(a, () => { attachments.splice(i, 1); renderAttached(); })));
  }
  function addAttachment(a) {
    if (!attachments.some(x => x.type === a.type && x.name === a.name)) attachments.push(a);
    renderAttached();
  }
  function clearAttached() { attachments = []; renderAttached(); file.value = ''; attachNote.hidden = true; }

  /* Files reach a question three ways: the + button, a paste, or a drop. The same limits apply to each. */
  const TYPES = ['pdf', 'docx', 'xlsx', 'xls', 'pptx', 'ppt', 'csv', 'txt', 'md', 'png', 'jpg', 'jpeg'];
  const MAX_FILES = 10, MB = 1048576;
  const attachNote = $('#attach-note');
  let pasted = 0;
  function attachFiles(list) {
    const wrongType = [], tooBig = []; let overCount = false;
    Array.from(list).forEach(f => {
      const ext = (f.name.includes('.') ? f.name.split('.').pop() : '').toLowerCase();
      const isImage = /^image\/(png|jpeg)$/.test(f.type);
      const name = isImage && /^image\.\w+$/i.test(f.name) ? 'Pasted image ' + (++pasted) + '.' + ext : f.name;
      if (!TYPES.includes(ext)) wrongType.push(f.name);
      else if (f.size > (ext === 'pdf' ? 30 : 5) * MB) tooBig.push(f.name);
      else if (attachments.filter(a => a.type === 'upload').length >= MAX_FILES) overCount = true;
      else addAttachment({ type: 'upload', name: name, size: sizeOf(f.size), added: new Date(), thumb: isImage ? URL.createObjectURL(f) : '' });
    });
    const quote = names => names.map(n => '“' + n + '”').join(', ');
    const msg = [];
    if (wrongType.length) msg.push('Not added: ' + quote(wrongType) + '. Attach PDF, Word, Excel, PowerPoint, CSV, TXT, MD, PNG or JPG files.');
    if (tooBig.length) msg.push('Not added: ' + quote(tooBig) + '. A PDF can be up to 30 MB, other files up to 5 MB.');
    if (overCount) msg.push('A question takes up to ' + MAX_FILES + ' files, so the rest were left out.');
    attachNote.textContent = msg.join(' ');
    attachNote.hidden = !msg.length;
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
  function openMenu(panel) {
    menu.innerHTML = '';
    const back = () => menuItem(ICON.back, 'Back', '', () => openMenu('main'));
    const done = a => { addAttachment(a); closeMenu(); input.focus(); };
    const filled = cases.filter(c => c.files.length);
    if (panel === 'docs') {
      menu.append(back());
      filled.forEach(c => {
        menu.append(menuHead(c.name));
        c.files.forEach(d => menu.append(menuItem(ICON.doc, d.name, '', () => done({ type: 'doc', name: d.name }))));
      });
    } else {
      menu.append(menuItem(ICON.upload, 'Upload new files', '', () => { closeMenu(); file.click(); }));
      menu.append(el('hr'), menuHead('From my knowledge base, no upload needed'));
      menu.append(menuItem(ICON.folder, 'Import case folder', plural(filled.length, 'case'), () => { closeMenu(); openPicker(); }));
      menu.append(menuItem(ICON.doc, 'Import documents', '', () => openMenu('docs')));
      menu.append(el('p', 'menu-foot', 'Up to ' + MAX_FILES + ' files a question. A PDF can be up to 30 MB, other files up to 5 MB. You can also paste an image or drop files onto the box.'));
    }
    if (panel !== 'main' && !filled.length) menu.append(el('p', 'menu-empty', 'No case files yet. Add them in My knowledge base first.'));
    menu.hidden = false; attachBtn.setAttribute('aria-expanded', 'true');
    $('button', menu).focus();
  }
  function closeMenu() { menu.hidden = true; attachBtn.setAttribute('aria-expanded', 'false'); }
  attachBtn.addEventListener('click', e => { e.stopPropagation(); closeScope(); if (menu.hidden) openMenu('main'); else closeMenu(); });
  document.addEventListener('click', e => { if (!menu.hidden && !menu.contains(e.target)) closeMenu(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { closeMenu(); attachBtn.focus(); } });

  /* ---------- My knowledge base: cases, their files, and chat uploads ---------- */
  const kbBody = $('#kb-body'), kbFile = $('#kb-file');
  let kbView = { name: 'list' };
  let uploadTarget = null;
  const state = f => f.ready ? '<span class="state"><i></i>Ready</span>' : '<span class="state reading"><i></i>Reading</span>';

  function renderKb() {
    const c = kbView.name === 'case' ? cases.find(x => x.id === kbView.id) : null;
    if (c) {
      kbBody.innerHTML =
        '<nav class="crumbs" aria-label="Breadcrumb"><button type="button" class="link" data-act="back">My knowledge base</button><span aria-hidden="true">/</span><span>' + esc(c.name) + '</span></nav>' +
        '<h1 class="view-title">' + esc(c.name) + '</h1>' +
        '<dl class="facts">' +
          '<div><dt>Client</dt><dd>' + esc(c.client || 'Not set') + '</dd></div>' +
          '<div><dt>Case number</dt><dd>' + esc(c.number || 'Not set') + '</dd></div>' +
          '<div><dt>Court or authority</dt><dd>' + esc(c.authority || 'Not set') + '</dd></div>' +
        '</dl>' +
        '<div class="kb-actions"><button type="button" class="btn-solid" data-act="case-upload">Upload files</button>' +
        '<button type="button" class="btn tall" data-act="case-chat"' + (c.files.length ? '' : ' disabled') + '>Start a chat with this case</button>' +
        '<button type="button" class="btn tall" data-act="case-open">Open the case workflow</button></div>' +
        (c.files.length
          ? '<table class="tbl"><thead><tr><th>File</th><th class="opt">Added</th><th class="opt">Size</th><th>Ready for chat</th></tr></thead><tbody>' +
            c.files.map(f => '<tr><td>' + esc(f.name) + '</td><td class="tight opt">' + relDay(f.added) + '</td><td class="tight opt">' + esc(f.size) + '</td><td class="tight">' + state(f) + '</td></tr>').join('') +
            '</tbody></table>'
          : '<p class="empty">No files yet. Upload the documents for this case, several at a time if you like.</p>');
      return;
    }
    const ch = kbView.name === 'chat' ? chats.find(x => x.id === kbView.id) : null;
    if (ch) {
      const files = chatFiles(ch);
      kbBody.innerHTML =
        '<nav class="crumbs" aria-label="Breadcrumb"><button type="button" class="link" data-act="back">My knowledge base</button><span aria-hidden="true">/</span><span>Chat folders</span><span aria-hidden="true">/</span><span>' + esc(ch.title) + '</span></nav>' +
        '<h1 class="view-title">' + esc(ch.title) + '</h1>' +
        '<p class="lede">The images and files from this chat. They stay here even after the earlier part of the chat is archived.</p>' +
        '<div class="kb-actions"><button type="button" class="btn-solid" data-chat="' + ch.id + '">Open this chat</button></div>' +
        (files.length ? fileTable(files, false) : '<p class="empty">This chat has no files.</p>');
      return;
    }
    const withFiles = chats.filter(k => chatFiles(k).length);
    kbView = { name: 'list' };
    kbBody.innerHTML =
      '<h1 class="view-title">My knowledge base</h1>' +
      '<p class="lede">Every case registered under Case has a folder here for its documents. In a chat, import the folder and the assistant reads it directly, with no second upload.</p>' +
      '<div class="kb-actions"><button type="button" class="btn-solid" data-act="upload">Upload files</button></div>' +
      (cases.length
        ? '<table class="tbl"><thead><tr><th>Case</th><th class="opt">Case number</th><th>Files</th><th class="opt">Last updated</th></tr></thead><tbody>' +
          cases.map(k => '<tr><td><button type="button" class="link" data-case="' + k.id + '">' + esc(k.name) + '</button><span class="row-sub">' + esc(k.client || 'Client not set') + '</span></td>' +
            '<td class="tight opt">' + esc(k.number || 'Not set') + '</td><td class="tight">' + k.files.length + '</td><td class="tight opt">' + relDay(k.updated) + '</td></tr>').join('') +
          '</tbody></table>'
        : '<p class="empty">No case folders yet. Register a case under Case, then add its documents here.</p>') +
      '<h2 class="section-title">Chat folders</h2>' +
      '<p class="kb-hint">Every image and file pasted or uploaded in a chat is kept in that chat’s folder. Open the chat to use them again.</p>' +
      (withFiles.length
        ? '<table class="tbl"><thead><tr><th>Chat</th><th>Files</th><th class="opt">Last updated</th></tr></thead><tbody>' +
          withFiles.map(k => '<tr><td><button type="button" class="link" data-chatfolder="' + k.id + '">' + esc(k.title) + '</button><span class="row-sub">' + plural(allTurns(k).length, 'question') + ((k.archive || []).length ? ', earlier part archived' : '') + '</span></td>' +
            '<td class="tight">' + chatFiles(k).length + '</td><td class="tight opt">' + relDay(k.at) + '</td></tr>').join('') +
          '</tbody></table>'
        : '<p class="empty">Nothing yet. Paste an image or drop a file into a chat, and its folder appears here.</p>');
  }

  /* New files show as Reading for a moment, then Ready. */
  function addFiles(c, items) {
    c.files = items.concat(c.files); c.updated = new Date();
    logEvent('Files', 'Uploaded ' + plural(items.length, 'file'), c.name);
    cases.splice(cases.indexOf(c), 1); cases.unshift(c);
    kbView = { name: 'case', id: c.id }; renderKb();
    setTimeout(() => { items.forEach(i => { i.ready = true; }); if (!views.kb.hidden) renderKb(); }, calm ? 0 : 1800);
  }

  const caseDlg = $('#case-dialog'), caseForm = $('#case-form');
  const dlg = $('#folder-dialog'), fname = $('#folder-name');
  let pending = [];

  kbBody.addEventListener('click', e => {
    const open = e.target.closest('[data-case]');
    if (open) { kbView = { name: 'case', id: +open.dataset.case }; renderKb(); window.scrollTo(0, 0); return; }
    const folder = e.target.closest('[data-chatfolder]');
    if (folder) { kbView = { name: 'chat', id: +folder.dataset.chatfolder }; renderKb(); window.scrollTo(0, 0); return; }
    const act = e.target.closest('[data-act]'); if (!act) return;
    const a = act.dataset.act, c = cases.find(x => x.id === kbView.id);
    if (a === 'back') { kbView = { name: 'list' }; renderKb(); }
    if (a === 'case-open' && c) openCase(c.id);
    if (a === 'upload') { uploadTarget = null; kbFile.click(); }
    if (a === 'case-upload' && c) { uploadTarget = c.id; kbFile.click(); }
    if (a === 'case-chat' && c) { newChat(); addAttachment({ type: 'folder', name: c.name, count: c.files.length }); }
  });

  kbFile.addEventListener('change', () => {
    const items = Array.from(kbFile.files).map(f => ({ name: f.name, size: sizeOf(f.size), added: new Date(), ready: false }));
    kbFile.value = '';
    if (!items.length) return;
    const target = cases.find(x => x.id === uploadTarget);
    if (target) { addFiles(target, items); return; }
    /* Uploaded from the main list: ask which case folder the files belong to. */
    pending = items;
    $('#folder-title').textContent = 'Save ' + plural(items.length, 'file') + ' to a case folder';
    const list = $('#picked'); list.innerHTML = '';
    items.forEach(i => { const li = el('li'); const n = el('span'); n.textContent = i.name; const m = el('span', 'row-meta'); m.textContent = i.size; li.append(n, m); list.append(li); });
    const ex = $('#existing'); ex.innerHTML = '';
    if (cases.length) {
      ex.append('Or add to an existing case:');
      cases.forEach(k => { const b = el('button', 'chip'); b.type = 'button'; b.textContent = k.name; b.addEventListener('click', () => { fname.value = k.name; fname.focus(); }); ex.append(b); });
    }
    fname.value = '';
    dlg.showModal(); fname.focus();
  });

  $('#folder-form').addEventListener('submit', e => {
    e.preventDefault();
    const name = fname.value.trim();
    if (!name) { fname.focus(); return; }
    let c = cases.find(x => x.name.toLowerCase() === name.toLowerCase());
    if (!c) { c = { id: ++seq, name: name, client: '', authority: '', number: '', updated: new Date(), files: [] }; cases.unshift(c); }
    const items = pending; pending = [];
    dlg.close();
    addFiles(c, items);
  });
  $('#folder-cancel').addEventListener('click', () => { pending = []; dlg.close(); });

  caseForm.addEventListener('submit', e => {
    e.preventDefault();
    const v = id => $('#' + id).value.trim();
    if (!v('case-client') || !v('case-name')) return;
    const c = { id: ++seq, name: v('case-name'), client: v('case-client'), authority: v('case-authority'), number: v('case-number'), updated: new Date(), files: [] };
    cases.unshift(c);
    const t = templates.find(x => x.id === +$('#case-tpl').value);
    if (t) startFlow(c, t);
    logEvent('Case', 'Registered a case', c.name + (t ? ', workflow ' + t.name : ''));
    caseDlg.close();
    openCase(c.id);
  });
  $('#case-cancel').addEventListener('click', () => caseDlg.close());

  /* ---------- Chat history ---------- */
  function renderHistory() {
    const raw = $('#search-input').value.trim(), term = raw.toLowerCase();
    const hits = chats.filter(c => !term || c.title.toLowerCase().includes(term) || allTurns(c).some(t => t.text.toLowerCase().includes(term)));
    const box = $('#history'), empty = $('#search-empty');
    box.innerHTML = '';
    ['Today', 'Yesterday', 'Previous 7 days', 'Earlier'].forEach(g => {
      const list = hits.filter(c => groupOf(c.at) === g);
      if (!list.length) return;
      const sec = el('section', 'hist-group'); const h = el('h2'); h.textContent = g; const ul = el('ul', 'hist');
      list.forEach(c => {
        const names = [];
        allTurns(c).forEach(t => t.used.forEach(a => { if (a.type === 'folder' && !names.includes(a.name)) names.push(a.name); }));
        const sub = plural(allTurns(c).length, 'question') + (names.length ? ', using ' + names.join(' and ') : '') + ((c.archive || []).length ? ', earlier part archived' : '');
        const li = el('li'); const b = el('button'); b.type = 'button'; b.dataset.chat = c.id;
        b.innerHTML = '<span><span class="h-title">' + esc(c.title) + '</span><span class="h-sub">' + esc(sub) + '</span></span><span class="row-meta">' + fmtDate(c.at) + '</span>';
        li.append(b); ul.append(li);
      });
      sec.append(h, ul); box.append(sec);
    });
    empty.hidden = !!hits.length;
    if (!hits.length) empty.textContent = chats.length
      ? 'No past chat matches “' + raw + '”. Try a word from the question you asked.'
      : 'No chats yet. Ask a question on Home to start one.';
  }
  $('#search-input').addEventListener('input', renderHistory);

  /* ---------- Drafts: copy, download as a Word file, fold away ---------- */
  function draftEl(key) {
    const d = DRAFTS[key];
    const box = el('div', 'draft'); box.dataset.draft = key;
    box.innerHTML = '<div class="draft-head">' + svg(ICON.doc) + '<span class="draft-title">' + esc(d.title) + '</span>' +
      '<button type="button" data-d="copy">Copy</button><button type="button" data-d="download">Download</button>' +
      '<button type="button" class="d-toggle" data-d="toggle" aria-expanded="true" aria-label="Show or hide the draft">' + svg(ICON.chev) + '</button></div>' +
      '<div class="draft-body legal" tabindex="0" role="group" aria-label="' + esc(d.title) + '">' + d.html + '</div>';
    return box;
  }
  function flash(btn, text) {
    if (!btn.dataset.label) btn.dataset.label = btn.textContent;
    btn.textContent = text;
    clearTimeout(btn.timer);
    btn.timer = setTimeout(() => { btn.textContent = btn.dataset.label; }, 1600);
  }
  async function draftAction(btn) {
    const box = btn.closest('.draft'), body = $('.draft-body', box), d = DRAFTS[box.dataset.draft];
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
      const a = el('a'); a.href = url; a.download = d.file;
      document.body.append(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 2000);
      flash(btn, 'Downloaded');
      logEvent('Chat', 'Downloaded a draft', d.title);
    }
  }

  /* ---------- Import case folders: tick the cases to bring into the chat ---------- */
  const pickDlg = $('#pick-dialog'), pickBody = $('#pick-body');
  const hasFolder = () => attachments.some(a => a.type === 'folder');
  function pickSync() {
    const n = $$('input:checked', pickBody).length;
    $('#pick-count').textContent = n ? plural(n, 'folder') + ' selected' : 'No folder selected';
    $('#pick-clear').disabled = !n;
    $('#pick-ok').disabled = !n && !hasFolder();
  }
  function openPicker() {
    pickBody.innerHTML = cases.length
      ? '<table class="tbl"><thead><tr><th aria-label="Select"></th><th>Case</th><th class="opt">Case number</th><th>Files</th><th class="opt">Last updated</th></tr></thead><tbody>' +
        cases.map(k => {
          const on = attachments.some(a => a.type === 'folder' && a.name === k.name);
          return '<tr><td><input type="checkbox" id="pk-' + k.id + '" value="' + k.id + '"' + (k.files.length ? '' : ' disabled') + (on ? ' checked' : '') + '></td>' +
            '<td><label for="pk-' + k.id + '">' + esc(k.name) + '</label><span class="row-sub">' + esc(k.client || 'Client not set') + '</span></td>' +
            '<td class="tight opt">' + esc(k.number || 'Not set') + '</td><td class="tight">' + (k.files.length || 'No files yet') + '</td><td class="tight opt">' + relDay(k.updated) + '</td></tr>';
        }).join('') + '</tbody></table>'
      : '<p class="empty">No cases yet. Register a case in My knowledge base first.</p>';
    pickSync();
    pickDlg.showModal();
  }
  pickBody.addEventListener('change', pickSync);
  $('#pick-clear').addEventListener('click', () => { $$('input:checked', pickBody).forEach(i => { i.checked = false; }); pickSync(); });
  $('#pick-cancel').addEventListener('click', () => pickDlg.close());
  $('#pick-form').addEventListener('submit', e => {
    e.preventDefault();
    const ids = $$('input:checked', pickBody).map(i => +i.value);
    attachments = attachments.filter(a => a.type !== 'folder');
    cases.filter(k => ids.includes(k.id)).forEach(k => attachments.push({ type: 'folder', name: k.name, count: k.files.length }));
    renderAttached();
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
  function fileTable(files, canAttach) {
    return '<table class="tbl"><thead><tr><th>File</th><th class="opt">Added</th><th class="opt">Size</th><th>Part of the chat</th>' + (canAttach ? '<th></th>' : '') + '</tr></thead><tbody>' +
      files.map((f, i) => '<tr><td>' + (f.a.thumb ? '<img src="' + f.a.thumb + '" alt="">' : '') + esc(f.a.name) + '</td>' +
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
    optional: false, needFile: false, attach: '', docType: '', outcomes: [], judgment: false, appeal: false }, o);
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
    check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>'
  };
  const iconBtn = (attr, act, icon, label, id, off) => '<button type="button" class="icon-btn" data-' + attr + '="' + act + '" data-id="' + id + '" aria-label="' + label + '" title="' + label + '"' + (off ? ' disabled' : '') + '>' + svg(GLYPH[icon]) + '</button>';
  const options = (list, sel) => list.map(o => '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(sel) ? ' selected' : '') + '>' + esc(o[1]) + '</option>').join('');
  const nameIn = (steps, id) => { const x = steps.find(y => y.id === id); return x ? x.name : ''; };
  const fromText = (steps, st) => 'after ' + (st.from !== 'start' && nameIn(steps, st.from) ? '“' + nameIn(steps, st.from) + '”' : 'the workflow starts');
  const gatesOf = (steps, st) => { const g = []; steps.forEach(x => x.outcomes.forEach(o => { if (o.opens.includes(st.id)) g.push({ step: x, out: o }); })); return g; };
  const stepTags = st => (st.optional ? '<span class="tag soft">Optional</span>' : '') + (st.needFile ? '<span class="tag">Attachment required</span>' : '') +
    (st.judgment ? '<span class="tag">Records the judgment</span>' : '') + (st.appeal ? '<span class="tag">Appeal deadline from judgment</span>' : '');
  const names = (steps, ids) => ids.map(i => nameIn(steps, i)).filter(Boolean).map(esc).join(', ');
  const outcomeLine = (steps, o) => '<span class="s-line"><b>' + esc(o.name) + ':</b> ' +
    ([o.opens.length ? 'opens ' + names(steps, o.opens) : '', o.skips.length ? 'skips ' + names(steps, o.skips) : ''].filter(Boolean).join('. ') || 'continues as planned') + '</span>';

  const confirmDlg = $('#confirm-dialog');
  let confirmFn = null;
  function askConfirm(title, text, fn) {
    $('#confirm-title').textContent = title; $('#confirm-text').textContent = text;
    confirmFn = fn; confirmDlg.showModal();
  }
  $('#confirm-no').addEventListener('click', () => confirmDlg.close());
  $('#confirm-yes').addEventListener('click', () => { confirmDlg.close(); if (confirmFn) confirmFn(); confirmFn = null; });

  const tplBody = $('#tpl-body');
  let tplView = { name: 'list' };
  function renderTemplates() {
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
      judgment: $('#st-judgment').checked, appeal: $('#st-appeal').checked,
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
  const samplePages = name => { let h = 0; for (let i = 0; i < name.length; i++) h = (h * 31 + name.charCodeAt(i)) % 997; return 1 + h % 14; };
  const tidyName = n => n.replace(/\.[a-z0-9]+$/i, '').replace(/[_-]+/g, ' ').trim();
  const bundleTitle = b => BUNDLES[b.type] + (b.vol.trim() ? ' (' + b.vol.trim() + ')' : '');
  function newBundle(c) {
    const resp = c.flow && c.flow.side === 'respondent';
    return { id: ++bundleSeq, type: 'idb', vol: 'Jilid 1', court: c.authority || '', number: c.number || '', p1: resp ? '' : c.client, p2: resp ? c.client : '', start: 1, rows: [], generated: null, saved: '' };
  }
  /* Reading a document is simulated here: the AI's suggestions arrive a moment later and still need checking. */
  function addRows(b, files) {
    const rows = files.map(f => ({ id: ++rowSeq, file: f.name, desc: '', date: '', part: '', pages: 0, checked: false, reading: true, src: f }));
    b.rows = b.rows.concat(rows); b.generated = null;
    const fill = () => { rows.forEach(r => { r.reading = false; r.desc = tidyName(r.file); r.date = iso(r.src.added); r.pages = r.src.pages || samplePages(r.file); }); groupParts(b); if (curBundle() === b) renderCases(); };
    if (calm) fill(); else setTimeout(fill, 1400);
  }
  const partRank = r => r.part ? 'ABC'.indexOf(r.part) : 3;
  function groupParts(b) { if (b.type === 'idb') b.rows.sort((x, y) => partRank(x) - partRank(y)); }
  function pageRanges(b) {
    let p = Math.max(1, parseInt(b.start, 10) || 1);
    return b.rows.map(r => { if (r.reading) return null; const n = Math.max(1, parseInt(r.pages, 10) || 1), a = p; p += n; return [a, p - 1]; });
  }

  /* Sample progress for the cases that come with the preview. */
  (function seedFlows() {
    const mark = (c, days) => days.forEach((n, i) => { c.flow.steps[i].done = ago(n); });
    startFlow(cases[0], templates[1], ago(24)); mark(cases[0], [23, 21, 20, 20, 18, 6]);
    cases[0].flow.steps[2].file = 'Surat pelantikan.pdf'; cases[0].flow.steps[4].file = 'Writ dan Pernyataan Tuntutan.pdf'; cases[0].flow.steps[5].file = 'Memorandum Kehadiran.pdf';
    startFlow(cases[1], templates[0], ago(32)); mark(cases[1], [31, 28, 27, 27, 24, 17]);
    cases[1].flow.steps[2].file = 'Surat pelantikan.pdf'; cases[1].flow.steps[4].file = 'Hasil carian SSM.pdf'; cases[1].flow.steps[5].file = 'Surat tuntutan dan bukti pos.pdf';
    const b = newBundle(cases[0]);
    b.rows = cases[0].files.map(f => ({ id: ++rowSeq, file: f.name, desc: tidyName(f.name), date: iso(f.added), part: '', pages: f.pages || samplePages(f.name), checked: false, reading: false, src: f }));
    cases[0].bundles = [b];
  })();

  const caseBody = $('#case-body'), flowFile = $('#flow-file');
  let caseView = { name: 'list' };
  let choosing = 0;       /* id of the step waiting for its outcome */
  let fileFor = 0;        /* id of the step waiting for its document */
  function openCase(id) { caseView = { name: 'case', id: id, tab: 'flow', bundle: 0 }; choosing = 0; show('case'); renderCases(); window.scrollTo(0, 0); }
  const curCase = () => caseView.name === 'case' ? cases.find(x => x.id === caseView.id) : null;
  const curBundle = () => { const c = curCase(); return c && caseView.tab === 'bundles' ? (c.bundles || []).find(x => x.id === caseView.bundle) || null : null; };

  function renderCases() {
    const c = curCase();
    if (!c) {
      caseView = { name: 'list' };
      caseBody.innerHTML =
        '<h1 class="view-title">Cases</h1><div class="card"><div class="card-pad">' +
        '<div class="card-head"><div><h2>All cases</h2><p>Every case follows a workflow, so anyone in the firm can see what is done, what comes next and when it is due.</p></div>' +
        '<button type="button" class="btn-solid" data-c="register">Register a case</button></div>' +
        (cases.length
          ? '<table class="tbl band"><thead><tr><th>Case</th><th class="opt2">Case number</th><th class="opt">Workflow</th><th>Progress</th><th>Next step</th><th class="opt2">Last updated</th></tr></thead><tbody>' +
            cases.map(k => {
              const f = k.flow, pr = f ? progress(f) : null, nx = f ? nextStep(f) : null;
              return '<tr><td class="main"><button type="button" class="link" data-c="open" data-id="' + k.id + '">' + esc(k.name) + '</button><span class="row-sub">' + esc(k.client || 'Client not set') + '</span></td>' +
                '<td class="tight opt2">' + esc(k.number || 'Not set') + '</td>' +
                '<td class="opt">' + (f ? esc(f.tpl) + '<span class="row-sub">' + esc(f.role || '') + '</span>' : '<span class="row-sub">No workflow</span>') + '</td>' +
                '<td>' + (f ? '<span class="cell-meter">' + pr.done + ' of ' + pr.total + ' steps' + meter(pr) + '</span>' : '<span class="row-sub">Not started</span>') + '</td>' +
                '<td>' + (nx ? esc(nx.name) + (overdue(f, nx) ? '<span class="tags"><span class="tag solid">Overdue</span></span>' : '') + '<span class="row-sub">' + esc(dueText(f, nx)) + '</span>' : f ? 'All steps done' : '<span class="row-sub">Choose a workflow</span>') + '</td>' +
                '<td class="tight opt2">' + relDay(k.updated) + '</td></tr>';
            }).join('') + '</tbody></table>'
          : '<p class="empty">No cases yet. Register the first case to start its workflow.</p>') +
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
      '<button type="button" class="btn tall" data-c="chat"' + (c.files.length ? '' : ' disabled') + '>Start a chat with this case</button></div></div>' +
      '<div class="tabs case-tabs" role="tablist" aria-label="Parts of this case">' +
        '<button type="button" role="tab" data-c="tab" data-id="flow" aria-selected="' + (tab === 'flow') + '">Workflow</button>' +
        '<button type="button" role="tab" data-c="tab" data-id="bundles" aria-selected="' + (tab === 'bundles') + '">Bundles (' + bundles.length + ')</button></div>';
    html += tab === 'bundles' ? bundlesHtml(c) : flowHtml(c);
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
      : '<button type="button" class="btn" data-c="done" data-id="' + st.id + '">' + (st.needFile && !st.file ? 'Attach and mark done' : 'Mark done') + '</button>' +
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
  flowFile.addEventListener('change', () => {
    const c = curCase(), file = flowFile.files[0];
    flowFile.value = '';
    const st = c && c.flow ? c.flow.steps.find(x => x.id === fileFor) : null;
    if (!st || !file) return;
    const item = { name: file.name, size: sizeOf(file.size), added: new Date(), ready: false };
    c.files.unshift(item); st.file = file.name;
    setTimeout(() => { item.ready = true; }, calm ? 0 : 1800);
    logEvent('Files', 'Uploaded 1 file', c.name);
    finish(c, st);
  });

  /* ----- Bundles ----- */
  function bundlesHtml(c) {
    const bundles = c.bundles || [], b = curBundle();
    if (!b) return '<div class="card-head sub"><div><h3>Bundles of documents</h3><p>Pick documents from the case folder. The assistant suggests a description and date for each, you check them, and the bundle is generated with a cover, an index and continuous page numbers.</p></div>' +
      '<button type="button" class="btn-solid" data-c="b-new">New bundle</button></div>' +
      (bundles.length
        ? '<table class="tbl band"><thead><tr><th>Bundle</th><th>Documents</th><th class="opt">Pages</th><th>Status</th><th class="acts">Action</th></tr></thead><tbody>' +
          bundles.map(k => { const r = pageRanges(k).filter(Boolean), pages = r.length ? r[r.length - 1][1] - r[0][0] + 1 : 0;
            return '<tr><td class="main"><button type="button" class="link" data-c="b-open" data-id="' + k.id + '">' + esc(bundleTitle(k)) + '</button></td>' +
              '<td class="tight">' + k.rows.length + '</td><td class="tight opt">' + pages + '</td>' +
              '<td class="tight">' + (k.generated ? '<span class="state"><i></i>Generated ' + relDay(k.generated) + '</span>' : '<span class="state off"><i></i>Draft</span>') + '</td>' +
              '<td class="acts">' + iconBtn('c', 'b-open', 'edit', 'Open ' + esc(bundleTitle(k)), k.id) + iconBtn('c', 'b-del', 'bin', 'Delete ' + esc(bundleTitle(k)), k.id) + '</td></tr>'; }).join('') +
          '</tbody></table>'
        : '<p class="empty">No bundles yet. Start one and choose its documents from the case folder.</p>');
    const idb = b.type === 'idb', last = b.rows.length - 1;
    const fld = (key, label, val, help) => '<div class="f"><label for="b-' + key + '">' + label + '</label><input type="text" id="b-' + key + '" data-b="' + key + '" value="' + esc(val) + '">' + (help ? '<p class="help">' + help + '</p>' : '') + '</div>';
    return '<div class="card-head sub"><div><h3 id="b-title">' + esc(bundleTitle(b)) + '</h3><p>Nothing is filed from here. Check every row, then generate.</p></div>' +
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
            b.rows.map((r, i) => r.reading
              ? '<tr><td class="tight">' + (i + 1) + '</td><td colspan="' + (idb ? 6 : 5) + '"><span class="state reading"><i></i>Reading ' + esc(r.file) + '</span></td><td class="acts">' + iconBtn('c', 'b-rm', 'bin', 'Remove', r.id) + '</td></tr>'
              : '<tr><td class="tight">' + (i + 1) + '</td>' +
                '<td class="main"><input type="text" data-b="desc" data-row="' + r.id + '" value="' + esc(r.desc) + '" aria-label="Description of document ' + (i + 1) + '"><span class="row-sub">' + esc(r.file) + '</span></td>' +
                '<td><input type="date" data-b="date" data-row="' + r.id + '" value="' + esc(r.date) + '" aria-label="Date of document ' + (i + 1) + '"></td>' +
                (idb ? '<td><select data-b="part" data-row="' + r.id + '" aria-label="Part for document ' + (i + 1) + '">' + options([['', 'Not set'], ['A', 'A'], ['B', 'B'], ['C', 'C']], r.part) + '</select></td>' : '') +
                '<td><input type="number" min="1" data-b="pages" data-row="' + r.id + '" value="' + r.pages + '" aria-label="Pages in document ' + (i + 1) + '"></td>' +
                '<td class="tight" data-range="' + r.id + '"></td>' +
                '<td><input type="checkbox" data-b="checked" data-row="' + r.id + '"' + (r.checked ? ' checked' : '') + ' aria-label="Document ' + (i + 1) + ' checked"></td>' +
                '<td class="acts">' + iconBtn('c', 'b-up', 'up', 'Move up', r.id, i === 0 || (idb && partRank(b.rows[i - 1]) !== partRank(r))) + iconBtn('c', 'b-down', 'down', 'Move down', r.id, i === last || (idb && partRank(b.rows[i + 1]) !== partRank(r))) + iconBtn('c', 'b-rm', 'bin', 'Remove', r.id) + '</td></tr>').join('') +
            '</tbody></table>' + (idb ? '<p class="help">Parts follow what is agreed with the other side, so a lawyer sets them. Rows are kept in part order: A, B, C, then rows with no part.</p>' : '')
          : '<p class="empty">No documents yet. Add them from the case folder.</p>') +
        '<div class="b-foot"><button type="button" class="btn-solid" id="b-generate" data-c="b-gen">Generate bundle</button>' +
          '<button type="button" class="btn tall" data-c="b-doc"' + (b.rows.length ? '' : ' disabled') + '>Download cover and index (Word)</button>' +
          '<span class="set-status" id="b-hint" role="status"></span></div>' +
        '<p class="help">In this preview the cover and index download as a Word file. The merged, page-numbered PDF is produced by the server once the app is built.</p>' +
      '</div><aside class="bundle-side" aria-label="Preview of the cover and index"><h3>Preview</h3><div class="paper" id="b-paper"></div></aside></div>';
  }
  /* The cover and index, as they will be printed. Used for the preview and for the Word download. */
  function bundleDoc(b) {
    const ranges = pageRanges(b), idb = b.type === 'idb';
    const dmy = v => v ? v.split('-').reverse().join('.') : '';
    const row = (r, n) => { const g = ranges[b.rows.indexOf(r)]; return '<tr><td>' + n + '</td><td>' + esc(r.desc || r.file) + '</td><td>' + dmy(r.date) + '</td><td>' + (g ? (g[0] === g[1] ? g[0] : g[0] + ' - ' + g[1]) : '') + '</td></tr>'; };
    let body = '', n = 0;
    if (idb) ['A', 'B', 'C', ''].forEach(p => {
      const rows = b.rows.filter(r => r.part === p && !r.reading); if (!rows.length) return;
      if (p) body += '<tr><td colspan="4" class="part">BAHAGIAN ' + p + '</td></tr>';
      body += rows.map(r => row(r, ++n)).join('');
    }); else body = b.rows.filter(r => !r.reading).map(r => row(r, ++n)).join('');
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
    const reading = b.rows.filter(r => r.reading).length, todo = b.rows.filter(r => !r.reading && !r.checked).length;
    const gen = $('#b-generate'), hint = $('#b-hint'); if (!gen) return;
    gen.disabled = !b.rows.length || reading > 0 || todo > 0;
    hint.textContent = !b.rows.length ? 'Add documents first.'
      : reading ? 'Reading ' + plural(reading, 'document') + '.'
      : todo ? 'Tick “Checked” on each row after checking it. ' + plural(todo, 'row') + ' left.'
      : b.generated ? 'Generated. Saved to the case folder as “' + b.saved + '”.' + (b.step ? ' Attached to the step “' + b.step + '”.' : '')
      : 'Every row is checked. Ready to generate.';
    $('#b-title').textContent = bundleTitle(b);
    $('#b-paper').innerHTML = bundleDoc(b);
  }
  function generateBundle(c, b) {
    b.generated = new Date(); b.saved = bundleTitle(b) + '.pdf'; b.step = '';
    const r = pageRanges(b).filter(Boolean);
    if (!c.files.some(x => x.name === b.saved)) c.files.unshift({ name: b.saved, size: 'Sample', added: new Date(), ready: true, pages: r.length ? r[r.length - 1][1] : 0 });
    const st = c.flow ? c.flow.steps.find(x => isOpen(c.flow, x) && /ikatan/i.test(x.name)) : null;
    if (st) { st.file = b.saved; b.step = st.name; }
    c.updated = new Date();
    logEvent('Case', 'Generated a bundle', c.name + ': ' + bundleTitle(b));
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
    const free = c.files.filter(f => !b.rows.some(r => r.src === f) && !(c.bundles || []).some(k => k.saved === f.name));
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
    const c = curCase(); if (!c) return;
    if (a === 'tab') { caseView.tab = btn.dataset.id; caseView.bundle = 0; choosing = 0; renderCases(); return; }
    if (a === 'folder') { show('kb'); kbView = { name: 'case', id: c.id }; renderKb(); window.scrollTo(0, 0); return; }
    if (a === 'chat') { newChat(); addAttachment({ type: 'folder', name: c.name, count: c.files.length }); return; }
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
      if (a === 'b-sort') { const rank = x => (b.type === 'idb' ? (x.part || 'Z') : '') + (x.date || '9999'); b.rows.sort((x, y) => rank(x) < rank(y) ? -1 : rank(x) > rank(y) ? 1 : 0); b.generated = null; renderCases(); return; }
      if (a === 'b-up' && i > 0) { b.rows.splice(i - 1, 0, b.rows.splice(i, 1)[0]); b.generated = null; renderCases(); return; }
      if (a === 'b-down' && i > -1 && i < b.rows.length - 1) { b.rows.splice(i + 1, 0, b.rows.splice(i, 1)[0]); b.generated = null; renderCases(); return; }
      if (a === 'b-rm' && r) { b.rows.splice(i, 1); b.generated = null; renderCases(); return; }
      return;
    }
    const st = c.flow ? c.flow.steps.find(x => x.id === id) : null; if (!st) return;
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
    if (tab.id === 'tab-log') renderLog();
    if (tab.id === 'tab-templates') { tplView = { name: 'list' }; renderTemplates(); }
  }
  tabs.forEach((t, i) => {
    t.addEventListener('click', () => selectTab(t));
    t.addEventListener('keydown', e => {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      e.preventDefault();
      selectTab(tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length], true);
    });
  });

  /* ---------- Settings: forms. Changes are held until Save, and each save is written to the log. ---------- */
  const nameOf = c => c.dataset.name || (c.labels && c.labels[0] ? c.labels[0].textContent.replace('*', '').trim() : c.id);
  function setError(c, text) {
    let err = c.parentNode.querySelector('.f-err');
    if (!text) { if (err) err.remove(); c.removeAttribute('aria-invalid'); c.removeAttribute('aria-describedby'); return; }
    if (!err) { err = el('p', 'f-err'); err.id = c.id + '-err'; c.after(err); }
    err.textContent = text;
    c.setAttribute('aria-invalid', 'true'); c.setAttribute('aria-describedby', err.id);
  }
  $$('form.set-panel').forEach(form => {
    const changed = new Set(), status = $('.set-status', form);
    const track = e => {
      const c = e.target;
      if (!c.matches('input, select, textarea')) return;
      changed.add(nameOf(c)); status.textContent = 'Unsaved changes';
      if (c.getAttribute('aria-invalid')) setError(c, '');
    };
    form.addEventListener('input', track);
    form.addEventListener('change', track);
    form.addEventListener('submit', e => {
      e.preventDefault();
      let first = null;
      $$('[required]', form).forEach(c => {
        const v = c.value.trim();
        const text = !v ? c.dataset.msg : (c.type === 'email' && !/^\S+@\S+\.\S+$/.test(v) ? c.dataset.bad : '');
        setError(c, text);
        if (text && !first) first = c;
      });
      if (first) { status.textContent = 'Not saved. Fix the marked field first.'; first.focus(); return; }
      if (form.id === 'set-general') { firm = $('#s-firm').value.trim(); applyWorkdays(); }
      if (form.id === 'set-ai') $$('.fineprint').forEach(p => { p.textContent = $('#s-note').value.trim(); });
      if (changed.size) logEvent('Settings', 'Changed settings', Array.from(changed).join(', '));
      status.textContent = changed.size ? 'Saved' : 'Nothing has changed';
      changed.clear();
    });
  });

  function previewDate() {
    const d = new Date(), pad = n => String(n).padStart(2, '0');
    const f = $('#s-datefmt').value, h = d.getHours(), m = pad(d.getMinutes());
    const date = f === 'dmy' ? pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear()
      : f === 'iso' ? d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
      : fmtDate(d);
    const time = $('#s-timefmt').value === '24' ? pad(h) + ':' + m : ((h % 12) || 12) + ':' + m + ' ' + (h < 12 ? 'AM' : 'PM');
    $('#s-datepreview').textContent = 'Right now this shows as ' + date + ', ' + time + '.';
  }
  $('#s-datefmt').addEventListener('change', previewDate);
  $('#s-timefmt').addEventListener('change', previewDate);
  $('#s-backupnow').addEventListener('click', e => {
    $('#s-lastbackup').textContent = 'Just now (sample)';
    logEvent('Maintenance', 'Backup completed', 'Started by hand');
    flash(e.currentTarget, 'Backed up');
  });
  $('#s-signout').addEventListener('click', () => {
    signOut('everywhere');
  });

  /* ---------- Settings: activity log ---------- */
  const logs = [
    { at: ago(0.02), who: 'You', type: 'Sign-in', action: 'Signed in', detail: 'Chrome on Windows' },
    { at: ago(0.3), who: 'Staff 2', type: 'Files', action: 'Uploaded 3 files', detail: 'Unpaid invoices claim' },
    { at: ago(1.1), who: 'Staff 1', type: 'Chat', action: 'Downloaded a draft', detail: 'Defence, first draft' },
    { at: ago(1.2), who: 'Staff 1', type: 'Chat', action: 'Asked a question', detail: 'Time limit to sue on the supply contract' },
    { at: ago(2), who: 'Unknown', type: 'Sign-in', action: 'Sign-in failed', detail: 'Wrong password, 3 attempts' },
    { at: ago(5), who: 'You', type: 'Settings', action: 'Changed settings', detail: 'Sign out when idle for' },
    { at: ago(6), who: 'System', type: 'Maintenance', action: 'Backup completed', detail: 'Automatic daily backup' }
  ];
  const clock = d => d.toLocaleTimeString('en-GB', { hour: 'numeric', minute: '2-digit', hour12: true }).toUpperCase();
  function logEvent(type, action, detail) {
    logs.unshift({ at: new Date(), who: 'You', type: type, action: action, detail: detail || '' });
    if (!views.settings.hidden && !$('#set-log').hidden) renderLog();
  }
  function logRows() {
    const type = $('#log-type').value, term = $('#log-search').value.trim().toLowerCase();
    return logs.filter(r => (!type || r.type === type) && (!term || (r.who + ' ' + r.action + ' ' + r.detail).toLowerCase().includes(term)));
  }
  function renderLog() {
    const rows = logRows();
    $('#log-body').innerHTML = rows.length
      ? '<table class="tbl band"><thead><tr><th>When</th><th>Who</th><th class="opt">Kind</th><th>What happened</th></tr></thead><tbody>' +
        rows.map(r => '<tr><td class="tight">' + relDay(r.at) + ', ' + clock(r.at) + '</td><td class="tight">' + esc(r.who) + '</td>' +
          '<td class="opt"><span class="tag">' + esc(r.type) + '</span></td><td>' + esc(r.action) + '<span class="row-sub">' + esc(r.detail) + '</span></td></tr>').join('') +
        '</tbody></table>'
      : '<p class="empty">No activity matches. Clear the search or choose “All activity”.</p>';
  }
  $('#log-search').addEventListener('input', renderLog);
  $('#log-type').addEventListener('change', renderLog);
  $('#log-download').addEventListener('click', e => {
    const cell = v => '"' + String(v).replace(/"/g, '""') + '"';
    const csv = [['When', 'Who', 'Kind', 'Action', 'Detail']].concat(logRows().map(r => [r.at.toISOString(), r.who, r.type, r.action, r.detail]))
      .map(r => r.map(cell).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\ufeff', csv], { type: 'text/csv' }));
    const a = el('a'); a.href = url; a.download = 'Activity log.csv';
    document.body.append(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
    flash(e.currentTarget, 'Downloaded');
  });

  /* ---------- Sign out: the server ends the session ---------- */
  const user = document.body.dataset.user || '';
  const idleSet = $('#s-timeout option[value="' + (document.body.dataset.idle || '') + '"]');
  if (idleSet) idleSet.selected = true;
  let idleTimer = 0, lastPing = Date.now();
  function signOut(reason) {
    const form = $('#logout-form');
    form.elements.reason.value = reason || '';
    form.submit();
  }
  /* Any activity restarts the idle clock, and now and then tells the server the session is still in use. */
  function armIdle() {
    clearTimeout(idleTimer);
    idleTimer = setTimeout(() => signOut('idle'), +$('#s-timeout').value * 60000);
    if (Date.now() - lastPing > 5 * 60000) { lastPing = Date.now(); fetch('/ping', { credentials: 'same-origin' }).catch(() => {}); }
  }
  $('#rail-signout').addEventListener('click', () => signOut());
  $('#s-signout-here').addEventListener('click', () => signOut());
  ['pointerdown', 'keydown', 'wheel'].forEach(ev => window.addEventListener(ev, armIdle, { passive: true, capture: true }));
  $('#s-timeout').addEventListener('change', armIdle);

  /* Recovery codes: sample codes made in the browser, for the look of the screen only. */
  const codesDlg = $('#codes-dialog');
  let recovery = [];
  function newCodes() {
    const abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789', pick = new Uint32Array(64);
    crypto.getRandomValues(pick);
    recovery = Array.from({ length: 8 }, (x, i) => { let c = ''; for (let k = 0; k < 8; k++) c += abc[pick[i * 8 + k] % abc.length]; return c.slice(0, 4) + '-' + c.slice(4); });
    $('#codes-list').innerHTML = recovery.map(c => '<li>' + c + '</li>').join('');
  }
  /* Recovery codes only matter while two-step verification is on. */
  const syncCodesRow = () => { $('#s-codes-row').hidden = !$('#s-2fa').checked; };
  $('#s-2fa').addEventListener('change', syncCodesRow);
  syncCodesRow();
  $('#s-codes').addEventListener('click', () => { if (!recovery.length) newCodes(); $('#codes-status').textContent = ''; codesDlg.showModal(); });
  $('#codes-close').addEventListener('click', () => codesDlg.close());
  $('#codes-new').addEventListener('click', () => {
    newCodes(); $('#codes-status').textContent = 'New codes created. The old ones no longer work.';
    logEvent('Sign-in', 'Created new recovery codes', '8 codes');
  });
  $('#codes-save').addEventListener('click', e => {
    const url = URL.createObjectURL(new Blob([firm + ' recovery codes (sample)\r\n\r\n' + recovery.join('\r\n') + '\r\n'], { type: 'text/plain' }));
    const a = el('a'); a.href = url; a.download = 'Recovery codes.txt';
    document.body.append(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
    flash(e.currentTarget, 'Downloaded');
  });

  renderPanel();
  renderKb();
  show('home');
  $('#s-who').textContent = 'Signed in as ' + user + '.';
  armIdle();
  input.focus();
})();
