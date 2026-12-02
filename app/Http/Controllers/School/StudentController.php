<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\StudentCount;
use App\Services\StudentCensusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $analytics = StudentCensusService::loadSchoolWithAnalytics($user->schoolId);

        return view('dashboard.school.students.index', $analytics);
    }

    public function updateCounts(Request $request)
    {
        $user = Auth::user();
        $schoolId = $user->schoolId;
        $year = date('Y');

        $data = $request->validate([
            'counts' => 'required|array',
            'counts.*.grade' => 'required|string',
            'counts.*.maleCount' => 'nullable|integer|min:0',
            'counts.*.femaleCount' => 'nullable|integer|min:0',
            'counts.*.classCount' => 'nullable|integer|min:0',
            'counts.*.classes' => 'nullable|string',
            'counts.*.classDetails' => 'nullable|array',
        ]);

        foreach ($data['counts'] as $countData) {
            StudentCount::updateOrCreate(
                [
                    'schoolId' => $schoolId,
                    'grade' => $countData['grade'],
                    'academicYear' => $year,
                ],
                [
                    'maleCount' => $countData['maleCount'] ?? 0,
                    'femaleCount' => $countData['femaleCount'] ?? 0,
                    'classCount' => $countData['classCount'] ?? 0,
                    'classes' => $countData['classes'] ?? null,
                    'classDetails' => $countData['classDetails'] ?? [],
                ]
            );
        }

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Student counts updated successfully.']);
        }

        return back()->with('success', 'Student counts updated successfully.');
    }

    public function saveSubjectStatistic(Request $request)
    {
        $user = Auth::user();
        $school = School::findOrFail($user->schoolId);

        $validated = $request->validate([
            'level' => 'required|in:OL,AL,STREAM',
            'subject' => 'required|string|max:191',
            'academicYear' => 'nullable|string|max:20',
            'grade_first_male' => 'nullable|integer|min:0',
            'grade_first_female' => 'nullable|integer|min:0',
            'grade_second_male' => 'nullable|integer|min:0',
            'grade_second_female' => 'nullable|integer|min:0',
        ]);

        StudentCensusService::saveSubjectStatisticData($validated, $school);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Subject statistics updated successfully!',
            ]);
        }

        return back()->with('success', 'Subject statistics updated successfully!');
    }

    public function deleteSubjectStatistic(Request $request)
    {
        $user = Auth::user();
        $school = School::findOrFail($user->schoolId);

        $validated = $request->validate([
            'level' => 'required|in:OL,AL,STREAM',
            'subject' => 'required|string',
            'academicYear' => 'nullable|string',
        ]);

        StudentCensusService::deleteSubjectStatisticData(
            $school->censusNo ?: $school->id,
            $validated['level'],
            $validated['subject'],
            $validated['academicYear'] ?: '2025'
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Subject removed successfully!',
            ]);
        }

        return back()->with('success', 'Subject removed successfully!');
    }
}
