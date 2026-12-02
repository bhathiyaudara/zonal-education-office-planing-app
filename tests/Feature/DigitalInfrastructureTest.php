<?php

namespace Tests\Feature;

use App\Models\DigitalInfrastructure as Digital;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DigitalInfrastructureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('school', function (Blueprint $table) {
            $table->string('id')->primary();
            foreach (['name', 'nameSinhala', 'censusNo', 'eduDivision', 'eduZone', 'schoolType', 'category'] as $field) {
                $table->string($field)->nullable();
            }
            $table->integer('gradeStart')->nullable();
            $table->integer('gradeEnd')->nullable();
            $table->boolean('isActive')->default(true);
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });
        Schema::create('auditlog', function (Blueprint $table) {
            $table->string('id')->primary();
            foreach (['userId', 'userEmail', 'action', 'resourceType', 'resourceId'] as $field) {
                $table->string($field);
            }
            $table->text('details');
            $table->timestamp('createdAt')->nullable();
        });
        (require database_path('migrations/2026_12_02_000000_create_school_digital_infrastructure_table.php'))->up();
        $this->school('a', 'School A');
        $this->school('b', 'School B', ['eduDivision' => 'Laggala']);
        $this->signIn();
    }

    private function school(string $id, string $name, array $extra = []): School
    {
        return School::create(array_merge([
            'id' => $id, 'name' => $name, 'nameSinhala' => 'පාසල', 'censusNo' => '000'.$id,
            'eduDivision' => 'Wilgamuwa', 'eduZone' => 'Wilgamuwa', 'schoolType' => '1C',
            'gradeStart' => 1, 'gradeEnd' => 13, 'isActive' => true,
        ], $extra));
    }

    private function signIn(string $role = User::ROLE_ZONAL_ADMIN, ?string $schoolId = null): void
    {
        $this->actingAs(new User(['id' => 'admin', 'name' => 'Test Admin', 'email' => 'admin@example.test', 'role' => $role, 'schoolId' => $schoolId, 'isActive' => true]));
    }

    private function payload(): array
    {
        return [
            'version' => 0, 'surveyDate' => now()->format('Y-m-d'), 'reporterName' => 'School ICT coordinator',
            'secondaryStudents' => 200, 'grade6Students' => 40,
            'inventory' => Digital::emptyInventory(), 'deviceSufficiency' => 'insufficient',
            'labStatus' => 'none', 'labNeeded' => '1', 'labSpace' => 'repairable', 'repairCost' => '50000.50',
            'workingSmartClassrooms' => 0, 'faultySmartClassrooms' => 1, 'ideaHubStatus' => 'no',
            'maintenanceWorkshopsThisYear' => 2, 'lastMaintenanceDate' => null,
            'internetStatus' => 'none', 'connections' => [], 'lanStatus' => 'none', 'wifiStatus' => 'none',
            'priorityNeeds' => 'New lab', 'notes' => 'Assessment complete',
        ];
    }

    private function report(string $schoolId, array $changes = []): Digital
    {
        return Digital::create(array_merge($this->payload(), ['schoolId' => $schoolId, 'version' => 1], $changes));
    }

    public function test_create_update_and_audit_preserve_all_inventory_and_connection_details(): void
    {
        $data = $this->payload();
        $data['inventory']['desktops'] = ['working' => 2, 'faulty' => 1, 'repair' => 1, 'needed' => 3];
        $data['inventory']['tablets']['working'] = 5;
        $data['inventory']['monitors']['working'] = 12;
        $data['internetStatus'] = 'intermittent';
        $data['connections'] = [
            ['type' => 'fibre', 'provider' => 'SLT', 'capacity' => 'Unlimited', 'monthlyFee' => '5000.00', 'speedMbps' => 100],
            ['type' => '4g', 'provider' => 'Dialog', 'capacity' => '50 GB', 'monthlyFee' => '1500.00', 'speedMbps' => 20],
        ];
        $this->put(route('zonal.digital.update', 'a'), $data)->assertRedirect(route('zonal.digital.edit', 'a'))->assertSessionHasNoErrors();
        $r = Digital::firstOrFail();
        $this->assertSame(7, $r->deviceCount('working'));
        $this->assertSame(8, $r->deviceCount());
        $this->assertSame($data['inventory'], $r->inventory);
        $this->assertCount(2, $r->connections);
        $this->assertTrue($r->hasFibre());
        $this->assertSame('50000.50', $r->repairCost);
        $this->assertDatabaseHas('auditlog', ['action' => 'CREATE_DIGITAL_INFRASTRUCTURE']);
        $data['version'] = 1;
        $data['inventory']['desktops']['working'] = 4;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('school_digital_infrastructure', 1);
        $this->assertSame(2, $r->fresh()->version);
        $this->assertDatabaseHas('auditlog', ['action' => 'UPDATE_DIGITAL_INFRASTRUCTURE']);
    }

    public function test_school_admin_can_only_save_own_school_even_with_forged_school_id(): void
    {
        $this->signIn(User::ROLE_SCHOOL_ADMIN, 'a');
        $this->get(route('school.digital'))->assertOk()->assertSee('School A');
        $data = $this->payload();
        $data['schoolId'] = 'b';
        $this->put(route('school.digital.update'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('school_digital_infrastructure', ['schoolId' => 'a']);
        $this->assertDatabaseMissing('school_digital_infrastructure', ['schoolId' => 'b']);
        $this->get(route('zonal.digital.index'))->assertRedirect(route('dashboard'));
        $this->put(route('zonal.digital.update', 'b'), $data)->assertRedirect(route('dashboard'));
        $this->get(route('zonal.digital.export'))->assertRedirect(route('dashboard'));
    }

    public function test_guests_teachers_and_unassigned_accounts_cannot_collect_reports(): void
    {
        $this->signIn(User::ROLE_TEACHER, 'a');
        $this->get(route('school.digital'))->assertRedirect(route('dashboard'));
        $this->get(route('zonal.digital.index'))->assertRedirect(route('dashboard'));
        $this->signIn(User::ROLE_SCHOOL_ADMIN);
        $this->get(route('school.digital'))->assertForbidden();
        auth()->logout();
        $this->get(route('zonal.digital.index'))->assertRedirect(route('login'));
    }

    public function test_stale_save_is_rejected_instead_of_overwriting_another_update(): void
    {
        $this->report('a');
        $this->from(route('zonal.digital.edit', 'a'))->put(route('zonal.digital.update', 'a'), $this->payload())
            ->assertSessionHasErrors('version')->assertSessionHasInput('reporterName');
        $this->assertSame(1, Digital::first()->version);
        $this->assertDatabaseCount('auditlog', 0);
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertSee('Reload saved report');
    }

    public static function invalidValues(): array
    {
        return [
            'negative count' => ['inventory.desktops.working', -1],
            'fractional count' => ['inventory.tablets.working', 1.5],
            'repair exceeds faulty' => ['inventory.laptops.repair', 1],
            'future survey' => ['surveyDate', '2099-01-01'],
            'invalid status' => ['deviceSufficiency', 'perhaps'],
            'missing answer' => ['labNeeded', ''],
            'grade six exceeds secondary' => ['grade6Students', 201],
            'negative cost' => ['repairCost', -10],
            'active connection missing' => ['internetStatus', 'active'],
            'unknown inventory type' => ['inventory.injected.working', 2],
            'invalid date format' => ['surveyDate', 'not-a-date'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_reports_are_rejected_and_input_is_preserved(string $field, mixed $value): void
    {
        $data = $this->payload();
        data_set($data, $field, $value);
        $this->from(route('zonal.digital.edit', 'a'))->put(route('zonal.digital.update', 'a'), $data)
            ->assertSessionHasErrors()->assertSessionHasInput('reporterName', $data['reporterName']);
        $this->assertDatabaseCount('school_digital_infrastructure', 0);
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertSee('Your entries are preserved.');
    }

    public function test_contradictory_equipment_and_connectivity_are_rejected(): void
    {
        $data = $this->payload();
        $data['deviceSufficiency'] = 'sufficient';
        $data['inventory']['ups']['needed'] = 2;
        $data['connections'] = [['type' => 'fibre', 'provider' => 'SLT']];
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors(['deviceSufficiency', 'connections']);
        $this->assertDatabaseCount('school_digital_infrastructure', 0);
    }

    public function test_dashboard_filters_distinguish_missing_zero_faulty_and_working_devices(): void
    {
        $this->report('a');
        $faulty = Digital::emptyInventory();
        $faulty['smartboards']['faulty'] = 1;
        $this->report('b', ['inventory' => $faulty]);
        $this->school('c', 'School C', ['gradeStart' => 6, 'gradeEnd' => 13]);
        $one = Digital::emptyInventory();
        $one['smartboards']['working'] = 1;
        $this->report('c', ['inventory' => $one, 'deviceSufficiency' => 'sufficient', 'labNeeded' => false, 'labStatus' => 'working', 'internetStatus' => 'active', 'connections' => [['type' => 'fibre', 'provider' => 'SLT']]]);
        $this->school('d', 'School D');
        $two = Digital::emptyInventory();
        $two['smartboards']['working'] = 2;
        $this->report('d', ['inventory' => $two, 'deviceSufficiency' => 'sufficient', 'labNeeded' => false]);
        $this->school('e', 'School E'); // Missing report must not count as zero.
        $this->school('f', 'School F', ['isActive' => false]);
        $expected = [
            'all' => ['a', 'b', 'c', 'd', 'e'], 'unreported' => ['e'],
            'no_smartboards' => ['a'], 'no_devices' => ['a'],
            'insufficient' => ['a', 'b'], 'needs_lab' => ['a', 'b'],
            'no_working_smartboards' => ['a', 'b'], 'no_working_devices' => ['a', 'b'],
            'faulty_smartboards' => ['b'], 'one_smartboard' => ['c'],
            'multiple_smartboards' => ['d'], 'fibre' => ['c'],
            'no_internet' => ['a', 'b', 'd'], 'no_lab' => ['a', 'b', 'd'],
        ];
        foreach ($expected as $filter => $ids) {
            $response = $this->get(route('zonal.digital.index', ['need' => $filter]))->assertOk();
            $this->assertSame($ids, $response->viewData('schools')->pluck('id')->all(), $filter);
            $this->assertSame(count($ids), $response->viewData('counts')[$filter], $filter);
        }
        $this->get(route('zonal.digital.index', ['division' => 'Laggala', 'need' => 'needs_lab']))->assertViewHas('schools', fn ($s) => $s->pluck('id')->all() === ['b']);
        $this->get(route('zonal.digital.index', ['gradeBand' => '6-13']))->assertViewHas('schools', fn ($s) => $s->pluck('id')->all() === ['c']);
        $this->get(route('zonal.digital.index', ['search' => 'School E']))->assertViewHas('schools', fn ($s) => $s->pluck('id')->all() === ['e']);
        $this->get(route('zonal.digital.index', ['include_inactive' => 1]))->assertViewHas('schools', fn ($s) => $s->total() === 6);
    }

    public function test_exports_apply_filters_preserve_missing_values_and_neutralize_formulas(): void
    {
        School::find('a')->update(['name' => '=DANGEROUS()']);
        $this->report('a', ['notes' => '@formula']);
        $response = $this->get(route('zonal.digital.export', ['need' => 'no_devices']))->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString("'=DANGEROUS()", $content);
        $this->assertStringContainsString("'@formula", $content);
        $this->assertStringNotContainsString('School B', $content);
        $all = $this->get(route('zonal.digital.export'))->streamedContent();
        $this->assertStringContainsString('Not yet reported', $all);
        $summary = $this->get(route('zonal.digital.export', ['format' => 'summary']))->assertOk()->streamedContent();
        $this->assertStringContainsString('1-13,2,1,1,1,1,1,1,1,0,0,0,0', $summary);
        $rows = array_map('str_getcsv', explode("\n", trim($all)));
        $this->assertCount(count($rows[0]), $rows[1]);
        $this->assertCount(count($rows[0]), $rows[2]);
    }

    public function test_new_records_have_no_zeros_claimed_before_a_report_is_collected(): void
    {
        $response = $this->get(route('zonal.digital.index'))->assertOk();
        $this->assertSame(2, $response->viewData('counts')['unreported']);
        $this->assertSame(0, $response->viewData('counts')['no_devices']);
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertSee('Not yet reported')->assertSee('Save infrastructure report');
        $this->get(route('zonal.digital.index', ['need' => 'invented']))->assertRedirect()->assertSessionHasErrors('need');
    }
}
