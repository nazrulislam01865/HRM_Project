{{-- Plain page for the engine's admin screens, for projects that do not set
     config('translation.admin.layout') to their own admin layout. --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Translations') | {{ config('app.name') }}</title>
  <style>
    body { margin: 0; font: 15px/1.5 system-ui, sans-serif; color: #1b2430; background: #f4f6f9; }
    main { max-width: 1180px; margin: 0 auto; padding: 24px; }
    a { color: #0b6fb8; }
    .btn { display: inline-block; padding: 8px 14px; border: 1px solid #c9d3df; border-radius: 8px; background: #fff; color: inherit; text-decoration: none; cursor: pointer; font: inherit; }
    .btn.primary { background: #0b6fb8; border-color: #0b6fb8; color: #fff; }
    .btn.small { padding: 4px 10px; font-size: 13px; }
    table { width: 100%; border-collapse: collapse; background: #fff; }
    th, td { padding: 8px 10px; border-bottom: 1px solid #e2e7ee; text-align: start; vertical-align: top; }
    input, select, textarea { font: inherit; padding: 6px 8px; border: 1px solid #c9d3df; border-radius: 6px; }
  </style>
  @stack('styles')
</head>
<body>
  <main>
    <p><a href="{{ url((string) config('translation.admin.home', '/')) }}">← Back to admin</a></p>
    @yield('content')
  </main>
  @stack('scripts')
</body>
</html>
