<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use App\Models\Subject;
use App\Models\TeacherSubject;
use App\Services\ExportService;
use App\Services\TeacherOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TeacherController extends Controller
{
    public function index(Request $request)
    {
        return app(\App\Http\Controllers\Zonal\TeacherController::class)->index($request);
    }

    private function assignedSchool(): School
    {
        abort_unless(auth()->user()->schoolId, 403, 'No school assigned.');
        return School::findOrFail(auth()->user()->schoolId);
    }

    private function ownedTeacher(string $id): Teacher
    {
        return Teacher::where('schoolId', $this->assignedSchool()->id)->findOrFail($id);
    }

    public function show(string $id)
    {
        $teacher = $this->ownedTeacher($id)->load(['school', 'otherSchool', 'user']);
        $options = TeacherOptions::all();
        return view('dashboard.zonal.teachers.show', compact('teacher', 'options'));
    }

    public function edit(string $id)
    {
        $teacher = $this->ownedTeacher($id)->load(['school', 'otherSchool', 'user']);
        $teacher->census_no = $this->assignedSchool()->censusNo;
        $options = TeacherOptions::all();
        return view('dashboard.zonal.teachers.edit', compact('teacher', 'options'));
    }

    public function update(Request $request, string $id)
    {
        $this->ownedTeacher($id);
        $request->merge(['nic' => strtoupper(trim((string) $request->input('nic')))]);
        return DB::transaction(fn () => app(\App\Http\Controllers\Zonal\TeacherController::class)->update($request, $id));
    }

    public function destroy(string $id)
    {
        return DB::transaction(function () use ($id) {
            $teacher = $this->ownedTeacher($id);
            abort_if($teacher->userId === auth()->id(), 422, 'You cannot remove your own administrator profile.');
            $user = $teacher->user;
            if ($user) {
                abort_unless($user->schoolId === $teacher->schoolId && in_array($user->role, [User::ROLE_TEACHER, User::ROLE_SCHOOL_ADMIN], true), 403);
            }
            $name = $teacher->fullName;
            $teacher->delete();
            $user?->delete();
            \App\Models\AuditLog::create([
                'userId' => auth()->id(), 'userEmail' => auth()->user()->email,
                'action' => 'DELETE_TEACHER', 'resourceType' => 'teacher', 'resourceId' => $id,
                'details' => ['name' => $name, 'schoolId' => $this->assignedSchool()->id],
            ]);
            return redirect()->route('school.teachers')->with('success', "Teacher '$name' removed.");
        });
    }

    public function create()
    {
        $school = $this->assignedSchool();
        $schools = School::where('isActive', true)->orderBy('name')->get();
        $options = TeacherOptions::all();
        $subjects = TeacherOptions::codes() ?: [];
        return view('dashboard.school.teachers.create', compact('school', 'schools', 'options', 'subjects'));
    }

    public function store(Request $request)
    {
        return DB::transaction(fn () => $this->storeTeacher($request));
    }

    private function storeTeacher(Request $request)
    {
        $request->merge(['nic' => strtoupper(trim((string) $request->input('nic')))]);
        $validated = $request->validate([
            'nic' => 'required|string|max:20|unique:teacher,nic',
            'full_name' => 'required|string|max:255',
            'date_of_birth' => 'required|date',
            'email' => 'nullable|email|max:255|unique:user,email',
        ]);

        $nic = strtoupper(trim($request->input('nic')));
        $fullName = trim($request->input('full_name'));
        $nameWithInitials = $request->input('nameWithInitials') ?: $fullName;
        $school = $this->assignedSchool();
        $schoolId = $school->id;
        $request->merge(['schoolId' => $schoolId, 'census_no' => $school->censusNo]);
        $censusNo = $school ? $school->censusNo : $request->input('census_no');

        // Format profall
        $profall = $request->input('profall');
        if (is_array($profall)) {
            $profall = implode('|', $profall);
        }

        // Format otherschool_days
        $otherDays = $request->input('otherschool_days');
        if (is_array($otherDays)) {
            $otherDays = implode('|', $otherDays);
        }

        $allInputs = $request->all();
        $allInputs['nic'] = $nic;

        // Create teacher user account
        $isPrincipal = Teacher::isPrincipalPosition($request->input('position'));
        $targetRole = $isPrincipal ? User::ROLE_SCHOOL_ADMIN : User::ROLE_TEACHER;

        $userEmail = $request->input('email') ?: ($nic . '@wilgamuwa.com');
        if (!$request->filled('email') && User::where('email', $userEmail)->exists()) {
            $userEmail = $nic . '.' . strtolower(Str::random(4)) . '@wilgamuwa.com';
        }
        $user = User::create([
            'name' => $fullName ?: $nameWithInitials,
            'email' => $userEmail,
            'password' => Hash::make('password123'),
            'role' => $targetRole,
            'schoolId' => $schoolId,
            'isActive' => true,
        ]);

        $teacherData = [
            'id' => (string) Str::ulid(),
            'userId' => $user->id,
            'schoolId' => $schoolId,
            'census_no' => $censusNo,
            'nic' => $nic,
            'paysheet' => $request->input('paysheet'),
            'title' => $request->input('title'),
            'personal_file_no' => $request->input('personal_file_no'),
            'fullName' => $fullName,
            'dateOfBirth' => $request->input('date_of_birth'),
            'gender' => $request->input('gender'),
            'ethnicity' => $request->input('ethnicity'),
            'ethnicity_other' => $request->input('ethnicity_other'),
            'religion' => $request->input('religion'),
            'religion_other' => $request->input('religion_other'),
            'address' => $request->input('address'),
            'phone' => $request->input('mobile') ?: $request->input('phone'),
            'whatsapp' => $request->input('whatsapp'),
            'email' => $userEmail,
            'maritalStatus' => $request->input('marital'),
            'marital_other' => $request->input('marital_other'),
            'eduqua' => $request->input('eduqua'),
            'subject_stream' => $request->input('subject') ?: $request->input('subject_stream'),
            'field_study' => $request->input('field') ?: $request->input('field_study'),
            'field_study_other' => $request->input('field_other') ?: $request->input('field_study_other'),
            'profqua' => $request->input('profqua'),
            'profqua_other' => $request->input('profqua_other'),
            'profall' => $profall,
            'service' => $request->input('service'),
            'firstappoint' => $request->input('firstappoint'),
            'class_grade' => $request->input('class') ?: $request->input('class_grade'),
            'clsappoint' => $request->input('clsappoint'),
            'schappoint' => $request->input('schappoint'),
            'appt_section' => $request->input('appt_section'),
            'appt_category' => $request->input('appt_category'),
            'appt_code' => $request->input('appt_code'),
            'appt_medium' => $request->input('appt_medium'),
            'mainduty' => $request->input('mainduty'),
            'mainduty_other' => $request->input('mainduty_other'),
            'secondduty' => $request->input('secondduty'),
            'secondduty_other' => $request->input('secondduty_other'),
            't1_section' => $request->input('t1_section'),
            't1_category' => $request->input('t1_category'),
            't1_code' => $request->input('t1_code'),
            't1_medium' => $request->input('t1_medium'),
            't1_periods' => $request->input('t1_periods') ? (int)$request->input('t1_periods') : null,
            't2_section' => $request->input('t2_section'),
            't2_category' => $request->input('t2_category'),
            't2_code' => $request->input('t2_code'),
            't2_medium' => $request->input('t2_medium'),
            't2_periods' => $request->input('t2_periods') ? (int)$request->input('t2_periods') : null,
            'able1_section' => $request->input('able1_section'),
            'able1_category' => $request->input('able1_category'),
            'able1_code' => $request->input('able1_code'),
            'able1_medium' => $request->input('able1_medium'),
            'able2_section' => $request->input('able2_section'),
            'able2_category' => $request->input('able2_category'),
            'able2_code' => $request->input('able2_code'),
            'able2_medium' => $request->input('able2_medium'),
            'otherschool' => $request->input('otherschool'),
            'otherschool_census' => $request->input('otherschool_census'),
            'otherschool_days' => $otherDays,
            'position' => $request->input('position'),
            'salaryby' => $request->input('salaryby'),
            'servicebased' => $request->input('servicebased'),
            'salarysource' => $request->input('salarysource'),
            'form_data' => $allInputs,
            'createdByUserId' => auth()->id(),
            'updatedByUserId' => auth()->id(),
        ];

        $teacher = Teacher::create($teacherData);

        // Ensure principal is automatically assigned to the related school
        if ($schoolId && $isPrincipal && $school) {
            Teacher::syncPrincipalToSchool($school, $request->input('position'), $nameWithInitials, $nic, $request->input('mobile') ?: $request->input('phone'), $user);
        }

        // Also record submission in teacher_submissions
        DB::table('teacher_submissions')->insert([
            'id' => (string) Str::ulid(),
            'created_at' => now(),
            'census_no' => $censusNo ?: '',
            'school_name' => $school ? $school->name : ($censusNo ?: ''),
            'nic' => $nic,
            'full_name' => $fullName,
            'mobile' => $request->input('mobile') ?: $request->input('phone'),
            'data' => json_encode($allInputs),
        ]);

        \App\Models\AuditLog::create([
            'userId' => auth()->id(),
            'userEmail' => auth()->user()->email,
            'action' => 'CREATE_TEACHER',
            'resourceType' => 'teacher',
            'resourceId' => $teacher->id,
            'details' => ['name' => $teacher->nameWithInitials],
        ]);

        return redirect()->route('school.teachers')->with('success', "Teacher '{$teacher->nameWithInitials}' added successfully!");
    }

    /**
     * Export all teachers for the school with ALL collected database columns.
     */
    public function export(Request $request)
    {
        $school = $this->assignedSchool();
        if (!$school) abort(404, 'No school assigned.');

        $query = Teacher::with(['school'])
            ->where('teacher.schoolId', $school->id);

        if ($request->has('ids')) {
            $ids = is_array($request->get('ids')) ? $request->get('ids') : explode(',', $request->get('ids'));
            $ids = array_filter(array_map('trim', $ids));
            $query->whereIn('teacher.id', $ids);
        } elseif ($search = trim($request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('fullName', 'like', "%{$search}%")
                  ->orWhere('nic', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('personal_file_no', 'like', "%{$search}%")
                  ->orWhere('paysheet', 'like', "%{$search}%");
            });
        }

        $teachers = $query->orderBy('fullName')->get();
        $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', $school->name ?: 'School');
        $filename = 'Teachers_' . $safeName . '_' . date('Y_m_d_His') . '.csv';

        return ExportService::exportTeachers($teachers, $filename);
    }
}
