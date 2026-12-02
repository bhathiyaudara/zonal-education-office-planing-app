<?php

namespace App\Http\Requests;

use App\Models\DigitalInfrastructure as Digital;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDigitalInfrastructureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isZonalAdmin() || $this->user()?->isSchoolAdmin();
    }

    public function rules(): array
    {
        $rules = [
            'version' => 'required|integer|min:0',
            'inventory' => ['required', 'array:'.implode(',', array_keys(Digital::inventoryTypes()))],
            'deviceSufficiency' => ['required', Rule::in(['sufficient', 'insufficient'])],
            'labStatus' => ['required', Rule::in(array_keys(Digital::LAB))],
            'labNeeded' => 'required|boolean',
            'labSpace' => ['required', Rule::in(array_keys(Digital::SPACE))],
            'repairCost' => 'nullable|numeric|min:0|max:999999999999.99',
            'workingSmartClassrooms' => 'required|integer|min:0|max:10000',
            'faultySmartClassrooms' => 'required|integer|min:0|max:10000',
            'ideaHubStatus' => ['required', Rule::in(['yes', 'no', 'unknown'])],
            'maintenanceWorkshopsThisYear' => 'required|integer|min:0|max:1000',
            'maintenanceWorkshopsBefore' => 'required|integer|min:0|max:100000',
            'teachingClassrooms' => 'required|integer|min:0|max:10000',
            'learningClassrooms' => 'required|integer|min:0|max:10000',
            'lastMaintenanceDate' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'internetStatus' => ['required', Rule::in(array_keys(Digital::INTERNET))],
            'connections' => 'nullable|array|max:10',
            'connections.*' => 'array:type,provider,capacity,monthlyFee,speedMbps',
            'connections.*.type' => ['required', Rule::in(['fibre', 'adsl', '4g', '5g', 'satellite', 'other'])],
            'connections.*.provider' => 'required|string|max:100',
            'connections.*.capacity' => 'nullable|string|max:100',
            'connections.*.monthlyFee' => 'nullable|numeric|min:0|max:99999999.99',
            'connections.*.speedMbps' => 'nullable|numeric|min:0|max:100000',
            'lanStatus' => ['required', Rule::in(array_keys(Digital::NETWORK))],
            'wifiStatus' => ['required', Rule::in(array_keys(Digital::NETWORK))],
            'priorityNeeds' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:10000',
        ];

        foreach (Digital::inventoryTypes() as $key => $label) {
            $rules["inventory.$key"] = 'required|array:working,faulty,repair,needed';
            foreach (Digital::CONDITIONS as $condition => $title) {
                $rules["inventory.$key.$condition"] = 'required|integer|min:0|max:100000';
            }
        }

        $rules['ideaHubEquipment'] = 'exclude_unless:ideaHubStatus,yes|required|array:delivery,receiving';
        foreach (Digital::IDEA_HUB_ROOMS as $room => $label) {
            $rules["ideaHubEquipment.$room"] = 'exclude_unless:ideaHubStatus,yes|required|array:'.implode(',', array_keys(Digital::ideaHubItems($room)));
            foreach (Digital::ideaHubItems($room) as $item => $itemLabel) {
                $rules["ideaHubEquipment.$room.$item"] = 'exclude_unless:ideaHubStatus,yes|required|array:working,faulty,repair,needed';
                foreach (Digital::CONDITIONS as $condition => $title) {
                    $rules["ideaHubEquipment.$room.$item.$condition"] = 'exclude_unless:ideaHubStatus,yes|required|integer|min:0|max:100000';
                }
            }
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [];
        foreach (Digital::IDEA_HUB_ROOMS as $room => $roomLabel) {
            foreach (Digital::ideaHubItems($room) as $item => $itemLabel) {
                $attributes["ideaHubEquipment.$room.$item"] = "$roomLabel — $itemLabel";
                foreach (Digital::CONDITIONS as $condition => $title) {
                    $attributes["ideaHubEquipment.$room.$item.$condition"] = "$roomLabel — $itemLabel — $title";
                }
            }
        }
        foreach (Digital::inventoryTypes() as $key => $label) {
            foreach (Digital::CONDITIONS as $condition => $title) {
                $attributes["inventory.$key.$condition"] = "$label — $title";
            }
        }
        return $attributes;
    }

    public function after(): array
    {
        return [function ($validator) {
            // Structural errors must be fixed before comparing numeric values.
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach (Digital::inventoryTypes() as $key => $label) {
                if ((int) $this->input("inventory.$key.repair") > (int) $this->input("inventory.$key.faulty")) {
                    $validator->errors()->add("inventory.$key.repair", "$label: repair / replacement count cannot exceed the not-working count.");
                }
            }
            $additional = collect($this->input('inventory'))->sum('needed');
            if ($additional > 0 && $this->input('deviceSufficiency') === 'sufficient') {
                $validator->errors()->add('deviceSufficiency', 'Select insufficient devices when additional equipment is required.');
            }
            $connections = $this->input('connections', []) ?? [];
            if ($this->input('ideaHubStatus') === 'yes') {
                $hubBoards = 0;
                $hubNeeded = 0;
                foreach (Digital::IDEA_HUB_ROOMS as $room => $roomLabel) {
                    foreach (Digital::ideaHubItems($room) as $item => $itemLabel) {
                        $counts = $this->input("ideaHubEquipment.$room.$item");
                        $hubNeeded += (int) $counts['needed'];
                        if ((int) $counts['repair'] > (int) $counts['faulty']) {
                            $validator->errors()->add("ideaHubEquipment.$room.$item.repair", "$roomLabel — $itemLabel: to repair count cannot exceed the not-working count.");
                        }
                    }
                }
                foreach (Digital::CONDITIONS as $condition => $title) {
                    $hubCount = (int) $this->input("ideaHubEquipment.delivery.boards.$condition") + (int) $this->input("ideaHubEquipment.receiving.boards.$condition");
                    if (in_array($condition, ['working', 'faulty'], true)) $hubBoards += $hubCount;
                    $allCount = collect(Digital::SMARTBOARD_TYPES)->sum(fn ($type) => (int) $this->input("inventory.$type.$condition"));
                    if ($hubCount > $allCount) {
                        $validator->errors()->add('ideaHubEquipment', "Idea Hub boards — $title must also be included in the corresponding smartboard inventory count above.");
                    }
                }
                if ($hubNeeded > 0 && $this->input('deviceSufficiency') === 'sufficient') {
                    $validator->errors()->add('deviceSufficiency', 'Select insufficient devices when additional Idea Hub equipment is required.');
                }
                if ($hubBoards === 0) {
                    $validator->errors()->add('ideaHubEquipment', 'Enter at least one delivery or receiving Idea Hub board when an Idea Hub solution is available.');
                }
            }
            if (in_array($this->input('internetStatus'), ['active', 'inactive', 'intermittent'], true) && count($connections) === 0) {
                $validator->errors()->add('connections', 'Add at least one internet connection for the selected connectivity status.');
            }
            if (in_array($this->input('internetStatus'), ['none', 'unknown'], true) && count($connections) > 0) {
                $validator->errors()->add('connections', 'Remove connection rows when there is no connection or connectivity has not been assessed.');
            }
        }];
    }
}
