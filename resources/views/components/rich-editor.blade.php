{{-- Editor poznámek (tučně, odrážky, tabulky, obrázky); ovládá ho app.js přes data-rte. Obsah editoru a hodnota pole se ukládají, proto u nich nesmí přibýt bílé znaky. --}}
@props(['notes' => null, 'field' => 'notes', 'name' => ''])
<div class="rte" data-rte>
    <div class="rte-bar">
        @foreach (\App\Support\RichText::TOOLBAR as [$command, $label, $title])
            <button type="button" data-rte-cmd="{{ $command }}" title="{{ $title }}">{!! \App\Support\RichText::isIconName($label) ? icon($label) : e($label) !!}</button>
        @endforeach
    </div>
    <div class="rte-area" contenteditable="true" data-placeholder="Poznámky – lze použít odrážky, tabulky i obrázky">{!! \App\Support\RichText::notesInnerHtml($notes) !!}</div><input type="hidden" data-field="{{ $field }}"@if ($name !== '') name="{{ $name }}"@endif value="{{ (string) $notes }}">
    <input type="file" accept="image/*" hidden data-rte-file>
</div>
