<?php

namespace App\Http\Controllers\Zonal;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\StudentCount;
use App\Services\ExportService;
use App\Services\StudentCensusService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SchoolController extends Controller
{
    public function index(Request $request)
    {
        $schools = School::withCount('teachers')
            ->orderBy('name')
            ->get();

        $totalSchools = $schools->count();

        $teachers = \App\Models\Teacher::select('id', 'nic', 'fullName', 'phone')->get();

        return view('dashboard.zonal.schools.index', compact('schools', 'totalSchools', 'teachers'));
    }

    public function show(string $id)
    {
        $analytics = StudentCensusService::loadSchoolWithAnalytics($id, [
            'teachers' => fn($q) => $q->orderBy('fullName'),
            'buildings' => fn($q) => $q->orderBy('buildingName'),
            'sanitation',
        ], request('year'));

        return view('dashboard.zonal.schools.show', $analytics);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:191',
            'censusNo' => 'nullable|string|max:191|unique:school,censusNo',
            'address' => 'nullable|string|max:191',
            'landArea' => 'nullable|string|max:191',
            'difficultyCategory' => 'nullable|string|max:100',
            'contactNumber' => 'nullable|string|max:191',
            'email' => 'nullable|email|max:191',
            'schoolType' => 'nullable|string|max:191',
            'eduZone' => 'nullable|string|max:191',
            'eduDivision' => 'nullable|string|max:191',
            'dsDivision' => 'nullable|string|max:191',
            'gnDivision' => 'nullable|string|max:191',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'principalName' => 'nullable|string|max:191',
            'principalNic' => 'nullable|string|max:191',
            'principalMobile' => 'nullable|string|max:191',
            'gradeStart' => 'nullable|integer|min:1|max:13',
            'gradeEnd' => 'nullable|integer|min:1|max:13',
        ]);

        if (!isset($validated['eduZone'])) {
            $validated['eduZone'] = 'Wilgamuwa';
        }

        $school = School::create($validated);

        \App\Models\AuditLog::create([
            'userId' => auth()->id(),
            'userEmail' => auth()->user()->email,
            'action' => 'CREATE_SCHOOL',
            'resourceType' => 'school',
            'resourceId' => $school->id,
            'details' => $validated,
        ]);

        return back()->with('success', 'School created successfully!');
    }

    public function update(Request $request, string $id)
    {
        $school = School::findOrFail($id);

        $validated = $request->validate(School::profileValidationRules($id));

        $school->update($validated);

        return back()->with('success', 'School updated successfully!');
    }

    public function destroy(string $id)
    {
        $school = School::findOrFail($id);
        $name = $school->name;
        $school->delete();

        \App\Models\AuditLog::create([
            'userId' => auth()->id(),
            'userEmail' => auth()->user()->email,
            'action' => 'DELETE_SCHOOL',
            'resourceType' => 'school',
            'resourceId' => $id,
            'details' => ['name' => $name],
        ]);

        return back()->with('success', "School '{$name}' removed.");
    }

    public function updateStudentCounts(Request $request, string $id)
    {
        $year = date('Y');
        $data = $request->validate([
            'counts' => 'required|array',
            'counts.*.grade' => 'required|string',
            'counts.*.maleCount' => 'required|integer|min:0',
            'counts.*.femaleCount' => 'required|integer|min:0',
            'counts.*.classCount' => 'nullable|integer|min:0',
            'counts.*.classes' => 'nullable|string',
            'counts.*.classDetails' => 'nullable|array',
        ]);

        foreach ($data['counts'] as $countData) {
            \App\Models\StudentCount::updateOrCreate(
                [
                    'schoolId' => $id,
                    'grade' => $countData['grade'],
                    'academicYear' => $year,
                ],
                [
                    'maleCount' => $countData['maleCount'],
                    'femaleCount' => $countData['femaleCount'],
                    'classCount' => $countData['classCount'] ?? 0,
                    'classes' => $countData['classes'] ?? null,
                    'classDetails' => $countData['classDetails'] ?? [],
                ]
            );
        }

        return back()->with('success', 'Student counts updated successfully.');
    }

    public function studentOverview(Request $request)
    {
        $academicYear = StudentCensusService::enrollmentYear($request);
        $olSubjects = StudentCensusService::getOlSubjects();
        $alSubjects = StudentCensusService::getAlSubjects();
        $alStreams = StudentCensusService::getAlStreams();
        $pirivenas = StudentCensusService::getPirivenaCensus();
        $schools = School::with(['studentCounts' => fn ($q) => $q->where('academicYear', $academicYear)])
            ->where('isActive', true)->orderBy('name')->get();
        $schoolsData = $schools->map(function ($school) use ($academicYear) {
            return array_merge([
                'id' => $school->id, 'name' => $school->name, 'name_si' => $school->nameSinhala ?? '',
                'censusNo' => $school->censusNo ?? '', 'schoolType' => $school->schoolType ?? 'N/A',
                'eduDivision' => $school->eduDivision ?? 'N/A', 'difficultyCategory' => $school->difficultyCategory,
                'dsDivision' => $school->dsDivision, 'gnDivision' => $school->gnDivision, 'landArea' => $school->landArea,
                'category' => $school->category ?? '', 'notes' => '',
            ], StudentCensusService::enrollmentSnapshot($school, $academicYear));
        });
        $totalStudents = $schoolsData->sum('totalStudents');
        $totalMale = $schoolsData->sum('totalMale');
        $totalFemale = $schoolsData->sum('totalFemale');
        $totalSchools = $schoolsData->count();
        $wilgamuwaStudents = $schoolsData->where('eduDivision', 'Wilgamuwa')->sum('totalStudents');
        $laggalaStudents = $schoolsData->where('eduDivision', 'Laggala')->sum('totalStudents');
        $kpis = array_merge(StudentCensusService::getZonalKPIs(), [
            'totalStudents' => $totalStudents, 'totalMale' => $totalMale, 'totalFemale' => $totalFemale,
            'totalSchools' => $totalSchools, 'totalClasses' => $schoolsData->sum('totalClasses'),
            'primaryStudents' => $schoolsData->sum('primary_total'), 'secondaryStudents' => $schoolsData->sum('secondary_total'),
            'collegiateStudents' => $schoolsData->sum('collegiate_total'), 'specialEdStudents' => $schoolsData->sum('special_ed'),
            'primaryClasses' => $schoolsData->sum('primary_classes'), 'secondaryClasses' => $schoolsData->sum('secondary_classes'),
            'collegiateClasses' => $schoolsData->sum('collegiate_classes'),
        ]);
        $availableYears = StudentCount::query()->distinct()->pluck('academicYear')->push(now()->format('Y'))->push('2025')->push($academicYear)->unique()->sortDesc()->values();
        $reportedSchools = $schoolsData->where('reported', true)->count();

        $allSchools = School::where('isActive', true)->orderBy('name')->get(['id', 'name', 'nameSinhala', 'censusNo', 'schoolType']);
        $availableOlSubjects = StudentCensusService::getAvailableOlSubjects();
        $availableAlSubjects = StudentCensusService::getAvailableAlSubjects();
        $availableAlStreams = StudentCensusService::getAvailableAlStreams();
        $censusToKey = StudentCensusService::getCensusToKey();

        return view('dashboard.zonal.schools.student-overview', compact(
            'schoolsData', 'academicYear', 'totalStudents', 'totalMale',
            'totalFemale', 'totalSchools', 'wilgamuwaStudents', 'laggalaStudents',
            'kpis', 'availableYears', 'reportedSchools', 'olSubjects', 'alSubjects', 'alStreams', 'pirivenas',
            'allSchools', 'availableOlSubjects', 'availableAlSubjects', 'availableAlStreams', 'censusToKey'
        ));
    }

    public function saveSubjectStatistic(Request $request)
    {
        $validated = $request->validate([
            'schoolId' => 'nullable|string',
            'schoolCensusNo' => 'nullable|string',
            'schoolName' => 'nullable|string',
            'level' => 'required|in:OL,AL,STREAM',
            'subject' => 'required|string|max:191',
            'academicYear' => 'nullable|string|max:20',
            'grade_first_male' => 'nullable|integer|min:0',
            'grade_first_female' => 'nullable|integer|min:0',
            'grade_second_male' => 'nullable|integer|min:0',
            'grade_second_female' => 'nullable|integer|min:0',
        ]);

        StudentCensusService::saveSubjectStatisticData($validated);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Subject statistics updated successfully!'
            ]);
        }

        return back()->with('success', 'Subject statistics updated successfully!');
    }

    public function deleteSubjectStatistic(Request $request)
    {
        $validated = $request->validate([
            'schoolCensusNo' => 'required|string',
            'level' => 'required|in:OL,AL,STREAM',
            'subject' => 'required|string',
            'academicYear' => 'nullable|string',
        ]);

        StudentCensusService::deleteSubjectStatisticData(
            $validated['schoolCensusNo'],
            $validated['level'],
            $validated['subject'],
            $validated['academicYear'] ?: '2025'
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Subject removed successfully!'
            ]);
        }

        return back()->with('success', 'Subject removed successfully!');
    }

    public function removeForm()
    {
        $schools = School::where('isActive', true)
            ->orderBy('name')
            ->get(['id', 'name', 'censusNo', 'eduDivision']);

        return view('dashboard.zonal.schools.remove', compact('schools'));
    }

    /**
     * Export schools directory with ALL database columns and infrastructure summaries.
     */
    public function export(Request $request)
    {
        $query = School::with(['sanitation', 'buildings', 'studentCounts'])
            ->withCount('teachers')
            ->where('isActive', true)
            ->orderBy('name');

        if ($request->filled('ids')) {
            $ids = is_array($request->get('ids')) ? $request->get('ids') : explode(',', $request->get('ids'));
            $ids = array_filter(array_map('trim', $ids));
            if (!empty($ids)) {
                $query->whereIn('id', $ids);
            }
        } else {
            if ($search = trim($request->get('search', ''))) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('censusNo', 'like', "%{$search}%")
                      ->orWhere('address', 'like', "%{$search}%");
                });
            }

            if ($schoolType = $request->get('school_type')) {
                $query->where('schoolType', $schoolType);
            }

            if ($division = $request->get('division') ?: $request->get('edu_division')) {
                $query->where('eduDivision', $division);
            }

            if ($dsDivision = $request->get('ds_division')) {
                $query->where('dsDivision', $dsDivision);
            }

            if ($difficulty = $request->get('difficulty') ?: $request->get('difficulty_category')) {
                $query->where('difficultyCategory', 'like', "%{$difficulty}%");
            }
        }

        $schools = $query->get();
        $filename = 'Wilgamuwa_Schools_Master_Export_' . date('Y_m_d_His') . '.csv';

        return ExportService::exportSchools($schools, $filename);
    }

    /**
     * Export student overview with ALL database columns + Grade 1-13 breakdown.
     */
    public function exportStudentOverview(Request $request)
    {
        $exportType = $request->get('type', 'grades');

        if ($exportType === 'ol_subjects') {
            $olData = StudentCensusService::getOlSubjects();
            return ExportService::exportOlSubjectsMatrix($olData);
        }

        if ($exportType === 'al_subjects') {
            $alData = StudentCensusService::getAlSubjects();
            return ExportService::exportAlSubjectsMatrix($alData);
        }

        if ($exportType === 'al_streams') {
            $streamData = StudentCensusService::getAlStreams();
            return ExportService::exportAlStreamsMatrix($streamData);
        }

        $academicYear = StudentCensusService::enrollmentYear($request);
        $query = School::with([
                'studentCounts' => fn ($q) => $q->where('academicYear', $academicYear), 'sanitation', 'buildings'
            ])->where('isActive', true)->orderBy('name');

        if ($request->filled('ids')) {
            $ids = is_array($request->get('ids')) ? $request->get('ids') : explode(',', $request->get('ids'));
            $ids = array_filter(array_map('trim', $ids));
            if (!empty($ids)) {
                $query->whereIn('id', $ids);
            }
        } else {
            if ($search = trim($request->get('search', ''))) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('censusNo', 'like', "%{$search}%");
                });
            }

            if ($division = $request->get('division')) {
                if (strcasecmp($division, 'All') !== 0) {
                    $query->where('eduDivision', $division);
                }
            }

            if ($schoolType = $request->get('school_type')) {
                $query->where('schoolType', $schoolType);
            }
        }

        $schools = $query->get();
        $filename = 'Wilgamuwa_Students_Enrollment_All_Grades_' . str_replace('/', '-', $academicYear) . '_' . date('Y_m_d_His') . '.csv';

        return ExportService::exportStudentOverview($schools, $academicYear, $filename);
    }
}
