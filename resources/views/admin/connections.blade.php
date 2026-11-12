<section class="card">
    <h2>{!! icon('image') !!} Logo střediska</h2>
    <p class="muted">Zobrazuje se v hlavičce aplikace a v zápisu (včetně tisku). Formáty PNG, JPEG, GIF, WebP do 2 MB.</p>
    @if ($logoUrl)<p><img class="logo-preview" src="{{ $logoUrl }}" alt="Logo"></p>@endif
    <form method="post" action="{{ route('admin.logo.store') }}" enctype="multipart/form-data">
        @csrf
        <label>Nahrát nové logo <input type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp"></label>
        <button class="button" type="submit">Nahrát logo</button>
    </form>
    @if ($logoUrl)
        <form method="post" action="{{ route('admin.logo.destroy') }}">
            @csrf
            @method('DELETE')
            <button class="button danger" type="submit">Odstranit logo</button>
        </form>
    @endif
</section>

<section class="card">
    <h2>{!! icon('lock') !!} Připojení ke skautISu</h2>
    <p class="muted">ID aplikace přidělí správce skautISu (skaut.cz → skautIS → Aplikace). Návratová adresa aplikace: <code>{{ route('login') }}</code>. Stav: {!! $skautisConfigured ? icon('check_circle').' nastaveno' : icon('cancel').' nenastaveno (nebo chybí PHP rozšíření SOAP)' !!}.</p>
    <form method="post" action="{{ route('admin.settings.save') }}">
        @csrf
        <label>ID aplikace (GUID)
            <input type="text" name="skautis_app_id" value="{{ $skautis['skautis_app_id'] }}" maxlength="36" placeholder="12345678-1234-1234-1234-123456789abc">
        </label>
        <div class="policy">
            <label class="check"><input type="radio" name="skautis_test" value="1" @checked($skautis['skautis_test'])> Testovací skautIS (test-is.skaut.cz)</label>
            <label class="check"><input type="radio" name="skautis_test" value="0" @checked(! $skautis['skautis_test'])> Ostrý skautIS (is.skaut.cz)</label>
        </div>
        <label class="check"><input type="checkbox" name="demo_login" value="1" @checked(! empty($skautis['demo_login']))> Povolit testovací vstup bez přihlášení (v ostrém provozu vypněte)</label>
        <button class="button" type="submit">Uložit skautIS</button>
    </form>
</section>

<section class="card">
    <h2>{!! icon('calendar_month') !!} Google Kalendář střediskových rad</h2>
    <p class="muted">Vložte tajnou adresu ve formátu iCal: Google Kalendář → Nastavení kalendáře → Integrace kalendáře → „Tajná adresa ve formátu iCal“. Adresa se před uložením ověří. Prázdné pole kalendář odpojí.</p>
    <form method="post" action="{{ route('admin.calendar.save') }}">
        @csrf
        <label>Adresa iCal
            <input type="url" name="calendar_ics_url" value="{{ $calendar['calendar_ics_url'] }}" placeholder="https://calendar.google.com/calendar/ical/.../basic.ics">
        </label>
        <label>Filtr názvu události (volitelné)
            <input type="text" name="calendar_filter" value="{{ $calendar['calendar_filter'] }}" placeholder="např. rada">
        </label>
        <button class="button" type="submit">Uložit a ověřit kalendář</button>
    </form>
</section>

<section class="card">
    <h2>{!! icon('event') !!} Google Kalendář plánu akcí</h2>
    <p class="muted">Tajná adresa iCal kalendáře, ze kterého se na stránce Plán akcí načítají akce tlačítkem „Synchronizovat s kalendářem“. Může jít o jiný kalendář než u střediskových rad. Adresa se před uložením ověří. Prázdné pole kalendář odpojí.</p>
    <form method="post" action="{{ route('admin.plan-calendar.save') }}">
        @csrf
        <label>Adresa iCal
            <input type="url" name="plan_ics_url" value="{{ $planUrl }}" placeholder="https://calendar.google.com/calendar/ical/.../basic.ics">
        </label>
        <h3>Odesílání akcí do kalendáře (volitelné)</h3>
        <p class="muted">Aby se akce vytvořené v aplikaci objevily v Google Kalendáři, je potřeba servisní účet: v Google Cloud Console vytvořte projekt, zapněte Google Calendar API, vytvořte servisní účet a jeho klíč ve formátu JSON. Kalendář pak sdílejte na e-mail servisního účtu s právem „Provádět změny událostí“.</p>
        <label>ID kalendáře
            <input type="text" name="plan_calendar_id" value="{{ $planGoogle['calendar_id'] }}" placeholder="např. abc123@group.calendar.google.com">
        </label>
        <label>Klíč servisního účtu (JSON) {{ $planGoogle['key_json'] !== '' ? '– uložen, vložením nového se přepíše' : '' }}
            <textarea name="plan_sa_json" rows="4" autocomplete="off" placeholder='{ "type": "service_account", ... }'></textarea>
        </label>
        @if ($planGoogle['key_json'] !== '')
            <label class="check"><input type="checkbox" name="plan_sa_remove" value="1"> Odstranit uložený klíč</label>
        @endif
        <button class="button" type="submit">Uložit a ověřit kalendář</button>
    </form>
</section>
