@if ($flash = session('flash'))
    <p class="message {{ ($flash['type'] ?? '') === 'success' ? 'success' : 'error' }}">{{ $flash['message'] }}</p>
@endif
