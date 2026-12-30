/**
 * Narrow screens: a table that does not fit shows one card per row (see .table-stack in app.css). Views that already
 * use table-stack label their own cells; every other table with a header row gets the class and the labels here, again
 * after each Livewire redraw because the redraw restores the server's HTML.
 */
/** Always cards on phones. Below a wide desktop, also when the columns are squeezed or run off the side. */
function fit(table) {
    const box = table.parentElement;
    if (!box.clientWidth) return;
    if (!watched.has(box)) {
        watched.add(box);
        sizes.observe(box);
    }
    table.classList.remove('is-stacked');
    const columns = table.tHead?.rows[0]?.cells.length ?? 0;
    const cramped = window.innerWidth < 1280 && columns > 2 && (box.clientWidth < columns * 100 || table.scrollWidth > box.clientWidth + 1);
    table.classList.toggle('is-stacked', window.innerWidth < 768 || cramped);
}

function stackTables() {
    document.querySelectorAll('main table, [role="dialog"] table').forEach((table) => {
        // A cell with nothing in it still holds spaces, so CSS :empty misses it and its column name shows alone.
        table.querySelectorAll(':scope > tbody > tr > td').forEach((cell) => {
            const blank = !cell.firstElementChild && !cell.textContent.trim();
            if (cell.classList.contains('stack-blank') !== blank) cell.classList.toggle('stack-blank', blank);
        });
        if (table.classList.contains('table-stack') && !table.hasAttribute('data-auto')) return fit(table);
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
                } else if (cell.querySelector('input[type=checkbox]') && !cell.textContent.trim()) {
                    // A tick box needs no column name beside it.
                    cell.removeAttribute('data-label');
                } else if (i === 0 && cell.colSpan === 1 && !cell.querySelector('input') && !/^[\d\s.,#-]*$/.test(cell.textContent)) {
                    // The first column names the row, unless it is only a number such as a priority.
                    if (!cell.classList.contains('stack-title')) cell.classList.add('stack-title');
                } else if (cell.colSpan === 1 && names[i]) cell.setAttribute('data-label', names[i]);
            });
        });
        fit(table);
    });
}

let queued = false;
function queue() {
    if (queued) return;
    queued = true;
    queueMicrotask(() => {
        queued = false;
        stackTables();
        // Our own class changes must not start another round.
        changes.takeRecords();
    });
}

const watched = new WeakSet();
// The room for a table also changes when the window is resized or the side menu opens.
const sizes = new ResizeObserver(() => requestAnimationFrame(queue));

// Watching the page covers first load, page changes, Livewire updates and modals alike.
const changes = new MutationObserver(queue);
changes.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
window.addEventListener('resize', queue);
queue();
