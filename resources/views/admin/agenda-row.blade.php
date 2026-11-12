@php
    $level = max(1, min($maxLevel, (int) ($row['level'] ?? 1)));
    $rowId = isset($row['id']) ? (string) (int) $row['id'] : '__N__';
    $base = $prefix.'['.$rowId.']';
    $currentType = (string) ($row['item_type'] ?? '');
@endphp
<div class="agenda-row{{ $level > 1 ? ' lvl-'.$level : '' }}" data-agenda-row>
    <button type="button" class="collapse-toggle" data-agenda-toggle title="Sbalit / rozbalit podbody">{!! icon('expand_more') !!}<span class="collapse-count"></span></button><button type="button" data-agenda-move="-1" title="Nahoru (i s podbody)">{!! icon('arrow_upward') !!}</button><button type="button" data-agenda-move="1" title="Dolů (i s podbody)">{!! icon('arrow_downward') !!}</button>
    <input type="hidden" data-level name="{{ $base }}[level]" value="{{ $level }}">
    <button type="button" data-agenda-indent="-1" title="Zrušit odsazení (bod)">{!! icon('format_indent_decrease') !!}</button>
    <button type="button" data-agenda-indent="1" title="Odsadit (podbod)">{!! icon('format_indent_increase') !!}</button>
    <input type="text" maxlength="255" name="{{ $base }}[title]" value="{{ $row['title'] ?? '' }}" placeholder="Název bodu">
    <label class="check" title="Obsah se vždy převezme z předchozího zápisu"><input type="checkbox" name="{{ $base }}[carry]" value="1" @checked(! empty($row['always_carry']))> Přenášet</label>
    <select class="agenda-type" name="{{ $base }}[type]" title="Typ bodu">
        @foreach ($itemTypes as $value => $label)
            <option value="{{ $value }}" @selected((string) $value === $currentType)>{{ $label }}</option>
        @endforeach
    </select>
    @if (isset($row['id']))
        <label class="check"><input type="checkbox" name="{{ $base }}[delete]" value="1"> Smazat</label>
    @else
        <button type="button" data-agenda-remove title="Odebrat">{!! icon('close') !!}</button>
    @endif
</div>
