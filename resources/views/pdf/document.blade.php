<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    {{-- The PDF engine needs the stylesheet embedded; its source lives in resources/css/pdf.css. --}}
    <style>{!! file_get_contents(resource_path('css/pdf.css')) !!}</style>
</head>
<body>
    <div class="head">
        <div class="company">{{ $company }}</div>
        <div class="meta">Version {{ $version }} · {{ $employee->display_name }} ({{ $employee->employee_code }})</div>
    </div>
    <h1>{{ $title }}</h1>
    <div class="body">{{ $body }}</div>
    <div class="sign">
        @if ($signed)
            <strong>Signed electronically</strong><br>
            {{ $signed->signature_name }} · {{ $signed->accepted_at->format('j F Y, H:i') }}
        @else
            Employee signature:
            <div class="line"></div>
            <div class="meta">{{ $employee->display_name }} · Date: ____________</div>
        @endif
    </div>
</body>
</html>
