/**
 * Phones: tables show one card per row (see .table-stack in app.css). Views that already use table-stack label
 * their own cells; every other table with a header row gets the class and the labels here, again after each
 * Livewire redraw because the redraw restores the server's HTML.
 */
function stackTables() {
    document.querySelectorAll('main table, [role="dialog"] table').forEach((table) => {
        if (table.classList.contains('table-stack') && !table.hasAttribute('data-auto')) return;
        // Text of documents and templates is laid out by its author.
        if (!table.tHead || table.closest('.doc-body, .doc-page, [contenteditable]')) return;
        const names = [...table.tHead.rows[table.tHead.rows.length - 1].cells].map((th) => th.textContent.trim());
        // Writing the class again counts as a change even when it is already there, and would loop the observer.
        if (!table.hasAttribute('data-auto') || !table.classList.contains('table-stack')) {
            table.classList.add('table-stack');
            table.setAttribute('data-auto', '');
        }
        [...table.tBodies].flatMap((body) => [...body.rows]).forEach((row) => {
            [...row.cells].forEach((cell, i) => {
                // A cell of buttons needs no column name.
                if (cell.querySelector('button, a.btn, a.btn-primary')) {
                    if (!cell.classList.contains('stack-actions')) cell.classList.add('stack-actions');
                } else if (cell.colSpan === 1 && names[i]) cell.setAttribute('data-label', names[i]);
            });
        });
    });
}

let queued = false;
function queue() {
    if (queued) return;
    queued = true;
    queueMicrotask(() => { queued = false; stackTables(); });
}

// Watching the page covers first load, page changes, Livewire updates and modals alike.
new MutationObserver(queue).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
queue();
