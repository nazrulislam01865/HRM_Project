import './toasts';
import './session-guard';
import './stack-tables';

/**
 * After any Livewire save/validate round trip, jump straight to the first
 * invalid field instead of leaving the user wherever they were scrolled to.
 * Long forms (profile edit, add employee) made it easy to miss a validation
 * error further up the page, which looked like "the warning won't go away"
 * once the field actually in error was off screen.
 */
function scrollToFirstError() {
    // Only real, visible messages count. Some components keep an empty, hidden ".error" placeholder
    // (the photo upload does), which used to pull the page down after every action, e.g. "Same as present address".
    const message = [...document.querySelectorAll('.error')]
        .find((el) => el.textContent.trim() !== '' && el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden');
    if (!message) return;
    const field = message.parentElement?.querySelector('input, select, textarea') || message.previousElementSibling;
    const target = field || message;
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (field && typeof field.focus === 'function') {
        field.focus({ preventScroll: true });
    }
}

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ succeed }) => {
        succeed(() => requestAnimationFrame(scrollToFirstError));
    });
});

// Copy text to the clipboard. The Clipboard API only works on HTTPS or localhost,
// so on a plain-HTTP server fall back to a hidden textarea.
window.copyText = async (text) => {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch (e) {
        // fall through to the fallback below
    }

    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.className = 'fixed -left-[9999px] top-0';
    document.body.appendChild(area);
    area.select();
    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch (e) {
        ok = false;
    }
    area.remove();
    return ok;
};

/**
 * Shared image-cropping math and canvas rendering for the photo upload component.
 * The crop "stage" is a square box on screen; the image always covers it
 * (like CSS object-fit: cover), and the user can zoom and drag to reposition.
 */
function makeCropEngine(stageSize, outSize) {
    let img = null;
    let naturalW = 0;
    let naturalH = 0;
    let baseScale = 1; // scale at which the image just covers the stage
    let zoom = 1; // 1..3, multiplies baseScale
    let offsetX = 0;
    let offsetY = 0;

    function displayedSize() {
        const scale = baseScale * zoom;
        return { w: naturalW * scale, h: naturalH * scale, scale };
    }

    function clamp() {
        const { w, h } = displayedSize();
        const minX = Math.min(0, stageSize - w);
        const minY = Math.min(0, stageSize - h);
        offsetX = Math.max(minX, Math.min(0, offsetX));
        offsetY = Math.max(minY, Math.min(0, offsetY));
    }

    return {
        load(image) {
            img = image;
            naturalW = image.naturalWidth || image.width;
            naturalH = image.naturalHeight || image.height;
            baseScale = Math.max(stageSize / naturalW, stageSize / naturalH);
            zoom = 1;
            const { w, h } = displayedSize();
            offsetX = (stageSize - w) / 2;
            offsetY = (stageSize - h) / 2;
        },
        get zoom() { return zoom; },
        setZoom(z) {
            zoom = Math.max(1, Math.min(3, z));
            clamp();
        },
        pan(dx, dy) {
            offsetX += dx;
            offsetY += dy;
            clamp();
        },
        style() {
            const { w, h } = displayedSize();
            return `width:${w}px;height:${h}px;transform:translate(${offsetX}px,${offsetY}px);`;
        },
        toBlob(quality = 0.92) {
            return new Promise((resolve) => {
                const canvas = document.createElement('canvas');
                canvas.width = outSize;
                canvas.height = outSize;
                const ctx = canvas.getContext('2d');
                ctx.imageSmoothingQuality = 'high';
                const k = outSize / stageSize;
                const { w, h } = displayedSize();
                ctx.drawImage(img, offsetX * k, offsetY * k, w * k, h * k);
                canvas.toBlob((blob) => resolve(blob), 'image/jpeg', quality);
            });
        },
    };
}

const STAGE = 280;
const OUT = 480;

function photoUploadFactory({ wireModel, autoSaveMethod = null, removeMethod = null, maxSizeMb = 2 }) {
    return {
        open: false,
        dragOver: false,
        error: '',
        uploading: false,
        progress: 0,
        zoomModel: 1,
        engine: null,
        objectUrl: null,

        pick() {
            this.$refs.input.click();
        },

        onInputChange(e) {
            const file = e.target.files && e.target.files[0];
            e.target.value = '';
            if (file) this.startCrop(file);
        },

        onDrop(e) {
            this.dragOver = false;
            const file = e.dataTransfer.files && e.dataTransfer.files[0];
            if (file) this.startCrop(file);
        },

        startCrop(file) {
            this.error = '';
            if (!file.type.startsWith('image/')) {
                this.error = 'Please choose a JPG or PNG image.';
                return;
            }
            if (file.size > maxSizeMb * 1024 * 1024) {
                this.error = `The image must be ${maxSizeMb} MB or smaller.`;
                return;
            }

            const img = new Image();
            this.objectUrl = URL.createObjectURL(file);
            img.onload = () => {
                this.engine = makeCropEngine(STAGE, OUT);
                this.engine.load(img);
                this.zoomModel = 1;
                this.$refs.stage.style.backgroundImage = '';
                this.$nextTick(() => {
                    this.$refs.stageImg.src = this.objectUrl;
                    this.$refs.stageImg.style.cssText = this.engine.style();
                });
                this.open = true;
            };
            img.onerror = () => { this.error = 'That file could not be read as an image.'; };
            img.src = this.objectUrl;
        },

        onZoomInput() {
            this.engine.setZoom(parseFloat(this.zoomModel));
            this.$refs.stageImg.style.cssText = this.engine.style();
        },

        dragState: null,
        onStageDown(e) {
            const p = e.touches ? e.touches[0] : e;
            this.dragState = { x: p.clientX, y: p.clientY };
        },
        onStageMove(e) {
            if (!this.dragState) return;
            const p = e.touches ? e.touches[0] : e;
            const dx = p.clientX - this.dragState.x;
            const dy = p.clientY - this.dragState.y;
            this.dragState = { x: p.clientX, y: p.clientY };
            this.engine.pan(dx, dy);
            this.$refs.stageImg.style.cssText = this.engine.style();
        },
        onStageUp() {
            this.dragState = null;
        },
        onWheel(e) {
            e.preventDefault();
            this.zoomModel = Math.max(1, Math.min(3, this.zoomModel - e.deltaY * 0.0015));
            this.onZoomInput();
        },

        closeCrop() {
            this.open = false;
            if (this.objectUrl) URL.revokeObjectURL(this.objectUrl);
            this.engine = null;
        },

        confirm() {
            this.uploading = true;
            this.progress = 0;
            this.engine.toBlob().then((blob) => {
                const file = new File([blob], 'photo.jpg', { type: 'image/jpeg' });
                this.$wire.upload(wireModel, file, () => {
                    this.uploading = false;
                    this.closeCrop();
                    if (autoSaveMethod) this.$wire.call(autoSaveMethod);
                }, () => {
                    this.uploading = false;
                    this.error = 'The upload failed. Please try again.';
                }, (event) => {
                    this.progress = event.detail.progress;
                });
            });
        },

        remove() {
            if (removeMethod && window.confirm('Remove this photo?')) this.$wire.call(removeMethod);
        },
    };
}

function fileDropzoneFactory() {
    return {
        dragOver: false,
        fileName: '',
        init() {
            // A re-render can rebuild this element; take the name back from the server.
            this.fileName = this.$el.dataset.selected || '';
        },
        onChange(e) {
            const file = e.target.files && e.target.files[0];
            this.fileName = file ? file.name : '';
        },
        onDrop(e) {
            this.dragOver = false;
            const file = e.dataTransfer.files && e.dataTransfer.files[0];
            if (!file) return;
            // Hand the dropped file to the real input so Livewire's own
            // wire:model upload handling picks it up, unchanged.
            const input = this.$refs.input;
            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            this.fileName = file.name;
        },
        clear() {
            this.fileName = '';
            this.$refs.input.value = '';
            this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
        },
    };
}

const VARIABLE_PATTERN = /\{\{\s*([A-Za-z0-9_ ]+?)\s*\}\}/g;

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function headline(key) {
    return key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

/**
 * Rich text editor for HR document templates. `html` is entangled with the Livewire
 * `content` property (sent on the next request, so typing costs no round trips); the
 * preview renders in the browser. The server cleans the HTML again when it is saved.
 */
function templateEditorFactory({ html, labels, title, company }) {
    return {
        html,
        title,
        labels,
        company,
        zoom: 100,
        // Side-by-side preview; can be hidden to give the editor the full width (remembered per browser).
        showPreview: localStorage.getItem('tplPreview') !== '0',
        togglePreview() {
            this.showPreview = !this.showPreview;
            localStorage.setItem('tplPreview', this.showPreview ? '1' : '0');
        },
        custom: '',
        range: null,
        footerSlot: 'right',
        init() {
            this.$refs.editor.innerHTML = this.html || '';
            // Remember the caret however it moved (typing, clicks, arrow keys, paste) so a
            // variable chip or toolbar button acts where the user was writing.
            this._track = () => this.remember();
            document.addEventListener('selectionchange', this._track);
        },
        destroy() {
            document.removeEventListener('selectionchange', this._track);
        },
        sync() {
            const editor = this.$refs.editor;
            this.html = editor.innerText.trim() === '' && !editor.querySelector('table, li') ? '' : editor.innerHTML;
        },
        remember() {
            const selection = window.getSelection();
            if (selection.rangeCount && this.$refs.editor.contains(selection.anchorNode)) {
                this.range = selection.getRangeAt(0).cloneRange();
            }
        },
        restore() {
            const editor = this.$refs.editor;
            editor.focus();
            const selection = window.getSelection();
            if (this.range && editor.contains(this.range.startContainer)) {
                selection.removeAllRanges();
                selection.addRange(this.range);
            } else if (!editor.contains(selection.anchorNode)) {
                // Never used the editor yet: continue at the end of the text.
                const range = document.createRange();
                range.selectNodeContents(editor);
                range.collapse(false);
                selection.removeAllRanges();
                selection.addRange(range);
            }
        },
        cmd(name) {
            this.restore();
            if (name === 'code') {
                const text = window.getSelection().toString() || 'code';
                document.execCommand('insertHTML', false, '<code>' + escapeHtml(text) + '</code>&nbsp;');
            } else if (name === 'table') {
                const row = '<tr><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>';
                document.execCommand('insertHTML', false, '<table><tbody>' + row + row + '</tbody></table><p><br></p>');
            } else {
                document.execCommand(name, false, null);
            }
            this.remember();
            this.sync();
        },
        insertVar(key) {
            key = String(key).trim().toLowerCase().replace(/[^a-z0-9_ ]/g, '').replace(/\s+/g, '_');
            if (!key) return;
            this.restore();
            document.execCommand('insertText', false, '{{' + key + '}}');
            this.remember();
            this.sync();
        },
        previewHtml() {
            return (this.html || '').replace(VARIABLE_PATTERN, (match, key) => {
                key = key.trim().toLowerCase().replace(/\s+/g, '_');
                const label = this.labels[key] || headline(key);
                return '<mark class="rounded bg-amber-100 px-0.5">[' + escapeHtml(label) + ']</mark>';
            });
        },
        /** Add a token or word to the footer box last focused (left / centre / right). */
        addToFooter(token) {
            const slot = this.footerSlot;
            const current = (this.$wire.footer[slot] || '').trim();
            this.$wire.footer[slot] = current ? current + (slot === 'right' ? '  ·  ' : '  ·  ') + token : token;
            this.$nextTick(() => this.$refs['footer_' + slot]?.focus());
        },
        /** Footer text as it will print: page numbers as 1, document details filled, other variables as labels. */
        footerPreview(text) {
            const known = { page: '1', pages: '1', company_name: this.company, document_title: this.title || 'Untitled template', document_version: this.$wire.version || '' };
            return escapeHtml(text || '').replace(VARIABLE_PATTERN, (match, key) => {
                key = key.trim().toLowerCase().replace(/\s+/g, '_');
                if (key in known) return escapeHtml(known[key]);
                return '<mark class="rounded bg-amber-100 px-0.5">[' + escapeHtml(this.labels[key] || headline(key)) + ']</mark>';
            });
        },
        printPreview() {
            printElement(this.$refs.page, this.title || 'Document');
        },
    };
}

/** Print just one element (a document preview) in a clean window, with the app's styles. */
window.printElement = function printElement(element, title) {
    const styles = Array.from(document.querySelectorAll('link[rel=stylesheet], style')).map((n) => n.outerHTML).join('');
    const win = window.open('', '_blank', 'width=900,height=1000');
    if (!win) return;
    win.document.write('<!DOCTYPE html><html><head><title>' + escapeHtml(title) + '</title>' + styles
        + '<style>body{background:#fff;margin:0} .doc-page{box-shadow:none;border:0;min-height:0;max-width:none}</style></head><body>'
        + element.outerHTML + '</body></html>');
    win.document.close();
    // Give the copied stylesheets a moment to load before printing.
    setTimeout(() => { try { win.focus(); win.print(); } catch (e) {} }, 600);
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('photoUpload', photoUploadFactory);
    window.Alpine.data('fileDropzone', fileDropzoneFactory);
    window.Alpine.data('templateEditor', templateEditorFactory);
    window.Alpine.data('phoneInput', phoneInputFactory);
    window.Alpine.data('variablePicker', variablePickerFactory);
});

/**
 * Global keyboard navigation: Enter / ArrowDown move to the next field,
 * ArrowUp moves to the previous one, everywhere in the app, not just with
 * a mouse. Scoped to the current form (or the whole page outside a form),
 * and skips anything that already has its own meaning for these keys
 * (textareas, selects, checkboxes/radios, buttons, menus, contenteditable).
 */
(function () {
    const FIELD_SELECTOR = [
        'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]):not([type=submit]):not([type=button]):not([disabled])',
        'select:not([disabled])',
    ].join(',');

    function isVisible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function fieldsIn(root) {
        return Array.from(root.querySelectorAll(FIELD_SELECTOR)).filter(isVisible);
    }

    function focusNext(target, direction) {
        const root = target.closest('form') || document;
        const fields = fieldsIn(root);
        const index = fields.indexOf(target);
        if (index === -1) return false;
        const next = fields[index + direction];
        if (!next) return false;
        next.focus();
        if (next.select && next.tagName === 'INPUT') next.select();
        return true;
    }

    // These input types already use Up/Down for their own native stepping
    // (number spinners, date/time segment values) - don't hijack that.
    const ARROW_EXEMPT_TYPES = ['number', 'date', 'time', 'month', 'week', 'datetime-local', 'range'];

    document.addEventListener('keydown', (e) => {
        if (e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) return;
        const target = e.target;
        if (!target || !target.matches || !target.matches(FIELD_SELECTOR)) return;
        if (target.closest('[role="menu"], [data-no-keynav]')) return;

        if (e.key === 'ArrowDown') {
            if (ARROW_EXEMPT_TYPES.includes(target.type)) return;
            if (focusNext(target, 1)) e.preventDefault();
        } else if (e.key === 'ArrowUp') {
            if (ARROW_EXEMPT_TYPES.includes(target.type)) return;
            if (focusNext(target, -1)) e.preventDefault();
        } else if (e.key === 'Enter') {
            if (target.tagName === 'SELECT') return;
            if (!focusNext(target, 1)) return;
            e.preventDefault();
        }
    });
})();

/**
 * Phone number with a dialling-code picker (resources/views/components/phone-input.blade.php).
 * Keeps one international value (+8801712345678) in Livewire and splits it for editing.
 */
function phoneInputFactory({ value, country, countryField, codes }) {
    return {
        value,
        codes,
        picked: '',
        number: '',
        manual: false,

        init() {
            this.split(this.value);
            if (!this.picked && country && this.codes[country]) this.picked = country;
            // Follow the related country field (e.g. country of residence) until a code is picked by hand.
            if (countryField) {
                document.addEventListener('change', (e) => {
                    if (e.target?.id !== countryField || this.manual) return;
                    if (this.codes[e.target.value]) { this.picked = e.target.value; this.sync(); }
                });
            }
            this.$watch('value', (v) => { if (v !== this.compose()) this.split(v); });
        },

        split(v) {
            const digits = String(v || '').replace(/[^\d+]/g, '');
            if (!digits) { this.number = ''; return; }
            if (!digits.startsWith('+')) { this.number = digits; return; }
            const rest = digits.slice(1);
            // Longest matching code wins (+880 before +8); keep the country already chosen if it fits.
            const match = Object.values(this.codes).filter((c) => rest.startsWith(c)).sort((a, b) => b.length - a.length)[0];
            if (!match) { this.number = rest; return; }
            if (this.codes[this.picked] !== match) {
                this.picked = (country && this.codes[country] === match) ? country : Object.keys(this.codes).find((n) => this.codes[n] === match);
            }
            this.number = rest.slice(match.length);
        },

        compose() {
            const n = String(this.number || '').replace(/\D/g, '').replace(/^0+(?=\d{6})/, '');
            if (!n) return '';
            return this.picked ? '+' + this.codes[this.picked] + n : n;
        },

        sync() {
            this.value = this.compose();
        },
    };
}

/**
 * Variable search for the template builder (inside templateEditor, whose insertVar / html / labels it uses).
 * Searches the employee fields and the company's saved custom variables, and creates new ones.
 */
function variablePickerFactory({ catalog, autoKeys, aliases = {} }) {
    const slug = (s) => String(s || '').trim().toLowerCase().replace(/[^a-z0-9_ ]/g, ' ').trim().replace(/\s+/g, '_').slice(0, 60);
    // Other names a field answers to (joining_date -> join_date), so searching any of them finds the field.
    const aliasWords = {};
    Object.entries(aliases).forEach(([alias, target]) => { aliasWords[target] = (aliasWords[target] || '') + ' ' + alias.replace(/_/g, ' '); });
    return {
        catalog,
        aliases,
        autoKeys: new Set(autoKeys),
        query: '',
        open: false,
        active: 0,
        creating: false,
        saving: false,
        error: '',
        draft: { label: '', source: 'input', field: '', default: '' },
        slug,

        /** Matches grouped for the list; each item carries its position for keyboard moves. */
        groups() {
            const q = this.query.trim().toLowerCase();
            const terms = q.split(/\s+/).filter(Boolean);
            const hits = this.catalog.filter((v) => {
                const hay = (v.label + ' ' + v.key + ' ' + v.key.replace(/_/g, ' ') + ' ' + v.group + (aliasWords[v.key] || '')).toLowerCase();
                return terms.every((t) => hay.includes(t));
            });
            // Without a search: saved custom variables first (the ones to reuse), then the employee fields.
            const order = ['Saved custom variables', 'Employee record', 'Employee profile'];
            const groups = order.map((name) => ({ name, items: hits.filter((v) => v.group === name).sort((a, b) => b.uses - a.uses || a.label.localeCompare(b.label)) }))
                .filter((g) => g.items.length);
            let i = 0;
            groups.forEach((g) => g.items = g.items.slice(0, q ? 50 : 8).map((v) => ({ ...v, index: i++ })));
            return groups;
        },
        total() {
            return this.groups().reduce((n, g) => n + g.items.length, 0);
        },
        canCreate() {
            const key = slug(this.query);
            return key !== '' && !this.catalog.some((v) => v.key === key) && !this.autoKeys.has(key);
        },
        /** The typed name is already taken by a field or saved variable that the search did not list: offer to use it. */
        existingKey() {
            const key = slug(this.query);
            if (!key || this.canCreate()) return null;
            const target = this.aliases[key] || key;
            return this.groups().some((g) => g.items.some((i) => i.key === target)) ? null : target;
        },
        move(step) {
            const max = this.total() + (this.canCreate() ? 1 : 0);
            if (!max) return;
            this.open = true;
            this.active = (this.active + step + max) % max;
        },
        choose() {
            if (this.creating) return;
            const items = this.groups().flatMap((g) => g.items);
            if (items[this.active]) this.pick(items[this.active].key);
            else if (this.canCreate()) this.startCreate();
            else if (this.existingKey()) this.pick(this.existingKey());
        },
        pick(key) {
            this.insertVar(key);
            this.close();
        },
        close() {
            this.open = false;
            this.creating = false;
            this.error = '';
        },
        startCreate() {
            const label = this.query.trim();
            this.draft = { label: label.charAt(0).toUpperCase() + label.slice(1), source: 'input', field: '', default: '' };
            this.creating = true;
            this.error = '';
            this.$nextTick(() => setTimeout(() => this.$refs.newLabel?.focus(), 30));
        },
        async create() {
            if (!slug(this.draft.label)) { this.error = 'Give the variable a name.'; return; }
            if (this.draft.source === 'profile' && !this.draft.field) { this.error = 'Choose the employee field.'; return; }
            this.saving = true;
            this.error = '';
            try {
                const key = await this.$wire.createVariable(this.draft.label, this.draft.source, this.draft.field || null, this.draft.default || null);
                if (!key) { this.error = 'The variable could not be saved. Check the name and try again.'; return; }
                if (!this.catalog.some((v) => v.key === key) && !this.autoKeys.has(key)) {
                    this.catalog.push({ key, label: this.draft.label, group: 'Saved custom variables', uses: 0,
                        from: this.draft.source === 'profile' ? 'From an employee field' : 'HR enters it when assigning' });
                }
                this.labels[key] = this.draft.label;
                this.query = '';
                this.pick(key);
                window.toast?.({ type: 'success', title: 'Variable created', message: '{' + '{' + key + '}' + '} is saved and can be reused in other templates.' });
            } catch (e) {
                this.error = 'The variable could not be saved. Check the name and try again.';
            } finally {
                this.saving = false;
            }
        },
        /** Custom (not automatically filled) variables already in this template's text. */
        customKeys() {
            const keys = [];
            for (const m of String(this.html || '').matchAll(VARIABLE_PATTERN)) {
                const key = m[1].trim().toLowerCase().replace(/\s+/g, '_');
                if (!this.autoKeys.has(key) && !keys.includes(key)) keys.push(key);
            }
            return keys;
        },
        labelFor(key) {
            return this.labels[key] || this.catalog.find((v) => v.key === key)?.label || headline(key);
        },
    };
}
