{{-- Dialog pro přidání a úpravu schůzky (ovládá ho schedule/_script): $season, $clubrooms, $categories, $groups. --}}
<dialog id="sch-dialog" data-group-rooms="{{ json_encode(\App\Support\Schedule::groupRooms($groups), JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT) }}">
    <form method="post" action="{{ route('schedule.store') }}" id="sch-form">
        @csrf
        <input type="hidden" name="season" value="{{ $season }}">
        <input type="hidden" name="id" value="">
        <h3 id="sch-title">Schůzka družiny</h3>
        <label>Družina <input type="text" name="group_name" maxlength="255" list="group-names" required></label>
        <datalist id="group-names">
            @foreach ($groups as $group)<option value="{{ $group['label'] }}">@endforeach
        </datalist>
        <div class="form-grid">
            <label>Klubovna <select name="clubroom_id">
                <option value="">–</option>
                @foreach ($clubrooms as $room)<option value="{{ (int) $room['id'] }}">{{ $room['label'] }}</option>@endforeach
            </select></label>
            <label>Den <select name="weekday">
                @foreach (\App\Support\Schedule::WEEKDAYS as $number => $dayName)<option value="{{ $number }}">{{ $dayName }}</option>@endforeach
            </select></label>
            <label>Čas od <input type="time" name="time_from"></label>
            <label>Čas do <input type="time" name="time_to"></label>
            <label>Kategorie <select name="category_id">
                <option value="">–</option>
                @foreach ($categories as $category)<option value="{{ (int) $category['id'] }}">{{ $category['label'] }}</option>@endforeach
            </select></label>
            <label>Věk / třída <input type="text" name="age_text" maxlength="100" placeholder="např. 1.–3. třída"></label>
        </div>
        <label>Vedoucí <input type="text" name="leaders" maxlength="255"></label>
        <div class="dialog-actions">
            <button class="button" type="submit" name="action" value="save">Uložit</button>
            <button class="button danger" type="submit" name="action" value="delete" id="sch-delete" formnovalidate>Smazat</button>
            <button class="button secondary" type="button" id="sch-cancel">Zrušit</button>
        </div>
    </form>
</dialog>
