<?php

use App\Http\Controllers\Admin\SchoolClassController;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

it('updates the homeroom teacher for an existing class', function () {
    $request = new class extends Request {
        public function validate($rules, $messages = [], $customAttributes = [])
        {
            return ['homeroom_teacher_id' => 'GURU-NEW'];
        }
    };

    $classLookup = Mockery::mock(Builder::class);
    $classLookup->shouldReceive('where')->with('class_id', '101')->andReturnSelf();
    $classLookup->shouldReceive('lockForUpdate')->andReturnSelf();
    $classLookup->shouldReceive('first')->andReturn((object) ['name' => 'X IPA 1']);

    $classUpdate = Mockery::mock(Builder::class);
    $classUpdate->shouldReceive('where')->with('class_id', '101')->andReturnSelf();
    $classUpdate->shouldReceive('update')
        ->with(['homeroom_teacher_id' => 'GURU-NEW'])
        ->once()
        ->andReturn(1);

    $connection = Mockery::mock();
    $connection->shouldReceive('transaction')
        ->once()
        ->andReturnUsing(fn ($callback) => $callback());
    $connection->shouldReceive('table')
        ->with('classes')
        ->andReturn($classLookup, $classUpdate);
    DB::shouldReceive('connection')->once()->with('mysql_admin')->andReturn($connection);

    $response = app(SchoolClassController::class)->updateHomeroomTeacher($request, '101');

    expect($response->getTargetUrl())->toBe(route('admin.classes.index'))
        ->and($response->getSession()->get('success'))
        ->toBe('Wali kelas untuk kelas X IPA 1 berhasil diperbarui.');
});

it('allows clearing the homeroom teacher assignment', function () {
    $request = new class extends Request {
        public function validate($rules, $messages = [], $customAttributes = [])
        {
            return [];
        }
    };

    $classLookup = Mockery::mock(Builder::class);
    $classLookup->shouldReceive('where')->with('class_id', '101')->andReturnSelf();
    $classLookup->shouldReceive('lockForUpdate')->andReturnSelf();
    $classLookup->shouldReceive('first')->andReturn((object) ['name' => 'X IPA 1']);

    $classUpdate = Mockery::mock(Builder::class);
    $classUpdate->shouldReceive('where')->with('class_id', '101')->andReturnSelf();
    $classUpdate->shouldReceive('update')
        ->with(['homeroom_teacher_id' => null])
        ->once()
        ->andReturn(1);

    $connection = Mockery::mock();
    $connection->shouldReceive('transaction')
        ->once()
        ->andReturnUsing(fn ($callback) => $callback());
    $connection->shouldReceive('table')
        ->with('classes')
        ->andReturn($classLookup, $classUpdate);
    DB::shouldReceive('connection')->once()->with('mysql_admin')->andReturn($connection);

    $response = app(SchoolClassController::class)->updateHomeroomTeacher($request, '101');

    expect($response->getTargetUrl())->toBe(route('admin.classes.index'))
        ->and($response->getSession()->get('success'))
        ->toBe('Wali kelas untuk kelas X IPA 1 berhasil diperbarui.');
});

it('returns an error when the class does not exist', function () {
    $request = new class extends Request {
        public function validate($rules, $messages = [], $customAttributes = [])
        {
            return ['homeroom_teacher_id' => 'GURU-NEW'];
        }
    };

    $classLookup = Mockery::mock(Builder::class);
    $classLookup->shouldReceive('where')->with('class_id', '101')->andReturnSelf();
    $classLookup->shouldReceive('lockForUpdate')->andReturnSelf();
    $classLookup->shouldReceive('first')->andReturnNull();

    $connection = Mockery::mock();
    $connection->shouldReceive('transaction')
        ->once()
        ->andReturnUsing(fn ($callback) => $callback());
    $connection->shouldReceive('table')->with('classes')->once()->andReturn($classLookup);
    DB::shouldReceive('connection')->once()->with('mysql_admin')->andReturn($connection);

    $response = app(SchoolClassController::class)->updateHomeroomTeacher($request, '101');

    expect($response->getTargetUrl())->toBe(route('admin.classes.index'))
        ->and($response->getSession()->get('error'))->toBe('Data kelas tidak ditemukan.');
});
