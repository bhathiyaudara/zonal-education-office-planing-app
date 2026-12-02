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
            'surveyDate' => 'required|date_format:Y-m-d|before_or_equal:today',
            'reporterName' => 'required|string|max:191',
            'secondaryStudents' => 'nullable|integer|min:0|max:100000',
            'grade6Students' => 'nullable|integer|min:0|max:100000',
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
            'lastMaintenanceDate' => 'nullable|date_format:Y-m-d|before_or_equal:surveyDate',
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

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [];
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
            if ($this->filled('grade6Students') && $this->filled('secondaryStudents')
                && (int) $this->input('grade6Students') > (int) $this->input('secondaryStudents')) {
                $validator->errors()->add('grade6Students', 'Grade 6 students cannot exceed the secondary student count.');
            }
            $connections = $this->input('connections', []) ?? [];
            if (in_array($this->input('internetStatus'), ['active', 'inactive', 'intermittent'], true) && count($connections) === 0) {
                $validator->errors()->add('connections', 'Add at least one internet connection for the selected connectivity status.');
            }
            if (in_array($this->input('internetStatus'), ['none', 'unknown'], true) && count($connections) > 0) {
                $validator->errors()->add('connections', 'Remove connection rows when there is no connection or connectivity has not been assessed.');
            }
        }];
    }
}
