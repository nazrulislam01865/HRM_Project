{{-- The details of a language. Filled from the catalogue; each can be changed. --}}
@php $value = fn (string $key) => old($key, $language?->{$key} ?? ''); @endphp
<div class="lg-grid">
  @if($withCode)
    <div class="field">
      <label for="lg-code">Language code <span class="muted">(BCP 47)</span></label>
      <input id="lg-code" name="code" value="{{ $value('code') }}" maxlength="10" placeholder="fr, pt-BR, zh-Hant" data-lg="code" autocomplete="off">
      @error('code')<p class="gl-msg">{{ $message }}</p>@enderror
    </div>
  @endif
  <div class="field">
    <label for="lg-name">Name in English</label>
    <input id="lg-name" name="name" value="{{ $value('name') }}" maxlength="60" data-lg="name">
    @error('name')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
  <div class="field">
    <label for="lg-native">Name in the language</label>
    <input id="lg-native" name="native_name" value="{{ $value('native_name') }}" maxlength="60" data-lg="native_name">
    @error('native_name')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
  <div class="field">
    <label for="lg-slug">Web address</label>
    <input id="lg-slug" name="slug" value="{{ $value('slug') }}" maxlength="20" placeholder="fr" data-lg="slug" autocomplete="off">
    <p class="help">The pages will be at /<span data-lg-echo="slug">{{ $value('slug') ?: 'xx' }}</span>.</p>
    @error('slug')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
  <div class="field">
    <label for="lg-short">Button label</label>
    <input id="lg-short" name="short_label" value="{{ $value('short_label') }}" maxlength="12" data-lg="short_label">
    @error('short_label')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
  <div class="field">
    <label for="lg-script">Writing system <span class="muted">(ISO 15924)</span></label>
    <select id="lg-script" name="script" data-lg="script">
      @foreach($scripts as $script)
        <option value="{{ $script }}" @selected($value('script') === $script)>{{ $script }}</option>
      @endforeach
    </select>
    <p class="help">Right-to-left writing (Arab, Hebr) makes the pages right to left.</p>
    @error('script')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
  <div class="field">
    <label for="lg-digits">Digits</label>
    <select id="lg-digits" name="digits" data-lg="digits">
      @foreach($numbering as $system)
        <option value="{{ $system }}" @selected(($value('digits') ?: 'latn') === $system)>{{ $system === 'latn' ? '0-9 (latn)' : implode('', \Itqan\TranslationEngine\Support\Scripts::digits($system)) . ' (' . $system . ')' }}</option>
      @endforeach
    </select>
    @error('digits')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
  <div class="field lg-wide">
    <label for="lg-prompt">How the translator is told the language</label>
    <input id="lg-prompt" name="prompt_name" value="{{ $value('prompt_name') }}" maxlength="120" placeholder="French (France)" data-lg="prompt_name">
    <p class="help">Name the variant and region, e.g. "Brazilian Portuguese" or "Modern Standard Arabic".</p>
    @error('prompt_name')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
  <div class="field">
    <label for="lg-html">Page language value <span class="muted">(optional)</span></label>
    <input id="lg-html" name="html_lang" value="{{ $value('html_lang') }}" maxlength="20" placeholder="Same as the code" data-lg="html_lang">
    @error('html_lang')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
  <div class="field">
    <label for="lg-font">Font <span class="muted">(optional)</span></label>
    <input id="lg-font" name="font_family" value="{{ $value('font_family') }}" maxlength="80" placeholder="Noto Sans Arabic" data-lg="font_family">
    <p class="help">A Google Fonts name, for scripts the site's fonts do not have.</p>
    @error('font_family')<p class="gl-msg">{{ $message }}</p>@enderror
  </div>
</div>
