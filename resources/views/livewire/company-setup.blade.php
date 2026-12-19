<div>
    <x-page-header title="Company settings" subtitle="Company name, logo and theme. The theme applies to your company's users only." :crumbs="['Reporting & Admin', 'Company settings']" />

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    @cannot('company.update')
        <div class="mb-4 rounded-md border border-slate-200 bg-slate-50 px-4 py-2 text-sm text-slate-600">You can view these settings. Only a Super Admin can change them.</div>
    @endcannot

    <div class="card mb-5 w-full">
        <h3 class="mb-3 font-semibold">Logo</h3>
        @can('company.update')
        <x-photo-upload wire-model="logo" label="logo" size="h-20 w-20" max-size-mb="1"
            :current-url="$logoPath ? asset('storage/'.$logoPath) : null"
            hint="Square image, up to 1 MB."
            auto-save-method="saveLogo"
            :remove-method="$logoPath ? 'removeLogo' : null" />
        @else
            @if ($logoPath)<img src="{{ asset('storage/'.$logoPath) }}" alt="Company logo" class="h-20 w-20 rounded-lg object-cover ring-1 ring-slate-200">@else<p class="text-sm text-slate-500">No logo yet.</p>@endif
        @endcan
    </div>

    <div class="card w-full">
        <form wire:submit="save" class="space-y-4">
            <fieldset class="min-w-0 space-y-4" @cannot('company.update') disabled @endcannot>
            <div>
                <label class="label">Company name <span class="text-red-600" aria-hidden="true">*</span></label>
                <input wire:model="name" class="input">
                @error('name') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div x-data="themePicker({ logo: @js($logoPath ? asset('storage/'.$logoPath) : null), primary: @entangle('themePrimary'), accent: @entangle('themeAccent') })" x-init="init()" x-on:logo-changed.window="logo = $event.detail.url; mode = logo ? 'logo' : 'custom'; logo ? extract() : suggestions = []" class="space-y-4">
                <div>
                    <h4 class="mb-2 text-sm font-semibold text-slate-800">Colour theme</h4>
                    <div class="inline-flex rounded-lg bg-slate-100 p-1 text-sm" role="tablist">
                        <button type="button" role="tab" x-on:click="mode = 'logo'" :aria-selected="mode === 'logo'" class="rounded-md px-3 py-1.5 font-medium transition" :class="mode === 'logo' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'">From my logo</button>
                        <button type="button" role="tab" x-on:click="mode = 'custom'" :aria-selected="mode === 'custom'" class="rounded-md px-3 py-1.5 font-medium transition" :class="mode === 'custom' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'">Custom colours</button>
                    </div>
                </div>

                <div x-show="mode === 'logo'" x-cloak>
                    <template x-if="!logo"><p class="rounded-md border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">Upload a logo above and its colours will show up here.</p></template>
                    <template x-if="logo && !suggestions.length"><p class="rounded-md border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-500">This logo has no strong colour to pick from (it looks black, white or grey). Use Custom colours instead.</p></template>
                    <div x-show="suggestions.length">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <p class="text-xs text-slate-500">Colours found in your logo. Choose one.</p>
                            <button type="button" x-on:click="extract()" class="text-xs font-medium text-[var(--brand)] hover:underline">Read again</button>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <template x-for="(t, i) in suggestions" :key="'s'+i">
                                <button type="button" x-on:click="apply(t)" class="overflow-hidden rounded-xl border text-left transition hover:shadow-md" :class="isActive(t) ? 'border-[var(--brand)] ring-2 ring-[var(--brand)]/25' : 'border-slate-200'">
                                    <span class="flex h-14"><span class="w-1/4" :style="'background:'+t.accent"></span><span class="flex-1" :style="'background:'+t.primary"></span></span>
                                    <span class="block px-3 py-2"><span class="block text-sm font-medium text-slate-800" x-text="t.name"></span><span class="block font-mono text-xs uppercase text-slate-500" x-text="t.primary"></span></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div x-show="mode === 'custom'" x-cloak class="space-y-4">
                    <div>
                        <p class="mb-2 text-xs text-slate-500">Start from a ready-made theme, or set exact colours below.</p>
                        <div class="grid gap-2 sm:grid-cols-3 lg:grid-cols-6">
                            <template x-for="(t, i) in presets" :key="'p'+i">
                                <button type="button" x-on:click="apply(t)" class="flex items-center gap-2 rounded-lg border p-2 text-left text-xs transition hover:border-slate-400" :class="isActive(t) ? 'border-[var(--brand)] ring-2 ring-[var(--brand)]/20' : 'border-slate-200'">
                                    <span class="flex h-6 w-9 shrink-0 overflow-hidden rounded ring-1 ring-black/10"><span class="w-1/3" :style="'background:'+t.accent"></span><span class="flex-1" :style="'background:'+t.primary"></span></span>
                                    <span class="font-medium text-slate-700" x-text="t.name"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label">Primary colour <span class="text-red-600" aria-hidden="true">*</span></label>
                            <div class="flex gap-2">
                                <input type="color" x-model="primary" class="h-10 w-14 shrink-0 rounded-md border border-slate-300">
                                <input x-model="primary" maxlength="7" class="input font-mono uppercase" aria-label="Primary colour hex">
                            </div>
                            @error('themePrimary') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label">Sidebar colour <span class="text-red-600" aria-hidden="true">*</span></label>
                            <div class="flex gap-2">
                                <input type="color" x-model="accent" class="h-10 w-14 shrink-0 rounded-md border border-slate-300">
                                <input x-model="accent" maxlength="7" class="input font-mono uppercase" aria-label="Sidebar colour hex">
                            </div>
                            @error('themeAccent') <p class="error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 p-3">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="font-medium text-slate-500">Preview <span class="font-mono uppercase" x-text="primary + ' · ' + accent"></span></span>
                        <span :class="ratio(primary) >= 4.5 ? 'text-green-700' : 'text-amber-700'" x-text="ratio(primary) >= 4.5 ? 'Button text is readable' : 'Low contrast: white button text is hard to read'"></span>
                    </div>
                    <div class="flex overflow-hidden rounded-lg border border-slate-200" style="height: 112px">
                        <div class="flex w-32 shrink-0 flex-col gap-1.5 p-3" :style="'background:'+accent">
                            <span class="h-2 w-16 rounded bg-white/70"></span>
                            <span class="rounded px-2 py-1 text-[10px] font-semibold text-white" :style="'background:'+primary">Dashboard</span>
                            <span class="h-2 w-14 rounded bg-white/30"></span><span class="h-2 w-10 rounded bg-white/30"></span>
                        </div>
                        <div class="flex flex-1 flex-col justify-center gap-2 bg-slate-50 p-3">
                            <span class="h-2.5 w-28 rounded bg-slate-300"></span>
                            <div class="flex items-center gap-2"><span class="rounded-md px-3 py-1.5 text-xs font-medium text-white" :style="'background:'+primary">Save</span><span class="text-xs font-medium" :style="'color:'+primary">Link text</span><span class="h-2 w-24 overflow-hidden rounded-full bg-slate-200"><span class="block h-full w-2/3" :style="'background:'+primary"></span></span></div>
                        </div>
                    </div>
                </div>
            </div>
            @can('company.update')<button class="btn-primary">Save</button>@endcan
            </fieldset>
        </form>
    </div>
</div>

@script
<script>
Alpine.data('themePicker', (cfg) => ({
    logo: cfg.logo, primary: cfg.primary, accent: cfg.accent, suggestions: [], mode: cfg.logo ? 'logo' : 'custom',
    presets: [
        { name: 'Ocean', primary: '#2563eb', accent: '#0f172a' }, { name: 'Emerald', primary: '#047857', accent: '#0b1f1a' },
        { name: 'Violet', primary: '#6d28d9', accent: '#1a1033' }, { name: 'Rose', primary: '#be123c', accent: '#2a0f18' },
        { name: 'Amber', primary: '#b45309', accent: '#25180a' }, { name: 'Slate', primary: '#334155', accent: '#0f172a' },
    ],
    init() { if (this.logo) this.extract(); },
    isActive(t) { return t.primary.toLowerCase() === (this.primary || '').toLowerCase() && t.accent.toLowerCase() === (this.accent || '').toLowerCase(); },
    apply(t) { this.primary = t.primary; this.accent = t.accent; },
    lum(hex) { const c = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255).map(v => v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4)); return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]; },
    ratio(hex) { if (!/^#[0-9a-f]{6}$/i.test(hex || '')) return 0; return 1.05 / (this.lum(hex) + .05); },
    hsl2hex(h, s, l) { s /= 100; l /= 100; const k = n => (n + h / 30) % 12, a = s * Math.min(l, 1 - l), f = n => l - a * Math.max(-1, Math.min(k(n) - 3, Math.min(9 - k(n), 1))); return '#' + [f(0), f(8), f(4)].map(x => Math.round(x * 255).toString(16).padStart(2, '0')).join(''); },
    rgb2hsl(r, g, b) { r /= 255; g /= 255; b /= 255; const mx = Math.max(r, g, b), mn = Math.min(r, g, b), l = (mx + mn) / 2, d = mx - mn; let h = 0, s = 0; if (d) { s = d / (1 - Math.abs(2 * l - 1)); h = mx === r ? ((g - b) / d) % 6 : mx === g ? (b - r) / d + 2 : (r - g) / d + 4; h = (h * 60 + 360) % 360; } return [h, s * 100, l * 100]; },
    // Darken until white text reads on it (WCAG AA, 4.5:1).
    readable(h, s, l) { let hex = this.hsl2hex(h, s, l); while (this.ratio(hex) < 4.5 && l > 8) { l -= 2; hex = this.hsl2hex(h, s, l); } return hex; },
    // Yellows turn muddy olive when darkened for white text. Nudge them toward amber, which stays warm and readable.
    tone(h) { return h > 45 && h < 80 ? 36 + (h - 45) * .25 : h; },
    extract() {
        const img = new Image();
        img.onload = () => {
            const size = 64, cv = document.createElement('canvas'); cv.width = cv.height = size;
            const ctx = cv.getContext('2d', { willReadFrequently: true }); ctx.drawImage(img, 0, 0, size, size);
            let px; try { px = ctx.getImageData(0, 0, size, size).data; } catch (e) { return; }
            const bins = Array.from({ length: 36 }, () => ({ w: 0, s: 0, l: 0, x: 0, y: 0 }));
            for (let i = 0; i < px.length; i += 4) {
                if (px[i + 3] < 200) continue;
                const [h, s, l] = this.rgb2hsl(px[i], px[i + 1], px[i + 2]);
                if (s < 30 || l > 90 || l < 10) continue; // ignore white, black, grey and transparent
                const b = bins[Math.floor(h / 10) % 36], w = (s / 100) * (1 - Math.abs(l - 52) / 60);
                b.w += w; b.s += s * w; b.l += l * w; b.x += Math.cos(h * Math.PI / 180) * w; b.y += Math.sin(h * Math.PI / 180) * w;
            }
            const cands = bins.filter(b => b.w > 0).map(b => ({ w: b.w, h: (Math.atan2(b.y, b.x) * 180 / Math.PI + 360) % 360, s: b.s / b.w, l: b.l / b.w })).sort((a, b) => b.w - a.w);
            const total = cands.reduce((t, c) => t + c.w, 0), picked = [];
            // Strongest colours first, but never two that look alike (hues at least 35 degrees apart) or ones that barely appear.
            for (const c of cands) {
                if (picked.length >= 3 || c.w < total * .06) continue;
                if (picked.every(p => Math.min(Math.abs(p.h - c.h), 360 - Math.abs(p.h - c.h)) >= 35)) picked.push(c);
            }
            if (!picked.length) { this.suggestions = []; return; }
            const out = picked.map((c, i) => {
                const h = this.tone(c.h), s = Math.max(55, Math.min(88, c.s)), l = Math.max(36, Math.min(54, c.l));
                return { name: i === 0 ? 'Main logo colour' : (i === 1 ? 'Second colour' : 'Third colour'), primary: this.readable(h, s, l), accent: this.hsl2hex(h, Math.min(40, s), 12) };
            });
            const h0 = this.tone(picked[0].h);
            out.push({ name: 'Softer main colour', primary: this.readable(h0, 45, 40), accent: this.hsl2hex(h0, 18, 15) });
            this.suggestions = out;
        };
        img.src = this.logo.startsWith('data:') ? this.logo : this.logo + (this.logo.includes('?') ? '&' : '?') + 'v=' + Date.now();
    },
}));
</script>
@endscript
