@if (session()->has('success'))
    <p class="flash" role="status">{{ session('success') }}</p>
@endif
@if (session()->has('error'))
    <p class="flash flash-error" role="alert">{{ session('error') }}</p>
@endif
