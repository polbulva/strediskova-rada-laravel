<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('meeting_number');
            $table->string('season', 9);
            $table->date('meeting_date')->index();
            $table->time('time_from')->nullable();
            $table->time('time_to')->nullable();
            $table->string('place');
            $table->text('attendees')->nullable();
            $table->text('online_attendees')->nullable();
            $table->text('absentees')->nullable();
            $table->date('next_meeting_date')->nullable();
            $table->time('next_meeting_time')->nullable();
            $table->string('author')->nullable();
            $table->string('verifier')->nullable();
            $table->string('calendar_event_key')->nullable()->unique();
            $table->mediumText('author_signature')->nullable();
            $table->mediumText('verifier_signature')->nullable();
            $table->timestamps();
        });

        Schema::create('meeting_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('title');
            $table->string('item_type', 20)->default('');
            $table->mediumText('notes')->nullable();
            $table->boolean('carry_over')->default(false);
            $table->index(['meeting_id', 'position']);
        });

        Schema::create('meeting_resolutions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('text');
            $table->unsignedInteger('votes_for')->nullable();
            $table->unsignedInteger('votes_against')->nullable();
            $table->unsignedInteger('votes_abstain')->nullable();
            $table->index(['meeting_id', 'position']);
        });

        Schema::create('known_roles', function (Blueprint $table): void {
            $table->string('role_key', 100)->primary();
            $table->string('label')->default('');
            $table->timestamp('last_seen_at')->useCurrent();
        });

        Schema::create('module_settings', function (Blueprint $table): void {
            $table->string('module', 50)->primary();
            $table->string('policy', 10)->default('roles');
        });

        Schema::create('module_access', function (Blueprint $table): void {
            $table->string('module', 50);
            $table->string('role_key', 100);
            $table->primary(['module', 'role_key']);
        });

        Schema::create('app_settings', function (Blueprint $table): void {
            $table->string('setting_key', 50)->primary();
            $table->text('setting_value')->nullable();
        });

        Schema::create('lookups', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 30);
            $table->string('label', 100);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->index(['type', 'position']);
        });

        Schema::create('group_meetings', function (Blueprint $table): void {
            $table->id();
            $table->string('season', 9);
            $table->foreignId('clubroom_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('time_from')->nullable();
            $table->time('time_to')->nullable();
            $table->string('group_name');
            $table->foreignId('category_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->string('age_text', 100)->default('');
            $table->string('leaders')->default('');
            $table->index(['season', 'clubroom_id', 'weekday']);
        });

        Schema::create('agenda_template', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('title');
            $table->boolean('always_carry')->default(false);
            $table->string('item_type', 20)->default('');
            $table->unsignedInteger('position')->default(0);
        });

        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->date('event_date')->index();
            $table->time('event_time')->nullable();
            $table->date('end_date')->nullable();
            $table->time('end_time')->nullable();
            $table->string('patron')->default('');
            $table->mediumText('notes')->nullable();
            $table->mediumText('evaluation')->nullable();
            $table->foreignId('evaluated_meeting_id')->nullable()->constrained('meetings')->nullOnDelete();
            $table->string('ical_key')->nullable()->unique();
        });

        Schema::create('meeting_events', function (Blueprint $table): void {
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('section', 10);
            $table->primary(['meeting_id', 'event_id']);
        });

        Schema::create('meeting_trips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('unit_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->string('date_text', 100)->default('');
            $table->foreignId('group_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->string('destination')->default('');
            $table->string('leader')->default('');
            $table->index(['meeting_id', 'position']);
        });

        Schema::create('school_breaks', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->date('date_from')->index();
            $table->date('date_to');
        });

        $this->seed();
    }

    public function down(): void
    {
        foreach (['school_breaks', 'meeting_trips', 'meeting_events', 'events', 'agenda_template', 'group_meetings',
            'lookups', 'app_settings', 'module_access', 'module_settings', 'known_roles', 'meeting_resolutions',
            'meeting_items', 'meetings'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function seed(): void
    {
        $lookups = [
            ['category', 'Vlče'], ['category', 'Světluška'], ['category', 'Skaut'], ['category', 'Skautka'],
            ['clubroom', 'Suchá Loz'], ['clubroom', 'Bánov'],
        ];
        $positions = [];
        foreach ($lookups as [$type, $label]) {
            $positions[$type] = ($positions[$type] ?? 0) + 1;
            DB::table('lookups')->insert(['type' => $type, 'label' => $label, 'position' => $positions[$type]]);
        }

        $agenda = [
            [1, 'Zprávy z VOJ', ''], [1, 'Družinové záležitosti', ''],
            [2, 'Vedoucí družin a družiny', 'timetable'], [2, 'Informace z oddílů', ''], [2, 'Výpravy', 'trips'],
            [1, 'Roverský kmen', ''], [1, 'Prezentace střediska', ''], [1, 'Hospodaření', ''], [1, 'Dotace', ''],
            [1, 'Vzdělávání činovníků', ''], [2, 'Čekatelské zkoušky', ''], [2, 'Vůdcovky', ''], [2, 'Zdravoťák', ''],
            [1, 'Chata', ''], [2, 'Oprava a údržba', ''], [2, 'Úklid na chatě', ''], [2, 'Rezervace', ''],
            [1, 'Proběhlé akce', 'past'], [1, 'Nejbližší chystané akce', 'upcoming'], [1, 'Různé', ''],
        ];
        foreach ($agenda as $index => [$level, $title, $type]) {
            DB::table('agenda_template')->insert([
                'level' => $level, 'title' => $title, 'item_type' => $type, 'position' => $index + 1,
            ]);
        }

        DB::table('school_breaks')->insert([
            ['name' => 'Podzimní prázdniny', 'date_from' => '2026-10-29', 'date_to' => '2026-10-30'],
            ['name' => 'Vánoční prázdniny', 'date_from' => '2026-12-23', 'date_to' => '2027-01-03'],
            ['name' => 'Pololetní prázdniny', 'date_from' => '2027-01-29', 'date_to' => '2027-01-29'],
            ['name' => 'Jarní prázdniny (Uherské Hradiště)', 'date_from' => '2027-03-08', 'date_to' => '2027-03-14'],
            ['name' => 'Velikonoční prázdniny', 'date_from' => '2027-04-01', 'date_to' => '2027-04-01'],
            ['name' => 'Letní prázdniny', 'date_from' => '2027-07-01', 'date_to' => '2027-08-31'],
        ]);
    }
};
