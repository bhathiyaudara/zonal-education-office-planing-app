<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use App\Services\StudentCensusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        return match ($user->role) {
            User::ROLE_SUPER_ADMIN,
            User::ROLE_ZONAL_ADMIN => $this->zonalDashboard($request),
            User::ROLE_SCHOOL_ADMIN => $this->schoolDashboard(),
            User::ROLE_TEACHER => $this->teacherDashboard(),
            default => abort(403),
        };
    }

    private function zonalDashboard(Request $request)
    {
        $teacherCount = Teacher::count();
        $schoolCount = School::count();
        $subjectCount = count(\App\Services\TeacherOptions::codes() ?: []);

        $academicYear = StudentCensusService::enrollmentYear($request);
        $enrollment = School::where('isActive', true)
            ->with(['studentCounts' => fn ($query) => $query->where('academicYear', $academicYear)])
            ->get()
            ->map(fn ($school) => StudentCensusService::enrollmentSnapshot($school, $academicYear));
        $totalStudents = $enrollment->sum('totalStudents');
        $reportedSchools = $enrollment->where('reported', true)->count();
        $activeSchools = $enrollment->count();

        return view('dashboard.zonal.index', compact(
            'teacherCount', 'schoolCount', 'subjectCount', 'totalStudents',
            'academicYear', 'reportedSchools', 'activeSchools'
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
