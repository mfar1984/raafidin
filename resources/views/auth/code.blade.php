<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Enter your code: {{ config('app.name') }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Literata:opsz,wght@7..72,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>

<div class="login" id="login" role="main">
  <div class="login-brand">
    <div class="login-id">
      <div class="mark holo" aria-hidden="true"><span>ARM</span></div>
      <div>
        <p class="login-firm">{{ config('app.name') }}</p>
        <p class="login-what">Malaysian law assistant</p>
      </div>
    </div>
    <p class="login-foot">For the firm’s lawyers and staff only. Every sign-in is recorded in the activity log.</p>
  </div>
  <div class="login-main">
    <div class="login-box">

      <form method="post" action="{{ route('login.code') }}" novalidate autocomplete="off">
        @csrf
        <h1>Enter your code</h1>
        <p class="login-lead">Your password was right. Now enter the 6-digit code from your authenticator app.</p>

        @error('login')
          <p class="login-alert" role="alert">{{ $message }}</p>
        @enderror

        <div class="f">
          <label for="li-code">Code</label>
          <div class="inp">
            <svg class="inp-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17.500h2"/></svg>
            <input type="text" id="li-code" name="code" inputmode="numeric" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" autofocus
              @error('code') aria-invalid="true" aria-describedby="li-code-err" @enderror>
            @error('code')
              <p class="f-err" id="li-code-err">{{ $message }}</p>
            @enderror
          </div>
          <p class="help">No phone with you? Enter one of your recovery codes instead. Each works once.</p>
        </div>

        <button type="submit" class="btn-solid">Sign in</button>
        <p class="login-back"><a href="{{ route('login') }}">Sign in as someone else</a></p>
      </form>

    </div>
  </div>
</div>

@if (\App\Support\Firm::get('general.lang') === 'ms' && is_file(public_path('js/lang-ms.js')))
{{-- The interface in Bahasa Malaysia: this turns the English wording into Malay as the screens are drawn. --}}
<script src="{{ asset('js/lang-ms.js') }}?v={{ filemtime(public_path('js/lang-ms.js')) }}"></script>
@endif
</body>
</html>
