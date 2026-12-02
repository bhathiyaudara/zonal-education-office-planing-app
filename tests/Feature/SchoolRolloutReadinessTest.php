<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchoolRolloutReadinessTest extends TestCase
{
    protected School $schoolA;
    protected School $schoolB;
    protected User $schoolAdminA;
    protected User $schoolAdminB;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('school', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('nameSinhala')->nullable();
            $table->string('category')->nullable();
            $table->string('censusNo')->nullable()->unique();
            $table->string('address')->nullable();
            $table->string('landArea')->nullable();
            $table->string('difficultyCategory')->nullable();
            $table->string('contactNumber')->nullable();
            $table->string('email')->nullable();
            $table->string('schoolType')->nullable();
            $table->string('eduZone')->nullable();
            $table->string('eduDivision')->nullable();
            $table->string('dsDivision')->nullable();
            $table->string('gnDivision')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->integer('gradeStart')->nullable();
            $table->integer('gradeEnd')->nullable();
            $table->integer('sanctionedPositions')->nullable();
            $table->string('principalName')->nullable();
            $table->string('principalNic')->nullable();
            $table->string('principalMobile')->nullable();
            $table->boolean('isActive')->default(true);
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('user', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->string('schoolId')->nullable();
            $table->boolean('isActive')->default(true);
            $table->string('image')->nullable();
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('teacher', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('userId')->nullable();
            $table->string('schoolId')->nullable();
            $table->string('census_no')->nullable();
            $table->string('nic')->nullable();
            $table->string('paysheet')->nullable();
            $table->string('title')->nullable();
            $table->string('personal_file_no')->nullable();
            $table->string('fullName');
            $table->date('dateOfBirth')->nullable();
            $table->string('gender')->nullable();
            $table->string('ethnicity')->nullable();
            $table->string('ethnicity_other')->nullable();
            $table->string('religion')->nullable();
            $table->string('religion_other')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('email')->nullable();
            $table->string('maritalStatus')->nullable();
            $table->string('marital_other')->nullable();
            $table->string('eduqua')->nullable();
            $table->string('subject_stream')->nullable();
            $table->string('field_study')->nullable();
            $table->string('field_study_other')->nullable();
            $table->string('profqua')->nullable();
            $table->string('profqua_other')->nullable();
            $table->text('profall')->nullable();
            $table->string('service')->nullable();
            $table->date('firstappoint')->nullable();
            $table->string('class_grade')->nullable();
            $table->date('clsappoint')->nullable();
            $table->date('schappoint')->nullable();
            $table->string('appt_section')->nullable();
            $table->string('appt_category')->nullable();
            $table->string('appt_code')->nullable();
            $table->string('appt_medium')->nullable();
            $table->string('mainduty')->nullable();
            $table->string('mainduty_other')->nullable();
            $table->string('secondduty')->nullable();
            $table->string('secondduty_other')->nullable();
            $table->string('t1_section')->nullable();
            $table->string('t1_category')->nullable();
            $table->string('t1_code')->nullable();
            $table->string('t1_medium')->nullable();
            $table->integer('t1_periods')->nullable();
            $table->string('t2_section')->nullable();
            $table->string('t2_category')->nullable();
            $table->string('t2_code')->nullable();
            $table->string('t2_medium')->nullable();
            $table->integer('t2_periods')->nullable();
            $table->string('able1_section')->nullable();
            $table->string('able1_category')->nullable();
            $table->string('able1_code')->nullable();
            $table->string('able1_medium')->nullable();
            $table->string('able2_section')->nullable();
            $table->string('able2_category')->nullable();
            $table->string('able2_code')->nullable();
            $table->string('able2_medium')->nullable();
            $table->string('otherschool')->nullable();
            $table->string('otherschool_census')->nullable();
            $table->string('otherschool_days')->nullable();
            $table->string('position')->nullable();
            $table->string('salaryby')->nullable();
            $table->string('servicebased')->nullable();
            $table->string('salarysource')->nullable();
            $table->text('form_data')->nullable();
            $table->string('createdByUserId')->nullable();
            $table->string('updatedByUserId')->nullable();
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('teacher_submissions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->timestamp('created_at')->nullable();
            $table->string('census_no')->nullable();
            $table->string('school_name')->nullable();
            $table->string('nic')->nullable();
            $table->string('full_name')->nullable();
            $table->string('mobile')->nullable();
            $table->text('data')->nullable();
        });

        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->string('schoolId');
            $table->string('buildingName');
            $table->string('buildingType')->nullable();
            $table->string('size')->nullable();
            $table->decimal('lengthFeet', 8, 2)->nullable();
            $table->decimal('widthFeet', 8, 2)->nullable();
            $table->decimal('areaSqft', 10, 2)->nullable();
            $table->integer('floors')->default(1);
            $table->integer('constructionYear')->nullable();
            $table->integer('lastRepairYear')->nullable();
            $table->string('status')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('school_sanitation', function (Blueprint $table) {
            $table->id();
            $table->string('schoolId')->unique();
            $table->integer('reqBoysToilets')->default(0);
            $table->integer('reqGirlsToilets')->default(0);
            $table->integer('reqTeacherToilets')->default(0);
            $table->integer('boysToilets')->default(0);
            $table->integer('girlsToilets')->default(0);
            $table->integer('teacherToilets')->default(0);
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('school_digital_infrastructure', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('schoolId')->unique();
            $table->integer('secondaryStudents')->nullable();
            $table->integer('grade6Students')->nullable();
            $table->string('deviceSufficiency')->nullable();
            $table->json('inventory')->nullable();
            $table->string('ideaHubStatus')->nullable();
            $table->json('ideaHubEquipment')->nullable();
            $table->boolean('hasLab')->default(false);
            $table->boolean('labNeeded')->default(false);
            $table->text('labRepairNotes')->nullable();
            $table->decimal('repairCost', 15, 2)->nullable();
            $table->string('internetCoverage')->nullable();
            $table->json('connections')->nullable();
            $table->string('networkIssues')->nullable();
            $table->json('challenges')->nullable();
            $table->string('priorityNeed')->nullable();
            $table->text('recommendations')->nullable();
            $table->string('reporterName')->nullable();
            $table->string('reporterDesignation')->nullable();
            $table->string('reporterPhone')->nullable();
            $table->date('surveyDate')->nullable();
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('studentcount', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('schoolId');
            $table->string('grade');
            $table->string('academicYear');
            $table->integer('maleCount')->default(0);
            $table->integer('femaleCount')->default(0);
            $table->integer('classCount')->default(0);
            $table->string('classes')->nullable();
            $table->text('classDetails')->nullable();
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('subject_statistic', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('schoolId')->nullable();
            $table->string('schoolCensusNo')->nullable();
            $table->string('schoolName')->nullable();
            $table->string('level');
            $table->string('subject');
            $table->string('grade');
            $table->string('academicYear')->default('2025');
            $table->integer('maleCount')->default(0);
            $table->integer('femaleCount')->default(0);
            $table->integer('totalCount')->default(0);
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('auditlog', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('userId');
            $table->string('userEmail');
            $table->string('action');
            $table->string('resourceType');
            $table->string('resourceId');
            $table->text('details')->nullable();
            $table->timestamp('createdAt')->nullable();
        });

        $this->schoolA = School::create([
            'id' => 'sch-readiness-a',
            'name' => 'Hathota Amuna Maha Vidyalaya',
            'censusNo' => '04143',
            'schoolType' => '1C',
            'gradeStart' => 1,
            'gradeEnd' => 13,
            'eduDivision' => 'Laggala',
        ]);

        // School B has no censusNo, no teachers, no buildings, no sanitation, no digital record
        $this->schoolB = School::create([
            'id' => 'sch-readiness-b',
            'name' => 'Fresh Primary School',
            'censusNo' => null,
            'schoolType' => 'Type III',
            'gradeStart' => 1,
            'gradeEnd' => 5,
            'eduDivision' => 'Wilgamuwa',
        ]);

        $this->schoolAdminA = User::create([
            'id' => 'u-readiness-a',
            'name' => 'Principal A',
            'email' => 'principal.a@zeowilgamuwa.lk',
            'password' => Hash::make('SchoolPass@123'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'schoolId' => $this->schoolA->id,
        ]);

        $this->schoolAdminB = User::create([
            'id' => 'u-readiness-b',
            'name' => 'Principal B',
            'email' => 'principal.b@zeowilgamuwa.lk',
            'password' => Hash::make('SchoolPass@456'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'schoolId' => $this->schoolB->id,
        ]);
    }

    public function test_school_admin_full_end_to_end_workflow_with_existing_and_empty_school(): void
    {
        // 1. Real login flow
        $loginRes = $this->post(route('login.submit'), [
            'identifier' => 'principal.a@zeowilgamuwa.lk',
            'password' => 'SchoolPass@123',
        ]);
        $loginRes->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->schoolAdminA);

        // 2. Dashboard, Edit Profile, Students, Teachers, Buildings, Digital pages all render 200 OK
        foreach ([
            route('dashboard'),
            route('school.profile.edit'),
            route('school.students'),
            route('school.teachers'),
            route('school.teachers.create'),
            route('school.buildings'),
            route('school.digital'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        // 3. School Profile update
        $this->put(route('school.profile.update'), [
            'name' => 'Hathota Amuna MV',
            'censusNo' => '04143',
            'schoolType' => 'Type II',
            'gradeStart' => 6,
            'gradeEnd' => 11,
            'eduDivision' => 'Laggala',
            'dsDivision' => 'Laggala-Pallegama',
            'gnDivision' => 'Haththotaamuna',
            'landArea' => '3 Acres',
            'difficultyCategory' => 'Difficult',
        ])->assertRedirect(route('dashboard'));

        // 4. Student counts + O/L subject save
        $this->putJson(route('school.students.update'), [
            'counts' => [
                [
                    'grade' => 'Grade 6',
                    'maleCount' => 15,
                    'femaleCount' => 17,
                    'classCount' => 1,
                    'classes' => 'A',
                    'classDetails' => [['name' => 'A', 'maleCount' => 15, 'femaleCount' => 17]],
                ],
            ],
        ])->assertOk();

        $this->postJson(route('school.subject-statistics.save'), [
            'level' => 'OL',
            'subject' => 'තොරතුරු තාක්ෂණය',
            'academicYear' => '2025',
            'grade_first_male' => 10,
            'grade_first_female' => 12,
            'grade_second_male' => 8,
            'grade_second_female' => 9,
        ])->assertOk();

        // 5. Add, View, Edit, Export, Delete Teacher
        $this->post(route('school.teachers.store'), [
            'nic' => '199112345678',
            'full_name' => 'S.M. Kumara',
            'date_of_birth' => '1991-05-14',
            'gender' => '1 - Male',
            'mobile' => '0771112223',
        ])->assertRedirect(route('school.teachers'));

        $teacher = Teacher::where('nic', '199112345678')->firstOrFail();
        $this->get(route('school.teachers.show', $teacher->id))->assertOk();
        $this->get(route('school.teachers.edit', $teacher->id))->assertOk();
        $this->put(route('school.teachers.update', $teacher->id), [
            'nic' => '199112345678',
            'full_name' => 'S.M. Kumara Updated',
        ])->assertRedirect(route('school.teachers'));
        $this->get(route('school.teachers.export'))->assertOk();
        $this->delete(route('school.teachers.destroy', $teacher->id))->assertRedirect(route('school.teachers'));

        // 6. Add, Update, Export, Delete Building + Update Sanitation
        $this->post(route('school.buildings.store'), [
            'buildingName' => 'Science Block',
            'buildingType' => 'Learning / ඉගෙනුම්',
            'lengthFeet' => 60,
            'widthFeet' => 20,
            'floors' => 1,
        ])->assertRedirect();

        $building = Building::where('schoolId', $this->schoolA->id)->firstOrFail();
        $this->put(route('school.buildings.update', $building->id), [
            'buildingName' => 'Science Block Updated',
            'floors' => 2,
        ])->assertRedirect();
        $this->put(route('school.sanitation.update'), [
            'boysToilets' => 4,
            'girlsToilets' => 5,
            'teacherToilets' => 2,
        ])->assertRedirect();
        $this->get(route('school.buildings.export'))->assertOk();
        $this->delete(route('school.buildings.destroy', $building->id))->assertRedirect();

        // 7. Brand-new school with null censusNo & zero records renders every school page cleanly
        $this->actingAs($this->schoolAdminB);
        foreach ([
            route('dashboard'),
            route('school.profile.edit'),
            route('school.students'),
            route('school.teachers'),
            route('school.teachers.create'),
            route('school.buildings'),
            route('school.digital'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_school_admin_cannot_access_zonal_routes_or_other_schools_records(): void
    {
        $teacherB = Teacher::create([
            'id' => 't-other-school',
            'schoolId' => $this->schoolB->id,
            'nic' => '198855556666',
            'fullName' => 'Other School Teacher',
        ]);

        $buildingB = Building::create([
            'schoolId' => $this->schoolB->id,
            'buildingName' => 'Other School Hall',
            'floors' => 1,
        ]);

        $this->actingAs($this->schoolAdminA);

        // Cannot access Zonal Admin routes
        $this->get(route('zonal.schools'))->assertRedirect(route('dashboard'));
        $this->get(route('zonal.users'))->assertRedirect(route('dashboard'));

        // Cannot view/edit/delete School B's teacher or building
        $this->get(route('school.teachers.show', $teacherB->id))->assertNotFound();
        $this->get(route('school.teachers.edit', $teacherB->id))->assertNotFound();
        $this->delete(route('school.teachers.destroy', $teacherB->id))->assertNotFound();
        $this->put(route('school.buildings.update', $buildingB->id), ['buildingName' => 'Hacked'])->assertNotFound();
        $this->delete(route('school.buildings.destroy', $buildingB->id))->assertNotFound();
    }
}
