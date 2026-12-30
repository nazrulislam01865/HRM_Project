{{-- Shows the fixed wording of every screen in the user's language. Needs no per-page work: the text of each page is looked up in
     the dictionary of the translation engine (GET /locale/dictionary) and swapped in, also after Livewire updates and page changes.
     Left alone: scripts, form values, and the Translations screens (they show English next to the translation on purpose). --}}
@if (\App\Support\Ui::current() !== \Itqan\TranslationEngine\Languages::source())
<script data-navigate-once>
(() => {
    if (window.__pageTranslator) return;
    const code = @js(\App\Support\Ui::current());
    const store = 'hrm_dictionary_' + code;
    const SKIP = 'script,style,textarea,code,pre,svg,[data-no-translate],.translation-admin';
    const ATTRS = ['placeholder', 'title', 'aria-label', 'alt'];
    let dict = {}, shapes = null;
    try { dict = JSON.parse(localStorage.getItem(store) || '{}').d || {}; } catch (e) {}
    const MONTHS = { Jan: 1, Feb: 2, Mar: 3, Apr: 4, May: 5, Jun: 6, Jul: 7, Aug: 8, Sep: 9, Oct: 10, Nov: 11, Dec: 12 };
    const lookup = (t) => {
        const k = t.replace(/\s+/g, ' ').trim();
        if (! k) return null;
        if (dict[k] !== undefined) return dict[k];
        // Dates such as "19 Dec 2026" or "19 Dec 2026, 10:15" (Chinese order).
        let d = k.match(/^(\d{1,2}) (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) (\d{4})(, \d{1,2}:\d{2})?$/);
        if (d) return d[3] + '年' + MONTHS[d[2]] + '月' + d[1] + '日' + (d[4] ? ' ' + d[4].slice(2) : '');
        // "Mon, 28 Dec 2026", "December 2026" and "28 Dec 2026 to 30 Dec 2026".
        d = k.match(/^(Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*, (\d.*)$/);
        if (d && lookup(d[2])) return lookup(d[2]) + ' ' + '周' + { Mon: '一', Tue: '二', Wed: '三', Thu: '四', Fri: '五', Sat: '六', Sun: '日' }[d[1]];
        d = k.match(/^(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]* (\d{4})$/);
        if (d) return d[2] + '年' + MONTHS[d[1]] + '月';
        d = k.match(/^(\d{1,2} [A-Z][a-z]{2} \d{4}) to (\d{1,2} [A-Z][a-z]{2} \d{4})$/);
        if (d) return lookup(d[1]) + ' 至 ' + lookup(d[2]);
        // Phrases around a name: "From Personal phone", "default “6 months”" (the name is translated when it can be).
        if (! shapes) shapes = Object.keys(dict).filter((x) => x.includes('§')).map((x) => [new RegExp('^' + x.split('§').map((p) => p.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('(.+?)') + '$'), dict[x]]);
        for (const [re, to] of shapes) { const m = k.match(re); if (m) return to.replace('§', lookup(m[1]) ?? m[1]); }
        // Numbers and a name in one sentence: "5 late day(s) … of Casual Leave" is looked up as "# late day(s) … of §".
        const counted = k.replace(/\d+/g, '#');
        if (counted !== k) {
            const found = k.match(/\d+/g);
            for (const [re, to] of shapes) {
                const m = counted.match(re);
                if (! m || ! m[0].includes('#')) continue;
                let n = 0;
                const name = m[1].replace(/#/g, () => found[found.length - (m[1].match(/#/g) || []).length] ?? '');
                return to.replace(/#/g, () => found[n++] ?? '').replace('§', lookup(name) ?? name);
            }
        }
        // Parts joined by a dot: "HR enters it when assigning · default “6 months”".
        if (k.includes(' · ')) { const parts = k.split(' · ').map((x) => lookup(x) ?? x); if (parts.some((x, i) => x !== k.split(' · ')[i])) return parts.join(' · '); }
        // Text with numbers: "Showing 1–10 of 18 employees" is looked up as "Showing #–# of # employees".
        if (! /\d/.test(k)) return null;
        const nums = k.match(/\d+/g), pattern = dict[k.replace(/\d+/g, '#')];
        if (pattern === undefined) return null;
        let i = 0;
        return pattern.replace(/#/g, () => nums[i++] ?? '');
    };

    const text = (node) => {
        const v = node.nodeValue, to = lookup(v);
        if (to !== null) node.nodeValue = v.match(/^\s*/)[0] + to + v.match(/\s*$/)[0];
    };
    const element = (el) => {
        if (el.nodeType !== 1 || el.closest(SKIP)) return;
        for (const a of ATTRS) { const v = el.getAttribute && el.getAttribute(a); if (v) { const to = lookup(v); if (to !== null) el.setAttribute(a, to); } }
    };
    const walk = (root) => {
        if (root.nodeType === 3) { if (! root.parentElement?.closest(SKIP)) text(root); return; }
        if (root.nodeType !== 1 || root.closest(SKIP)) return;
        element(root);
        root.querySelectorAll('[placeholder],[title],[aria-label],[alt]').forEach(element);
        const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, { acceptNode: (n) => n.parentElement?.closest(SKIP) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT });
        let n; while ((n = w.nextNode())) text(n);
    };
    const apply = () => walk(document.body);

    let queued = new Set(), pending = false;
    new MutationObserver((records) => {
        for (const r of records) {
            if (r.type === 'childList') r.addedNodes.forEach((n) => queued.add(n));
            else if (r.type === 'characterData') queued.add(r.target);
            else if (r.type === 'attributes') queued.add(r.target);
        }
        if (pending) return;
        pending = true;
        requestAnimationFrame(() => { pending = false; const nodes = [...queued]; queued = new Set(); nodes.forEach((n) => n.isConnected && walk(n)); });
    }).observe(document.documentElement, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS });

    window.__pageTranslator = { apply };
    apply();

    // Fetch the dictionary when it is missing or changed (the version is checked by the server's ETag).
    fetch(@js(route('locale.dictionary')), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then((r) => r.ok ? r.json() : null)
        .then((data) => {
            if (! data || ! data.d) return;
            const fresh = JSON.stringify(data.d) !== JSON.stringify(dict);
            try { localStorage.setItem(store, JSON.stringify(data)); } catch (e) {}
            dict = data.d; shapes = null;
            if (fresh) apply();
        }).catch(() => {});
})();
</script>
@endif
