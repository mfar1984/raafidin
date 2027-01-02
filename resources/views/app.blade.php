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
<body data-user="{{ auth()->user()->email }}" data-pdflib="{{ asset('js/vendor/pdf-lib.min.js') }}?v={{ filemtime(public_path('js/vendor/pdf-lib.min.js')) }}"
  data-file-types="{{ implode(',', config('assistant.files.types')) }}" data-files-max="{{ config('assistant.files.per_question') }}"
  data-pdf-mb="{{ config('assistant.files.pdf_mb') }}" data-other-mb="{{ config('assistant.files.other_mb') }}">

<form id="logout-form" method="post" action="{{ route('logout') }}" hidden>
  @csrf
  <input type="hidden" name="reason">
</form>

{{-- Who is signed in and the firm's settings, for the script. Written so that no text in it can end the tag. --}}
<script type="application/json" id="boot">{!! json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

@verbatim
<p class="banner" id="maint-banner" role="status" hidden></p>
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
  <button type="button" class="rail-law" id="rail-law" hidden aria-label="The law library is being checked. Open Settings to see how far it has got.">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="12" cy="12" r="9" opacity=".3"/><circle id="rail-law-arc" cx="12" cy="12" r="9" stroke-linecap="round" stroke-dasharray="0 57" transform="rotate(-90 12 12)"/></svg>
    <span id="rail-law-text">Law check</span>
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
    <div class="page home-page">
      <div class="home-main">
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
      <aside class="home-side" id="home-side" aria-label="The next step of each case"></aside>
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
      <button type="button" class="btn" id="chat-delete">Delete chat</button>
      <button type="button" class="btn" id="new-chat">New chat</button>
    </div>
    <div class="thread" id="thread" aria-live="polite"></div>
    <div class="slot-chat"><div class="blk"><div><div class="next" id="suggest" aria-label="Suggested next questions"></div><ol class="queue" id="queue" aria-label="Questions waiting to be sent" hidden></ol><div id="slot-chat"></div></div></div></div>
  </section>

  <!-- Search: chat history -->
  <section id="view-search" aria-label="Chat history" hidden>
    <div class="page simple wide full">
      <div>
        <h1 class="view-title">Chat history</h1>
        <div class="card"><div class="card-pad">
          <div class="card-head"><div><h2>All chats</h2><p>Open a past chat to carry on where you stopped. The search looks at the titles and at the questions asked in each chat.</p></div>
            <button type="button" class="btn-solid" id="search-new">New chat</button></div>
          <div class="hist-bar">
            <label class="field">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
              <input type="search" id="search-input" placeholder="Search your past chats" aria-label="Search your past chats">
            </label>
            <p class="hist-count" id="search-count" role="status"></p>
          </div>
          <div id="history"></div>
          <p class="empty" id="search-empty" hidden></p>
        </div></div>
      </div>
    </div>
  </section>

  <!-- My knowledge base -->
  <section id="view-kb" aria-label="My knowledge base" hidden>
    <div class="page simple wide full"><div id="kb-body"></div></div>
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
        <button type="button" role="tab" id="tab-people" aria-controls="set-people" aria-selected="false" tabindex="-1">People</button>
        <button type="button" role="tab" id="tab-templates" aria-controls="set-templates" aria-selected="false" tabindex="-1">Templates</button>
        <button type="button" role="tab" id="tab-log" aria-controls="set-log" aria-selected="false" tabindex="-1">Log</button>
      </div>

      <form class="set-panel" id="set-general" role="tabpanel" aria-labelledby="tab-general" novalidate autocomplete="off">
        <div class="card-head"><div><h2>General</h2><p>The firm’s details, how to reach it, and how dates and times are shown.</p></div></div>
        <p class="set-lock" hidden>Only the people who look after the firm’s settings can change these.</p>
        <div class="set-split">
          <div class="set-main">
        <section class="set-sec">
          <div class="set-head"><h3>Company information</h3><p>Appears on the letters, drafts and messages the assistant writes.</p></div>
          <div class="set-grid">
            <div class="f wide"><label for="s-firm">Firm name <span class="req" aria-hidden="true">*</span></label><input id="s-firm" type="text" required data-msg="Enter the firm name." value="A.R Majidi &amp; Co"></div>
            <div class="f"><label for="s-bc">BC registration no.</label><input id="s-bc" type="text"><p class="help">The firm’s Bar Council registration.</p></div>
            <div class="f wide"><label for="s-tagline">Line under the firm name</label><input id="s-tagline" type="text" maxlength="120" placeholder="For example, Advocates &amp; Solicitors"><p class="help">How the firm describes itself on its letterhead.</p></div>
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
            <div class="f"><label for="s-email">Email address</label><input id="s-email" type="email" data-bad="Enter an email address like name@firm.com." placeholder="For example, office@yourfirm.com"></div>
            <div class="f"><label for="s-phone">Phone number</label><input id="s-phone" type="tel" placeholder="For example, 03-1234 5678"></div>
            <div class="f"><label for="s-fax">Fax no.</label><input id="s-fax" type="tel"></div>
            <div class="f"><label for="s-wa">WhatsApp no.</label><input id="s-wa" type="tel" placeholder="For example, 012-345 6789"><p class="help">Used in messages drafted for clients.</p></div>
            <div class="f"><label for="s-person">Contact person</label><input id="s-person" type="text"><p class="help">The name clients should ask for.</p></div>
            <div class="f"><label for="s-web">Website</label><input id="s-web" type="url" placeholder="For example, https://yourfirm.com"></div>
            <div class="f"><label for="s-hours">Office hours</label><input id="s-hours" type="text" maxlength="120" placeholder="For example, Monday to Friday, 9:00 AM to 5:30 PM"><p class="help">Used in messages drafted for clients.</p></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Letters and documents</h3><p>How the assistant heads and signs the letters it drafts for the firm.</p></div>
          <div class="set-grid">
            <div class="f"><label for="s-refformat">The firm’s reference</label><input id="s-refformat" type="text" maxlength="80" placeholder="For example, ARM/LIT/{year}/{no}"><p class="help">The form of “Our ref” on a letter. {year} becomes the year; {no} is left for you to fill in.</p></div>
            <div class="f"><label for="s-signatory">Letters are signed by</label><input id="s-signatory" type="text" maxlength="120"><p class="help">The name under a letter, unless the draft is for someone else.</p></div>
            <div class="f"><label for="s-signtitle">Title under the signature</label><input id="s-signtitle" type="text" maxlength="120" placeholder="For example, Advocate &amp; Solicitor"></div>
            <div class="f wide"><label for="s-partners">Lawyers named on the letterhead</label><textarea id="s-partners" maxlength="1200" placeholder="One name on each line, with qualifications if the letterhead shows them"></textarea></div>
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
            <div class="f"><label for="s-lang">Interface language</label><select id="s-lang"><option value="en" selected>English</option><option value="ms">Bahasa Malaysia</option></select><p class="help">Applies to everyone, the next time each person opens the app.</p></div>
          </div>
        </section>
          </div>
          <aside class="set-aside" aria-label="Letterhead preview">
            <div class="aside-head"><h3>Letterhead</h3><p>The details the assistant has for a letter, as you type them. One it does not have appears in [square brackets] in its drafts.</p></div>
            <div class="profile" id="s-profile"></div>
            <div class="sheet" id="s-sheet" aria-live="off"></div>
          </aside>
        </div>
        <div class="set-save"><button type="submit" class="btn-solid">Save changes</button><span class="set-status" role="status"></span><span class="req-note">* Required</span></div>
      </form>

      <form class="set-panel" id="set-security" role="tabpanel" aria-labelledby="tab-security" novalidate autocomplete="off" hidden>
        <div class="card-head"><div><h2>Security</h2><p>Sign-in rules, who can open what, backups and maintenance.</p></div></div>
        <div class="set-cols">
        <section class="set-sec" data-own>
          <div class="set-head"><h3>Your sign-in</h3><p>These are yours alone. They take effect at once, without Save.</p></div>
          <div class="set-grid">
            <label class="tg wide"><span><span class="t-name">Two-step verification</span><span class="t-help" id="s-2fa-help">Optional. When on, your sign-in also asks for a code from an authenticator app on your phone.</span></span><input type="checkbox" class="switch" id="s-2fa" data-name="Two-step verification"></label>
            <div class="fact-row wide" id="s-codes-row" hidden><span><span class="t-name">Recovery codes</span><span class="t-help">Single-use codes for signing in when your phone is not with you.</span></span><button type="button" class="btn tall" id="s-codes">Show recovery codes</button></div>
            <div class="fact-row wide"><span><span class="t-name">Password</span><span class="t-help">Changing it signs you out on your other devices.</span></span><button type="button" class="btn tall" id="s-password">Change password</button></div>
            <div class="fact-row wide"><span><span class="t-name">This device</span><span class="t-help" id="s-who">Signed in.</span></span><button type="button" class="btn tall" id="s-signout-here">Sign out</button></div>
            <div class="fact-row wide"><span><span class="t-name">Signed-in devices</span><span class="t-help">Ends every session, including this one.</span></span><button type="button" class="btn tall" id="s-signout">Sign out everywhere</button></div>
          </div>
        </section>
        <p class="set-lock" hidden>Only the people who look after the firm’s settings can change what is below.</p>
        <section class="set-sec">
          <div class="set-head"><h3>Sign-in rules</h3><p>For everyone in the firm.</p></div>
          <div class="set-grid">
            <div class="f"><label for="s-timeout">Sign out when idle for</label><select id="s-timeout"><option value="15">15 minutes</option><option value="30" selected>30 minutes</option><option value="60">1 hour</option><option value="240">4 hours</option></select></div>
            <div class="f"><label for="s-pwlen">Shortest password allowed</label><select id="s-pwlen"><option value="10">10 characters</option><option value="12" selected>12 characters</option><option value="14">14 characters</option></select><p class="help">Applies to passwords set from now on.</p></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Access</h3><p>Who can open what.</p></div>
          <div class="set-grid">
            <div class="f wide"><label for="s-caseaccess">Who can open a case folder</label><select id="s-caseaccess"><option value="all" selected>Everyone in the firm</option><option value="members">Only people added to the case</option></select><p class="help">With the second choice, a case is open to its people, whoever registered it, the partners and the admins. Add people from the case’s own screen.</p></div>
            <div class="f wide"><label for="s-admin">Who can change settings</label><select id="s-admin"><option value="admin" selected>Admins only</option><option value="partners">Admins and partners</option></select><p class="help">Covers this screen, the workflow templates, the log and backups. Only admins add and change people.</p></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Maintenance</h3><p>Backups, storage and planned downtime.</p></div>
          <div class="set-grid">
            <label class="tg wide"><span><span class="t-name">Maintenance mode</span><span class="t-help">Everyone sees the notice, and only the people who look after the settings can ask questions while this is on.</span></span><input type="checkbox" class="switch" id="s-maint" data-name="Maintenance mode"></label>
            <div class="f wide"><label for="s-maintmsg">Notice shown during maintenance</label><input id="s-maintmsg" type="text" value="The assistant is being updated. Please try again shortly."></div>
            <div class="f"><label for="s-backup">Automatic backup</label><select id="s-backup"><option value="day" selected>Every day, 2:00 AM</option><option value="week">Every Sunday, 2:00 AM</option><option value="off">Off</option></select><p class="help">The newest 7 backups are kept on the server.</p></div>
            <div class="f"><label for="s-keep">Keep chat history for</label><select id="s-keep"><option value="ever" selected>Until someone deletes it</option><option value="7">7 years</option><option value="3">3 years</option><option value="1">1 year</option></select><p class="help">A chat older than this, counted from its last question, is deleted for good.</p></div>
            <div class="fact-row wide"><span><span class="t-name">Last backup</span><span class="t-help" id="s-lastbackup">Checking.</span></span><span class="kb-actions"><a class="btn tall" id="s-backupget" href="/settings/backup/download" hidden>Download</a><button type="button" class="btn tall" id="s-backupnow">Back up now</button></span></div>
            <div class="wide"><span class="t-name">Storage</span><span class="t-help" id="s-storage">Checking.</span><div class="meter" id="s-meter" role="img" aria-label="Storage used"><i style="width:0"></i></div></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>About</h3><p>Which build of the app this is.</p></div>
          <div class="set-grid">
            <p class="wide"><span class="t-name">Version 1.0</span><span class="t-help">Chats, cases, files, people and settings are kept in the firm’s own database on this server.</span></p>
          </div>
        </section>
        </div>
        <div class="set-save"><button type="submit" class="btn-solid">Save changes</button><span class="set-status" role="status"></span></div>
      </form>

      <form class="set-panel" id="set-ai" role="tabpanel" aria-labelledby="tab-ai" novalidate autocomplete="off" hidden>
        <div class="card-head"><div><h2>AI</h2><p>The model behind the assistant, what it may answer, and the working rules it follows.</p></div></div>
        <p class="set-lock" hidden>Only the people who look after the firm’s settings can change these.</p>
        <div class="set-cols">
        <section class="set-sec">
          <div class="set-head"><h3>Connection</h3><p>The AI service behind the assistant.</p></div>
          <div class="set-grid">
            <div class="wide"><span class="t-name">Claude API key</span><span class="t-help" id="s-keystate">The key is kept in the .env file on the server and is never shown here.</span></div>
            <div class="f wide"><label for="s-model">Model</label><select id="s-model"><option value="opus" selected>Claude Opus 5.6 (most thorough)</option><option value="sonnet">Claude Sonnet 5.6 (faster, lower cost)</option><option value="haiku">Claude Haiku 5.5 (fastest)</option></select></div>
            <div class="f"><label for="s-limit">Monthly spending limit</label><select id="s-limit"><option value="none" selected>No limit</option><option value="200">RM 200</option><option value="500">RM 500</option><option value="1000">RM 1,000</option></select><p class="help">The assistant stops answering for the month once this is reached.</p></div>
            <div class="f"><label for="s-rate">Ringgit for one US dollar</label><input id="s-rate" type="text" inputmode="decimal" placeholder="For example, 4.50"><p class="help">Claude is billed in US dollars. With a rate here, costs also show in ringgit. Update it when the rate moves.</p></div>
            <div class="wide"><span class="t-name">Spent this month</span><span class="t-help" id="s-spend">Checking.</span><div id="s-spend-people"></div></div>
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
          <div class="set-head"><h3>Memory</h3><p>What the assistant keeps and works from, besides the chat in front of it.</p></div>
          <div class="set-grid">
            <label class="tg wide"><span><span class="t-name">Law library</span><span class="t-help">The assistant reads a provision in the firm’s law library before it says what the provision provides. Off: it answers from its own knowledge only.</span></span><input type="checkbox" class="switch" id="s-library" data-name="Law library" checked></label>
            <label class="tg wide"><span><span class="t-name">Case notes</span><span class="t-help">The assistant notes the key points of a case and keeps them up to date, so the next chat starts from them. Off: it reads the notes and only people change them.</span></span><input type="checkbox" class="switch" id="s-casenotes" data-name="Case notes" checked></label>
            <label class="tg wide"><span><span class="t-name">Drafting guides</span><span class="t-help">Before it drafts a document, the assistant reads the firm’s guide for that kind of document.</span></span><input type="checkbox" class="switch" id="s-guides" data-name="Drafting guides" checked></label>
            <label class="tg wide"><span><span class="t-name">Case bank</span><span class="t-help">Before it cites case law, the assistant searches the firm’s case bank. It adds the cases it relies on from its own knowledge, marked as not checked, for a lawyer to check.</span></span><input type="checkbox" class="switch" id="s-casebank" data-name="Case bank" checked></label>
            <label class="tg wide"><span><span class="t-name">Open case files only when needed</span><span class="t-help">Off: every file of an imported case folder goes to the assistant, which is the most thorough. On: the first chat reads them all and describes each one; later chats get the descriptions and open only the files a question needs, which costs less on large folders.</span></span><input type="checkbox" class="switch" id="s-lean" data-name="Open case files only when needed"></label>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Law library updates</h3><p>Checks every law in the library against the official website its text was taken from.</p></div>
          <div class="set-grid">
            <div class="f"><label for="s-lawcheck">Automatic check</label><select id="s-lawcheck"><option value="month" selected>Every month</option><option value="week">Every week</option><option value="off">Off</option></select><p class="help">Runs by itself on the server. It needs the server’s scheduler.</p></div>
            <div class="f"><span class="lbl">What the check does</span><p class="help" style="margin-top:0">It asks each publisher whether the file a law’s text was taken from is still the one it publishes. A law found changed is marked, and the assistant says so when it cites that law. The check does not rewrite a text: new texts arrive with an update of the application.</p></div>
            <div class="fact-row wide"><span><span class="t-name">Law library</span><span class="t-help" id="s-law-state">Checking.</span></span><span class="kb-actions"><button type="button" class="btn tall" id="s-law-stop" hidden>Stop</button><button type="button" class="btn-solid" id="s-law-check">Check for updates</button></span></div>
            <div class="wide" id="s-law-run" hidden><div class="meter" id="s-law-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="How far the check has got"><i style="width:0"></i></div><p class="help" id="s-law-eta"></p></div>
            <div class="wide" id="s-law-changed" hidden></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>How the assistant works</h3><p>The working rules it follows in every chat.</p></div>
          <div class="set-grid">
            <fieldset class="f wide" style="border:0;padding:0;margin:0"><legend class="lbl" style="padding:0">When someone asks for a draft</legend><div class="radios"><label><input type="radio" name="s-draft" value="auto" data-name="When someone asks for a draft" checked>Write the draft at once, unless they ask to discuss first</label><label><input type="radio" name="s-draft" value="ask" data-name="When someone asks for a draft">Always ask the key questions before drafting</label><label><input type="radio" name="s-draft" value="always" data-name="When someone asks for a draft">Always write the draft at once</label></div></fieldset>
            <div class="f"><label for="s-anslang">Language of answers</label><select id="s-anslang"><option value="same" selected>Same as the question</option><option value="en">English</option><option value="ms">Bahasa Malaysia</option></select></div>
            <div class="f"><label for="s-courtlang">Language of court documents</label><select id="s-courtlang"><option value="both" selected>Bahasa Malaysia with English translation</option><option value="ms">Bahasa Malaysia only</option><option value="en">English only</option></select></div>
            <div class="f wide"><label for="s-rules">Instructions for the assistant</label><textarea id="s-rules"></textarea><p class="help">House style and standing rules, one per line.</p></div>
            <div class="f wide"><label for="s-note">Note under the question box</label><input id="s-note" type="text" value="General information on Malaysian law, not legal advice. Check each source before you rely on it."></div>
          </div>
        </section>
        <section class="set-sec">
          <div class="set-head"><h3>Long chats</h3><p>What happens when a chat grows past what the AI can read at once.</p></div>
          <div class="set-grid">
            <div class="f wide"><label for="s-archive">Archive the earlier part when a chat reaches</label><select id="s-archive"><option value="200">200,000 tokens</option><option value="400" selected>400,000 tokens</option><option value="600">600,000 tokens</option></select><p class="help">The archived part stays in the chat. Anyone can open it, and the assistant can still look things up in it.</p></div>
            <label class="tg wide"><span><span class="t-name">Keep files with the chat</span><span class="t-help">Always on. Every image and file pasted or uploaded is stored in the chat’s folder in My knowledge base.</span></span><input type="checkbox" class="switch" id="s-keepfiles" data-name="Keep files with the chat" checked disabled></label>
          </div>
        </section>
        </div>
        <div class="set-save"><button type="submit" class="btn-solid">Save changes</button><span class="set-status" role="status"></span></div>
      </form>

      <div class="set-panel" id="set-people" role="tabpanel" aria-labelledby="tab-people" hidden><div id="people-body"></div></div>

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
      <fieldset class="box"><legend>Document to generate</legend>
        <label for="st-form">Text of the document <span class="opt-note">(optional)</span></label>
        <textarea id="st-form" class="tall" spellcheck="false" placeholder="For example, the firm's letter of appointment"></textarea>
        <p class="hint">A case shows “Generate document” at this step and downloads this text as a Word file with its own names filled in. Write a field in curly brackets where a name belongs: {client}, {firm}, {firm_address}, {firm_phone}, {firm_email}, {case}, {case_number}, {court}, {role}, {lawyer}, {date}. Start a line with # for a centred heading. Leave a blank to fill by hand in square brackets.</p>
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
    <div class="dialog-actions">
      <button type="button" class="btn" id="codes-new">Create new codes</button>
      <button type="button" class="btn" id="codes-save">Download</button>
      <button type="button" class="btn-solid" id="codes-close">Done</button>
    </div>
  </dialog>

  <dialog class="dialog" id="person-dialog" aria-labelledby="person-title">
    <form id="person-form" autocomplete="off" novalidate>
      <h2 id="person-title">Add a person</h2>
      <p class="hint" id="person-hint">They sign in with this email address and the password you set here. Tell them the password yourself; the app sends no email.</p>
      <label for="person-name">Name</label>
      <input type="text" id="person-name" maxlength="120">
      <label for="person-email">Email address</label>
      <input type="email" id="person-email" maxlength="200" autocapitalize="none" spellcheck="false">
      <label for="person-role">Role</label>
      <select id="person-role"><option value="staff">Staff</option><option value="partner">Partner</option><option value="admin">Admin</option></select>
      <p class="help">Admins add people and change every setting. Partners open every case. Staff open the cases they are on, when the firm limits case folders.</p>
      <label for="person-pass" id="person-pass-label">Password</label>
      <input type="password" id="person-pass" autocomplete="new-password">
      <p class="form-error" id="person-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="person-cancel">Cancel</button>
        <button type="submit" class="btn-solid" id="person-save">Add person</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog" id="password-dialog" aria-labelledby="password-title">
    <form id="password-form" autocomplete="off" novalidate>
      <h2 id="password-title">Change password</h2>
      <p class="hint" id="password-hint"></p>
      <label for="pw-current">Password you use now</label>
      <input type="password" id="pw-current" autocomplete="current-password">
      <label for="pw-new">New password</label>
      <input type="password" id="pw-new" autocomplete="new-password">
      <label for="pw-again">New password again</label>
      <input type="password" id="pw-again" autocomplete="new-password">
      <p class="form-error" id="password-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="password-cancel">Cancel</button>
        <button type="submit" class="btn-solid">Change password</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog" id="twofa-dialog" aria-labelledby="twofa-title">
    <form id="twofa-form" autocomplete="off" novalidate>
      <h2 id="twofa-title">Turn on two-step verification</h2>
      <p class="hint">Open an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator, and scan this code. Then enter the 6 digits the app shows.</p>
      <div class="qr" id="twofa-qr" aria-label="QR code for the authenticator app"></div>
      <p class="hint">Cannot scan? Type this key into the app: <b class="key" id="twofa-key"></b></p>
      <label for="twofa-code">Code from the app</label>
      <input type="text" id="twofa-code" inputmode="numeric" maxlength="7" autocomplete="one-time-code">
      <p class="form-error" id="twofa-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="twofa-cancel">Cancel</button>
        <button type="submit" class="btn-solid">Turn on</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog" id="pass-dialog" aria-labelledby="pass-title">
    <form id="pass-form" autocomplete="off" novalidate>
      <h2 id="pass-title"></h2>
      <p class="hint" id="pass-hint"></p>
      <label for="pass-input">Your password</label>
      <input type="password" id="pass-input" autocomplete="current-password">
      <p class="form-error" id="pass-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="pass-cancel">Cancel</button>
        <button type="submit" class="btn-solid" id="pass-ok">Continue</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog" id="members-dialog" aria-labelledby="members-title">
    <form id="members-form" autocomplete="off">
      <h2 id="members-title">People on this case</h2>
      <p class="hint" id="members-hint"></p>
      <div class="pick-list" id="members-list"></div>
      <p class="form-error" id="members-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="members-cancel">Cancel</button>
        <button type="submit" class="btn-solid">Save</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog" id="note-dialog" aria-labelledby="note-title">
    <form id="note-form" autocomplete="off">
      <h2 id="note-title">Add a case note</h2>
      <p class="hint">The assistant reads the notes each time this case is brought into a chat.</p>
      <label for="note-topic">Topic</label>
      <select id="note-topic"></select>
      <label for="note-text">Note</label>
      <textarea id="note-text" rows="5" maxlength="1500" required></textarea>
      <p class="form-error" id="note-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="note-cancel">Cancel</button>
        <button type="submit" class="btn-solid">Save note</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog wide" id="law-dialog" aria-labelledby="law-title">
    <h2 id="law-title"></h2>
    <p class="hint" id="law-meta"></p>
    <div class="law-text" id="law-text" tabindex="0"></div>
    <p class="hint" id="law-source"></p>
    <div class="dialog-actions">
      <button type="button" class="btn" id="law-prev">Previous</button>
      <button type="button" class="btn" id="law-next">Next</button>
      <button type="button" class="btn" id="law-whole">Open the whole law</button>
      <button type="button" class="btn-solid" id="law-close">Close</button>
    </div>
  </dialog>

  <dialog class="dialog wide" id="bank-dialog" aria-labelledby="bank-title">
    <form id="bank-form" autocomplete="off">
      <h2 id="bank-title"></h2>
      <p class="hint" id="bank-state"></p>
      <div id="bank-read" class="guide-read" tabindex="0"></div>
      <div id="bank-fields">
        <label for="bank-name">Name of the case</label>
        <input type="text" id="bank-name" maxlength="300" required placeholder="The parties, as reported">
        <div class="row2">
          <div><label for="bank-cite">Citation</label><input type="text" id="bank-cite" maxlength="200" placeholder="As in the law report"></div>
          <div><label for="bank-year">Year decided</label><input type="number" id="bank-year" min="1800" max="2100" step="1" inputmode="numeric"></div>
        </div>
        <div class="row2">
          <div><label for="bank-court">Court</label><input type="text" id="bank-court" maxlength="120" placeholder="For example, Federal Court"></div>
          <div><label for="bank-side">Helps</label><select id="bank-side"></select></div>
        </div>
        <label for="bank-issue">Point it is used for</label>
        <input type="text" id="bank-issue" maxlength="200" required placeholder="For example, Limitation: when time starts to run for a contract claim">
        <label for="bank-holding">What the court decided</label>
        <textarea id="bank-holding" rows="5" maxlength="6000" required></textarea>
        <label for="bank-passages">Passages from the report</label>
        <textarea id="bank-passages" rows="5" maxlength="6000" placeholder="The words the firm quotes, each with its paragraph or page number"></textarea>
        <label for="bank-notes">Notes on using it</label>
        <textarea id="bank-notes" rows="3" maxlength="6000" placeholder="How to use it, and how the other side may answer or distinguish it"></textarea>
        <label class="check"><input type="checkbox" id="bank-checked"><span>I have read this case in the law report, and what is written here is right.</span></label>
      </div>
      <p class="form-error" id="bank-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="bank-cancel">Close</button>
        <button type="button" class="btn" id="bank-edit">Change or check</button>
        <button type="submit" class="btn-solid" id="bank-save">Save case</button>
      </div>
    </form>
  </dialog>

  <dialog class="dialog wide" id="guide-dialog" aria-labelledby="guide-title">
    <form id="guide-form" autocomplete="off">
      <h2 id="guide-title"></h2>
      <p class="hint" id="guide-state"></p>
      <div id="guide-read" class="guide-read" tabindex="0"></div>
      <div id="guide-fields">
        <label for="guide-name">Title</label>
        <input type="text" id="guide-name" maxlength="200" required placeholder="For example, Letter of undertaking">
        <label for="guide-when">Use it when</label>
        <input type="text" id="guide-when" maxlength="400" placeholder="For example, the client must give a written undertaking">
        <label for="guide-body">Guide</label>
        <textarea id="guide-body" rows="16" required></textarea>
        <p class="hint">Write what to check first, the structure, the firm’s style and the mistakes to avoid. Saving records the guide as checked by you.</p>
      </div>
      <p class="form-error" id="guide-error" role="alert" hidden></p>
      <div class="dialog-actions">
        <button type="button" class="btn" id="guide-cancel">Close</button>
        <button type="button" class="btn" id="guide-edit">Edit guide</button>
        <button type="submit" class="btn-solid" id="guide-save">Save guide</button>
      </div>
    </form>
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
      <p class="hint">Tick a folder to bring every file in it, or choose its files one by one. Nothing is uploaded again.</p>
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

@if (\App\Support\Firm::get('general.lang') === 'ms' && is_file(public_path('js/lang-ms.js')))
{{-- The interface in Bahasa Malaysia: this turns the English wording into Malay as the screens are drawn. --}}
<script src="{{ asset('js/lang-ms.js') }}?v={{ filemtime(public_path('js/lang-ms.js')) }}"></script>
@endif
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
</body>
</html>
