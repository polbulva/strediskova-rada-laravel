<?php

return [
    'skautis_app_id' => env('SKAUTIS_APP_ID', ''),
    'skautis_test' => (bool) env('SKAUTIS_TEST', true),
    'demo_login' => (bool) env('DEMO_LOGIN', false),
    'admin_usernames' => array_filter(array_map('trim', explode(',', (string) env('ADMIN_USERNAMES', '')))),
    'admin_roles' => ['Středisko: vedoucí/admin'],
    'unit_number' => env('UNIT_NUMBER', ''),
    'calendar_ics_url' => env('CALENDAR_ICS_URL', ''),
    'calendar_filter' => env('CALENDAR_FILTER', ''),

    /** Výchozí role člena střediskové rady, dokud se v administraci nevyberou role ze skautISu. */
    'council_role' => env('COUNCIL_ROLE', 'Aktivní činovník'),

    /** Tajný token pro spuštění migrací přes adresu /_deploy/migrate?token=…; prázdný adresu vypne. */
    'deploy_token' => env('DEPLOY_TOKEN', ''),
    'version' => '2.0.0',

    /** Novinky aplikace, nejnovější verze nahoře. Při vydání přidejte nový záznam a zvyšte version. */
    'release_notes' => [
        [
            'version' => '2.0.0',
            'date' => '2026-11-13',
            'changes' => [
                'Nový modul Inventář: seznam s hledáním a přidání položky tlačítkem Přidat položku v okně s názvem, skladem, kategorií, inventárním číslem ve tvaru RR-NNN (např. 25-001) a ilustračním fotem, informacemi o pořízení (způsob, data pořízení a zaúčtování, číslo dokladu, pořizovací a aktuální cena) a poznámkou. Okno má tlačítka Uložit, Uložit a vložit další, Uložit a vytvořit kopii a Storno. Existující položku jde upravit tlačítkem Upravit v seznamu a vyřadit tlačítkem Vyřadit (datum a důvod vyřazení; vyřazené položky se zobrazí po zaškrtnutí „Zobrazit i vyřazené“ a jdou vrátit zpět). Sklady, kategorie inventáře a způsoby pořízení jsou číselníky v Administraci. Nové oprávnění „Inventář“ a „Úprava inventáře“ (Administrace → Oprávnění).',
                'Příprava na inventarizaci skenováním: každá položka i místo má stálý kód štítku (5 znaků), který vede na krátkou adresu /k/KÓD pro QR kód; položce jde zadat i vlastní čárový kód, který už na věci je. Štítky položek (podle hledání) a míst jdou stáhnout jako CSV pro P-touch Editor. Sklady mohou mít podmísta (např. Chata › Půda › Bedna 3). Položka má detail s historií přesunů a místo přehled položek včetně podmíst. Po přihlášení se aplikace vrátí na stránku, kam uživatel mířil (např. z naskenovaného štítku).',
                'Nový modul Inventarizace: inventarizace pro celé středisko nebo jedno místo s podmísty. V mobilu se naskenuje štítek místa a pak štítky věcí (kamerou, ručně nebo Bluetooth čtečkou); aplikace hned ukáže, jestli je věc na místě, patří jinam (s tlačítkem Přesunout sem), je vyřazená nebo kód nikomu nepatří. Bez signálu se skeny drží v mobilu a odešlou se později. Věc bez štítku (nebo s nečitelným štítkem) jde potvrdit ručně: ve skenování ji najdete podle názvu nebo čísla a stisknete Je tady, ve výsledcích u nenaskenovaných věcí vyberete místo a Potvrdit nalezení; ve výsledcích je vidět, co se potvrdilo ručně, a těmto věcem jde stáhnout nové štítky jako CSV pro P-touch Editor. Věc nalezenou jinde jde přesunout i z výsledků. Po uzavření se nenaskenované věci označí jako nenalezené a výsledky jsou rozdělené podle stavu. Přístup se nastavuje v Oprávněních (Inventarizace).',
            ],
        ],
        [
            'version' => '1.7.0',
            'date' => '2026-11-13',
            'changes' => [
                'Členové střediskové rady se načítají ze skautISu (role k synchronizaci se vybírají v Administraci na záložce Členové rady) a v zápisu se jejich účast (přítomen, online, omluven) vybírá v okně s přepínači a zápis hlídá usnášeníschopnost rady (většina členů). V Administraci jde také načíst obsazení funkcí v jednotce. Katalog rolí (středisko, oddíl, družina) jde načíst ze skautISu tlačítkem v Oprávněních i na záložce Členové rady; role se v oprávněních a výběru členů rady identifikují podle ID role. V Oprávněních je dole filtr rolí, kterým se skryjí role, které se v seznamech nemají zobrazovat.',
            ],
        ],
        [
            'version' => '1.6.0',
            'date' => '2026-11-12',
            'changes' => [
                'Aplikace je přepsána do frameworku Laravel.',
            ],
        ],
        [
            'version' => '1.5.0',
            'date' => '2026-11-12',
            'changes' => [
                'Nový vzhled podle Google Material Design 3: ikony Material Symbols, horní lišta, karty, zaoblená tlačítka s efektem, pole formulářů, záložky a dialogy, písmo Roboto.',
                'Přírodnější barevnost, skautské písmo (nadpisy Skaut Bold, text The Mix) a odsazení mezi bloky v celé aplikaci.',
                'Přehlednější zápis: podbody jsou ve výchozím stavu sbalené, tlačítka uložení zůstávají vidět dole.',
                'K nadcházejícím akcím v zápisu jde vybrat akci ze seznamu budoucích akcí a zadat nepovinný konec akce (synchronizuje se do kalendáře); poznámky ze zápisu se do kalendáře neposílají.',
                'Aplikace je omezena na jednotku podle registračního čísla (nastavení unit_number).',
                'Uživatel s více rolemi ve skautISu si v hlavičce vybere, pod jakou rolí chce aplikaci používat.',
                'Nové menu: levý panel (na malých obrazovkách rozbalovací), administrace u přihlášeného uživatele, novinky přes číslo verze v patičce.',
                'Na rozcestníku jsou dlaždice nahoře a nejbližší středisková rada pod nimi, jen se základními údaji.',
                'Po přihlášení se do seznamu rolí v administraci zapisují všechny aktivní role uživatele z jednotky nastavené v aplikaci (unit_number); role z jiných jednotek se do seznamu nedostanou.',
            ],
        ],
        [
            'version' => '1.4.0',
            'date' => '2026-11-11',
            'changes' => [
                'Přihlášení přes skautIS: návrat ze skautISu na úvodní stránku se zpracuje a uživatel se dostane na rozcestník.',
            ],
        ],
        [
            'version' => '1.3.0',
            'date' => '2026-11-12',
            'changes' => [
                'Plán akcí lze stáhnout jako PDF (tlačítko Stáhnout PDF).',
                'Plán akcí: synchronizace s Google Kalendářem (adresa iCal se nastavuje v Administraci → Připojení).',
                'Plán akcí: přepínač zobrazení poznámek k akcím (platí i pro PDF).',
                'Plán akcí: export PDF jen s termíny a názvy a export za kalendářní rok.',
                'Přidány jarní prázdniny 2027 pro okres Uherské Hradiště.',
                'Státní svátky ČR jsou pevně dané zákonem (č. 245/2000 Sb.) a dopočítávají se automaticky včetně Velkého pátku a Velikonočního pondělí – není třeba je zadávat ani aktualizovat.',
            ],
        ],
        [
            'version' => '1.2.0',
            'date' => '2026-11-11',
            'changes' => [
                'Nová stránka Plán akcí: akce na rok (září–srpen) po měsících spolu se státními svátky a školními prázdninami.',
                'Akce přidaná v plánu se nabízí jako chystaná akce v zápisech; akce přidaná v zápisu se objeví v plánu.',
                'Nové oprávnění „Úprava plánu akcí“ (Administrace → Oprávnění).',
            ],
        ],
        [
            'version' => '1.1.0',
            'date' => '2026-11-11',
            'changes' => [
                'Chystané akce se přidávají tlačítkem + jako formulář: název akce, termín, garant a shrnutí. Přenos z minulých rad funguje stejně.',
                'Shrnutí akcí (chystaných i proběhlých) se píše v editoru s tabulkami a obrázky a v zápisu se zobrazuje bez tabulky, jako blok pod názvem akce.',
                'Proběhlé i chystané akce se zadávají a upravují přímo v bodech osnovy typu „Proběhlé akce“ a „Chystané akce“; akci lze přidat i mezi proběhlé.',
                'V náhledu a PDF zápisu se už nezobrazuje značka „Řešit na další radě“.',
                'Nové oprávnění „Úprava zápisů z rady“: ostatní uživatelé zápis jen zobrazí a stáhnou do PDF, upravovat nemohou. Oprávnění se nastavuje v Administraci.',
            ],
        ],
        [
            'version' => '1.0.0',
            'date' => '2026-11-11',
            'changes' => [
                'Přihlášení přes skautIS, rozcestník a role s oprávněními.',
                'Zápisy ze střediskových rad podle vzoru, převzetí bodů z minulého zápisu, vícestupňová osnova se šipkami a sbalováním.',
                'Osnova zápisu s typy bodů (text, výpravy, rozpis schůzek, proběhlé a chystané akce) v Administraci → Osnova zápisu.',
                'Editor poznámek s tabulkami a obrázky.',
                'Napojení na Google Kalendář, zápis z události rady.',
                'Rozpis schůzek družin po klubovnách, úprava přímo v zápisu.',
                'Výpravy po oddílech, číselníky oddílů, družin a kluboven.',
                'Podpisy zapisovatele a ověřovatele myší nebo prstem.',
                'Export zápisu do PDF vlastním písmem a logo střediska.',
            ],
        ],
    ],
];
