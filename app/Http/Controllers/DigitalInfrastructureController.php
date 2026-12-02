<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveDigitalInfrastructureRequest;
use App\Models\AuditLog;
use App\Models\DigitalInfrastructure as Digital;
use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DigitalInfrastructureController extends Controller
{
    public const GRADE_BANDS = ['1-5', '1-9', '1-11', '1-13', '6-11', '6-13', 'other'];

    public function index(Request $request)
    {
        [$context, $filters] = $this->schools($request);
        $filtered = $context->filter(fn ($school) => Digital::matchesFilter($school->digitalInfrastructure, $filters['need'], $filters['equipment']))->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $schools = new LengthAwarePaginator($filtered->forPage($page, 20)->values(), $filtered->count(), 20, $page, [
            'path' => $request->url(), 'query' => $request->query(),
        ]);
        $counts = [];
        foreach (Digital::FILTERS as $key => $label) {
            $counts[$key] = $context->filter(fn ($school) => Digital::matchesFilter($school->digitalInfrastructure, $key, $filters['equipment']))->count();
        }
        $planning = $this->planning($filtered, $filters['equipment']);
        $divisions = School::whereNotNull('eduDivision')->distinct()->orderBy('eduDivision')->pluck('eduDivision');
        $schoolTypes = School::whereNotNull('schoolType')->distinct()->orderBy('schoolType')->pluck('schoolType');

        return view('dashboard.digital.index', compact('schools', 'filters', 'counts', 'planning', 'divisions', 'schoolTypes'));
    }

    private function schools(Request $request): array
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:191', 'division' => 'nullable|string|max:191',
            'schoolType' => 'nullable|string|max:100',
            'gradeBand' => ['nullable', Rule::in(self::GRADE_BANDS)],
            'need' => ['nullable', Rule::in(array_keys(Digital::FILTERS))],
            'equipment' => ['nullable', Rule::in(array_merge(['all'], array_keys(Digital::inventoryTypes())))],
            'requested_only' => 'nullable|boolean',
            'include_inactive' => 'nullable|boolean',
        ]);
        $filters = array_merge(['search' => '', 'division' => '', 'schoolType' => '', 'gradeBand' => '', 'need' => 'all', 'equipment' => 'all', 'requested_only' => false, 'include_inactive' => false], $filters);
        $filters['need'] = $filters['need'] ?: 'all';
        $filters['equipment'] = $filters['equipment'] ?: 'all';
        $query = School::with('digitalInfrastructure')->orderBy('name');
        if (!$request->boolean('include_inactive')) {
            $query->where('isActive', true);
        }
        if ($filters['search']) {
            $search = trim($filters['search']);
            $query->where(fn ($q) => $q->where('name', 'like', "%$search%")
                ->orWhere('nameSinhala', 'like', "%$search%")
                ->orWhere('censusNo', 'like', "%$search%"));
        }
        foreach (['eduDivision' => 'division', 'schoolType' => 'schoolType'] as $column => $key) {
            if ($filters[$key]) {
                $query->where($column, $filters[$key]);
            }
        }
        // This zonal directory has a small, bounded set of schools. One eager load
        // feeds the cards, grade summary, filtered list and exports consistently.
        $schools = $query->get();
        if ($filters['gradeBand']) {
            $schools = $schools->filter(fn ($school) => $this->gradeBand($school) === $filters['gradeBand'])->values();
        }

        $schools = $schools->filter(fn ($school) => Digital::matchesEquipment($school->digitalInfrastructure, $filters['equipment']))->values();
        if ($request->boolean('requested_only')) {
            $schools = $schools->filter(fn ($school) => ($school->digitalInfrastructure?->inventoryCount('needed', $filters['equipment']) ?? 0) > 0)->values();
        }
        return [$schools, $filters];
    }

    private function planning(Collection $schools, string $equipment): array
    {
        $reports = $schools->pluck('digitalInfrastructure')->filter();
        $items = $equipment === 'all' ? Digital::inventoryTypes() : [$equipment => Digital::inventoryTypes()[$equipment]];
        $inventory = collect($items)->map(function ($label, $type) use ($reports) {
            $assessed = $reports->filter(fn ($r) => is_array(data_get($r->inventory, $type)));
            $row = ['type' => $type, 'label' => $label, 'assessed' => $assessed->count(),
                'schoolsNeeded' => $assessed->filter(fn ($r) => $r->countFor($type, 'needed') > 0)->count()];
            foreach (Digital::CONDITIONS as $condition => $title) $row[$condition] = $assessed->isEmpty() ? null : $assessed->sum(fn ($r) => $r->countFor($type, $condition));
            return $row;
        })->values();
        $hubReports = $reports->where('ideaHubStatus', 'yes');
        $hub = [];
        foreach (Digital::IDEA_HUB_ROOMS as $room => $roomLabel) {
            foreach (Digital::ideaHubItems($room) as $item => $label) {
                $row = ['room' => $roomLabel, 'label' => $label, 'reported' => $hubReports->count(),
                    'assessed' => $hubReports->filter(fn ($r) => $r->ideaHubItemCount($room, $item, 'working') !== null)->count()];
                $owned = $hubReports->map(fn ($r) => $r->ideaHubItemCount($room, $item))->filter(fn ($value) => $value !== null);
                $row['owned'] = $owned->isEmpty() ? null : $owned->sum();
                foreach (Digital::CONDITIONS as $condition => $title) {
                    $values = $hubReports->map(fn ($r) => $r->ideaHubItemCount($room, $item, $condition))->filter(fn ($value) => $value !== null);
                    $row[$condition] = $values->isEmpty() ? null : $values->sum();
                }
                $hub[] = $row;
            }
        }
        $costs = $reports->filter(fn ($r) => $r->labNeeded && $r->repairCost !== null);
        $fees = $reports->flatMap(fn ($r) => $r->connections ?? [])->pluck('monthlyFee')->filter(fn ($value) => $value !== null && $value !== '');
        $hubKnown = $hubReports->map(fn ($r) => $r->ideaHubBoardCount())->filter(fn ($value) => $value !== null);
        return ['schools' => $schools->count(), 'reported' => $reports->count(), 'inventory' => $inventory, 'hub' => $hub,
            'workingDevices' => $reports->sum(fn ($r) => $r->deviceCount('working')),
            'repairUnits' => $inventory->sum('repair'), 'neededUnits' => $inventory->sum('needed'),
            'repairBudget' => $costs->isEmpty() ? null : $costs->sum('repairCost'), 'repairBudgetSchools' => $costs->count(),
            'monthlyFees' => $fees->isEmpty() ? null : $fees->sum(), 'pricedConnections' => $fees->count(),
            'hubBoards' => $hubReports->isNotEmpty() && $hubKnown->isEmpty() ? null : $hubKnown->sum(),
            'hubUncounted' => $hubReports->filter(fn ($r) => $r->ideaHubBoardCount() === null)->count()];
    }

    private function gradeBand(School $school): string
    {
        $band = "$school->gradeStart-$school->gradeEnd";
        return in_array($band, self::GRADE_BANDS, true) ? $band : 'other';
    }

    private function summary(Collection $schools): Collection
    {
        return collect(self::GRADE_BANDS)->map(function ($band) use ($schools) {
            $group = $schools->filter(fn ($school) => $this->gradeBand($school) === $band);
            $row = ['gradeBand' => $band, 'schools' => $group->count(), 'reported' => $group->whereNotNull('digitalInfrastructure')->count()];
            foreach (['no_smartboards', 'no_devices', 'insufficient', 'needs_lab', 'no_lab', 'no_internet', 'faulty_smartboards', 'one_smartboard', 'multiple_smartboards', 'fibre'] as $key) {
                $row[$key] = $group->filter(fn ($school) => Digital::matchesFilter($school->digitalInfrastructure, $key))->count();
            }
            return $row;
        });
    }

    private function resolveSchool(Request $request, ?string $schoolId): School
    {
        $id = $request->routeIs('zonal.digital.*') ? $schoolId : $request->user()->schoolId;
        abort_unless($id, 403, 'Your account is not assigned to a school.');
        return School::findOrFail($id);
    }

    public function edit(Request $request, ?string $schoolId = null)
    {
        $school = $this->resolveSchool($request, $schoolId);
        $report = $school->digitalInfrastructure;
        $isZonal = $request->routeIs('zonal.digital.*');
        $saveUrl = $isZonal ? route('zonal.digital.update', $school->id) : route('school.digital.update');
        $reloadUrl = $isZonal ? route('zonal.digital.edit', $school->id) : route('school.digital');

        return view('dashboard.digital.edit', compact('school', 'report', 'isZonal', 'saveUrl', 'reloadUrl'));
    }

    public function update(SaveDigitalInfrastructureRequest $request, ?string $schoolId = null)
    {
        $school = $this->resolveSchool($request, $schoolId);
        $data = $request->validated();
        DB::transaction(function () use ($school, $request, $data) {
            // Lock the school even for a first report, preventing concurrent creates.
            School::whereKey($school->id)->lockForUpdate()->firstOrFail();
            $report = Digital::where('schoolId', $school->id)->first();
            if ((int) $data['version'] !== (int) ($report?->version ?? 0)) {
                throw ValidationException::withMessages(['version' => 'This report was updated by another user. Copy your changes, reload the saved report, and try again.']);
            }
            $before = $report?->toArray();
            $data['surveyDate'] = now()->format('Y-m-d');
            $data['reporterName'] = $request->user()->name;
            $data['connections'] = array_values($data['connections'] ?? []);
            $data['ideaHubEquipment'] = $data['ideaHubStatus'] === 'yes' ? $data['ideaHubEquipment'] : null;
            $data['version'] = ($report?->version ?? 0) + 1;
            $data['updatedBy'] = $request->user()->id;
            $report = Digital::updateOrCreate(['schoolId' => $school->id], $data);
            AuditLog::create([
                'userId' => $request->user()->id, 'userEmail' => $request->user()->email,
                'action' => $before ? 'UPDATE_DIGITAL_INFRASTRUCTURE' : 'CREATE_DIGITAL_INFRASTRUCTURE',
                'resourceType' => 'school_digital_infrastructure', 'resourceId' => (string) $report->id,
                'details' => ['schoolId' => $school->id, 'before' => $before, 'after' => $report->toArray()],
            ]);
        });

        return redirect()->to($request->routeIs('zonal.digital.*') ? route('zonal.digital.edit', $school->id) : route('school.digital'))
            ->with('success', "Digital infrastructure report saved for $school->name.");
    }

    public function export(Request $request)
    {
        $request->validate(['format' => ['nullable', Rule::in(['detail', 'summary'])]]);
        [$schools, $filters] = $this->schools($request);
        $isSummary = $request->input('format') === 'summary';
        $rows = $isSummary ? $this->summary($schools) : $schools->filter(fn ($school) => Digital::matchesFilter($school->digitalInfrastructure, $filters['need'], $filters['equipment']));

        return response()->streamDownload(function () use ($rows, $isSummary) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            if ($isSummary) {
                $this->csv($handle, ['Grade range', 'Schools', 'Reported', 'No smartboards', 'No devices', 'Insufficient devices', 'Labs required', 'No lab', 'Without active internet', 'Faulty smartboards', 'One working smartboard', 'Multiple working smartboards', 'Fibre connection']);
                foreach ($rows as $row) {
                    $this->csv($handle, array_values($row));
                }
            } else {
                $headers = ['Census number', 'School', 'Division', 'Zone', 'School type', 'Category', 'Grade range', 'Reporting status', 'Survey date', 'Reported by', 'Secondary students', 'Grade 6 students', 'Device sufficiency', 'Total devices owned', 'Working devices'];
                foreach (Digital::inventoryTypes() as $label) {
                    foreach (Digital::CONDITIONS as $condition) {
                        $headers[] = "$label - $condition";
                    }
                }
                $headers = array_merge($headers, ['Lab status', 'Lab required', 'Lab space', 'Repair cost (LKR)', 'Working smart classrooms', 'Faulty smart classrooms', 'Idea Hub', 'Maintenance workshops this year', 'Last maintenance date', 'Internet status', 'Number of connections', 'Connection details (JSON)', 'LAN status', 'Wi-Fi status', 'Priority needs', 'Notes', 'Last updated']);
                $headers = array_merge($headers, ['Maintenance workshops before this survey year', 'Teaching classrooms', 'Learning classrooms', 'Has computer lab', 'Smart classrooms available', 'Total smart classrooms', 'Smartboard available', 'Total smartboards', 'Internet facility', 'Internal network available', 'Internal network working', 'Wi-Fi available', 'Wi-Fi working']);
                $headers[] = 'Total Idea Hub boards';
                foreach (Digital::IDEA_HUB_ROOMS as $room => $roomLabel) {
                    foreach (Digital::ideaHubItems($room) as $item => $label) {
                        $headers[] = "$roomLabel - $label";
                        foreach (Digital::CONDITIONS as $title) $headers[] = "$roomLabel - $label - $title";
                    }
                }
                $this->csv($handle, $headers);
                foreach ($rows as $school) {
                    $r = $school->digitalInfrastructure;
                    $row = [$school->censusNo, $school->name, $school->eduDivision, $school->eduZone, $school->schoolType, $school->category, $this->gradeBand($school), $r ? 'Reported' : 'Not yet reported', $r?->surveyDate?->format('Y-m-d'), $r?->reporterName, $r?->secondaryStudents, $r?->grade6Students, $r?->deviceSufficiency, $r?->deviceCount(), $r?->deviceCount('working')];
                    foreach (Digital::inventoryTypes() as $type => $label) {
                        foreach (Digital::CONDITIONS as $key => $condition) {
                            // Newly added equipment must remain blank in older reports until assessed.
                            $row[] = $r ? data_get($r->inventory, "$type.$key") : null;
                        }
                    }
                    $row = array_merge($row, [$r ? Digital::LAB[$r->labStatus] : null, $r ? ($r->labNeeded ? 'Yes' : 'No') : null, $r ? Digital::SPACE[$r->labSpace] : null, $r?->repairCost, $r?->workingSmartClassrooms, $r?->faultySmartClassrooms, $r?->ideaHubStatus, $r?->maintenanceWorkshopsThisYear, $r?->lastMaintenanceDate?->format('Y-m-d'), $r ? Digital::INTERNET[$r->internetStatus] : null, $r ? count($r->connections ?? []) : null, $r ? json_encode($r->connections, JSON_UNESCAPED_UNICODE) : null, $r ? Digital::NETWORK[$r->lanStatus] : null, $r ? Digital::NETWORK[$r->wifiStatus] : null, $r?->priorityNeeds, $r?->notes, $r?->updated_at?->format('Y-m-d H:i:s')]);
                    $classrooms = $r ? $r->workingSmartClassrooms + $r->faultySmartClassrooms : null;
                    $boards = $r?->smartboardCount();
                    $availability = fn ($status, $workingOnly = false) => $status === null ? null : ($status === 'unknown' ? 'Not assessed' : (in_array($status, $workingOnly ? ['working'] : ['working', 'faulty', 'active', 'intermittent', 'inactive'], true) ? 'Yes' : 'No'));
                    $row = array_merge($row, [$r?->maintenanceWorkshopsBefore, $r?->teachingClassrooms, $r?->learningClassrooms,
                        $availability($r?->labStatus), $r ? ($classrooms > 0 ? 'Yes' : 'No') : null, $classrooms,
                        $r ? ($boards > 0 ? 'Yes' : 'No') : null, $boards, $availability($r?->internetStatus),
                        $availability($r?->lanStatus), $availability($r?->lanStatus, true),
                        $availability($r?->wifiStatus), $availability($r?->wifiStatus, true)]);
                    $row[] = $r?->ideaHubBoardCount();
                    foreach (Digital::IDEA_HUB_ROOMS as $room => $roomLabel) {
                        foreach (Digital::ideaHubItems($room) as $item => $label) {
                            $row[] = $r?->ideaHubItemCount($room, $item);
                            foreach (Digital::CONDITIONS as $condition => $title) {
                                $row[] = $r?->ideaHubItemCount($room, $item, $condition);
                            }
                        }
                    }
                    $this->csv($handle, $row);
                }
            }
            fclose($handle);
        }, 'digital_infrastructure_'.($isSummary ? 'grade_summary_' : 'schools_').now()->format('Y_m_d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function csv($handle, array $row): void
    {
        // Spreadsheet applications must treat user-entered text as text, not formulas.
        fputcsv($handle, array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+@\-]/u', $value) ? "'$value" : $value, $row));
    }
}
