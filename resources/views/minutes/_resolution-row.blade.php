{{-- Usnesení s hlasováním; $index je pořadí, nebo __INDEX__ v šabloně pro přidání usnesení (app.js). --}}
<div class="resolution-row">
    <textarea data-field="text" name="resolutions[{{ $index }}][text]" rows="2" placeholder="Znění usnesení">{{ $resolution['text'] ?? '' }}</textarea>
    <div class="votes">
        <label>Pro <input type="number" min="0" data-field="for" name="resolutions[{{ $index }}][for]" value="{{ $resolution['for'] ?? '' }}"></label>
        <label>Proti <input type="number" min="0" data-field="against" name="resolutions[{{ $index }}][against]" value="{{ $resolution['against'] ?? '' }}"></label>
        <label>Zdržel se <input type="number" min="0" data-field="abstain" name="resolutions[{{ $index }}][abstain]" value="{{ $resolution['abstain'] ?? '' }}"></label>
        <button type="button" data-action="remove" title="Odebrat">{!! icon('close') !!}</button>
    </div>
</div>
