<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Services\StudentCensusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentCensusAndSubjectsTest extends TestCase
{
    protected User $zonalAdmin;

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
            $table->string('schoolType')->nullable();
            $table->string('eduZone')->nullable();
            $table->string('eduDivision')->nullable();
            $table->integer('gradeStart')->nullable();
            $table->integer('gradeEnd')->nullable();
            $table->boolean('isActive')->default(true);
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('buildings', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('schoolId');
            $table->string('buildingName');
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('school_sanitation', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('schoolId')->unique();
            $table->integer('boysToilets')->default(0);
            $table->integer('girlsToilets')->default(0);
            $table->integer('teacherToilets')->default(0);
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

        Schema::create('teacher', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('schoolId')->nullable();
            $table->string('fullName');
            $table->string('gender')->nullable();
            $table->string('nic')->nullable();
            $table->string('phone')->nullable();
            $table->string('appointmentType')->nullable();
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

        $this->zonalAdmin = User::create([
            'id' => 'u-admin-test',
            'name' => 'Zonal Admin',
            'email' => 'admin@wilgamuwa.lk',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_ZONAL_ADMIN,
        ]);
    }

    public function test_admin_dashboards_match_overview_and_ignore_inactive_or_duplicate_counts(): void
    {
        $year = now()->format('Y');
        $school = School::create(['id' => 'dashboard-active', 'name' => 'Active School', 'gradeStart' => 1, 'gradeEnd' => 5]);
        $inactive = School::create(['id' => 'dashboard-inactive', 'name' => 'Inactive School', 'isActive' => false]);
        foreach ([
            [$school->id, '1', $year, 100, '2026-01-01'],
            [$school->id, 'Grade 1', $year, 7, '2026-12-01'],
            [$school->id, 'Grade 13', $year, 999, '2026-12-01'],
            [$school->id, 'Special Education', $year, 3, '2026-12-01'],
            [$school->id, 'Grade 1', '2025', 20, '2025-01-01'],
            [$inactive->id, 'Grade 1', $year, 999, '2026-12-01'],
        ] as [$schoolId, $grade, $rowYear, $count, $updated]) {
            \App\Models\StudentCount::create(['schoolId' => $schoolId, 'grade' => $grade, 'academicYear' => $rowYear, 'maleCount' => $count, 'femaleCount' => 0, 'updatedAt' => $updated]);
        }
        foreach ([User::ROLE_ZONAL_ADMIN, User::ROLE_SUPER_ADMIN] as $role) {
            $this->zonalAdmin->role = $role;
            $this->actingAs($this->zonalAdmin);
            $overview = $this->get(route('zonal.schools.students'))->assertOk();
            $dashboard = $this->get(route('dashboard'))->assertOk();
            $this->assertEquals(10, $dashboard->viewData('totalStudents'));
            $this->assertEquals($overview->viewData('totalStudents'), $dashboard->viewData('totalStudents'));
            $this->assertSame(1, $dashboard->viewData('reportedSchools'));
            $this->assertSame(1, $dashboard->viewData('activeSchools'));
            $this->get(route('dashboard', ['academic_year' => '2025']))->assertOk()->assertViewHas('totalStudents', 20);
            $overview->assertSee('id="enrollment-totals"', false);
            for ($grade = 1; $grade <= 13; $grade++) {
                $overview->assertSee('data-grade="'.$grade.'"', false);
            }
        }
    }

    public function test_student_census_service_returns_accurate_kpis(): void
    {
        $kpis = StudentCensusService::getZonalKPIs();

        $this->assertGreaterThan(9000, $kpis['totalStudents']);
        $this->assertEquals(4153, $kpis['primaryStudents']);
        $this->assertEquals(4768, $kpis['secondaryStudents']);
        $this->assertEquals(759, $kpis['collegiateStudents']);
        $this->assertEquals(20, $kpis['specialEdStudents']);
        $this->assertEquals(557, $kpis['pirivenaTotal']);
        $this->assertEquals(45, $kpis['totalSchools']);
    }

    public function test_school_submitted_counts_drive_current_year_overview_cards_grades_and_csv(): void
    {
        $year = date('Y');
        $school = School::create(['id' => 'submitted', 'name' => 'Submitted School', 'censusNo' => '04119', 'eduDivision' => 'Wilgamuwa', 'gradeStart' => 1, 'gradeEnd' => 13]);
        $zero = School::create(['id' => 'zero', 'name' => 'Zero School', 'censusNo' => '04118', 'eduDivision' => 'Laggala', 'gradeStart' => 1, 'gradeEnd' => 5]);
        School::create(['id' => 'missing', 'name' => 'Missing School', 'censusNo' => '04143', 'eduDivision' => 'Laggala']);
        \App\Models\StudentCount::create(['schoolId' => $school->id, 'grade' => 'Grade 1', 'academicYear' => '2025', 'maleCount' => 900, 'femaleCount' => 800]);
        $this->actingAs(new User(['id' => 'school-admin', 'role' => User::ROLE_SCHOOL_ADMIN, 'schoolId' => $school->id]));
        $this->put(route('school.students.update'), ['counts' => [
            ['grade' => 'Grade 1', 'maleCount' => 3, 'femaleCount' => 4, 'classCount' => 1],
            ['grade' => 'Grade 6', 'maleCount' => 5, 'femaleCount' => 6, 'classCount' => 2],
            ['grade' => 'Grade 12', 'maleCount' => 2, 'femaleCount' => 1, 'classCount' => 1],
        ]])->assertSessionHasNoErrors();
        \App\Models\StudentCount::create(['schoolId' => $zero->id, 'grade' => 'Grade 1', 'academicYear' => $year, 'maleCount' => 0, 'femaleCount' => 0, 'classCount' => 0]);
        \App\Models\StudentCount::create(['schoolId' => $zero->id, 'grade' => 'Grade 13', 'academicYear' => $year, 'maleCount' => 999, 'femaleCount' => 999]);
        $response = $this->actingAs($this->zonalAdmin)->get(route('zonal.schools.students'))->assertOk();
        $this->assertSame($year, $response->viewData('academicYear'));
        $rows = $response->viewData('schoolsData')->keyBy('id');
        $this->assertSame(21, $rows['submitted']['totalStudents']);
        $this->assertSame(7, $rows['submitted']['primary_total']);
        $this->assertSame(11, $rows['submitted']['secondary_total']);
        $this->assertSame(3, $rows['submitted']['collegiate_total']);
        $this->assertSame(11, $rows['submitted']['grades']['Grade 6']['total']);
        $this->assertSame(0, $rows['zero']['totalStudents']);
        $this->assertTrue($rows['zero']['reported']);
        $this->assertFalse($rows['missing']['reported']);
        $this->assertSame(0, $rows['missing']['totalStudents']);
        $this->assertEquals(21, $response->viewData('kpis')['totalStudents']);
        $this->assertEquals(10, $response->viewData('kpis')['totalMale']);
        $this->assertEquals(11, $response->viewData('kpis')['totalFemale']);
        $this->assertEquals(4, $response->viewData('kpis')['totalClasses']);
        $this->assertEquals(0, $response->viewData('laggalaStudents'));
        $csv = $this->get(route('zonal.schools.students.export', ['ids' => $school->id]))->assertOk()->streamedContent();
        $csvRows = array_map('str_getcsv', explode("\n", trim(ltrim($csv, "\xEF\xBB\xBF"))));
        $export = array_combine($csvRows[0], $csvRows[1]);
        $this->assertSame($year, $export['Academic Year']);
        $this->assertSame('21', $export['Total Enrolled Students']);
        $this->assertSame('7', $export['Grade 1 Total']);
        $this->assertSame('11', $export['Grade 6 Total']);
    }

    public function test_enrollment_years_do_not_mix_and_duplicate_grade_labels_do_not_double_count(): void
    {
        $year = date('Y');
        $school = School::create(['id' => 'partial', 'name' => 'Partial School', 'censusNo' => '04119']);
        foreach ([['1', $year, 9, '2026-01-01'], ['Grade 1', $year, 0, '2026-12-01'], ['Grade 6', '2025', 100, '2025-01-01']] as [$grade, $rowYear, $count, $updated]) {
            \App\Models\StudentCount::create(['schoolId' => $school->id, 'grade' => $grade, 'academicYear' => $rowYear, 'maleCount' => $count, 'femaleCount' => 0, 'updatedAt' => $updated]);
        }
        $this->actingAs($this->zonalAdmin);
        $current = $this->get(route('zonal.schools.students'))->assertOk()->viewData('schoolsData')->first();
        $this->assertSame(0, $current['totalStudents']);
        $this->assertSame(0, $current['grades']['Grade 1']['total']);
        $this->assertArrayNotHasKey('Grade 6', $current['grades']);
        $historical = $this->get(route('zonal.schools.students', ['academic_year' => '2025']))->assertOk()->viewData('schoolsData')->first();
        $this->assertSame(100, $historical['totalStudents']);
        $this->assertSame('School submission', $historical['source']);
        $this->get(route('zonal.schools.students', ['academic_year' => 'not-a-year']))->assertRedirect()->assertSessionHasErrors('academic_year');
    }

    public function test_submitted_zeroes_override_historical_census_and_special_education_is_counted(): void
    {
        $school = School::create(['id' => 'historical-zero', 'name' => 'Historical Zero', 'censusNo' => '04143']);
        \App\Models\StudentCount::create(['schoolId' => $school->id, 'grade' => 'Grade 6', 'academicYear' => '2025', 'maleCount' => 0, 'femaleCount' => 0]);
        $this->actingAs($this->zonalAdmin);
        $historical = $this->get(route('zonal.schools.students', ['academic_year' => '2025']))->assertOk()->viewData('schoolsData')->first();
        $this->assertSame(0, $historical['totalStudents']);
        $this->assertSame('School submission', $historical['source']);
        foreach ([['Grade 1', 2, 3], ['Special Education', 1, 2]] as [$grade, $male, $female]) {
            \App\Models\StudentCount::create(['schoolId' => $school->id, 'grade' => $grade, 'academicYear' => date('Y'), 'maleCount' => $male, 'femaleCount' => $female, 'classCount' => 1]);
        }
        $response = $this->get(route('zonal.schools.students'))->assertOk();
        $this->assertSame(8, $response->viewData('schoolsData')->first()['totalStudents']);
        $this->assertEquals(3, $response->viewData('kpis')['specialEdStudents']);
        $this->assertEquals(2, $response->viewData('kpis')['totalClasses']);
    }

    public function test_ol_and_al_subjects_loaded_with_translations(): void
    {
        $ol = StudentCensusService::getOlSubjects();
        $this->assertNotEmpty($ol);
        $this->assertArrayHasKey('subject_en', $ol[0]);

        $al = StudentCensusService::getAlSubjects();
        $this->assertNotEmpty($al);
        $this->assertArrayHasKey('subject_en', $al[0]);

        $streams = StudentCensusService::getAlStreams();
        $this->assertNotEmpty($streams);
        $this->assertArrayHasKey('stream_en', $streams[0]);
    }

    public function test_student_overview_page_renders_cleanly_with_all_tabs(): void
    {
        $this->actingAs($this->zonalAdmin);

        School::create([
            'id' => 'sch-1',
            'name' => 'Naminioya Central College',
            'censusNo' => '04119',
            'eduDivision' => 'Wilgamuwa',
        ]);

        $response = $this->get(route('zonal.schools.students'));
        $response->assertOk();
        $response->assertSee('Student & Subject Analytics', false);
        $response->assertSee('School & Grade Enrollment', false);
        $response->assertSee('Pirivena Institutions');
        $response->assertSee('Naminioya Central College');
    }

    public function test_exports_for_all_datasets(): void
    {
        $this->actingAs($this->zonalAdmin);

        School::create([
            'id' => 'sch-export',
            'name' => 'Test School Export',
            'censusNo' => '04143',
            'eduDivision' => 'Laggala',
        ]);

        // Grades export
        $r1 = $this->get(route('zonal.schools.students.export', ['type' => 'grades']));
        $r1->assertOk();
        $content1 = $r1->streamedContent();
        $this->assertStringContainsString('School Name', $content1);

        // OL subjects export
        $r2 = $this->get(route('zonal.schools.students.export', ['type' => 'ol_subjects']));
        $r2->assertOk();
        $content2 = $r2->streamedContent();
        $this->assertStringContainsString('Subject (Sinhala)', $content2);
        $this->assertStringContainsString('Zonal Total Students', $content2);

        // AL subjects export
        $r3 = $this->get(route('zonal.schools.students.export', ['type' => 'al_subjects']));
        $r3->assertOk();
        $content3 = $r3->streamedContent();
        $this->assertStringContainsString('Subject (Sinhala)', $content3);

        // AL streams export
        $r4 = $this->get(route('zonal.schools.students.export', ['type' => 'al_streams']));
        $r4->assertOk();
        $content4 = $r4->streamedContent();
        $this->assertStringContainsString('Stream (Sinhala)', $content4);
    }

    public function test_migration_up_and_down_runs_cleanly(): void
    {
        $migration = require database_path('migrations/2026_10_30_000006_seed_students_census_and_subject_statistics.php');
        $migration->up();

        $this->assertTrue(Schema::hasTable('subject_statistic'));
        $this->assertTrue(Schema::hasTable('pirivena'));

        $migration->down();
        $this->assertFalse(Schema::hasTable('subject_statistic'));
        $this->assertFalse(Schema::hasTable('pirivena'));
    }

    public function test_individual_school_page_renders_with_subject_tabs(): void
    {
        $this->actingAs($this->zonalAdmin);

        $school = School::create([
            'id' => 'sch-hattota',
            'name' => 'CP/WIL/HATTOTA AMUNA MAHA VIDYALAYA',
            'censusNo' => '04143',
            'eduDivision' => 'Wilgamuwa',
        ]);

        $response = $this->get(route('zonal.schools.show', $school->id));
        $response->assertOk();
        $response->assertSee('Student & Subject Analytics', false);
        $response->assertSee('O/L Subjects (Grades 10 & 11)', false);
        $response->assertSee('A/L Subjects & Streams (Grades 12 & 13)', false);
        $response->assertSee('Geography');
        $response->assertSee('Commerce (වාණිජ)');
    }

    public function test_save_and_delete_subject_statistic(): void
    {
        $this->actingAs($this->zonalAdmin);

        $school = School::create([
            'id' => 'sch-stat-test',
            'name' => 'Test School Stat',
            'censusNo' => '04143',
            'eduDivision' => 'Wilgamuwa',
        ]);

        $postData = [
            'schoolCensusNo' => '04143',
            'level' => 'OL',
            'subject' => 'ICT',
            'academicYear' => '2025',
            'grade_first_male' => 15,
            'grade_first_female' => 20,
            'grade_second_male' => 12,
            'grade_second_female' => 18,
        ];

        $res = $this->postJson(route('zonal.schools.subject-statistics.save'), $postData);
        $res->assertOk();
        $res->assertJson(['success' => true]);

        $this->assertDatabaseHas('subject_statistic', [
            'schoolCensusNo' => '04143',
            'grade' => 'Grade 10',
            'maleCount' => 15,
            'femaleCount' => 20,
            'totalCount' => 35,
        ]);

        $this->assertDatabaseHas('subject_statistic', [
            'schoolCensusNo' => '04143',
            'grade' => 'Grade 11',
            'maleCount' => 12,
            'femaleCount' => 18,
            'totalCount' => 30,
        ]);
    }

    public function test_school_admin_sees_student_and_subject_analytics_on_dashboard_and_students_page(): void
    {
        $school = School::create([
            'id' => 'sch-hattota-admin',
            'name' => 'CP/WIL/HATTOTA AMUNA MAHA VIDYALAYA',
            'censusNo' => '04143',
            'eduDivision' => 'Laggala',
        ]);

        $schoolAdmin = User::create([
            'id' => 'u-school-admin-test',
            'name' => 'School Admin',
            'email' => 'principal.04143@wilgamuwa.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'schoolId' => $school->id,
        ]);

        $this->actingAs($schoolAdmin);

        foreach ([route('dashboard'), route('school.students')] as $url) {
            $response = $this->get($url);
        $response->assertOk();
        $response->assertSee('Student & Subject Analytics', false);
        $response->assertSee('Grade Breakdown (1–13)', false);
        $response->assertSee('O/L Subjects (Grades 10 & 11)', false);
        $response->assertSee('A/L Subjects & Streams (Grades 12 & 13)', false);
        $response->assertSee('Geography');
        $response->assertSee('Commerce (වාණිජ)');
        $response->assertSee('+ Add O/L Subject', false);
        $response->assertSee('+ Add Stream', false);
        $response->assertSee('+ Add A/L Subject', false);
        }
    }

    public function test_manage_students_and_enter_counts_match_configured_grade_range(): void
    {
        $school = School::create([
            'id' => 'sch-grade-range-test',
            'name' => 'Range Test Vidyalaya',
            'censusNo' => '04999',
            'eduDivision' => 'Wilgamuwa',
            'gradeStart' => 1,
            'gradeEnd' => 13,
        ]);

        // Pre-populate counts for Grade 1, Grade 6, Grade 11, and Grade 13
        foreach ([1, 6, 11, 13] as $g) {
            \App\Models\StudentCount::create([
                'schoolId' => $school->id,
                'grade' => "Grade {$g}",
                'academicYear' => date('Y'),
                'maleCount' => 10,
                'femaleCount' => 12,
                'classCount' => 1,
                'classes' => 'A',
            ]);
        }

        $schoolAdmin = User::create([
            'id' => 'u-range-admin',
            'name' => 'Range Admin',
            'email' => 'range@wilgamuwa.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'schoolId' => $school->id,
        ]);

        $this->actingAs($schoolAdmin);

        // Invalid range (gradeEnd < gradeStart) is rejected
        $invalidRes = $this->put(route('school.profile.update'), [
            'name' => 'Range Test Vidyalaya',
            'gradeStart' => 6,
            'gradeEnd' => 4,
        ]);
        $invalidRes->assertSessionHasErrors('gradeEnd');

        // Update range to Grade 6 - Grade 11 via Edit School Information form
        $validRes = $this->put(route('school.profile.update'), [
            'name' => 'Range Test Vidyalaya',
            'gradeStart' => 6,
            'gradeEnd' => 11,
        ]);
        $validRes->assertRedirect(route('dashboard'));

        foreach ([route('school.students'), route('dashboard')] as $url) {
            $res = $this->get($url);
            $res->assertOk();
            $res->assertSee('Grade Breakdown (6–11)', false);
            $res->assertSee('Grade 6 to Grade 11', false);
            $res->assertSee('grades: ["Grade 6","Grade 7","Grade 8","Grade 9","Grade 10","Grade 11"]', false);
            $res->assertDontSee('"Grade 1"', false);
            $res->assertDontSee('"Grade 5"', false);
            $res->assertDontSee('"Grade 12"', false);
            $res->assertDontSee('"Grade 13"', false);
        }

        // Verify Zonal Admin School Profile also respects the same grade range
        $this->actingAs($this->zonalAdmin);
        $zonalRes = $this->get(route('zonal.schools.show', $school->id));
        $zonalRes->assertOk();
        $zonalRes->assertSee('Grade Breakdown (6–11)', false);
        $zonalRes->assertSee('grades: ["Grade 6","Grade 7","Grade 8","Grade 9","Grade 10","Grade 11"]', false);
        $zonalRes->assertDontSee('"Grade 1"', false);
        $zonalRes->assertDontSee('"Grade 13"', false);
    }

    public function test_school_admin_can_save_and_delete_own_subject_statistic(): void
    {
        $school = School::create([
            'id' => 'sch-own-stat',
            'name' => 'Hathota Amuna MV',
            'censusNo' => '04143',
            'eduDivision' => 'Laggala',
        ]);

        $schoolAdmin = User::create([
            'id' => 'u-school-admin-stat',
            'name' => 'School Admin',
            'email' => 'admin.04143@wilgamuwa.com',
            'password' => bcrypt('secret'),
            'role' => User::ROLE_SCHOOL_ADMIN,
            'schoolId' => $school->id,
        ]);

        $this->actingAs($schoolAdmin);

        // Even if another censusNo is injected in payload, controller forces the authenticated user's school
        $res = $this->postJson(route('school.subject-statistics.save'), [
            'schoolCensusNo' => '99999',
            'level' => 'AL',
            'subject' => 'ආර්ථික විද්‍යාව',
            'academicYear' => '2025',
            'grade_first_male' => 10,
            'grade_first_female' => 14,
            'grade_second_male' => 8,
            'grade_second_female' => 11,
        ]);

        $res->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('subject_statistic', [
            'schoolId' => $school->id,
            'schoolCensusNo' => '04143',
            'level' => 'AL',
            'grade' => 'Grade 12',
            'subject' => 'ආර්ථික විද්‍යාව',
            'totalCount' => 24,
        ]);

        $delRes = $this->deleteJson(route('school.subject-statistics.delete'), [
            'level' => 'AL',
            'subject' => 'ආර්ථික විද්‍යාව',
            'academicYear' => '2025',
        ]);

        $delRes->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseMissing('subject_statistic', [
            'schoolId' => $school->id,
            'level' => 'AL',
            'subject' => 'ආර්ථික විද්‍යාව',
        ]);
    }
}
