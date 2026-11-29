<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->createScoringFunctions(true);
        $this->createPublicResultsView(true);
        $this->createAnswerTriggers(false);
    }

    public function down(): void
    {
        $this->createScoringFunctions(false);
        $this->createPublicResultsView(false);
        $this->createAnswerTriggers(true);
    }

    private function createScoringFunctions(bool $normalize): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS fn_exam_objective_score');
        DB::unprepared('DROP FUNCTION IF EXISTS fn_exam_final_score');

        $objectiveLimit = $normalize ? 'v_earned' : 'LEAST(100, v_earned)';
        DB::unprepared("
            CREATE FUNCTION fn_exam_objective_score(p_session_id BIGINT UNSIGNED)
            RETURNS DECIMAL(6,2)
            READS SQL DATA
            BEGIN
                DECLARE v_exam_id BIGINT UNSIGNED DEFAULT NULL;
                DECLARE v_student_id VARCHAR(30) DEFAULT NULL;
                DECLARE v_earned DECIMAL(14,2) DEFAULT 0;

                SELECT exam_id, student_id
                INTO v_exam_id, v_student_id
                FROM exam_sessions
                WHERE exam_session_id = p_session_id;

                IF v_exam_id IS NULL OR v_student_id IS NULL THEN
                    RETURN 0;
                END IF;

                SELECT COALESCE(SUM(ea.score), 0)
                INTO v_earned
                FROM exam_answers ea
                JOIN exam_questions eq ON eq.exam_question_id = ea.question_id
                WHERE eq.exam_id = v_exam_id
                  AND ea.exam_id = v_exam_id
                  AND ea.students_id = v_student_id
                  AND eq.question_type <> 'esai';

                RETURN {$objectiveLimit};
            END
        ");

        $finalReturn = $normalize
            ? "IF v_total_weight <= 0 THEN
                   RETURN 0;
               ELSEIF ABS(v_total_weight - 100) < 0.005 THEN
                   RETURN LEAST(100, GREATEST(0, v_earned));
               END IF;
               RETURN LEAST(100, GREATEST(0, ROUND(v_earned / v_total_weight * 100, 2)));"
            : 'RETURN LEAST(100, v_earned);';

        DB::unprepared("
            CREATE FUNCTION fn_exam_final_score(p_session_id BIGINT UNSIGNED)
            RETURNS DECIMAL(6,2)
            READS SQL DATA
            BEGIN
                DECLARE v_exam_id BIGINT UNSIGNED DEFAULT NULL;
                DECLARE v_student_id VARCHAR(30) DEFAULT NULL;
                DECLARE v_total_weight DECIMAL(14,2) DEFAULT 0;
                DECLARE v_earned DECIMAL(14,2) DEFAULT 0;

                SELECT exam_id, student_id
                INTO v_exam_id, v_student_id
                FROM exam_sessions
                WHERE exam_session_id = p_session_id;

                IF v_exam_id IS NULL OR v_student_id IS NULL THEN
                    RETURN 0;
                END IF;

                SELECT COALESCE(SUM(score_weight), 0)
                INTO v_total_weight
                FROM exam_questions
                WHERE exam_id = v_exam_id;

                SELECT COALESCE(SUM(ea.score), 0)
                INTO v_earned
                FROM exam_answers ea
                JOIN exam_questions eq ON eq.exam_question_id = ea.question_id
                WHERE eq.exam_id = v_exam_id
                  AND ea.exam_id = v_exam_id
                  AND ea.students_id = v_student_id;

                {$finalReturn}
            END
        ");
    }

    private function createPublicResultsView(bool $normalized): void
    {
        DB::unprepared('DROP VIEW IF EXISTS v_public_exam_results');

        $finalScore = $normalized
            ? 'fn_exam_final_score(es.exam_session_id)'
            : 'LEAST(100, COALESCE(SUM(ea.score), 0))';

        DB::unprepared("
            CREATE VIEW v_public_exam_results AS
            SELECT
                es.exam_session_id,
                es.student_id,
                e.exam_id,
                e.title,
                e.exam_type,
                e.pass_score,
                es.status,
                es.finished_at,
                es.left_at,
                es.updated_at,
                c.name AS class_name,
                sub.name AS subject_name,
                COALESCE(SUM(
                    CASE WHEN q.question_type <> 'esai' THEN COALESCE(ea.score, 0) ELSE 0 END
                ), 0) AS objective_score,
                COALESCE(SUM(
                    CASE
                        WHEN q.question_type = 'esai'
                            AND ea.graded_at IS NOT NULL
                            AND ea.score IS NOT NULL
                        THEN ea.score
                        ELSE 0
                    END
                ), 0) AS essay_score,
                SUM(
                    CASE
                        WHEN q.question_type = 'esai'
                            AND (ea.graded_at IS NULL OR ea.score IS NULL)
                        THEN 1
                        ELSE 0
                    END
                ) AS pending_essay_count,
                SUM(CASE WHEN q.question_type = 'esai' THEN 1 ELSE 0 END) AS essay_count,
                {$finalScore} AS final_score
            FROM exam_sessions AS es
            JOIN exams AS e ON e.exam_id = es.exam_id
            JOIN class_subject_teacher AS cst ON cst.cst_id = e.cst_id
            JOIN classes AS c ON c.class_id = cst.class_id
            JOIN subjects AS sub ON sub.code = cst.subject_code
            LEFT JOIN exam_questions AS q ON q.exam_id = e.exam_id
            LEFT JOIN exam_answers AS ea
                ON ea.question_id = q.exam_question_id
                AND ea.exam_id = e.exam_id
                AND ea.students_id = es.student_id
            WHERE es.status IN ('selesai', 'keluar')
            GROUP BY
                es.exam_session_id,
                es.student_id,
                e.exam_id,
                e.title,
                e.exam_type,
                e.pass_score,
                es.status,
                es.finished_at,
                es.left_at,
                es.updated_at,
                c.name,
                sub.name
        ");
    }

    private function createAnswerTriggers(bool $legacyScoring): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_exam_answers_bi');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_exam_answers_bu');

        $scoringDeclarations = $legacyScoring
            ? "
                DECLARE v_type VARCHAR(30);
                DECLARE v_correct TEXT;
                DECLARE v_weight DECIMAL(6,2);"
            : '';

        $insertScoring = $legacyScoring
            ? "
                SELECT question_type, correct_answer, score_weight
                INTO v_type, v_correct, v_weight
                FROM exam_questions
                WHERE exam_question_id = NEW.question_id;
                IF v_type <> 'esai' THEN
                    IF NEW.answer IS NOT NULL AND v_correct IS NOT NULL
                       AND TRIM(BOTH '\"' FROM NEW.answer) = TRIM(BOTH '\"' FROM v_correct) THEN
                        SET NEW.is_correct = 1;
                        SET NEW.score = v_weight;
                    ELSE
                        SET NEW.is_correct = 0;
                        SET NEW.score = 0;
                    END IF;
                END IF;"
            : '';

        $updateScoring = $legacyScoring
            ? "
                SELECT question_type, correct_answer, score_weight
                INTO v_type, v_correct, v_weight
                FROM exam_questions
                WHERE exam_question_id = NEW.question_id;
                IF v_type <> 'esai' THEN
                    IF NEW.answer IS NOT NULL AND v_correct IS NOT NULL
                       AND TRIM(BOTH '\"' FROM NEW.answer) = TRIM(BOTH '\"' FROM v_correct) THEN
                        SET NEW.is_correct = 1;
                        SET NEW.score = v_weight;
                    ELSE
                        SET NEW.is_correct = 0;
                        SET NEW.score = 0;
                    END IF;
                END IF;"
            : '';

        DB::unprepared("
            CREATE TRIGGER trg_exam_answers_bi
            BEFORE INSERT ON exam_answers
            FOR EACH ROW
            BEGIN
                {$scoringDeclarations}

                IF NOT EXISTS (
                    SELECT 1 FROM exam_sessions
                    WHERE exam_id = NEW.exam_id AND student_id = NEW.students_id
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Siswa belum memulai sesi ujian ini';
                END IF;

                IF NOT EXISTS (
                    SELECT 1 FROM exam_questions
                    WHERE exam_question_id = NEW.question_id AND exam_id = NEW.exam_id
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Soal tidak termasuk ujian ini';
                END IF;

                {$insertScoring}
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_exam_answers_bu
            BEFORE UPDATE ON exam_answers
            FOR EACH ROW
            BEGIN
                DECLARE v_status VARCHAR(15) DEFAULT NULL;
                {$scoringDeclarations}

                IF NOT EXISTS (
                    SELECT 1 FROM exam_sessions
                    WHERE exam_id = NEW.exam_id AND student_id = NEW.students_id
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sesi ujian tidak ditemukan';
                END IF;

                IF NOT EXISTS (
                    SELECT 1 FROM exam_questions
                    WHERE exam_question_id = NEW.question_id AND exam_id = NEW.exam_id
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Soal tidak termasuk ujian ini';
                END IF;

                IF NOT (OLD.answer <=> NEW.answer) OR NOT (OLD.answer_file <=> NEW.answer_file) THEN
                    SELECT status INTO v_status
                    FROM exam_sessions
                    WHERE exam_id = NEW.exam_id AND student_id = NEW.students_id;

                    IF v_status IS NULL THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sesi ujian tidak ditemukan';
                    ELSEIF v_status <> 'berlangsung' THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jawaban terkunci karena sesi ujian sudah berakhir';
                    END IF;
                END IF;

                {$updateScoring}
            END
        ");
    }
};
