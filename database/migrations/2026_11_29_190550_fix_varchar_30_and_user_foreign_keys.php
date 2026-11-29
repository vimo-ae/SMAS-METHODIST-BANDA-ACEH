<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function collate(): string
    {
        $conn = config('database.connections.' . DB::getDefaultConnection());
        $charset = $conn['charset'] ?? 'utf8mb4';
        $collation = $conn['collation'] ?? 'utf8mb4_unicode_ci';

        return "CHARACTER SET {$charset} COLLATE {$collation}";
    }

    public function up(): void
    {
        $c = $this->collate();
        $dbName = DB::getDatabaseName();

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');

        $dropForeignKeys = [
            ['notifications', 'notifications_user_id_foreign'],
            ['teachers', 'teachers_nip_foreign'],
            ['announcements', 'announcements_created_by_foreign'],
            ['students', 'students_nis_foreign'],
        ];

        foreach ($dropForeignKeys as [$table, $constraint]) {
            try {
                DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
            } catch (\Throwable $e) {
                // Skip if constraint does not exist
            }
        }

        $columns = [
            ['users', 'user_id', 'NOT NULL'],
            ['teachers', 'nip', 'NOT NULL'],
            ['students', 'nis', 'NOT NULL'],
            ['classes', 'homeroom_teacher_id', 'NULL'],
            ['class_subject_teacher', 'teacher_id', 'NOT NULL'],
            ['grades', 'graded_by', 'NULL'],
            ['exam_answers', 'graded_by', 'NULL'],
            ['announcements', 'created_by', 'NOT NULL'],
            ['notifications', 'user_id', 'NOT NULL'],
            ['sessions', 'user_id', 'NULL'],
            ['announcements_logs', 'created_by', 'NULL'],
            ['classes_logs', 'homeroom_teacher_id', 'NULL'],
            ['class_subject_teacher_logs', 'teacher_id', 'NULL'],
            ['grades_logs', 'graded_by', 'NULL'],
            ['notifications_logs', 'user_id', 'NULL'],
            ['teachers_logs', 'nip', 'NULL'],
            ['users_logs', 'user_id', 'NULL'],
        ];

        foreach ($columns as [$table, $column, $nullability]) {
            try {
                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` VARCHAR(30) {$c} {$nullability}");
            } catch (\Throwable $e) {
                // Skip if table or column does not exist
            }
        }

        $reAddForeignKeys = [
            ['notifications', 'notifications_user_id_foreign', 'user_id'],
            ['teachers', 'teachers_nip_foreign', 'nip'],
            ['announcements', 'announcements_created_by_foreign', 'created_by'],
            ['students', 'students_nis_foreign', 'nis'],
        ];

        foreach ($reAddForeignKeys as [$table, $constraint, $column]) {
            try {
                DB::statement("
                    ALTER TABLE `{$table}`
                    ADD CONSTRAINT `{$constraint}`
                    FOREIGN KEY (`{$column}`) REFERENCES `users` (`user_id`)
                    ON DELETE CASCADE
                ");
            } catch (\Throwable $e) {
                // Skip if already exists or table missing
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS = 1');

        DB::unprepared("DROP PROCEDURE IF EXISTS `sp_teacher_overview`");
        DB::unprepared("
            CREATE PROCEDURE `sp_teacher_overview`(IN p_teacher_id VARCHAR(30))
            READS SQL DATA
            BEGIN
                SELECT
                    cst.cst_id,
                    c.name AS class_name,
                    sub.name AS subject_name,
                    (SELECT COUNT(*) FROM cst_students cs WHERE cs.cst_id = cst.cst_id AND cs.status = 'aktif') AS student_count,
                    (SELECT COUNT(*) FROM assignments a WHERE a.cst_id = cst.cst_id) AS assignment_count,
                    (SELECT COUNT(*) FROM exams e WHERE e.cst_id = cst.cst_id) AS exam_count,
                    (SELECT COUNT(*) FROM exams e WHERE e.cst_id = cst.cst_id AND e.is_published = 1) AS published_exam_count,
                    (SELECT COALESCE(SUM(fn_ungraded_essay_count(e.exam_id)), 0) FROM exams e WHERE e.cst_id = cst.cst_id) AS ungraded_essays
                FROM class_subject_teacher cst
                JOIN classes c ON c.class_id = cst.class_id
                JOIN subjects sub ON sub.code = cst.subject_code
                WHERE cst.teacher_id = p_teacher_id
                ORDER BY c.name, sub.name;
            END
        ");

        DB::unprepared("DROP PROCEDURE IF EXISTS `sp_teacher_student_grades`");
        DB::unprepared("
            CREATE PROCEDURE `sp_teacher_student_grades`(
                IN p_teacher_id VARCHAR(30),
                IN p_cst_id VARCHAR(20)
            )
            BEGIN
                DECLARE v_owner VARCHAR(30);

                SELECT teacher_id INTO v_owner
                FROM class_subject_teacher
                WHERE cst_id = p_cst_id;

                IF v_owner IS NULL OR v_owner <> p_teacher_id THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Akses ditolak: kelas bukan milik guru ini';
                END IF;

                SELECT
                    s.nis,
                    u.name AS student_name,
                    sc.name AS class_name,
                    ROUND(AVG(CASE WHEN g.grade_type = 'tugas' THEN g.score END), 2) AS avg_assignment,
                    ROUND(AVG(CASE WHEN g.grade_type = 'ujian' THEN g.score END), 2) AS avg_exam,
                    ROUND(AVG(g.score), 2) AS final_score
                FROM cst_students cs
                JOIN students s ON s.nis = cs.students_id
                JOIN users u ON u.user_id = s.nis
                JOIN class_subject_teacher cst ON cst.cst_id = cs.cst_id
                JOIN classes sc ON sc.class_id = cst.class_id
                LEFT JOIN grades g ON g.students_id = s.nis AND g.cst_id = cs.cst_id
                WHERE cs.cst_id = p_cst_id
                  AND cs.status = 'aktif'
                GROUP BY s.nis, u.name, sc.name
                ORDER BY u.name ASC;
            END
        ");

        try {
            $users = DB::select("SELECT User, Host FROM mysql.user WHERE User = 'methodist_guru'");
            foreach ($users as $u) {
                $target = "'{$u->User}'@'{$u->Host}'";
                DB::unprepared("GRANT EXECUTE ON PROCEDURE `{$dbName}`.`sp_teacher_overview` TO {$target};");
                DB::unprepared("GRANT EXECUTE ON PROCEDURE `{$dbName}`.`sp_teacher_student_grades` TO {$target};");
            }
            if (! empty($users)) {
                DB::unprepared("FLUSH PRIVILEGES;");
            }
        } catch (\Throwable $e) {
            // Ignore if mysql.user is not accessible
        }
    }

    public function down(): void
    {
        // Keep forward-safe; restore from backup if rollback is needed
    }
};