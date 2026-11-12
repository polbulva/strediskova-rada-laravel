@if ($editable)
<script>window.SCHEDULE = {season: @json($season), url: @json(route('schedule.index')), token: @json(csrf_token()), ajax: @json((bool) ($ajax ?? false))};</script>
@endif
