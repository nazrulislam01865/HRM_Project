<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#1b2430;">
  <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:24px;border:1px solid #e2e7ee;">
    <p style="margin:0 0 6px;font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#b4540a;font-weight:bold;">Needs attention</p>
    <h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;">{{ $integrationName }}: {{ $label }}</h1>
    <p style="margin:0 0 16px;font-size:15px;line-height:1.55;">{{ $reason }}</p>
    @if($correlationId)
      <p style="margin:0 0 16px;font-size:13px;color:#5b6675;">Tracking ID: <code>{{ $correlationId }}</code></p>
    @endif
    <p style="margin:0 0 20px;font-size:15px;line-height:1.55;">Nothing is lost: the work waits until the problem is fixed.@if($adminUrl) You can see all problems, test the connection and try again here:@endif</p>
    @if($adminUrl)
      <p style="margin:0;"><a href="{{ $adminUrl }}" style="display:inline-block;padding:10px 16px;border-radius:8px;background:#0b6fb8;color:#ffffff;text-decoration:none;font-weight:bold;">Open the admin page</a></p>
    @endif
    <p style="margin:20px 0 0;font-size:12px;color:#8a94a3;">The same problem is emailed at most once an hour. It is also written to the log.</p>
  </div>
</body>
</html>
