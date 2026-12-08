<?php

namespace App\Services;

use App\Models\ExamSession;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ExamWeightApplicator
{
    public function __construct(private ExamGrader $grader)
    {
    }

    /**
     * Apply the subject scheme and refresh completed-session grades.
     *
     * @return array{category: string, questions: int, updated_questions: int, recalculated_sessions: int}
     */
    public function apply(int $examId, bool $dryRun = false): array
    {
        $connection = DB::connection('mysql_guru');

        return $connection->transaction(function () use ($connection, $examId, $dryRun): array {
            $exam = $connection->table('exams')
                ->where('exam_id', $examId)
                ->lockForUpdate()
                ->first(['exam_id', 'cst_id', 'exam_type']);

            if ($exam === null) {
                throw new RuntimeException("Ujian {$examId} tidak ditemukan.");
            }

            $subjectName = $connection->table('class_subject_teacher as cst')
                ->join('subjects as subject', 'subject.code', '=', 'cst.subject_code')
                ->where('cst.cst_id', $exam->cst_id)
                ->value('subject.name') ?? '';
            $questions = $connection->table('exam_questions')
                ->where('exam_id', $examId)
                ->orderBy('exam_question_id')
                ->lockForUpdate()
                ->get(['exam_question_id', 'question_type', 'score_weight']);

            if ($questions->isEmpty()) {
                return [
                    'category' => QuestionWeightConfiguration::isExactSubject($subjectName) ? 'Eksak' : 'Non-eksak',
                    'questions' => 0,
                    'updated_questions' => 0,
                    'recalculated_sessions' => 0,
                ];
            }

            $weights = QuestionWeightConfiguration::forSubjectQuestions(
                $questions->pluck('question_type')->all(),
                $subjectName
            );
            $updates = [];

            foreach ($questions->values() as $index => $question) {
                $oldWeight = (float) $question->score_weight;
                $newWeight = $weights[$index];
                if (abs($oldWeight - $newWeight) >= 0.005) {
                    $updates[] = [$question, $oldWeight, $newWeight];
                }
            }

            $finishedSessionCount = ExamSession::on('mysql_guru')
                ->where('exam_id', $examId)
                ->whereIn('status', ['selesai', 'keluar'])
                ->count();

            if ($dryRun) {
                return [
                    'category' => QuestionWeightConfiguration::isExactSubject($subjectName) ? 'Eksak' : 'Non-eksak',
                    'questions' => $questions->count(),
                    'updated_questions' => count($updates),
                    'recalculated_sessions' => $finishedSessionCount,
                ];
            }

            foreach ($updates as [$question, $oldWeight, $newWeight]) {
                if ($question->question_type === 'esai') {
                    $this->rescaleGradedEssayAnswers(
                        $connection,
                        $examId,
                        (int) $question->exam_question_id,
                        $oldWeight,
                        $newWeight
                    );
                }

                $connection->table('exam_questions')
                    ->where('exam_question_id', $question->exam_question_id)
                    ->update([
                        'score_weight' => $newWeight,
                        'updated_at' => now(),
                    ]);
            }

            $sessions = ExamSession::on('mysql_guru')
                ->where('exam_id', $examId)
                ->whereIn('status', ['selesai', 'keluar'])
                ->get();

            foreach ($sessions as $session) {
                $this->grader->gradeAnswers($session, 'mysql_guru');
                $now = now();
                $connection->table('grades')->upsert(
                    [[
                        'students_id' => $session->student_id,
                        'cst_id' => $exam->cst_id,
                        'grade_type' => $exam->exam_type,
                        'assignment_id' => null,
                        'exam_id' => $examId,
                        'score' => $this->grader->finalScore($session, 'mysql_guru'),
                        'graded_by' => null,
                        'graded_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]],
                    ['students_id', 'exam_id'],
                    ['score', 'graded_at', 'updated_at']
                );
            }

            return [
                'category' => QuestionWeightConfiguration::isExactSubject($subjectName) ? 'Eksak' : 'Non-eksak',
                'questions' => $questions->count(),
                'updated_questions' => count($updates),
                'recalculated_sessions' => $sessions->count(),
            ];
        });
    }

    public static function rescaleEssayScore(float $score, float $oldMaximum, float $newMaximum): float
    {
        if ($oldMaximum <= 0 || $newMaximum <= 0) {
            return 0.0;
        }

        return round(min($newMaximum, max(0, $score / $oldMaximum * $newMaximum)), 2);
    }

    private function rescaleGradedEssayAnswers(
        \Illuminate\Database\Connection $connection,
        int $examId,
        int $questionId,
        float $oldWeight,
        float $newWeight
    ): void {
        $answers = $connection->table('exam_answers')
            ->where('exam_id', $examId)
            ->where('question_id', $questionId)
            ->whereNotNull('graded_at')
            ->whereNotNull('score')
            ->get(['students_id', 'score']);

        foreach ($answers as $answer) {
            $connection->table('exam_answers')
                ->where('exam_id', $examId)
                ->where('question_id', $questionId)
                ->where('students_id', $answer->students_id)
                ->update([
                    'score' => self::rescaleEssayScore(
                        (float) $answer->score,
                        $oldWeight,
                        $newWeight
                    ),
                    'updated_at' => now(),
                ]);
        }
    }
}
