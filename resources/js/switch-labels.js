/**
 * "On" / "Off" beside every yes/no tick box (owner, 2026-11-28): settings,
 * modules, branch and product switches, so it's plain at a glance which
 * way each one is set, before and after saving. A box opts in with
 * data-switch; list choices and "remove" ticks don't. Wording comes from
 * window.xposText (partials/form-feedback).
 */
const word = (key, fallback) => (window.xposText && window.xposText[key]) || fallback;

// Inline styles, not Tailwind classes: Tailwind's build doesn't read JS files.
const ON = { background: '#dcfce7', color: '#166534' };
const OFF = { background: '#f3f4f6', color: '#4b5563' };
// Dark mode (2026-11-29): <html class="dark">.
const DARK_ON = { background: 'rgb(34 197 94 / 0.2)', color: '#86efac' };
const DARK_OFF = { background: '#374151', color: '#d1d5db' };
const dark = () => document.documentElement.classList.contains('dark');

function addLabel(box) {
    if (box.dataset.switchReady) {
        return;
    }
    box.dataset.switchReady = '1';

    const badge = document.createElement('span');
    badge.setAttribute('aria-hidden', 'true');
    Object.assign(badge.style, {
        display: 'inline-block', flexShrink: '0', minWidth: '2.25rem', textAlign: 'center',
        padding: '0.05rem 0.4rem', borderRadius: '9999px', fontSize: '0.7rem', fontWeight: '600', lineHeight: '1.1rem',
    });
    const update = () => {
        badge.textContent = box.checked ? word('switchOn', 'On') : word('switchOff', 'Off');
        Object.assign(badge.style, box.checked ? (dark() ? DARK_ON : ON) : (dark() ? DARK_OFF : OFF));
    };
    box.insertAdjacentElement('afterend', badge);
    box.addEventListener('change', update);
    // Boxes ticked by a script (Alpine's x-model) don't fire change.
    box.addEventListener('input', update);
    update();
}

function scan(root = document) {
    root.querySelectorAll('input[type="checkbox"][data-switch]').forEach(addLabel);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => scan());
} else {
    scan();
}
