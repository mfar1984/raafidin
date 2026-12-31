<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ config('app.name') }}: Malaysian law assistant</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Literata:opsz,wght@7..72,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body data-user="{{ auth()->user()->email }}" data-idle="{{ config('firm.idle_minutes') }}"
  data-file-types="{{ implode(',', config('assistant.files.types')) }}" data-files-max="{{ config('assistant.files.per_question') }}"
  data-pdf-mb="{{ config('assistant.files.pdf_mb') }}" data-other-mb="{{ config('assistant.files.other_mb') }}">

<form id="logout-form" method="post" action="{{ route('logout') }}" hidden>
  @csrf
  <input type="hidden" name="reason">
</form>

{{-- The screens below are still the design preview: their data lives in the browser until each part is built. --}}
@verbatim
<nav class="rail" aria-label="Main">
  <div class="mark holo" role="img" aria-label="A.R Majidi &amp; Co"><span>ARM</span></div>
  <button type="button" data-view="home" aria-current="page">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
    <span>Home</span>
  </button>
  <button type="button" data-view="search">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <span>Search</span>
  </button>
  <button type="button" data-view="case">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M3 13h18"/></svg>
    <span>Case</span>
  </button>
  <button type="button" data-view="kb">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4.5A1.5 1.5 0 0 1 5.5 3H20v15H5.5A1.5 1.5 0 0 0 4 19.5z"/><path d="M4 19.5A1.5 1.5 0 0 0 5.5 21H20v-3"/><path d="M8 7h8M8 11h5"/></svg>
    <span>My knowledge base</span>
  </button>
  <hr class="rail-sep">
  <button type="button" data-view="settings">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h10M18 6h2M4 12h3M11 12h9M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg>
    <span>Settings</span>
  </button>
  <button type="button" class="toggle" id="panel-toggle" aria-label="Show or hide the list of chats" aria-pressed="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/></svg>
  </button>
  <button type="button" class="out" id="rail-signout">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4"/><path d="m15 8 4 4-4 4M19 12H9"/></svg>
    <span>Sign out</span>
  </button>
</nav>

<aside class="panel" id="panel" aria-label="Chats">
  <button type="button" class="p-new" id="panel-new">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
    New chat
  </button>
  <div id="panel-list"></div>
</aside>

<main>

  <!-- Home: start a chat -->
  <section id="view-home" aria-label="Home">
    <div class="page">
      <div>
        <h1 class="home-title">Ask a question about Malaysian law</h1>
        <p class="lede">Answers come from Claude’s knowledge of Malaysian Acts and court decisions, and from the files you attach. The source is named beside every point, so you can check it.</p>

        <div id="slot-home">
          <form class="composer" id="composer" autocomplete="off">
            <label class="sr" for="q" hidden>Your question</label>
            <div class="attached-row" id="attached-slot"></div>
            <p class="attach-note" id="attach-note" role="status" hidden></p>
            <textarea id="q" rows="1" placeholder="Type your question"></textarea>
            <div class="drop-hint" aria-hidden="true">Drop files here to attach them</div>
            <div class="composer-bar">
              <button type="button" class="icon-btn" id="attach" aria-label="Attach files" aria-expanded="false" aria-controls="attach-menu">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
              </button>
              <input type="file" id="file" multiple hidden accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.md,.png,.jpg,.jpeg">
              <button type="button" class="scope" id="scope" aria-expanded="false" aria-controls="scope-pop">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                Malaysian law only
              </button>
              <button type="submit" class="send" id="send" aria-label="Send question" disabled>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg>
              </button>
            </div>
            <div class="menu" id="attach-menu" hidden></div>
            <div class="scope-pop" id="scope-pop" hidden>
              <p>This assistant answers from:</p>
              <ul>
                <li>Federal Acts and subsidiary legislation</li>
                <li>State enactments and ordinances, including Sabah and Sarawak</li>
                <li>Decisions of Malaysian courts and the Industrial Court</li>
                <li>Files you attach to the chat</li>
              </ul>
              <p class="pop-foot">It declines questions on the law of other countries.</p>
            </div>
          </form>
          <p class="fineprint">General information on Malaysian law, not legal advice. Check each source before you rely on it.</p>
        </div>

        <div class="examples">
          <p class="examples-intro">Or start with an example</p>
          <ul>
            <li><button type="button" data-ask="Can we dismiss an employee for poor performance?"><span class="ex-q">Can we dismiss an employee for poor performance?</span><span class="ex-area">Employment</span></button></li>
            <li><button type="button" data-ask="Draft a defence to the claim for unpaid invoices"><span class="ex-q">Draft a defence to the claim for unpaid invoices</span><span class="ex-area">Draft you can download</span></button></li>
            <li><button type="button" data-ask="How long do I have to sue for breach of contract?"><span class="ex-q">How long do I have to sue for breach of contract?</span><span class="ex-area">Contract</span></button></li>
            <li><button type="button" data-ask="What is the notice period in Singapore?"><span class="ex-q">What is the notice period in Singapore?</span><span class="ex-area">Outside Malaysian law</span></button></li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Chat -->
  <section id="view-chat" aria-label="Chat" hidden>
    <div class="chat-top">
      <label class="title-edit">
        <input type="text" id="chat-title" aria-label="Chat title, click to edit" maxlength="90" spellcheck="false">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>
      </label>
      <button type="button" class="btn" id="chat-files" hidden>Files</button>
      <button type="button" class="btn" id="new-chat">New chat</button>
    </div>
    <div class="thread" id="thread" aria-live="polite"></div>
    <div class="slot-chat"><div class="blk"><div><div class="next" id="suggest" aria-label="Suggested next questions"></div><div id="slot-chat"></div></div></div></div>
  </section>

  <!-- Search: chat history -->
  <section id="view-search" aria-label="Chat history" hidden>
    <div class="page simple">
      <div>
        <h1 class="view-title">Chat history</h1>
        <p class="lede">Open a past chat to carry on where you stopped.</p>
        <label class="field">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input type="search" id="search-input" placeholder="Search your past chats" aria-label="Search your past chats">
        </label>
        <div id="history"></div>
        <p class="empty" id="search-empty" hidden></p>
      </div>
    </div>
  </section>

  <!-- My knowledge base -->
  <section id="view-kb" aria-label="My knowledge base" hidden>
    <div class="page simple wide"><div id="kb-body"></div></div>
    <input type="file" id="kb-file" multiple hidden accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.md,.png,.jpg,.jpeg">

    <dialog class="dialog" id="folder-dialog" aria-labelledby="folder-title">
      <form id="folder-form" autocomplete="off">
        <h2 id="folder-title">Save files to a case folder</h2>
        <p class="hint">These files are kept together, so you can import them into a chat as one folder.</p>
        <ul class="picked" id="picked"></ul>
        <label for="folder-name">Case folder name</label>
        <input type="text" id="folder-name" required placeholder="For example, Unpaid invoices claim">
        <div class="existing" id="existing"></div>
        <p class="form-error" id="folder-error" role="alert" hidden></p>
        <div class="dialog-actions">
          <button type="button" class="btn" id="folder-cancel">Cancel</button>
          <button type="submit" class="btn-solid">Save to folder</button>
        </div>
      </form>
    </dialog>
  </section>

  <!-- Case: the register of cases and the workflow of each -->
  <section id="view-case" aria-label="Cases" hidden>
    <div class="page simple wide full"><div id="case-body"></div></div>
    <input type="file" id="flow-file" hidden accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.md,.png,.jpg,.jpeg">
  </section>

  <!-- Settings -->
  <section id="view-settings" aria-label="Settings" hidden>
    <div class="page simple wide full"><div>
      <h1 class="view-title">Settings</h1>
      <div class="card">
      <div class="tabs" role="tablist" aria-label="Settings sections">
        <button type="button" role="tab" id="tab-general" aria-controls="set-general" aria-selected="true">General</button>
        <button type="button" role="tab" id="tab-security" aria-controls="set-security" aria-selected="false" tabindex="-1">Security</button>
        <button type="button" role="tab" id="tab-ai" aria-controls="set-ai" aria-selected="false" tabindex="-1">AI</button>
        <button type="button" role="tab" id="tab-templates" aria-controls="set-templates" aria-selected="false" tabindex="-1">Templates</button>
        <button type="button" role="tab" id="tab-log" aria-controls="set-log" aria-selected="false" tabindex="-1">Log</button>
      </div>

      <form class="set-panel" id="set-general" role="tabpanel" aria-labelledby="tab-general" novalidate autocomplete="off">
        <div class="card-head"><div><h2>General</h2><p>The firm’s details, how to reach it, and how dates and times are shown.</p></div></div>
        <section class="set-sec">
          <div class="set-head"><h3>Company information</h3><p>Appears on the letters, drafts and messages the assistant writes.</p></div>
          <div class="set-grid">
            <div class="f wide"><label for="s-firm">Firm name <span class="req" aria-hidden="true">*</span></label><input id="s-firm" type="text" required data-msg="Enter the firm name." value="A.R Majidi &amp; Co"></div>
            <div class="f"><label for="s-bc">BC registration no.</label><input id="s-bc" type="text"><p class="help">The firm’s Bar Council registration.</p></div>
            <div class="f"><label for="s-sst">SST registration no.</label><input id="s-sst" type="text" placeholder="For example, W10-1808-32000000"></div>
            <div class="f"><label for="s-tin">Tax identification no. (TIN)</label><input id="s-tin" type="text"><p class="help">Needed on e-Invoices.</p></div>
            <div class="f"><label for="s-type">Type of firm</label><select id="s-type"><option value="" selected>Choose a type</option><option value="sole">Sole proprietorship</option><option value="partnership">Partnership</option><option value="llp">Limited liability partnership</option></select></div>
            <div class="f wide"><label for="s-addr">Address</label><input id="s-addr" type="text"></div>
            <div class="f"><label for="s-postcode">Postcode</label><input id="s-postcode" type="text" inputmode="numeric"></div>
            <div class="f"><label for="s-city">City</label><input id="s-city" type="text"></div>
            <div class="f"><label for="s-state">State</label><select id="s-state"><option value="" selected>Choose a state</option><option value="Johor">Johor</option><option value="Kedah">Kedah</option><option value="Kelantan">Kelantan</option><option value="Melaka">Melaka</option><option value="Negeri Sembilan">Negeri Sembilan</option><option value="Pahang">Pahang</option><option value="Perak">Perak</option><option value="Perlis">Perlis</option><option value="Pulau Pinang">Pulau Pinang</option><option value="Sabah">Sabah</option><option value="Sarawak">Sarawak</option><option value="Selangor">Selangor</option><option value="Terengganu">Terengganu</option><option value="W.P. Kuala Lumpur">W.P. Kuala Lumpur</option><option value="W.P. Labuan">W.P. Labuan</option><option value="W.P. Putrajaya">W.P. Putrajaya</option></select></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Contact</h3><p>How clients and the courts reach the firm.</p></div>
          <div class="set-grid">
            <div class="f"><label for="s-email">Email address <span class="req" aria-hidden="true">*</span></label><input id="s-email" type="email" required data-msg="Enter the firm’s email address." data-bad="Enter an email address like name@firm.com." placeholder="For example, office@yourfirm.com"></div>
            <div class="f"><label for="s-phone">Phone number <span class="req" aria-hidden="true">*</span></label><input id="s-phone" type="tel" required data-msg="Enter the firm’s phone number." placeholder="For example, 03-1234 5678"></div>
            <div class="f"><label for="s-fax">Fax no.</label><input id="s-fax" type="tel"></div>
            <div class="f"><label for="s-wa">WhatsApp no.</label><input id="s-wa" type="tel" placeholder="For example, 012-345 6789"><p class="help">Used in messages drafted for clients.</p></div>
            <div class="f"><label for="s-person">Contact person</label><input id="s-person" type="text"><p class="help">The name clients should ask for.</p></div>
            <div class="f"><label for="s-web">Website</label><input id="s-web" type="url" placeholder="For example, https://yourfirm.com"></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Date and time</h3><p>How dates and times are shown across the app and in drafts.</p></div>
          <div class="set-grid">
            <div class="f"><label for="s-tz">Time zone</label><select id="s-tz"><option value="kl" selected>(GMT+8) Kuala Lumpur</option><option value="kch">(GMT+8) Kuching</option></select></div>
            <div class="f"><label for="s-datefmt">Date format</label><select id="s-datefmt"><option value="long" selected>31 Dec 2026</option><option value="dmy">31/12/2026</option><option value="iso">2026-12-31</option></select></div>
            <div class="f"><label for="s-timefmt">Time format</label><select id="s-timefmt"><option value="12" selected>12-hour (2:30 PM)</option><option value="24">24-hour (14:30)</option></select></div>
            <div class="f"><label for="s-week">Week starts on</label><select id="s-week"><option value="mon" selected>Monday</option><option value="sun">Sunday</option></select></div>
            <p class="help wide" id="s-datepreview" role="status"></p>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Working days</h3><p>Used for the deadlines in case workflows. A due date that falls on a day off moves to the next working day.</p></div>
          <div class="set-grid">
            <div class="f"><label for="s-weekend">Weekend days</label><select id="s-weekend"><option value="sat" selected>Saturday and Sunday</option><option value="fri">Friday and Saturday</option></select></div>
            <div class="f"><label for="s-hol-date">Public holidays</label><div class="hol-row"><input type="date" id="s-hol-date"><button type="button" class="btn tall" id="s-hol-add">Add</button></div><div class="hol-list" id="s-hol-list"></div></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Language</h3><p>The language of menus and buttons. Answers follow the AI tab.</p></div>
          <div class="set-grid">
            <div class="f"><label for="s-lang">Interface language</label><select id="s-lang"><option value="en" selected>English</option><option value="ms">Bahasa Malaysia</option></select></div>
          </div>
        </section>
        <div class="set-save"><button type="submit" class="btn-solid">Save changes</button><span class="set-status" role="status"></span><span class="req-note">* Required</span></div>
      </form>

      <form class="set-panel" id="set-security" role="tabpanel" aria-labelledby="tab-security" novalidate autocomplete="off" hidden>
        <div class="card-head"><div><h2>Security</h2><p>Sign-in rules, who can open what, backups and maintenance.</p></div></div>
        <section class="set-sec">
          <div class="set-head"><h3>Sign-in</h3><p>How people in the firm prove who they are.</p></div>
          <div class="set-grid">
            <label class="tg wide"><span><span class="t-name">Two-step verification</span><span class="t-help">Optional. When on, every sign-in also asks for a code from an authenticator app.</span></span><input type="checkbox" class="switch" id="s-2fa" data-name="Two-step verification"></label>
            <div class="f"><label for="s-timeout">Sign out when idle for</label><select id="s-timeout"><option value="15">15 minutes</option><option value="30" selected>30 minutes</option><option value="60">1 hour</option><option value="240">4 hours</option></select></div>
            <div class="f"><label for="s-pwlen">Shortest password allowed</label><select id="s-pwlen"><option value="10">10 characters</option><option value="12" selected>12 characters</option><option value="14">14 characters</option></select></div>
            <div class="fact-row wide" id="s-codes-row" hidden><span><span class="t-name">Recovery codes</span><span class="t-help">Single-use codes for signing in when your phone is not with you.</span></span><button type="button" class="btn tall" id="s-codes">Show recovery codes</button></div>
            <div class="fact-row wide"><span><span class="t-name">This device</span><span class="t-help" id="s-who">Signed in.</span></span><button type="button" class="btn tall" id="s-signout-here">Sign out</button></div>
            <div class="fact-row wide"><span><span class="t-name">Signed-in devices</span><span class="t-help">Ends every session, including this one.</span></span><button type="button" class="btn tall" id="s-signout">Sign out everywhere</button></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Access</h3><p>Who can open what.</p></div>
          <div class="set-grid">
            <div class="f wide"><label for="s-caseaccess">Who can open a case folder</label><select id="s-caseaccess"><option value="all" selected>Everyone in the firm</option><option value="members">Only people added to the case</option></select></div>
            <div class="f wide"><label for="s-admin">Who can change settings</label><select id="s-admin"><option value="admin" selected>Admins only</option><option value="partners">Admins and partners</option></select></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Maintenance</h3><p>Backups, storage and planned downtime.</p></div>
          <div class="set-grid">
            <label class="tg wide"><span><span class="t-name">Maintenance mode</span><span class="t-help">Staff see a notice and cannot start chats while this is on.</span></span><input type="checkbox" class="switch" id="s-maint" data-name="Maintenance mode"></label>
            <div class="f wide"><label for="s-maintmsg">Notice shown during maintenance</label><input id="s-maintmsg" type="text" value="The assistant is being updated. Please try again shortly."></div>
            <div class="f"><label for="s-backup">Automatic backup</label><select id="s-backup"><option value="day" selected>Every day</option><option value="week">Every week</option><option value="off">Off</option></select></div>
            <div class="f"><label for="s-keep">Keep chat history for</label><select id="s-keep"><option value="ever">Until someone deletes it</option><option value="7" selected>7 years</option><option value="3">3 years</option><option value="1">1 year</option></select></div>
            <div class="fact-row wide"><span><span class="t-name">Last backup</span><span class="t-help" id="s-lastbackup">Today, 2:00 AM (sample)</span></span><button type="button" class="btn tall" id="s-backupnow">Back up now</button></div>
            <div class="wide"><span class="t-name">Storage</span><span class="t-help">1.2 GB of 10 GB used (sample)</span><div class="meter" role="img" aria-label="12 percent of storage used"><i style="width:12%"></i></div></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>About</h3><p>Which build of the app this is.</p></div>
          <div class="set-grid">
            <p class="wide"><span class="t-name">Version 0.1</span><span class="t-help">Design preview. Not connected to the AI or a database yet.</span></p>
          </div>
        </section>
        <div class="set-save"><button type="submit" class="btn-solid">Save changes</button><span class="set-status" role="status"></span></div>
      </form>

      <form class="set-panel" id="set-ai" role="tabpanel" aria-labelledby="tab-ai" novalidate autocomplete="off" hidden>
        <div class="card-head"><div><h2>AI</h2><p>The model behind the assistant, what it may answer, and the working rules it follows.</p></div></div>
        <section class="set-sec">
          <div class="set-head"><h3>Connection</h3><p>The AI service behind the assistant.</p></div>
          <div class="set-grid">
            <div class="wide"><span class="t-name">Claude API key</span><span class="t-help">Not connected. The key is added on the server when the app goes live, and it is never shown here in full.</span></div>
            <div class="f wide"><label for="s-model">Model</label><select id="s-model"><option value="opus" selected>Claude Opus 5.6 (most thorough)</option><option value="sonnet">Claude Sonnet 5.6 (faster, lower cost)</option><option value="haiku">Claude Haiku 5.5 (fastest)</option></select></div>
            <div class="f wide"><label for="s-limit">Monthly spending limit</label><select id="s-limit"><option value="none">No limit</option><option value="200">RM 200</option><option value="500" selected>RM 500</option><option value="1000">RM 1,000</option></select><p class="help">The assistant stops answering for the month once this is reached.</p></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Scope</h3><p>What the assistant will and will not answer.</p></div>
          <div class="set-grid">
            <label class="tg wide"><span><span class="t-name">Malaysian law only</span><span class="t-help">Always on. The assistant declines questions on the law of other countries.</span></span><input type="checkbox" class="switch" id="s-myonly" data-name="Malaysian law only" checked disabled></label>
            <label class="tg wide"><span><span class="t-name">Source beside every point</span><span class="t-help">Always on. An answer with no source says so plainly.</span></span><input type="checkbox" class="switch" id="s-sources" data-name="Source beside every point" checked disabled></label>
            <label class="tg wide"><span><span class="t-name">Read the attached case folder first</span><span class="t-help">Use the firm’s own documents before general sources.</span></span><input type="checkbox" class="switch" id="s-kbfirst" data-name="Read the attached case folder first" checked></label>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>How the assistant works</h3><p>The working rules it follows in every chat.</p></div>
          <div class="set-grid">
            <fieldset class="f wide" style="border:0;padding:0;margin:0"><legend class="lbl" style="padding:0">When someone asks for a draft</legend><div class="radios"><label><input type="radio" name="s-draft" value="auto" data-name="When someone asks for a draft" checked>Write the draft at once, unless they ask to discuss first</label><label><input type="radio" name="s-draft" value="ask" data-name="When someone asks for a draft">Always ask the key questions before drafting</label><label><input type="radio" name="s-draft" value="always" data-name="When someone asks for a draft">Always write the draft at once</label></div></fieldset>
            <div class="f"><label for="s-anslang">Language of answers</label><select id="s-anslang"><option value="same" selected>Same as the question</option><option value="en">English</option><option value="ms">Bahasa Malaysia</option></select></div>
            <div class="f"><label for="s-courtlang">Language of court documents</label><select id="s-courtlang"><option value="both" selected>Bahasa Malaysia with English translation</option><option value="ms">Bahasa Malaysia only</option><option value="en">English only</option></select></div>
            <div class="f wide"><label for="s-rules">Instructions for the assistant</label><textarea id="s-rules">Address clients as tuan or puan.
Sign letters and messages as A.R Majidi &amp; Co.
Mark every draft as a draft until a lawyer has checked it.</textarea><p class="help">House style and standing rules, one per line.</p></div>
            <div class="f wide"><label for="s-note">Note under the question box</label><input id="s-note" type="text" value="General information on Malaysian law, not legal advice. Check each source before you rely on it."></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Long chats</h3><p>What happens when a chat grows past what the AI can read at once.</p></div>
          <div class="set-grid">
            <div class="f wide"><label for="s-archive">Archive the earlier part when a chat reaches</label><select id="s-archive"><option value="100">100,000 tokens</option><option value="150" selected>150,000 tokens</option><option value="200">200,000 tokens</option></select><p class="help">The archived part stays in the chat. Anyone can open it, and the assistant can still look things up in it.</p></div>
            <label class="tg wide"><span><span class="t-name">Keep files with the chat</span><span class="t-help">Always on. Every image and file pasted or uploaded is stored in the chat’s folder in My knowledge base.</span></span><input type="checkbox" class="switch" id="s-keepfiles" data-name="Keep files with the chat" checked disabled></label>
          </div>
        </section>
        <div class="set-save"><button type="submit" class="btn-solid">Save changes</button><span class="set-status" role="status"></span></div>
      </form>

      <div class="set-panel" id="set-templates" role="tabpanel" aria-labelledby="tab-templates" hidden><div id="tpl-body"></div></div>

      <div class="set-panel" id="set-log" role="tabpanel" aria-labelledby="tab-log" hidden>
        <div class="card-head"><div><h2>Log</h2><p>Who did what, and when. Sign-ins, chats, cases, files and changes to settings.</p></div></div>
        <div class="log-tools">
          <label class="field">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" id="log-search" placeholder="Search the log" aria-label="Search the log">
          </label>
          <select id="log-type" aria-label="Kind of activity">
            <option value="">All activity</option><option>Sign-in</option><option>Chat</option><option>Case</option><option>Files</option><option>Settings</option><option>Maintenance</option>
          </select>
          <button type="button" class="btn tall" id="log-download">Download log</button>
        </div>
        <div id="log-body"></div>
      </div>
      </div>
    </div></div>
  </section>

  <dialog class="dialog" id="case-dialog" aria-labelledby="case-title">
    <form id="case-form" autocomplete="off">
      <h2 id="case-title">Register a case</h2>
      <p class="hint">A case gets a workflow to follow and a folder for its documents.</p>
      <label for="case-client">Client name</label>
      <input type="text" id="case-client" required>
      <label for="case-name">Case name</label>
      <input type="text" id="case-name" required placeholder="A short name you will recognise">
      <div class="row2">
        <div><label for="case-section">Type of matter</label><select id="case-section"></select></div>
        <div><label for="case-side">We act for</label><select id="case-side"></select></div>
      </div>
      <label for="case-tpl">Workflow template</label>
      <select id="case-tpl"></select>
      <p class="hint" id="case-tpl-hint"></p>
      <label for="case-authority">Court or authority <span class="opt-note">(optional)</span></label>
      <input type="text" id="case-authority" placeholder="For example, Sessions Court, Kuala Lumpur">
      <label for="case-number">Case number <span class="opt-note">(optional)</span></label>
      <input type="text" id="case-number">
      <p class="form-error" id="case-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="case-cancel">Cancel</button>
        <button type="submit" class="btn-solid">Register case</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog wide" id="step-dialog" aria-labelledby="step-title">
    <form id="step-form" autocomplete="off" novalidate>
      <h2 id="step-title">Add a step</h2>
      <div class="row2">
        <div><label for="st-stage">Stage</label><input type="text" id="st-stage" list="st-stages" placeholder="For example, Pra-Tindakan"><datalist id="st-stages"></datalist></div>
        <div><label for="st-name">Step</label><input type="text" id="st-name" required><p class="f-err" id="st-name-err" hidden>Enter a name for the step.</p></div>
      </div>
      <label for="st-guide">Guidance <span class="opt-note">(optional)</span></label>
      <textarea id="st-guide"></textarea>
      <fieldset class="box"><legend>Time allowed</legend>
        <div class="row3">
          <div><label for="st-months">Months</label><input type="number" id="st-months" min="0" step="1" placeholder="None"></div>
          <div><label for="st-days">Plus days</label><input type="number" id="st-days" min="0" step="1" placeholder="None"></div>
          <div><label for="st-from">Counted from</label><select id="st-from"></select></div>
        </div>
        <label class="check"><input type="checkbox" id="st-workdays"><span>Count working days only, skipping weekends and public holidays.</span></label>
        <p class="hint">The due date is the start date, or the date the chosen step is marked done, plus the months and days. Months are calendar months. A due date on a weekend or public holiday moves to the next working day. Leave both empty for a step with no deadline.</p>
      </fieldset>
      <label class="check"><input type="checkbox" id="st-optional"><span>Optional. Only some cases need this step.</span></label>
      <fieldset class="box"><legend>Outcomes</legend>
        <p class="hint">When the step is marked done, staff choose one outcome. An outcome can open steps and skip steps that no longer apply. A step that an outcome opens waits, with no due date, until that outcome is chosen.</p>
        <div id="st-outs"></div>
        <button type="button" class="btn" id="st-add-out">Add outcome</button>
      </fieldset>
      <fieldset class="box"><legend>Judgment</legend>
        <label class="check"><input type="checkbox" id="st-judgment"><span>Records the court judgment. Asks for the result and the court level when marked done, and shows them on the case.</span></label>
        <label class="check"><input type="checkbox" id="st-appeal"><span>The due date is the Notice of Appeal deadline: 14 days from a Subordinate Court judgment, 1 month from the High Court or Court of Appeal. Until the judgment is recorded, the time allowed above applies.</span></label>
      </fieldset>
      <fieldset class="box"><legend>Attachment</legend>
        <label class="check"><input type="checkbox" id="st-needfile"><span>A document must be uploaded to mark this step done.</span></label>
        <div class="row2">
          <div><label for="st-attach">What to attach</label><input type="text" id="st-attach" placeholder="For example, the sealed writ"></div>
          <div><label for="st-doctype">Kind of document</label><select id="st-doctype"></select></div>
        </div>
        <p class="hint">The file is saved to the case folder and linked to this step.</p>
      </fieldset>
      <div class="dialog-actions">
        <button type="button" class="btn" id="step-cancel">Cancel</button>
        <button type="submit" class="btn-solid" id="step-save">Add step</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog wide" id="bfile-dialog" aria-labelledby="bfile-title">
    <h2 id="bfile-title">Add documents from the case folder</h2>
    <p class="hint">The assistant reads each one and suggests a description, date and page count for you to check.</p>
    <div id="bfile-body"></div>
    <div class="dialog-actions">
      <button type="button" class="btn" id="bfile-cancel">Cancel</button>
      <button type="button" class="btn-solid" id="bfile-add">Add documents</button>
    </div>
  </dialog>

  <dialog class="dialog" id="codes-dialog" aria-labelledby="codes-title">
    <h2 id="codes-title">Recovery codes</h2>
    <p class="hint">Each code signs you in once when you cannot use your authenticator app. Keep them somewhere safe, away from this computer.</p>
    <ul class="codes" id="codes-list"></ul>
    <p id="codes-status" role="status"></p>
    <p class="hint">Preview only: these are sample codes.</p>
    <div class="dialog-actions">
      <button type="button" class="btn" id="codes-new">Create new codes</button>
      <button type="button" class="btn" id="codes-save">Download</button>
      <button type="button" class="btn-solid" id="codes-close">Done</button>
    </div>
  </dialog>

  <dialog class="dialog" id="confirm-dialog" aria-labelledby="confirm-title">
    <h2 id="confirm-title"></h2>
    <p class="hint" id="confirm-text"></p>
    <div class="dialog-actions">
      <button type="button" class="btn" id="confirm-no">Cancel</button>
      <button type="button" class="btn-solid" id="confirm-yes">Delete</button>
    </div>
  </dialog>

  <dialog class="dialog wide" id="files-dialog" aria-labelledby="files-title">
    <h2 id="files-title">Files in this chat</h2>
    <p class="hint">Everything pasted or uploaded in this chat, archived parts included. Attach a file again to ask about it.</p>
    <div id="files-body"></div>
    <div class="dialog-actions"><button type="button" class="btn" id="files-close">Close</button></div>
  </dialog>

  <dialog class="dialog wide" id="pick-dialog" aria-labelledby="pick-title">
    <form id="pick-form">
      <h2 id="pick-title">Import case folders</h2>
      <p class="hint">The assistant reads every file in the folders you tick. Nothing is uploaded again.</p>
      <div id="pick-body"></div>
      <div class="pick-foot">
        <span class="count" id="pick-count"></span>
        <button type="button" class="btn" id="pick-clear">Clear</button>
        <button type="button" class="btn" id="pick-cancel">Cancel</button>
        <button type="submit" class="btn-solid" id="pick-ok">Import</button>
      </div>
    </form>
  </dialog>

</main>
<p class="toast" id="toast" role="status" hidden></p>
@endverbatim

<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
</body>
</html>
