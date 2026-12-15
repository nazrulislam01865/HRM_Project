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
    <div class="body">{{ $body }}</div>{{-- $body is cleaned HTML (App\Support\SafeHtml) --}}
    <div class="sign">
        @if ($signed)
            <strong>{{ $signed->signature_method === 'acknowledged' ? 'Accepted electronically' : 'Signed electronically' }}</strong><br>
            @if ($signed->signature_path && Storage::disk('local')->exists($signed->signature_path))
                <img src="data:{{ Storage::disk('local')->mimeType($signed->signature_path) }};base64,{{ base64_encode(Storage::disk('local')->get($signed->signature_path)) }}" alt="" style="max-height: 50px;"><br>
            @endif
            {{ $signed->signature_name }} · {{ $signed->accepted_at->format('j F Y, H:i') }}
            @if ($signed->employee_comment)<div class="meta">Comment: {{ $signed->employee_comment }}</div>@endif
        @else
            Employee signature:
            <div class="line"></div>
            <div class="meta">{{ $employee->display_name }} · Date: ____________</div>
        @endif
    </div>
</body>
</html>
