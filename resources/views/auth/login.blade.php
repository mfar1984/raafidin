<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in: {{ config('app.name') }}</title>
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

      <form id="login-form" method="post" action="{{ route('login') }}" novalidate>
        @csrf
        <h1>Sign in</h1>
        <p class="login-lead">Use the email address registered with the firm.</p>

        @if (session('status'))
          <p class="login-notice" role="status">{{ session('status') }}</p>
        @endif
        @error('login')
          <p class="login-alert" role="alert">{{ $message }}</p>
        @enderror

        <div class="f">
          <label for="li-email">Email address</label>
          <div class="inp">
            <svg class="inp-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.500 7.500 8.500 6 8.500-6"/></svg>
            <input type="email" id="li-email" name="email" value="{{ old('email') }}" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false"
              @error('email') aria-invalid="true" aria-describedby="li-email-err" @enderror
              @unless ($errors->has('password') && ! $errors->has('email')) autofocus @endunless>
            @error('email')
              <p class="f-err" id="li-email-err">{{ $message }}</p>
            @enderror
          </div>
        </div>

        <div class="f">
          <label for="li-pass">Password</label>
          <div class="inp pw">
            <svg class="inp-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
            <input type="password" id="li-pass" name="password" autocomplete="current-password"
              @error('password') aria-invalid="true" aria-describedby="li-pass-err" @enderror
              @if ($errors->has('password') && ! $errors->has('email')) autofocus @endif>
            <button type="button" class="pw-show" aria-pressed="false" aria-label="Show password" title="Show password"></button>
            @error('password')
              <p class="f-err" id="li-pass-err">{{ $message }}</p>
            @enderror
          </div>
          <p class="help" id="li-caps" hidden>Caps Lock is on.</p>
        </div>

        <label class="check"><input type="checkbox" name="remember" value="1" @checked(old('remember'))><span>Keep me signed in on this device<small>Leave this off on a shared computer.</small></span></label>
        <button type="submit" class="btn-solid">Sign in</button>
      </form>

    </div>
  </div>
</div>

@if (\App\Support\Firm::get('general.lang') === 'ms' && is_file(public_path('js/lang-ms.js')))
{{-- The interface in Bahasa Malaysia: this turns the English wording into Malay as the screens are drawn. --}}
<script src="{{ asset('js/lang-ms.js') }}?v={{ filemtime(public_path('js/lang-ms.js')) }}"></script>
@endif
<script src="{{ asset('js/login.js') }}?v={{ filemtime(public_path('js/login.js')) }}"></script>
</body>
</html>
