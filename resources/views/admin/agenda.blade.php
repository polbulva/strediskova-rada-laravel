<form method="post" action="{{ route('admin.agenda.save') }}" class="admin-form">
    @csrf
    <section class="card lookup-card">
        <h2>Osnova zápisu (hlavní kategorie)</h2>
        <p class="muted">Pořadí měňte šipkami ↑ ↓ (podbody se přesouvají s bodem), ▾ podbody sbalí. Tlačítky ⇥ / ⇤ se bod odsadí jako podbod nebo vrátí. „Přenášet“ znamená, že se obsah bodu vždy převezme z předchozího zápisu; ostatní body se přenášejí jen když je v zápisu zaškrtnuto „Řešit na další radě“.</p>
        <div class="agenda-list" id="agenda-list">
            @foreach ($agendaRows as $row)
                @include('admin.agenda-row', ['prefix' => 'agenda', 'row' => $row])
            @endforeach
        </div>
        <button class="button secondary" type="button" id="agenda-add">+ Přidat bod</button>
        <template id="agenda-template">@include('admin.agenda-row', ['prefix' => 'agenda_new', 'row' => []])</template>
    </section>
    <button class="button" type="submit">Uložit osnovu</button>
</form>
@push('scripts')
<script>
(function () {
    var list = document.getElementById('agenda-list');
    if (!list) { return; }
    var MAX = {{ $maxLevel }};
    function level(row) { return parseInt(row.querySelector('[data-level]').value, 10) || 1; }
    function setLevel(row, value) {
        row.querySelector('[data-level]').value = String(value);
        row.className = row.className.replace(/\blvl-\d+\b/g, '').trim() + (value > 1 ? ' lvl-' + value : '');
    }
    function block(row) {
        var rows = [row];
        for (var n = row.nextElementSibling; n && level(n) > level(row); n = n.nextElementSibling) { rows.push(n); }
        return rows;
    }
    function refresh() {
        var previousLevel = 0, previous = null, hideBelow = Infinity;
        Array.prototype.forEach.call(list.children, function (row) {
            var current = Math.max(1, Math.min(level(row), previousLevel + 1, MAX));
            if (current !== level(row)) { setLevel(row, current); }
            previousLevel = current;
            if (current > hideBelow) { row.hidden = true; } else { hideBelow = Infinity; row.hidden = false; }
            var subs = block(row).length - 1;
            var collapsed = row.classList.contains('collapsed');
            row.classList.toggle('has-subs', subs > 0);
            row.querySelector('.collapse-count').textContent = collapsed && subs ? '(' + subs + ')' : '';
            if (collapsed && subs && hideBelow === Infinity) { hideBelow = current; }
            var deepest = Math.max.apply(null, block(row).map(level));
            row.querySelector('[data-agenda-indent="1"]').disabled = !previous || level(previous) < current || deepest + 1 > MAX;
            row.querySelector('[data-agenda-indent="-1"]').disabled = current <= 1;
            previous = row;
        });
    }
    document.addEventListener('click', function (event) {
        var add = event.target.closest('#agenda-add');
        if (add) {
            var n = list.children.length + Date.now();
            list.insertAdjacentHTML('beforeend', document.getElementById('agenda-template').innerHTML.replace(/__N__/g, String(n)));
            list.lastElementChild.querySelector('input[type="text"]').focus();
            refresh();
            return;
        }
        var row = event.target.closest('[data-agenda-row]');
        if (!row) { return; }
        var toggle = event.target.closest('[data-agenda-toggle]');
        var move = event.target.closest('[data-agenda-move]');
        var indent = event.target.closest('[data-agenda-indent]');
        var remove = event.target.closest('[data-agenda-remove]');
        var rows = block(row);
        if (toggle) {
            row.classList.toggle('collapsed');
        } else if (indent && !indent.disabled) {
            var delta = parseInt(indent.dataset.agendaIndent, 10);
            rows.forEach(function (r) { setLevel(r, level(r) + delta); });
        } else if (remove) {
            row.remove();
        } else if (move) {
            if (parseInt(move.dataset.agendaMove, 10) < 0) {
                var before = row.previousElementSibling;
                while (before && level(before) > level(row)) { before = before.previousElementSibling; }
                if (before && level(before) === level(row)) {
                    rows.forEach(function (r) { list.insertBefore(r, before); });
                }
            } else {
                var next = rows[rows.length - 1].nextElementSibling;
                if (next && level(next) === level(row)) {
                    var after = block(next).pop().nextElementSibling;
                    rows.forEach(function (r) { list.insertBefore(r, after); });
                }
            }
        } else {
            return;
        }
        refresh();
    });
    document.addEventListener('change', function (event) {
        var box = event.target;
        var row = box.closest && box.closest('[data-agenda-row]');
        if (!row || !/\[carry\]$/.test(box.name || '')) { return; }
        block(row).forEach(function (r) { r.querySelector('input[name$="[carry]"]').checked = box.checked; });
    });
    refresh();
})();
</script>
@endpush
