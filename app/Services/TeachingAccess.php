<?php

namespace App\Services;

use CodeIgniter\Database\BaseBuilder;

final class TeachingAccess
{
    public function assignments(array $identity): BaseBuilder
    {
        return db_connect()->table('teaching_assignments ta')
            ->join('staff_profiles sp', 'sp.id=ta.staff_id AND sp.tenant_id=ta.tenant_id')
            ->join('sections ts', 'ts.id=ta.section_id AND ts.tenant_id=ta.tenant_id')
            ->join('classes tc', 'tc.id=ts.class_id AND tc.tenant_id=ts.tenant_id AND tc.academic_year_id=ta.academic_year_id')
            ->where(['ta.tenant_id' => $identity['tenant_id'], 'sp.user_id' => $identity['user_id']]);
    }

    public function sessions(array $identity): BaseBuilder
    {
        return $this->assignments($identity)->select('granted_session.id')
            ->join('class_sessions granted_session', 'granted_session.tenant_id=ta.tenant_id AND granted_session.section_id=ta.section_id AND granted_session.subject_id=ta.subject_id');
    }

    public function scopeSchoolExams(BaseBuilder $query, array $identity): void
    {
        $scope = $this->assignments($identity)->select('ta.id')
            ->where('ta.section_id=q.section_id AND ta.subject_id=q.subject_id', null, false);
        $query->where('EXISTS (' . $scope->getCompiledSelect() . ')', null, false);
    }

    public function permitsSession(array $identity, $sectionId, $subjectId): bool
    {
        if ($identity['role'] !== 'teacher') return true;
        return (bool) $this->assignments($identity)->where([
            'ta.section_id' => $sectionId, 'ta.subject_id' => $subjectId,
        ])->countAllResults();
    }

    public function visibleStudents(array $identity, BaseBuilder $query): BaseBuilder
    {
        if ($identity['role'] !== 'teacher') return $query;
        $sectionStudents = $this->assignments($identity)->select('e.student_id')
            ->join('enrollments e', 'e.section_id=ta.section_id AND e.tenant_id=ta.tenant_id')
            ->where(['e.status' => 'active'])->where('e.enrolled_on <=', date('Y-m-d'));
        $courseStudents = db_connect()->table('course_enrollments ce')->select('ce.student_id')
            ->join('courses c', 'c.id=ce.course_id AND c.tenant_id=ce.tenant_id')
            ->where(['ce.tenant_id' => $identity['tenant_id'], 'c.instructor_user_id' => $identity['user_id']]);
        return $query->groupStart()->whereIn('p.id', $sectionStudents)->orWhereIn('p.id', $courseStudents)->groupEnd();
    }
}
