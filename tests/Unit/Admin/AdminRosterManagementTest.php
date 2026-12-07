<?php

use App\Models\User;
use App\Services\RosterService;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

it('renders the shared roster management page in the admin layout', function () {
    $schedule = (object) [
        'id' => 1,
        'day' => 'senin',
        'lesson' => '2',
        'start_time' => '08:10:00',
        'end_time' => '08:50:00',
        'time_label' => '08.10 - 08.50',
        'is_break' => false,
        'is_special' => false,
        'activity' => null,
        'class_name' => 'X IPAS A',
        'subject_code' => 'KES',
        'teacher_code' => 'DN',
    ];

    $schedules = Mockery::mock(Builder::class);
    $schedules->shouldReceive('where')->with('academic_year', RosterService::ACADEMIC_YEAR)->andReturnSelf();
    $schedules->shouldReceive('orderByRaw')
        ->with("FIELD(day, 'senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu')")
        ->andReturnSelf();
    $schedules->shouldReceive('orderBy')->with('start_time')->andReturnSelf();
    $schedules->shouldReceive('orderBy')->with('class_name')->andReturnSelf();
    $schedules->shouldReceive('paginate')
        ->with(25)
        ->andReturn(new LengthAwarePaginator([$schedule], 1, 25));

    $connection = Mockery::mock();
    $connection->shouldReceive('table')->with('roster_entries')->andReturn($schedules);
    DB::shouldReceive('getDefaultConnection')->andReturn('mysql_admin');
    DB::shouldReceive('connection')->with('mysql_admin')->andReturn($connection);

    $admin = new User([
        'user_id' => 'admin-roster-test',
        'name' => 'Admin Roster Test',
        'role' => 'admin',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.roster'))
        ->assertOk()
        ->assertSee('Atur Roster Guru')
        ->assertSee('Buat Jadwal Roster')
        ->assertSee('Jadwal Terdaftar (1)')
        ->assertSee('X IPAS A')
        ->assertSee('Daniatul Hikmah')
        ->assertSee('Menu Utama')
        ->assertDontSee('ROSTER PELAJARAN TAHUN');
});

it('does not allow teachers to use roster management', function () {
    DB::shouldReceive('getDefaultConnection')->andReturn('mysql_guru');

    $teacher = new User([
        'user_id' => 'guru-roster-test',
        'name' => 'Guru Roster Test',
        'role' => 'guru',
    ]);

    $this->actingAs($teacher)
        ->get(route('admin.roster'))
        ->assertForbidden();
});

it('creates a shared roster schedule when there is no class or teacher conflict', function () {
    $sameLesson = Mockery::mock(Builder::class);
    $sameLesson->shouldReceive('where')->andReturnSelf();
    $sameLesson->shouldReceive('exists')->andReturn(false);

    $overlap = Mockery::mock(Builder::class);
    $overlap->shouldReceive('where')->andReturnSelf();
    $overlap->shouldReceive('exists')->andReturn(false);

    $insert = Mockery::mock(Builder::class);
    $insert->shouldReceive('insert')
        ->once()
        ->with(Mockery::on(fn ($values) => $values['academic_year'] === RosterService::ACADEMIC_YEAR
            && $values['class_name'] === 'X IPAS A'
            && $values['day'] === 'senin'
            && $values['lesson'] === '1'
            && $values['subject_code'] === 'KES'
            && $values['teacher_code'] === 'DN'
            && $values['time_label'] === '07.30 - 08.10'))
        ->andReturnTrue();

    $connection = Mockery::mock();
    $connection->shouldReceive('table')
        ->with('roster_entries')
        ->andReturn($sameLesson, $overlap, $insert);
    DB::shouldReceive('getDefaultConnection')->andReturn('mysql_admin');
    DB::shouldReceive('connection')->with('mysql_admin')->andReturn($connection);

    $admin = new User([
        'user_id' => 'admin-roster-test',
        'name' => 'Admin Roster Test',
        'role' => 'admin',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.roster.store'), [
            'class_name' => 'X IPAS A',
            'day' => 'senin',
            'lesson' => '1',
            'start_time' => '07:30',
            'end_time' => '08:10',
            'subject_code' => 'KES',
            'teacher_code' => 'DN',
        ])
        ->assertRedirect(route('admin.roster'))
        ->assertSessionHas('success', 'Jadwal roster berhasil dibuat dan akan tampil pada roster guru.');
});

it('rejects a shared roster schedule that overlaps an existing class or teacher schedule', function () {
    $sameLesson = Mockery::mock(Builder::class);
    $sameLesson->shouldReceive('where')->andReturnSelf();
    $sameLesson->shouldReceive('exists')->andReturn(false);

    $overlap = Mockery::mock(Builder::class);
    $overlap->shouldReceive('where')->andReturnSelf();
    $overlap->shouldReceive('exists')->andReturn(true);

    $connection = Mockery::mock();
    $connection->shouldReceive('table')
        ->with('roster_entries')
        ->andReturn($sameLesson, $overlap);
    DB::shouldReceive('getDefaultConnection')->andReturn('mysql_admin');
    DB::shouldReceive('connection')->with('mysql_admin')->andReturn($connection);

    $admin = new User([
        'user_id' => 'admin-roster-test',
        'name' => 'Admin Roster Test',
        'role' => 'admin',
    ]);

    $this->actingAs($admin)
        ->from(route('admin.roster'))
        ->post(route('admin.roster.store'), [
            'class_name' => 'X IPAS A',
            'day' => 'senin',
            'lesson' => '2',
            'start_time' => '08:10',
            'end_time' => '08:50',
            'subject_code' => 'KES',
            'teacher_code' => 'DN',
        ])
        ->assertRedirect(route('admin.roster'))
        ->assertSessionHasErrors('schedule');
});

it('deletes only an entry from the shared academic-year roster', function () {
    $delete = Mockery::mock(Builder::class);
    $delete->shouldReceive('where')->andReturnSelf();
    $delete->shouldReceive('delete')->once()->andReturn(1);

    $connection = Mockery::mock();
    $connection->shouldReceive('table')->with('roster_entries')->andReturn($delete);
    DB::shouldReceive('getDefaultConnection')->andReturn('mysql_admin');
    DB::shouldReceive('connection')->with('mysql_admin')->andReturn($connection);

    $admin = new User([
        'user_id' => 'admin-roster-test',
        'name' => 'Admin Roster Test',
        'role' => 'admin',
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.roster.destroy'), ['id' => 1])
        ->assertRedirect(route('admin.roster'))
        ->assertSessionHas('success', 'Jadwal roster berhasil dihapus.');
});

it('uses shared database entries when building the teacher roster', function () {
    $entry = (object) [
        'id' => 1,
        'academic_year' => RosterService::ACADEMIC_YEAR,
        'day' => 'senin',
        'lesson' => '2',
        'start_time' => '08:10:00',
        'end_time' => '08:50:00',
        'time_label' => '08.10 - 08.50',
        'is_break' => false,
        'is_special' => false,
        'activity' => null,
        'class_name' => 'X IPAS A',
        'subject_code' => 'KES',
        'teacher_code' => 'DN',
    ];

    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('where')->with('academic_year', RosterService::ACADEMIC_YEAR)->andReturnSelf();
    $query->shouldReceive('orderBy')->with('start_time')->andReturnSelf();
    $query->shouldReceive('orderBy')->with('id')->andReturnSelf();
    $query->shouldReceive('get')->andReturn(collect([$entry]));

    $schema = Mockery::mock();
    $connection = Mockery::mock();
    $connection->shouldReceive('getSchemaBuilder')->andReturn($schema);
    $connection->shouldReceive('table')->with('roster_entries')->andReturn($query);
    $schema->shouldReceive('hasTable')->with('roster_entries')->andReturn(true);
    DB::shouldReceive('connection')->withNoArgs()->andReturn($connection);

    $roster = RosterService::getRosterData();

    expect($roster['senin']['rows'])
        ->toHaveCount(1)
        ->and($roster['senin']['rows'][0]['slots']['X IPAS A'])
        ->toBe(['subject' => 'KES', 'teacher' => 'DN']);
});
