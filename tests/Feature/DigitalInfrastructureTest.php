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
        (require database_path('migrations/2026_12_02_000001_extend_digital_infrastructure_details.php'))->up();
        (require database_path('migrations/2026_12_02_000002_add_idea_hub_equipment.php'))->up();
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
            'maintenanceWorkshopsBefore' => 3, 'teachingClassrooms' => 12, 'learningClassrooms' => 8,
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

    public function test_simplified_form_saves_without_report_details_and_preserves_historical_student_counts(): void
    {
        $this->signIn(User::ROLE_SCHOOL_ADMIN, 'a');
        $form = $this->get(route('school.digital'))->assertOk();
        foreach (['surveyDate', 'reporterName', 'secondaryStudents', 'grade6Students'] as $field) {
            $form->assertDontSee('name="'.$field.'"', false);
        }
        $form->assertDontSee('Grades 1')->assertDontSee('Not yet reported')->assertDontSee('Report details');
        $data = $this->payload();
        unset($data['surveyDate'], $data['reporterName'], $data['secondaryStudents'], $data['grade6Students']);
        $this->put(route('school.digital.update'), $data)->assertSessionHasNoErrors();
        $report = Digital::firstOrFail();
        $this->assertSame(now()->format('Y-m-d'), $report->surveyDate->format('Y-m-d'));
        $this->assertSame('Test Admin', $report->reporterName);
        $this->assertNull($report->secondaryStudents);
        $report->update(['secondaryStudents' => 200, 'grade6Students' => 40]);
        $data['version'] = 1;
        $data['reporterName'] = 'Forged reporter';
        $data['secondaryStudents'] = 999;
        $data['surveyDate'] = '2099-01-01';
        $this->put(route('school.digital.update'), $data)->assertSessionHasNoErrors();
        $this->assertSame('Test Admin', $report->fresh()->reporterName);
        $this->assertEquals(200, $report->fresh()->secondaryStudents);
        $this->assertEquals(40, $report->fresh()->grade6Students);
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
            'negative scanner count' => ['inventory.scanners.working', -1],
            'OPS repairs exceed faulty' => ['inventory.smartboardsWithOps.repair', 1],
            'negative previous maintenance' => ['maintenanceWorkshopsBefore', -1],
            'missing teaching classrooms' => ['teachingClassrooms', ''],
            'fractional learning classrooms' => ['learningClassrooms', 1.5],
            'other equipment repair exceeds faulty' => ['inventory.otherEquipment.repair', 1],
            'fractional count' => ['inventory.tablets.working', 1.5],
            'repair exceeds faulty' => ['inventory.laptops.repair', 1],
            'future maintenance' => ['lastMaintenanceDate', '2099-01-01'],
            'invalid status' => ['deviceSufficiency', 'perhaps'],
            'missing answer' => ['labNeeded', ''],
            'negative cost' => ['repairCost', -10],
            'active connection missing' => ['internetStatus', 'active'],
            'unknown inventory type' => ['inventory.injected.working', 2],
            'invalid maintenance date format' => ['lastMaintenanceDate', 'not-a-date'],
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

    public function test_reference_details_round_trip_and_export_availability_and_totals(): void
    {
        $data = $this->payload();
        $data['inventory']['otherEquipment'] = ['working' => 2, 'faulty' => 4, 'repair' => 3, 'needed' => 1];
        $data['inventory']['smartboards'] = ['working' => 1, 'faulty' => 2, 'repair' => 1, 'needed' => 0];
        $data['workingSmartClassrooms'] = 2;
        $data['faultySmartClassrooms'] = 1;
        $data['lanStatus'] = 'faulty';
        $data['wifiStatus'] = 'working';
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasNoErrors();
        $r = Digital::firstOrFail();
        $this->assertSame(3, $r->deviceCount()); // Other equipment is supporting stock.
        foreach (['maintenanceWorkshopsBefore', 'teachingClassrooms', 'learningClassrooms'] as $field) {
            $this->assertEquals($data[$field], $r->$field);
        }
        $form = $this->get(route('zonal.digital.edit', 'a'))->assertOk();
        foreach (['maintenanceWorkshopsBefore', 'teachingClassrooms', 'learningClassrooms', 'inventory[otherEquipment][faulty]'] as $field) {
            $form->assertSee('name="'.$field.'"', false);
        }
        $form->assertSee('Yes / 3');
        $csv = $this->get(route('zonal.digital.export', ['search' => 'School A']))->streamedContent();
        $rows = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
        $row = array_combine($rows[0], $rows[1]);
        foreach (['Maintenance workshops before this survey year' => '3', 'Teaching classrooms' => '12', 'Learning classrooms' => '8',
            'Other equipment (not listed above) - Not working' => '4', 'Has computer lab' => 'No',
            'Smart classrooms available' => 'Yes', 'Total smart classrooms' => '3', 'Smartboard available' => 'Yes',
            'Total smartboards' => '3', 'Internet facility' => 'No', 'Internal network available' => 'Yes',
            'Internal network working' => 'No', 'Wi-Fi available' => 'Yes', 'Wi-Fi working' => 'Yes'] as $column => $value) {
            $this->assertSame($value, $row[$column], $column);
        }
    }

    public function test_individual_items_and_both_smartboard_types_save_filter_and_export(): void
    {
        $data = $this->payload();
        $data['inventory']['smartboardsWithoutOps']['working'] = 2;
        $data['inventory']['smartboardsWithOps'] = ['working' => 1, 'faulty' => 1, 'repair' => 1, 'needed' => 0];
        $data['inventory']['printersOnly']['working'] = 3;
        $data['inventory']['scanners']['working'] = 5;
        $data['inventory']['monitors']['working'] = 6;
        $data['inventory']['desktops']['working'] = 4;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasNoErrors();
        $r = Digital::firstOrFail();
        $this->assertSame($data['inventory'], $r->inventory);
        $this->assertSame(4, $r->smartboardCount());
        $this->assertSame(3, $r->smartboardCount('working'));
        $this->assertSame(8, $r->deviceCount());
        foreach (['multiple_smartboards', 'faulty_smartboards'] as $filter) {
            $response = $this->get(route('zonal.digital.index', ['need' => $filter]))->assertOk();
            $this->assertSame(['a'], $response->viewData('schools')->pluck('id')->all());
        }
        $this->assertFalse(Digital::matchesFilter($r, 'no_smartboards'));
        $form = $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertDontSee('Supporting equipment');
        foreach (['Desktop system units', 'Desktop monitors', 'Printers', 'Scanners', 'Smartboards — Android / other OS, without OPS', 'Smartboards — with OPS computer'] as $label) {
            $form->assertSee($label);
        }
        $form->assertSee('Yes / 4');
        $csv = $this->get(route('zonal.digital.export', ['search' => 'School A']))->streamedContent();
        $rows = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
        $row = array_combine($rows[0], $rows[1]);
        foreach (['Printers - Working' => '3', 'Scanners - Working' => '5', 'Total smartboards' => '4',
            'Smartboards — Android / other OS, without OPS - Working' => '2', 'Smartboards — with OPS computer - Not working' => '1'] as $column => $value) {
            $this->assertSame($value, $row[$column], $column);
        }
    }

    public function test_idea_hub_delivery_receiving_equipment_round_trips_and_exports_without_double_counting(): void
    {
        $data = $this->payload();
        $data['ideaHubStatus'] = 'yes';
        $data['ideaHubEquipment'] = [
            'delivery' => ['boards' => 1, 'cameras' => 2, 'accessPoints' => 1, 'switches' => 1, 'shareKeys' => 3],
            'receiving' => ['boards' => 2, 'cameras' => 2, 'accessPoints' => 2],
        ];
        foreach ($data['ideaHubEquipment'] as $room => $items) {
            foreach ($items as $item => $count) {
                $data['ideaHubEquipment'][$room][$item] = ['working' => $count, 'faulty' => 0, 'repair' => 0, 'needed' => 0];
            }
        }
        $data['ideaHubEquipment']['delivery']['cameras'] = ['working' => 1, 'faulty' => 1, 'repair' => 1, 'needed' => 2];
        $data['ideaHubEquipment']['delivery']['boards'] = ['working' => 1, 'faulty' => 1, 'repair' => 1, 'needed' => 2];
        $data['inventory']['smartboardsWithOps']['working'] = 3;
        $data['inventory']['smartboardsWithOps']['faulty'] = 1;
        $data['inventory']['smartboardsWithOps']['repair'] = 1;
        $data['inventory']['smartboardsWithOps']['needed'] = 2;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasNoErrors();
        $r = Digital::firstOrFail();
        $this->assertSame($data['ideaHubEquipment'], $r->ideaHubEquipment);
        $this->assertSame(4, $r->ideaHubBoardCount());
        $this->assertSame(4, $r->deviceCount());
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertSee('Delivery classroom')->assertSee('Receiving classroom')
            ->assertSee('name="ideaHubEquipment[delivery][shareKeys][needed]"', false)->assertSee('name="ideaHubEquipment[receiving][boards][faulty]"', false);
        $this->get(route('zonal.digital.index'))->assertOk()->assertSee('Delivery: 2')->assertSee('Receiving: 2');
        $csv = $this->get(route('zonal.digital.export', ['search' => 'School A']))->streamedContent();
        $rows = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
        $row = array_combine($rows[0], $rows[1]);
        $this->assertSame('4', $row['Total Idea Hub boards']);
        foreach (Digital::IDEA_HUB_ROOMS as $room => $roomLabel) {
            foreach (Digital::ideaHubItems($room) as $item => $label) {
                $counts = $data['ideaHubEquipment'][$room][$item];
                $this->assertSame((string) ($counts['working'] + $counts['faulty']), $row["$roomLabel - $label"]);
                foreach (Digital::CONDITIONS as $condition => $title) {
                    $this->assertSame((string) $counts[$condition], $row["$roomLabel - $label - $title"]);
                }
            }
        }
        $data['version'] = 1;
        $data['ideaHubEquipment']['delivery']['cameras']['working'] = 4;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasNoErrors();
        $this->assertSame(4, $r->fresh()->ideaHubEquipment['delivery']['cameras']['working']);
        $data['version'] = 2;
        $data['ideaHubStatus'] = 'no';
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->ideaHubEquipment);
        $this->assertSame(0, $r->fresh()->ideaHubBoardCount());
    }

    public function test_idea_hub_details_validate_counts_and_preserve_unassessed_history(): void
    {
        $legacy = $this->report('a', ['ideaHubStatus' => 'yes']);
        $this->assertNull($legacy->ideaHubBoardCount());
        $this->get(route('zonal.digital.index'))->assertOk()->assertSee('Not counted');
        $data = $this->payload();
        $data['version'] = 1;
        $data['ideaHubStatus'] = 'yes';
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors('ideaHubEquipment');
        $this->flushSession();
        $data['ideaHubEquipment'] = [
            'delivery' => ['boards' => 0, 'cameras' => 0, 'accessPoints' => 0, 'switches' => 0, 'shareKeys' => 0],
            'receiving' => ['boards' => 0, 'cameras' => 0, 'accessPoints' => 0],
        ];
        foreach ($data['ideaHubEquipment'] as $room => $items) {
            foreach ($items as $item => $count) $data['ideaHubEquipment'][$room][$item] = array_fill_keys(array_keys(Digital::CONDITIONS), 0);
        }
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors('ideaHubEquipment');
        $this->flushSession();
        $data['ideaHubEquipment']['delivery']['boards']['working'] = 2; // No smartboards in main inventory.
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors('ideaHubEquipment');
        $this->flushSession();
        $data['inventory']['smartboardsWithoutOps']['working'] = 2;
        $data['ideaHubEquipment']['receiving']['cameras']['working'] = -1;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors('ideaHubEquipment.receiving.cameras.working');
        $this->flushSession();
        $data['ideaHubEquipment']['receiving']['cameras']['working'] = 1.5;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors('ideaHubEquipment.receiving.cameras.working');
        $this->flushSession();
        $data['ideaHubEquipment']['receiving']['cameras']['working'] = 1;
        $data['ideaHubEquipment']['receiving']['cameras']['repair'] = 1;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors('ideaHubEquipment.receiving.cameras.repair');
        $this->flushSession();
        $data['ideaHubEquipment']['receiving']['cameras']['repair'] = 0;
        $data['ideaHubEquipment']['receiving']['cameras']['needed'] = 2;
        $data['deviceSufficiency'] = 'sufficient';
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors('deviceSufficiency');
        $this->flushSession();
        $data['deviceSufficiency'] = 'insufficient';
        $data['ideaHubEquipment']['delivery']['boards']['faulty'] = 1;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasErrors('ideaHubEquipment');
        $this->assertNull($legacy->fresh()->ideaHubEquipment);
    }

    public function test_legacy_idea_hub_totals_remain_available_without_guessing_condition_counts(): void
    {
        $equipment = ['delivery' => ['boards' => 1, 'cameras' => 2, 'accessPoints' => 1, 'switches' => 1, 'shareKeys' => 1],
            'receiving' => ['boards' => 2, 'cameras' => 2, 'accessPoints' => 2]];
        $report = $this->report('a', ['ideaHubStatus' => 'yes', 'ideaHubEquipment' => $equipment]);
        $this->assertSame(3, $report->ideaHubBoardCount());
        $this->assertNull($report->ideaHubItemCount('delivery', 'boards', 'working'));
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertSee('Previously recorded total: 1');
        $this->get(route('zonal.digital.index'))->assertOk()->assertSee('Delivery: 1')->assertSee('Receiving: 2');
        $csv = $this->get(route('zonal.digital.export', ['search' => 'School A']))->streamedContent();
        $rows = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
        $row = array_combine($rows[0], $rows[1]);
        $this->assertSame('3', $row['Total Idea Hub boards']);
        $this->assertSame('1', $row['Delivery classroom - Idea Hub smartboards']);
        foreach (Digital::CONDITIONS as $title) {
            $this->assertSame('', $row["Delivery classroom - Idea Hub smartboards - $title"]);
        }
        $this->assertSame($equipment, $report->fresh()->ideaHubEquipment);
    }

    public function test_older_combined_counts_are_preserved_until_school_staff_classify_them(): void
    {
        $inventory = Digital::emptyInventory();
        unset($inventory['printersOnly'], $inventory['scanners'], $inventory['smartboardsWithoutOps'], $inventory['smartboardsWithOps']);
        $inventory['printers']['working'] = 3;
        $inventory['smartboards']['working'] = 2;
        $r = $this->report('a', ['inventory' => $inventory]);
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertSee('Previously combined printer / scanner count')
            ->assertSee('Previously recorded smartboards')->assertSee('Yes / 2');
        $this->assertSame(2, $r->smartboardCount());
        $data = $this->payload();
        $data['version'] = 1;
        $data['inventory'] = array_replace_recursive(Digital::emptyInventory(), $inventory);
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasNoErrors();
        $this->assertSame(3, $r->fresh()->countFor('printers', 'working'));
        $this->assertSame(2, $r->fresh()->smartboardCount());
        $data['version'] = 2;
        $data['inventory']['printers']['working'] = 0;
        $data['inventory']['printersOnly']['working'] = 1;
        $data['inventory']['scanners']['working'] = 2;
        $data['inventory']['smartboards']['working'] = 0;
        $data['inventory']['smartboardsWithOps']['working'] = 2;
        $this->put(route('zonal.digital.update', 'a'), $data)->assertSessionHasNoErrors();
        $this->assertSame(2, $r->fresh()->smartboardCount());
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertDontSee('Previously combined printer / scanner count')
            ->assertDontSee('Previously recorded smartboards');
    }

    public function test_existing_reports_keep_uncollected_extension_answers_blank(): void
    {
        $migration = require database_path('migrations/2026_12_02_000001_extend_digital_infrastructure_details.php');
        $migration->down();
        $data = $this->payload();
        unset($data['maintenanceWorkshopsBefore'], $data['teachingClassrooms'], $data['learningClassrooms'], $data['inventory']['otherEquipment']);
        $legacy = Digital::create(array_merge($data, ['schoolId' => 'a', 'version' => 1]));
        $migration->up();
        $this->assertSame($data['inventory'], $legacy->fresh()->inventory);
        $this->assertNull($legacy->fresh()->maintenanceWorkshopsBefore);
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertSee('inventory[otherEquipment][faulty]', false);
        $csv = $this->get(route('zonal.digital.export', ['search' => 'School A']))->streamedContent();
        $rows = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
        $row = array_combine($rows[0], $rows[1]);
        foreach (['Maintenance workshops before this survey year', 'Teaching classrooms', 'Learning classrooms', 'Other equipment (not listed above) - Not working'] as $column) {
            $this->assertSame('', $row[$column], $column);
        }
    }

    public function test_new_records_have_no_zeros_claimed_before_a_report_is_collected(): void
    {
        $response = $this->get(route('zonal.digital.index'))->assertOk();
        $this->assertSame(2, $response->viewData('counts')['unreported']);
        $this->assertSame(0, $response->viewData('counts')['no_devices']);
        $this->get(route('zonal.digital.edit', 'a'))->assertOk()->assertDontSee('Not yet reported')->assertDontSee('Report details')->assertSee('Save infrastructure report');
        $this->get(route('zonal.digital.index', ['need' => 'invented']))->assertRedirect()->assertSessionHasErrors('need');
    }

    public function test_planning_overview_uses_collected_items_costs_and_all_selected_filters(): void
    {
        $inventory = Digital::emptyInventory();
        $inventory['desktops'] = ['working' => 4, 'faulty' => 2, 'repair' => 1, 'needed' => 3];
        $inventory['smartboardsWithOps']['working'] = 1;
        $hub = [];
        foreach (Digital::IDEA_HUB_ROOMS as $room => $roomLabel) {
            foreach (Digital::ideaHubItems($room) as $item => $label) $hub[$room][$item] = array_fill_keys(array_keys(Digital::CONDITIONS), 0);
        }
        $hub['delivery']['boards']['working'] = 1;
        $hub['delivery']['cameras'] = ['working' => 1, 'faulty' => 1, 'repair' => 1, 'needed' => 2];
        $this->report('a', ['inventory' => $inventory, 'ideaHubStatus' => 'yes', 'ideaHubEquipment' => $hub,
            'internetStatus' => 'intermittent', 'connections' => [['type' => 'fibre', 'provider' => 'SLT', 'monthlyFee' => 1500]]]);
        $older = Digital::emptyInventory();
        unset($older['scanners']);
        $this->report('b', ['inventory' => $older, 'labNeeded' => false]);
        $this->school('c', 'School C');
        $response = $this->get(route('zonal.digital.index'))->assertOk()->assertDontSee('Export grade summary')
            ->assertDontSee('Planning summary by grade range')->assertSee('Equipment & investment priorities', false)->assertSee('Idea Hub classroom needs');
        $p = $response->viewData('planning');
        $this->assertSame(3, $p['schools']);
        $this->assertSame(2, $p['reported']);
        $this->assertSame(5, $p['workingDevices']);
        $this->assertSame(1, $p['repairUnits']);
        $this->assertSame(3, $p['neededUnits']);
        $this->assertEquals(50000.50, $p['repairBudget']);
        $this->assertEquals(1500, $p['monthlyFees']);
        $this->assertSame(1, $p['hubBoards']);
        $this->assertSame(1, $p['inventory']->firstWhere('type', 'scanners')['assessed']);
        $camera = collect($p['hub'])->first(fn ($row) => $row['room'] === 'Delivery classroom' && $row['label'] === 'Cameras');
        $this->assertSame(1, $camera['repair']);
        $this->assertSame(2, $camera['needed']);
        foreach (['equipment_repair', 'equipment_needed', 'equipment_faulty', 'idea_hub', 'idea_hub_needs'] as $filter) {
            $selected = $this->get(route('zonal.digital.index', ['need' => $filter]))->assertOk();
            $this->assertSame(['a'], $selected->viewData('schools')->pluck('id')->all(), $filter);
            $this->assertSame(1, $selected->viewData('planning')['schools']);
        }
        $focused = $this->get(route('zonal.digital.index', ['equipment' => 'desktops', 'need' => 'equipment_needed']))->assertOk();
        $this->assertSame(['desktops'], $focused->viewData('planning')['inventory']->pluck('type')->all());
        $csv = $this->get(route('zonal.digital.export', ['equipment' => 'desktops', 'need' => 'equipment_needed']))->assertOk()->streamedContent();
        $this->assertStringContainsString('School A', $csv);
        $this->assertStringNotContainsString('School B', $csv);
        $none = $this->get(route('zonal.digital.index', ['division' => 'Laggala', 'need' => 'equipment_needed']))->assertOk()->viewData('planning');
        $this->assertSame(0, $none['reported']);
        $this->assertNull($none['inventory']->first()['needed']);
    }

    public function test_planning_totals_cover_all_result_pages(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $id = 'requested-'.$i;
            $this->school($id, 'Requested School '.$i);
            $inventory = Digital::emptyInventory();
            $inventory['scanners']['needed'] = 1;
            $this->report($id, ['inventory' => $inventory]);
        }
        $response = $this->get(route('zonal.digital.index', ['equipment' => 'scanners', 'need' => 'equipment_needed']))->assertOk();
        $this->assertCount(20, $response->viewData('schools'));
        $this->assertSame(21, $response->viewData('planning')['schools']);
        $this->assertSame(21, $response->viewData('planning')['neededUnits']);
    }

    public function test_equipment_request_drilldown_keeps_the_current_infrastructure_filter(): void
    {
        $inventory = Digital::emptyInventory();
        $inventory['scanners'] = ['working' => 0, 'faulty' => 1, 'repair' => 1, 'needed' => 2];
        $this->report('a', ['inventory' => $inventory]);
        $inventory['scanners'] = ['working' => 0, 'faulty' => 0, 'repair' => 0, 'needed' => 5];
        $this->report('b', ['inventory' => $inventory]);
        $filters = ['need' => 'equipment_repair', 'equipment' => 'scanners', 'requested_only' => 1];
        $response = $this->get(route('zonal.digital.index', $filters))->assertOk();
        $this->assertSame(['a'], $response->viewData('schools')->pluck('id')->all());
        $this->assertSame(2, $response->viewData('planning')['neededUnits']);
        $this->assertSame(1, $response->viewData('planning')['inventory']->first()['schoolsNeeded']);
        $csv = $this->get(route('zonal.digital.export', $filters))->assertOk()->streamedContent();
        $this->assertStringContainsString('School A', $csv);
        $this->assertStringNotContainsString('School B', $csv);
    }
}
