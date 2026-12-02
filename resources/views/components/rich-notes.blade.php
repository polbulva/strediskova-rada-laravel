{{-- Poznámky k zobrazení: formátované v bloku .rich, prostý text jako odrážky podle odsazení. --}}
@props(['notes' => null])
@php($inner = \App\Support\RichText::notesInnerHtml($notes))
@if ($inner !== '' && \App\Support\RichText::isRichNotes($notes))<div class="rich">{!! $inner !!}</div>@else{!! $inner !!}@endif
