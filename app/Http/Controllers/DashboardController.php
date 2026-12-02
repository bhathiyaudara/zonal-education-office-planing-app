<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\StudentCount;
use App\Models\Teacher;
use App\Models\User;
use App\Services\StudentCensusService;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        return match ($user->role) {
            User::ROLE_SUPER_ADMIN,
            User::ROLE_ZONAL_ADMIN => $this->zonalDashboard(),
            User::ROLE_SCHOOL_ADMIN => $this->schoolDashboard(),
            User::ROLE_TEACHER => $this->teacherDashboard(),
            default => abort(403),
        };
    }

    private function zonalDashboard()
    {
        $teacherCount = Teacher::count();
        $schoolCount = School::count();
        $subjectCount = count(\App\Services\TeacherOptions::codes() ?: []);

        $year = date('Y');
        $studentAgg = StudentCount::where('academicYear', $year)
            ->selectRaw('COALESCE(SUM(maleCount),0) as totalMale, COALESCE(SUM(femaleCount),0) as totalFemale')
            ->first();
        $totalStudents = ($studentAgg->totalMale ?? 0) + ($studentAgg->totalFemale ?? 0);

        return view('dashboard.zonal.index', compact(
            'teacherCount', 'schoolCount', 'subjectCount', 'totalStudents'
        ));
    }

    private function schoolDashboard()
    {
        $user = Auth::user();
        if (!$user->schoolId || !School::where('id', $user->schoolId)->exists()) {
            abort(404, 'No school assigned.');
        }

        $analytics = StudentCensusService::loadSchoolWithAnalytics($user->schoolId, ['teachers']);

        return view('dashboard.school.index', $analytics);
    }

    private function teacherDashboard()
    {
        $user = Auth::user();
        $teacher = Teacher::with(['school'])
            ->where('userId', $user->id)
            ->first();

        $schools = School::where('isActive', true)->orderBy('name')->get(['id', 'name']);

        return view('dashboard.teacher.index', compact('teacher', 'schools'));
    }
}
