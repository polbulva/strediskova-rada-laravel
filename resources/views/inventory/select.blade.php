<label>{{ $label }}
    <select name="{{ $name }}">
        <option value="">–</option>
        @foreach ($rows as $row)
            <option value="{{ (int) $row['id'] }}" @selected($form[$name] === (string) $row['id'])>{{ $row['label'] }}</option>
        @endforeach
    </select>
</label>
