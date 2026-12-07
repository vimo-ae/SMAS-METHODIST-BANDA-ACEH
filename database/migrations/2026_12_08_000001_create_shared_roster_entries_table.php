<?php

use App\Services\RosterService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const HOSTS = ['localhost', '127.0.0.1'];

    public function up(): void
    {
        if (! Schema::hasTable('roster_entries')) {
            Schema::create('roster_entries', function (Blueprint $table): void {
                $table->id();
                $table->string('academic_year', 20);
                $table->string('day', 10);
                $table->string('lesson', 10);
                $table->time('start_time');
                $table->time('end_time');
                $table->string('time_label', 30);
                $table->boolean('is_break')->default(false);
                $table->boolean('is_special')->default(false);
                $table->string('activity', 100)->nullable();
                $table->string('class_name', 30)->nullable();
                $table->string('subject_code', 20)->nullable();
                $table->string('teacher_code', 10)->nullable();
                $table->timestamps();

                $table->unique(
                    ['academic_year', 'day', 'lesson', 'class_name'],
                    'roster_entries_unique_slot'
                );
                $table->index(['academic_year', 'day', 'start_time']);
                $table->index(['academic_year', 'teacher_code']);
            });
        }

        if (DB::table('roster_entries')->where('academic_year', RosterService::ACADEMIC_YEAR)->doesntExist()) {
            $entries = RosterService::flattenRosterData(RosterService::getDefaultRosterData());
            DB::transaction(function () use ($entries): void {
                foreach (array_chunk($entries, 100) as $chunk) {
                    DB::table('roster_entries')->insert($chunk);
                }
            });
        }

        $this->grantRoleAccess();
    }

    public function down(): void
    {
        $this->revokeRoleAccess();
        Schema::dropIfExists('roster_entries');
    }

    private function grantRoleAccess(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $database = str_replace('`', '``', DB::getDatabaseName());
        $accounts = [
            'admin' => 'SELECT, INSERT, UPDATE, DELETE',
            'guru' => 'SELECT',
            'siswa' => 'SELECT',
        ];

        foreach ($accounts as $role => $privileges) {
            $username = config("database.connections.mysql_{$role}.username");
            if (! $username) {
                throw new RuntimeException("Konfigurasi username database untuk role {$role} tidak tersedia.");
            }

            foreach (self::HOSTS as $host) {
                $account = DB::connection()->getPdo()->quote($username)
                    .'@'.DB::connection()->getPdo()->quote($host);
                DB::unprepared("GRANT {$privileges} ON `{$database}`.`roster_entries` TO {$account}");
            }
        }

        DB::unprepared('FLUSH PRIVILEGES');
    }

    private function revokeRoleAccess(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $database = str_replace('`', '``', DB::getDatabaseName());
        foreach (['admin', 'guru', 'siswa'] as $role) {
            $username = config("database.connections.mysql_{$role}.username");
            if (! $username) {
                continue;
            }

            foreach (self::HOSTS as $host) {
                $account = DB::connection()->getPdo()->quote($username)
                    .'@'.DB::connection()->getPdo()->quote($host);
                DB::unprepared("REVOKE ALL PRIVILEGES ON `{$database}`.`roster_entries` FROM {$account}");
            }
        }

        DB::unprepared('FLUSH PRIVILEGES');
    }
};
