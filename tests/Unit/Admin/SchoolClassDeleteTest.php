<?php

use App\Http\Controllers\Admin\SchoolClassController;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

it('deletes a class that has no students or class subjects', function () {
    $classLookup = Mockery::mock(Builder::class);
    $classLookup->shouldReceive('where')->with('class_id', '205')->andReturnSelf();
    $classLookup->shouldReceive('lockForUpdate')->andReturnSelf();
    $classLookup->shouldReceive('first')->andReturn((object) [
        'name' => 'X IPAS B',
    ]);

    $students = Mockery::mock(Builder::class);
    $students->shouldReceive('where')->with('class_id', '205')->andReturnSelf();
    $students->shouldReceive('count')->andReturn(0);

    $classSubjects = Mockery::mock(Builder::class);
    $classSubjects->shouldReceive('where')->with('class_id', '205')->andReturnSelf();
    $classSubjects->shouldReceive('count')->andReturn(0);

    $deleteClass = Mockery::mock(Builder::class);
    $deleteClass->shouldReceive('where')->with('class_id', '205')->andReturnSelf();
    $deleteClass->shouldReceive('delete')->once()->andReturn(1);

    $connection = Mockery::mock();
    $connection->shouldReceive('transaction')
        ->once()
        ->andReturnUsing(fn ($callback) => $callback());
    $connection->shouldReceive('table')
        ->with('classes')
        ->andReturn($classLookup, $deleteClass);
    $connection->shouldReceive('table')->with('students')->andReturn($students);
    $connection->shouldReceive('table')->with('class_subject_teacher')->andReturn($classSubjects);

    DB::shouldReceive('connection')->once()->with('mysql_admin')->andReturn($connection);

    $response = app(SchoolClassController::class)->destroy('205');

    expect($response->getTargetUrl())->toBe(route('admin.classes.index'));
    expect($response->getSession()->get('success'))->toBe('Kelas X IPAS B berhasil dihapus.');
});

it('does not delete a class while students or class subjects are attached', function (int $studentCount, int $classSubjectCount) {
    $classLookup = Mockery::mock(Builder::class);
    $classLookup->shouldReceive('where')->with('class_id', '205')->andReturnSelf();
    $classLookup->shouldReceive('lockForUpdate')->andReturnSelf();
    $classLookup->shouldReceive('first')->andReturn((object) [
        'name' => 'X IPAS B',
    ]);

    $students = Mockery::mock(Builder::class);
    $students->shouldReceive('where')->with('class_id', '205')->andReturnSelf();
    $students->shouldReceive('count')->andReturn($studentCount);

    $classSubjects = Mockery::mock(Builder::class);
    $classSubjects->shouldReceive('where')->with('class_id', '205')->andReturnSelf();
    $classSubjects->shouldReceive('count')->andReturn($classSubjectCount);

    $connection = Mockery::mock();
    $connection->shouldReceive('transaction')
        ->once()
        ->andReturnUsing(fn ($callback) => $callback());
    $connection->shouldReceive('table')->with('classes')->once()->andReturn($classLookup);
    $connection->shouldReceive('table')->with('students')->andReturn($students);
    $connection->shouldReceive('table')->with('class_subject_teacher')->andReturn($classSubjects);

    DB::shouldReceive('connection')->once()->with('mysql_admin')->andReturn($connection);

    $response = app(SchoolClassController::class)->destroy('205');
    $error = $response->getSession()->get('error');

    expect($response->getTargetUrl())->toBe(route('admin.classes.index'))
        ->and($error)->toContain('tidak bisa dihapus')
        ->and($error)->toContain('Pindahkan atau hapus data terkait terlebih dahulu.');
})->with([
    'class still has students' => [1, 0],
    'class still has subject records' => [0, 1],
]);
