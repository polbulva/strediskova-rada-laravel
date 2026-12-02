{{-- Karta schůzky v rozpisu ($meeting); při úpravách ji jde přetáhnout a otevřít v dialogu (data-sch-*, schedule/_script). --}}
@php($time = \App\Support\Schedule::timeRange($meeting))
@php($meta = \App\Support\Schedule::meetingMeta($meeting))
<div class="tt-card{{ $editable ? ' editable' : '' }}" style="border-left-color:hsl({{ \App\Support\Schedule::cardHue($meeting) }},55%,42%)"@if ($editable) draggable="true" data-sch-card data-sch-json="{{ json_encode(\App\Support\Schedule::cardData($meeting), JSON_UNESCAPED_UNICODE) }}" data-sch-id="{{ (int) $meeting['id'] }}"@endif>
    @if ($time !== '')<span class="tt-time">{{ $time }}</span>@endif
    <strong>{{ $meeting['group_name'] }}</strong>
    @if ($meta !== '')<span class="tt-meta">{{ $meta }}</span>@endif
    @if ($meeting['leaders'] !== '')<span class="tt-leaders">{{ $meeting['leaders'] }}</span>@endif
</div>
