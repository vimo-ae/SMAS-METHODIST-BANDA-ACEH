<?php

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

it('renders the roster management page in the admin layout', function () {
    $assignments = Mockery::mock(Builder::class);
    $assignments->shouldReceive('join')->andReturnSelf();
    $assignments->shouldReceive('leftJoin')->andReturnSelf();
    $assignments->shouldReceive('where')->with('teachers.status', 'aktif')->andReturnSelf();
    $assignments->shouldReceive('select')->andReturnSelf();
    $assignments->shouldReceive('orderBy')->andReturnSelf();
    $assignments->shouldReceive('get')->andReturn(collect());

    $schedules = Mockery::mock(Builder::class);
    $schedules->shouldReceive('join')->andReturnSelf();
    $schedules->shouldReceive('leftJoin')->andReturnSelf();
    $schedules->shouldReceive('select')->andReturnSelf();
    $schedules->shouldReceive('orderByRaw')->andReturnSelf();
    $schedules->shouldReceive('orderBy')->andReturnSelf();
    $schedules->shouldReceive('paginate')
        ->with(25)
        ->andReturn(new LengthAwarePaginator([], 0, 25));

    $connection = Mockery::mock();
    $connection->shouldReceive('table')
        ->with('class_subject_teacher as cst')
        ->andReturn($assignments);
    $connection->shouldReceive('table')
        ->with('schedules as schedule')
        ->andReturn($schedules);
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
        ->assertSee('Menu Utama')
        ->assertDontSee('ROSTER PELAJARAN TAHUN');
});

it('does not allow teachers to use roster management', function () {
    $teacher = new User([
        'user_id' => 'guru-roster-test',
        'name' => 'Guru Roster Test',
        'role' => 'guru',
    ]);

    $this->actingAs($teacher)
        ->get(route('admin.roster'))
        ->assertForbidden();
});

it('creates a roster schedule when the class and teacher have no overlap', function () {
    $assignment = Mockery::mock(Builder::class);
    $assignment->shouldReceive('join')->andReturnSelf();
    $assignment->shouldReceive('where')
        ->with('cst.cst_id', 'CST-TEST')
        ->andReturnSelf();
    $assignment->shouldReceive('where')
        ->with('teachers.status', 'aktif')
        ->andReturnSelf();
    $assignment->shouldReceive('select')->andReturnSelf();
    $assignment->shouldReceive('lockForUpdate')->andReturnSelf();
    $assignment->shouldReceive('first')->andReturn((object) [
        'class_id' => 101,
        'teacher_id' => 'GURU-01',
    ]);

    $conflictGroup = Mockery::mock(Builder::class);
    $conflictGroup->shouldReceive('where')
        ->with('existing_cst.class_id', 101)
        ->andReturnSelf();
    $conflictGroup->shouldReceive('orWhere')
        ->with('existing_cst.teacher_id', 'GURU-01')
        ->andReturnSelf();

    $conflicts = Mockery::mock(Builder::class);
    $conflicts->shouldReceive('join')->andReturnSelf();
    $conflicts->shouldReceive('where')
        ->with('existing_schedule.day', 'senin')
        ->andReturnSelf();
    $conflicts->shouldReceive('where')
        ->with('existing_schedule.start_time', '<', '08:10:00')
        ->andReturnSelf();
    $conflicts->shouldReceive('where')
        ->with('existing_schedule.end_time', '>', '07:30:00')
        ->andReturnSelf();
    $conflicts->shouldReceive('where')
        ->with(Mockery::type(Closure::class))
        ->andReturnUsing(function ($callback) use ($conflictGroup, $conflicts) {
            $callback($conflictGroup);

            return $conflicts;
        });
    $conflicts->shouldReceive('exists')->andReturn(false);

    $insert = Mockery::mock(Builder::class);
    $insert->shouldReceive('insert')
        ->once()
        ->with(Mockery::on(fn ($values) => $values['cst_id'] === 'CST-TEST'
            && $values['day'] === 'senin'
            && $values['start_time'] === '07:30:00'
            && $values['end_time'] === '08:10:00'))
        ->andReturnTrue();

    $connection = Mockery::mock();
    $connection->shouldReceive('transaction')
        ->once()
        ->andReturnUsing(fn ($callback) => $callback());
    $connection->shouldReceive('table')
        ->with('class_subject_teacher as cst')
        ->andReturn($assignment);
    $connection->shouldReceive('table')
        ->with('schedules as existing_schedule')
        ->andReturn($conflicts);
    $connection->shouldReceive('table')->with('schedules')->andReturn($insert);
    DB::shouldReceive('getDefaultConnection')->andReturn('mysql_admin');
    DB::shouldReceive('connection')->with('mysql_admin')->andReturn($connection);

    $admin = new User([
        'user_id' => 'admin-roster-test',
        'name' => 'Admin Roster Test',
        'role' => 'admin',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.roster.store'), [
            'cst_id' => 'CST-TEST',
            'day' => 'senin',
            'start_time' => '07:30',
            'end_time' => '08:10',
        ])
        ->assertRedirect(route('admin.roster'))
        ->assertSessionHas('success', 'Jadwal roster berhasil dibuat.');
});
