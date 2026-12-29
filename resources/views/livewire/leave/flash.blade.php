@if (session('status'))<p class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700" role="status">{{ session('status') }}</p>@endif
@if (session('error'))<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ session('error') }}</p>@endif
