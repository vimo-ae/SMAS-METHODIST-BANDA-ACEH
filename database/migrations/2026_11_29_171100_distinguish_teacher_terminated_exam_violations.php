<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateViolationTypes(true);
        $this->replaceForceFinishProcedure('teacher_terminated');
    }

    public function down(): void
    {
        DB::table('exam_violations')
            ->where('type', 'teacher_terminated')
            ->update(['type' => 'window_blur']);

        if (Schema::hasTable('exam_violations_logs')) {
            DB::table('exam_violations_logs')
                ->where('type', 'teacher_terminated')
                ->update(['type' => 'window_blur']);
        }

        $this->updateViolationTypes(false);
        $this->replaceForceFinishProcedure('window_blur');
    }

    private function updateViolationTypes(bool $includeTeacherTermination): void
    {
        $types = "'tab_switch','window_blur','fullscreen_exit','copy_paste'";
        if ($includeTeacherTermination) {
            $types .= ",'teacher_terminated'";
        }

        DB::statement("ALTER TABLE exam_violations MODIFY type ENUM({$types}) NOT NULL");

        if (Schema::hasTable('exam_violations_logs')) {
            DB::statement("ALTER TABLE exam_violations_logs MODIFY type ENUM({$types}) NULL");
        }
    }

    private function replaceForceFinishProcedure(string $violationType): void
    {
        if (! in_array($violationType, ['window_blur', 'teacher_terminated'], true)) {
            throw new InvalidArgumentException('Jenis pelanggaran sesi tidak valid.');
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS `sp_force_finish_session`;');
        DB::unprepared("
            CREATE PROCEDURE `sp_force_finish_session`(
                IN p_session_id BIGINT UNSIGNED,
                IN p_teacher_id VARCHAR(50),
                IN p_reason VARCHAR(255)
            )
            MODIFIES SQL DATA
            BEGIN
                DECLARE v_owner VARCHAR(50);
                DECLARE v_exam_id BIGINT UNSIGNED;
                DECLARE v_student_id VARCHAR(10);
                DECLARE v_cst_id VARCHAR(20);
                DECLARE v_type VARCHAR(20);
                DECLARE v_final DECIMAL(6,2);

                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    ROLLBACK;
                    RESIGNAL;
                END;

                SELECT es.exam_id, es.student_id, e.cst_id, e.exam_type, cst.teacher_id
                INTO v_exam_id, v_student_id, v_cst_id, v_type, v_owner
                FROM exam_sessions es
                JOIN exams e ON e.exam_id = es.exam_id
                JOIN class_subject_teacher cst ON cst.cst_id = e.cst_id
                WHERE es.exam_session_id = p_session_id;

                IF v_owner IS NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sesi ujian tidak ditemukan.';
                ELSEIF v_owner <> p_teacher_id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Akses ditolak: bukan pengampu kelas ini.';
                END IF;

                START TRANSACTION;
                    UPDATE exam_sessions
                    SET status = 'keluar', left_at = NOW(), finished_at = NOW(), updated_at = NOW()
                    WHERE exam_session_id = p_session_id;

                    INSERT INTO exam_violations (exam_session_id, students_id, type, detail, occurred_at)
                    VALUES (p_session_id, v_student_id, '{$violationType}', COALESCE(p_reason, 'Dihentikan paksa oleh guru'), NOW());

                    SET v_final = fn_exam_final_score(p_session_id);

                    INSERT INTO grades (students_id, cst_id, grade_type, exam_id, score, graded_by, graded_at, created_at, updated_at)
                    VALUES (v_student_id, v_cst_id, v_type, v_exam_id, v_final, p_teacher_id, NOW(), NOW(), NOW())
                    ON DUPLICATE KEY UPDATE score = v_final, graded_by = p_teacher_id, graded_at = NOW(), updated_at = NOW();
                COMMIT;

                SELECT p_session_id AS exam_session_id, v_final AS final_score;
            END
        ");

        $guruUser = config('database.connections.mysql_guru.username');
        if ($guruUser) {
            try {
                $accounts = DB::select('SELECT User, Host FROM mysql.user WHERE User = ?', [$guruUser]);
                $database = str_replace('`', '``', DB::getDatabaseName());

                foreach ($accounts as $account) {
                    $user = str_replace("'", "''", $account->User);
                    $host = str_replace("'", "''", $account->Host);
                    try {
                        DB::unprepared("GRANT EXECUTE ON PROCEDURE `{$database}`.`sp_force_finish_session` TO '{$user}'@'{$host}'");
                    } catch (\Throwable $e) {
                        // Skip if current user lacks GRANT privilege
                    }
                }
            } catch (\Throwable $e) {
                // Skip if mysql.user is not readable by migration user
            }
        }
    }
};