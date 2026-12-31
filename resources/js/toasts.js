/**
 * Lower-right toast notifications.
 *
 *  - Every Livewire save (or other write, or file download) shows a loader with a percentage,
 *    then how it ended. Nothing has to be added to each page; see WORK below.
 *  - Every file upload shows its progress, and a clear message when the server refuses
 *    the file (too large for the web server, wrong type, network error). Before, a refused
 *    upload failed silently and looked like the button did nothing.
 *  - Anything can show one: window.dispatchEvent(new CustomEvent('toast', { detail: { … } }))
 *    or, from PHP, $this->dispatch('toast', title: '…', message: '…', type: 'success').
 */

function toastStore() {
    let seq = 0;

    return {
        items: [],

        /** @returns {number} the toast id, to update or close it later */
        show({ id = null, type = 'info', title = '', message = '', progress = null, timeout = 4500 } = {}) {
            const existing = id !== null ? this.items.find((t) => t.id === id) : null;
            if (existing) {
                Object.assign(existing, { type, title, message, progress });
                this.schedule(existing, timeout);
                return existing.id;
            }
            const toast = { id: id ?? ++seq, type, title, message, progress, timer: null, countdown: false };
            this.items.push(toast);
            if (this.items.length > 4) this.items.shift();
            this.schedule(toast, timeout);
            return toast.id;
        },

        schedule(toast, timeout) {
            clearTimeout(toast.timer);
            toast.countdown = false;
            if (timeout && toast.type !== 'loading') {
                // Restart the countdown bar animation.
                requestAnimationFrame(() => { toast.countdown = true; toast.duration = timeout; });
                toast.timer = setTimeout(() => this.close(toast.id), timeout);
            }
        },

        close(id) {
            this.items = this.items.filter((t) => t.id !== id);
        },
    };
}

function errorCount(component) {
    const errors = component?.snapshot?.memo?.errors ?? component?.ephemeral?.errors ?? {};
    return Object.keys(errors).length;
}

document.addEventListener('alpine:init', () => {
    window.Alpine.store('toasts', toastStore());
    window.toast = (options) => window.Alpine.store('toasts').show(options);
    window.addEventListener('toast', (e) => window.toast(Array.isArray(e.detail) ? e.detail[0] : e.detail));
});

// Every action that writes data or prepares a file gets a loader with a percentage. Screen-only actions
// (open, close, switch tab, filter) are left alone.
const WORK = /^(reassign|escalate|resubmit|save|submit|publish|approve|reject|decide|assign|send|invite|add(Employee|Department|Grade|Position)|delete|archive|restore|revoke|extend|withdraw|change|create|upload|accept|decline|override|overturn|uphold|appeal|answer|askInfo|remind|bulkRemind|mark|keep|skip|move|export|download|sample|generate|runCheck|import|login|punch|lock|reopen|reverse|evaluate|link|readFile)/;
// These only write when given an id; without one they just close a form.
const WORK_WITH_PARAMS = /^(cancel|confirm)$/;

/**
 * The server does not report how far a save has got, so the percentage is an estimate:
 * it rises while we wait, slows down before the end and shows 100% only once the server answers.
 */
function workLoader(title) {
    let progress = 5;
    const id = window.toast({ type: 'loading', title, message: 'Keep this page open.', progress, timeout: 0 });
    const timer = setInterval(() => {
        // Dismissed by the user: do not bring it back.
        if (!window.Alpine.store('toasts').items.some((t) => t.id === id)) return clearInterval(timer);
        progress = Math.min(95, progress + Math.max(1, Math.round((95 - progress) * 0.08)));
        window.toast({ id, type: 'loading', title, message: 'Keep this page open.', progress, timeout: 0 });
    }, 250);

    return {
        done(result) {
            clearInterval(timer);
            window.toast({ id, progress: 100, timeout: 2000, ...result });
        },
    };
}

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptAction(({ action, onSuccess, onError, onFailure }) => {
        const name = action.name;
        if (!WORK.test(name) && !(WORK_WITH_PARAMS.test(name) && action.params?.length)) return;

        const draft = name === 'saveDraft';
        const file = /^(export|download|sample|generate)/.test(name);
        const loader = workLoader(draft ? 'Saving draft…' : file ? 'Preparing your file…' : /^(save|submit)/.test(name) ? 'Saving…' : 'Working…');

        onSuccess(() => setTimeout(() => {
            const problems = errorCount(action.component);
            // Refused for a reason that belongs to no field: "process" (a switched-off process, a balance that ran out).
            const refusal = [action.component?.snapshot?.memo?.errors?.process].flat()[0];
            loader.done(refusal ? { type: 'warning', title: 'Not done', message: refusal, timeout: 8000 } : problems
                ? { type: 'warning', title: draft ? 'Draft not saved' : 'Not saved', message: 'Fix the highlighted ' + (problems === 1 ? 'field' : 'fields') + ' and try again.', timeout: 6000 }
                : { type: 'success', title: draft ? 'Draft saved' : 'Done (100%)', message: draft ? 'You can come back and finish it later.' : '' });
        }, 0));
        const failed = () => loader.done({ type: 'error', title: draft ? 'Couldn’t save the draft' : 'Something went wrong', message: 'Check your connection and try again.', timeout: 7000 });
        onError(failed);
        onFailure(failed);
    });
});

// File uploads: progress, and a message when the upload is refused.
const uploads = new WeakMap();
const nameOf = (input) => input?.files?.[0]?.name ?? 'file';

document.addEventListener('livewire-upload-start', (e) => {
    uploads.set(e.target, window.toast({ type: 'loading', title: 'Uploading ' + nameOf(e.target) + '…', progress: 0, timeout: 0 }));
});
document.addEventListener('livewire-upload-progress', (e) => {
    const id = uploads.get(e.target);
    if (id) window.toast({ id, type: 'loading', title: 'Uploading ' + nameOf(e.target) + '…', progress: e.detail?.progress ?? 0, timeout: 0 });
});
document.addEventListener('livewire-upload-finish', (e) => {
    const id = uploads.get(e.target);
    if (id) window.toast({ id, type: 'success', title: 'Uploaded', message: nameOf(e.target), timeout: 2500 });
});
document.addEventListener('livewire-upload-cancel', (e) => {
    const id = uploads.get(e.target);
    if (id) window.Alpine.store('toasts').close(id);
});
document.addEventListener('livewire-upload-error', (e) => {
    const input = e.target;
    const file = input?.files?.[0];
    const mb = file ? (file.size / 1048576).toFixed(1) : null;
    const id = uploads.get(input);
    window.toast({
        id: id ?? null,
        type: 'error',
        title: 'Upload failed',
        message: (file ? file.name + ' (' + mb + ' MB) ' : 'The file ') + 'was not accepted. Use a PDF, Word, JPG or PNG file up to 10 MB. If a small file also fails, the server upload limit needs raising.',
        timeout: 10000,
    });
});

// Links that open a saved draft (or anything slow) can carry data-loading-toast="Loading draft…":
// the toast shows while the next page loads and closes once it is there.
let pageLoadToast = null;
document.addEventListener('click', (e) => {
    const link = e.target.closest?.('[data-loading-toast]');
    if (!link || e.ctrlKey || e.metaKey || e.shiftKey) return;
    pageLoadToast = window.toast({ type: 'loading', title: link.dataset.loadingToast, message: 'Just a moment.', timeout: 0 });
});
document.addEventListener('livewire:navigated', () => {
    if (pageLoadToast) {
        window.toast({ id: pageLoadToast, type: 'success', title: 'Draft loaded', message: 'Pick up where you left off.', timeout: 3000 });
        pageLoadToast = null;
    }
});

// Deleting a draft confirms itself in the same corner.
document.addEventListener('livewire:init', () => {
    window.Livewire.interceptAction(({ action, onSuccess }) => {
        if (action.name !== 'deleteDraft') return;
        onSuccess(() => window.toast({ type: 'success', title: 'Draft deleted' }));
    });
});
