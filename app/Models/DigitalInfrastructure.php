<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DigitalInfrastructure extends Model
{
    protected $table = 'school_digital_infrastructure';

    protected $guarded = ['id'];

    protected $casts = [
        'inventory' => 'array',
        'ideaHubEquipment' => 'array',
        'connections' => 'array',
        'surveyDate' => 'date',
        'lastMaintenanceDate' => 'date',
        'labNeeded' => 'boolean',
        'repairCost' => 'decimal:2',
        'version' => 'integer',
    ];

    // Complete devices count toward school device totals; component items do not.
    public const DEVICES = [
        'desktops' => 'Desktop system units',
        'laptops' => 'Laptops',
        'allInOnes' => 'All-in-one computers',
        'tablets' => 'Tablets',
        'smartboardsWithoutOps' => 'Smartboards — Android / other OS, without OPS',
        'smartboardsWithOps' => 'Smartboards — with OPS computer',
        'projectors' => 'Multimedia projectors',
    ];

    public const PERIPHERALS = [
        'monitors' => 'Desktop monitors', 'keyboards' => 'Keyboards', 'mice' => 'Mouse',
        'ups' => 'UPS units', 'printersOnly' => 'Printers', 'scanners' => 'Scanners', 'headsets' => 'Headsets',
        'otherEquipment' => 'Other equipment (not listed above)',
    ];

    // Preserve older combined answers until school staff can classify them.
    public const LEGACY_ITEMS = [
        'smartboards' => 'Previously recorded smartboards — OPS type not recorded',
        'printers' => 'Previously combined printer / scanner count',
    ];

    public const SMARTBOARD_TYPES = ['smartboardsWithoutOps', 'smartboardsWithOps', 'smartboards'];

    public const IDEA_HUB_ROOMS = ['delivery' => 'Delivery classroom', 'receiving' => 'Receiving classroom'];

    public const IDEA_HUB_ITEMS = [
        'boards' => 'Idea Hub smartboards', 'cameras' => 'Cameras',
        'accessPoints' => 'Access points', 'switches' => 'Network switches',
        'shareKeys' => 'Idea Share keys',
    ];

    public static function ideaHubItems(string $room): array
    {
        return $room === 'delivery' ? self::IDEA_HUB_ITEMS : array_intersect_key(self::IDEA_HUB_ITEMS, array_flip(['boards', 'cameras', 'accessPoints']));
    }

    public function ideaHubItemCount(string $room, string $item, ?string $condition = null): ?int
    {
        if ($this->ideaHubStatus === 'no') return 0;
        if ($this->ideaHubEquipment === null || $this->ideaHubStatus !== 'yes') return null;
        $counts = data_get($this->ideaHubEquipment, "$room.$item");
        // Earlier submissions recorded only total stock, with no condition breakdown.
        if (!is_array($counts)) return $condition === null && $counts !== null ? (int) $counts : null;
        return $condition === null
            ? (int) ($counts['working'] ?? 0) + (int) ($counts['faulty'] ?? 0)
            : (isset($counts[$condition]) ? (int) $counts[$condition] : null);
    }

    public function ideaHubBoardCount(): ?int
    {
        $delivery = $this->ideaHubItemCount('delivery', 'boards');
        $receiving = $this->ideaHubItemCount('receiving', 'boards');
        return $delivery === null || $receiving === null ? null : $delivery + $receiving;
    }

    public const CONDITIONS = [
        'working' => 'Working', 'faulty' => 'Not working',
        'repair' => 'To repair / replace', 'needed' => 'Additional needed',
    ];

    public const INTERNET = [
        'active' => 'Active / reliable', 'intermittent' => 'Intermittent / unreliable',
        'inactive' => 'Installed but inactive', 'none' => 'No internet connection',
        'unknown' => 'Not assessed',
    ];

    public const NETWORK = [
        'working' => 'Yes — available and working', 'faulty' => 'Yes — available but not working',
        'none' => 'No — not available', 'unknown' => 'Not assessed',
    ];

    public const LAB = [
        'working' => 'Yes — available and usable', 'faulty' => 'Yes — available but unusable',
        'none' => 'No — no computer lab',
    ];

    public const SPACE = [
        'available' => 'Room ready to convert', 'repairable' => 'Room available after repairs',
        'unavailable' => 'No suitable room', 'unknown' => 'Not assessed',
    ];

    public const FILTERS = [
        'all' => 'All schools', 'unreported' => 'Not yet reported',
        'no_smartboards' => 'Without any smartboards',
        'no_devices' => 'Without any digital devices',
        'insufficient' => 'Insufficient devices', 'needs_lab' => 'Requiring a computer lab',
        'no_working_smartboards' => 'Without a working smartboard',
        'faulty_smartboards' => 'With faulty smartboards',
        'one_smartboard' => 'Exactly one working smartboard',
        'multiple_smartboards' => 'Multiple working smartboards',
        'no_working_devices' => 'Without working digital devices',
        'no_lab' => 'Without a computer lab',
        'no_internet' => 'Without active internet', 'fibre' => 'With a fibre connection',
        'equipment_repair' => 'Equipment to repair / replace',
        'equipment_needed' => 'Additional equipment required',
        'equipment_faulty' => 'With not-working equipment',
        'idea_hub' => 'With Idea Hub facilities',
        'idea_hub_needs' => 'Idea Hub equipment required',
        'network_issues' => 'Internet / network problems',
    ];

    public static function inventoryTypes(): array
    {
        return [
            'monitors' => self::PERIPHERALS['monitors'],
            'keyboards' => self::PERIPHERALS['keyboards'],
            'desktops' => self::DEVICES['desktops'],
            'ups' => self::PERIPHERALS['ups'],
            'mice' => self::PERIPHERALS['mice'],
        ] + self::DEVICES + self::PERIPHERALS + self::LEGACY_ITEMS;
    }

    public static function emptyInventory(): array
    {
        return array_fill_keys(array_keys(self::inventoryTypes()), array_fill_keys(array_keys(self::CONDITIONS), 0));
    }

    public function school()
    {
        return $this->belongsTo(School::class, 'schoolId');
    }

    public function deviceCount(?string $condition = null): int
    {
        return collect(array_merge(array_keys(self::DEVICES), ['smartboards']))->sum(fn ($type) => $condition
            ? $this->countFor($type, $condition)
            : $this->countFor($type, 'working') + $this->countFor($type, 'faulty'));
    }

    public function countFor(string $type, string $condition): int
    {
        return (int) data_get($this->inventory, "$type.$condition", 0);
    }

    public function smartboardCount(?string $condition = null): int
    {
        return collect(self::SMARTBOARD_TYPES)->sum(fn ($type) => $condition
            ? $this->countFor($type, $condition)
            : $this->countFor($type, 'working') + $this->countFor($type, 'faulty'));
    }

    public function hasFibre(): bool
    {
        return collect($this->connections ?? [])->contains(fn ($connection) => ($connection['type'] ?? '') === 'fibre');
    }

    public function inventoryCount(string $condition, string $equipment = 'all'): int
    {
        $items = $equipment === 'all' ? array_keys(self::inventoryTypes()) : [$equipment];
        return collect($items)->sum(fn ($type) => $this->countFor($type, $condition));
    }

    public static function matchesEquipment(?self $report, string $equipment): bool
    {
        return $equipment === 'all' || ($report && $report->countFor($equipment, 'working') + $report->countFor($equipment, 'faulty') + $report->countFor($equipment, 'needed') > 0);
    }

    public static function matchesFilter(?self $report, string $filter, string $equipment = 'all'): bool
    {
        if ($filter === 'all') {
            return true;
        }
        if ($filter === 'unreported') {
            return $report === null;
        }
        if (!$report) {
            return false;
        }

        $working = $report->smartboardCount('working');
        $faulty = $report->smartboardCount('faulty');

        return match ($filter) {
            'no_smartboards' => $working + $faulty === 0,
            'no_devices' => $report->deviceCount() === 0,
            'insufficient' => $report->deviceSufficiency === 'insufficient',
            'needs_lab' => $report->labNeeded,
            'no_working_smartboards' => $working === 0,
            'faulty_smartboards' => $faulty > 0,
            'one_smartboard' => $working === 1,
            'multiple_smartboards' => $working > 1,
            'no_working_devices' => $report->deviceCount('working') === 0,
            'no_lab' => $report->labStatus === 'none',
            'no_internet' => in_array($report->internetStatus, ['none', 'inactive'], true),
            'fibre' => $report->hasFibre(),
            'equipment_repair' => $report->inventoryCount('repair', $equipment) > 0,
            'equipment_needed' => $report->inventoryCount('needed', $equipment) > 0,
            'equipment_faulty' => $report->inventoryCount('faulty', $equipment) > 0,
            'idea_hub' => $report->ideaHubStatus === 'yes',
            'idea_hub_needs' => $report->ideaHubStatus === 'yes' && collect(self::IDEA_HUB_ROOMS)->keys()->contains(fn ($room) => collect(self::ideaHubItems($room))->keys()->contains(fn ($item) => ($report->ideaHubItemCount($room, $item, 'needed') ?? 0) > 0)),
            'network_issues' => in_array($report->internetStatus, ['none', 'inactive', 'intermittent'], true) || $report->lanStatus === 'faulty' || $report->wifiStatus === 'faulty',
            default => false,
        };
    }
}
