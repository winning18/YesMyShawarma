/**
 * An eye button on every password box (owner, 2026-11-28): staff and
 * customer pages alike, so a new password can be checked before it's
 * saved. Skips PIN boxes (inputmode="numeric") and any box that has its
 * own button already (data-reveal="off", e.g. the staff sign-in form).
 * Wording comes from window.xposText (partials/form-feedback).
 */
const EYE = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="20" height="20" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>';
const EYE_OFF = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="20" height="20" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>';

const label = (key, fallback) => (window.xposText && window.xposText[key]) || fallback;

function addReveal(input) {
    if (input.dataset.reveal === 'off' || input.dataset.revealReady || input.getAttribute('inputmode') === 'numeric') {
        return;
    }
    input.dataset.revealReady = '1';

    const wrap = document.createElement('div');
    wrap.style.position = 'relative';
    // The box's space above and below moves to the wrapper, so the button
    // sits in the middle of the box itself.
    const { marginTop, marginBottom } = window.getComputedStyle(input);
    wrap.style.marginTop = marginTop;
    wrap.style.marginBottom = marginBottom;
    input.style.marginTop = '0';
    input.style.marginBottom = '0';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    input.style.paddingRight = '3rem';

    const button = document.createElement('button');
    button.type = 'button';
    // Inline, not Tailwind classes: neither app's Tailwind build reads JS files.
    Object.assign(button.style, { position: 'absolute', top: '0', bottom: '0', right: '0', display: 'flex', alignItems: 'center', padding: '0 0.75rem', color: '#6b7280', background: 'none', border: '0', cursor: 'pointer' });
    const update = () => {
        const shown = input.type === 'text';
        button.innerHTML = shown ? EYE_OFF : EYE;
        button.setAttribute('aria-label', shown ? label('hidePassword', 'Hide password') : label('showPassword', 'Show password'));
        button.setAttribute('aria-pressed', shown ? 'true' : 'false');
    };
    button.addEventListener('click', () => {
        input.type = input.type === 'password' ? 'text' : 'password';
        update();
        input.focus();
    });
    update();
    wrap.appendChild(button);
}

function scan(root = document) {
    root.querySelectorAll('input[type="password"]').forEach(addReveal);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => scan());
} else {
    scan();
}
