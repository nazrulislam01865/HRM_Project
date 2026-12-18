/**
 * One browser holds one sign-in, shared by all its tabs. If someone signs in as another account (or signs out)
 * in one tab, the other open tabs would quietly carry on as that new account: a click in an employee's tab
 * would then open pages as the admin. This notices the change and asks the tab to reload, so nobody acts
 * as the wrong person without knowing. The layout marks each page with the signed-in user (#auth-user).
 */
const KEY = 'hrm-signed-in-user';

// The id this page was rendered for: '' on the sign-in page, null on pages without the marker.
const pageUser = () => {
    const el = document.getElementById('auth-user');
    return el ? el.dataset.id : null;
};

function remember() {
    const id = pageUser();
    if (id === null) return;
    hide();
    try { localStorage.setItem(KEY, id); } catch (e) {}
}

function hide() {
    document.getElementById('session-guard')?.remove();
}

function show(nowId) {
    const current = document.getElementById('session-guard');
    if (current && current.dataset.now === nowId) return;
    current?.remove();
    const signedOut = nowId === '';
    const wrap = document.createElement('div');
    wrap.id = 'session-guard';
    wrap.dataset.now = nowId;
    wrap.className = 'fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/60 p-4';
    wrap.setAttribute('role', 'alertdialog');
    wrap.setAttribute('aria-modal', 'true');
    wrap.setAttribute('aria-labelledby', 'session-guard-title');

    const box = document.createElement('div');
    box.className = 'w-full max-w-md rounded-xl bg-white p-5 shadow-xl';
    const title = document.createElement('h2');
    title.id = 'session-guard-title';
    title.className = 'text-lg font-semibold text-slate-900';
    title.textContent = signedOut ? 'You were signed out in another tab' : 'A different account signed in';
    const text = document.createElement('p');
    text.className = 'mt-2 text-sm text-slate-600';
    text.textContent = signedOut
        ? 'This tab is no longer signed in. Reload to sign in again.'
        : 'Another tab in this browser signed in as a different account, and all tabs share one sign-in. Reload to continue as the account that is signed in now. To use two accounts at the same time, open one of them in a private window or another browser.';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn-primary mt-4';
    button.textContent = 'Reload this tab';
    button.addEventListener('click', () => window.location.reload());

    box.append(title, text, button);
    wrap.append(box);
    document.body.append(wrap);
    button.focus();
}

function check() {
    const id = pageUser();
    let stored = null;
    try { stored = localStorage.getItem(KEY); } catch (e) {}
    if (id === null || stored === null) return;
    if (stored !== id) show(stored); else hide();
}

window.addEventListener('storage', (e) => { if (e.key === KEY) check(); });
window.addEventListener('focus', check);
window.addEventListener('pageshow', check);
document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') check(); });
document.addEventListener('DOMContentLoaded', remember);
document.addEventListener('livewire:navigated', remember);
