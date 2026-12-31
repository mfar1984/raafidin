/* Sign-in page: show or hide the password, warn about Caps Lock, and move to the password after a wrong one. */
(function () {
  'use strict';
  const svg = d => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  const EYE = {
    on: '<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12z"/><circle cx="12" cy="12" r="3"/>',
    off: '<path d="m4 4 16 16"/><path d="M10 5.700a9.600 9.600 0 0 1 2-.2c6 0 9.500 6.500 9.500 6.500a17 17 0 0 1-2.900 3.700M6.400 7.600A16.600 16.600 0 0 0 2.500 12S6 18.500 12 18.500c1.500 0 2.900-.4 4.100-1"/><path d="M9.900 9.900a3 3 0 0 0 4.200 4.200"/>'
  };
  const pass = document.getElementById('li-pass'), email = document.getElementById('li-email');
  const eye = document.querySelector('.pw-show'), caps = document.getElementById('li-caps');

  function setEye(showing) {
    const label = showing ? 'Hide password' : 'Show password';
    eye.innerHTML = svg(showing ? EYE.off : EYE.on);
    eye.setAttribute('aria-pressed', String(showing));
    eye.setAttribute('aria-label', label);
    eye.title = label;
  }
  setEye(false);
  eye.addEventListener('click', () => {
    const showing = pass.type === 'text';
    pass.type = showing ? 'password' : 'text';
    setEye(!showing);
    pass.focus();
  });
  pass.addEventListener('keyup', e => { if (e.getModifierState) caps.hidden = !e.getModifierState('CapsLock'); });

  // After a wrong password the email is kept, so typing can start again in the password box.
  if (document.querySelector('.login-alert') && email.value) pass.focus();
})();
