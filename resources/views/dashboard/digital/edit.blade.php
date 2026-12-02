@extends('layouts.dashboard')
@section('title', 'School Digital Infrastructure')
@section('content')
@php
    use App\Models\DigitalInfrastructure as Digital;
    $submittedInventory = old('inventory', $report?->inventory ?? []);
    $inventory = array_replace_recursive(Digital::emptyInventory(), is_array($submittedInventory) ? $submittedInventory : []);
    $connectionRows = old('connections', $report?->connections ?? []);
    $internetState = old('internetStatus', $report?->internetStatus ?? '');
    $smartClassrooms = [old('workingSmartClassrooms', $report?->workingSmartClassrooms ?? 0), old('faultySmartClassrooms', $report?->faultySmartClassrooms ?? 0)];
    $boardTotal = collect(Digital::SMARTBOARD_TYPES)->sum(fn ($type) => (int) data_get($inventory, "$type.working", 0) + (int) data_get($inventory, "$type.faulty", 0));
    $ideaHubState = old('ideaHubStatus', $report?->ideaHubStatus ?? '');
    $hubEquipment = [];
    foreach (Digital::IDEA_HUB_ROOMS as $room => $roomLabel) {
        foreach (Digital::ideaHubItems($room) as $item => $itemLabel) {
            foreach (Digital::CONDITIONS as $condition => $title) {
                $hubEquipment[$room][$item][$condition] = old("ideaHubEquipment.$room.$item.$condition", $report?->ideaHubItemCount($room, $item, $condition) ?? '');
            }
        }
    }
@endphp
<div class="space-y-6 min-w-0">
    <div class="zems-header">
        <div class="min-w-0">
            <p class="text-blue-100 text-xs font-bold uppercase tracking-wider mb-2">School technology census</p>
            <h1 class="zems-header-title">Digital Infrastructure</h1>
            <p class="zems-header-subtitle">{{ $school->name }} · Census {{ $school->censusNo ?: 'not assigned' }}</p>
        </div>
        @if($isZonal)<a href="{{ route('zonal.digital.index') }}" class="zems-btn-header">← School overview</a>@endif
    </div>

    @if(session('success'))<div role="status" class="p-4 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-800">{{ session('success') }}</div>@endif
    @if($errors->any())
    <div role="alert" class="p-4 rounded-xl border border-rose-200 bg-rose-50 text-rose-800">
        <h2 class="font-bold">Please correct these fields. Your entries are preserved.</h2>
        <ul class="list-disc pl-5 mt-2 text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @error('version')<a href="{{ $reloadUrl }}" class="underline font-bold">Reload saved report</a>@enderror
    </div>
    @endif

    <form action="{{ $saveUrl }}" method="POST" class="space-y-6" x-data="{ connectionRows: @js(array_values($connectionRows ?? [])), internetState: @js($internetState), inventory: @js($inventory), smartClassrooms: @js($smartClassrooms), ideaHubState: @js($ideaHubState), hubEquipment: @js($hubEquipment), get smartboardTotal() { return @js(Digital::SMARTBOARD_TYPES).reduce((total, type) => total + Number(this.inventory[type].working || 0) + Number(this.inventory[type].faulty || 0), 0) } }">
        @csrf
        @method('PUT')
        <input type="hidden" name="version" value="{{ old('version', $report?->version ?? 0) }}">

        <section class="zems-card-base p-4 sm:p-6 space-y-5" aria-labelledby="devices-heading">
            <div><h2 id="devices-heading" class="text-lg font-bold text-slate-900">01 · Devices & equipment needs</h2><p class="text-sm text-slate-500 mt-1">Review every count before saving. Enter 0 when none are present. “To repair / replace” is a subset of “Not working”; “Additional needed” means new units beyond current stock.</p></div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm border-collapse">
                    <caption class="sr-only">Digital device inventory, condition and additional requirements</caption>
                    <thead><tr class="bg-slate-50 text-left"><th scope="col" class="p-3 min-w-[180px]">Equipment</th>@foreach(Digital::CONDITIONS as $label)<th scope="col" class="p-3 min-w-[120px]">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach(Digital::inventoryTypes() as $key => $label)
                        @if(isset(Digital::LEGACY_ITEMS[$key]) && !collect(Digital::CONDITIONS)->keys()->contains(fn ($condition) => (int) data_get($inventory, "$key.$condition", 0) > 0))
                        <tr hidden><td colspan="5">@foreach(Digital::CONDITIONS as $condition => $title)<input type="hidden" name="inventory[{{ $key }}][{{ $condition }}]" value="0">@endforeach</td></tr>
                        @continue
                        @endif
                        <tr class="border-b border-slate-100">
                            <th scope="row" class="p-3 text-left font-semibold text-slate-700">{{ $label }}@if(isset(Digital::LEGACY_ITEMS[$key]))<p class="text-xs font-normal text-amber-700 mt-1">Move these previous counts into the separate item rows, then set this row to 0. Count each item once.</p>@endif</th>
                            @foreach(Digital::CONDITIONS as $condition => $title)
                            <td class="p-2">
                                <input type="number" min="0" max="100000" step="1" required name="inventory[{{ $key }}][{{ $condition }}]" value="{{ data_get($inventory, "$key.$condition", 0) }}" x-model="inventory.{{ $key }}.{{ $condition }}" aria-label="{{ $label }} — {{ $title }}" class="zems-input min-w-[90px]">
                                @error("inventory.$key.$condition")<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
                            </td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="max-w-xl"><x-digital-select name="deviceSufficiency" label="Are the available working devices sufficient for school needs?" :value="$report?->deviceSufficiency" :options="['sufficient' => 'Sufficient', 'insufficient' => 'Insufficient — more devices are required']" /></div>
            <p class="text-xs text-slate-500">Count each physical item once. Record desktop system units and monitors separately. Choose one smartboard row per board: Android / other OS without OPS, or with an OPS computer (including boards that also run Android). Include Idea Hub boards in the appropriate row. An OPS computer inside a board is not a separate desktop system unit. Use “Other equipment” only for unlisted items and describe them in remarks.</p>
        </section>

        <section class="zems-card-base p-4 sm:p-6 space-y-5" aria-labelledby="facilities-heading">
            <div><h2 id="facilities-heading" class="text-lg font-bold text-slate-900">02 · Computer lab & smart facilities</h2><p class="text-sm text-slate-500 mt-1">Record both the existing facilities and the school's remaining requirements.</p></div>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
                <x-digital-select name="labStatus" label="Has a computer lab / current condition" :value="$report?->labStatus" :options="Digital::LAB" />
                <x-digital-select name="labNeeded" label="Does the school require a computer lab?" :value="$report ? (int) $report->labNeeded : null" :options="[1 => 'Yes', 0 => 'No']" />
                <x-digital-select name="labSpace" label="Space for a new / improved lab" :value="$report?->labSpace" :options="Digital::SPACE" />
                <x-digital-field name="repairCost" label="Estimated room repair cost (LKR)" type="number" :value="$report?->repairCost" min="0" max="999999999999.99" step="0.01" />
                <x-digital-field name="workingSmartClassrooms" label="Working smart classrooms" type="number" :value="$report?->workingSmartClassrooms ?? 0" :required="true" min="0" max="10000" x-model="smartClassrooms[0]" />
                <x-digital-field name="faultySmartClassrooms" label="Unusable smart classrooms" type="number" :value="$report?->faultySmartClassrooms ?? 0" :required="true" min="0" max="10000" x-model="smartClassrooms[1]" />
                <x-digital-field name="teachingClassrooms" label="Teaching classrooms" type="number" :value="$report?->teachingClassrooms" :required="true" min="0" max="10000" />
                <x-digital-field name="learningClassrooms" label="Learning classrooms" type="number" :value="$report?->learningClassrooms" :required="true" min="0" max="10000" />
                <x-digital-select name="ideaHubStatus" label="Idea Hub solution available?" :value="$report?->ideaHubStatus" :options="['yes' => 'Yes', 'no' => 'No', 'unknown' => 'Not assessed']" x-model="ideaHubState" />
                <x-digital-field name="maintenanceWorkshopsThisYear" label="Maintenance workshops this survey year" type="number" :value="$report?->maintenanceWorkshopsThisYear ?? 0" :required="true" min="0" max="1000" />
                <x-digital-field name="maintenanceWorkshopsBefore" label="Maintenance workshops before this survey year" type="number" :value="$report?->maintenanceWorkshopsBefore" :required="true" min="0" max="100000" />
                <x-digital-field name="lastMaintenanceDate" label="Last equipment maintenance" type="date" :value="$report?->lastMaintenanceDate?->format('Y-m-d')" :max="now()->format('Y-m-d')" />
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-xl bg-slate-50 p-4 text-sm" aria-live="polite">
                <p><span class="font-semibold">Smart classrooms available / total:</span> <output x-text="((Number(smartClassrooms[0]) + Number(smartClassrooms[1])) > 0 ? 'Yes' : 'No') + ' / ' + (Number(smartClassrooms[0]) + Number(smartClassrooms[1]))">{{ array_sum($smartClassrooms) > 0 ? 'Yes' : 'No' }} / {{ array_sum($smartClassrooms) }}</output></p>
                <p><span class="font-semibold">Smartboards available / total:</span> <output x-text="(smartboardTotal > 0 ? 'Yes' : 'No') + ' / ' + smartboardTotal">{{ $boardTotal > 0 ? 'Yes' : 'No' }} / {{ $boardTotal }}</output></p>
            </div>
            <p class="text-xs text-slate-500">Availability and totals are calculated from working and not-working counts. Enter 0 for verified absence in the classroom and maintenance fields.</p>
        </section>

        <section class="zems-card-base p-4 sm:p-6 space-y-5" aria-labelledby="idea-hub-heading" x-show="ideaHubState === 'yes'" x-cloak>
            <div><h2 id="idea-hub-heading" class="text-lg font-bold text-slate-900">Idea Hub · Classroom equipment</h2><p class="text-sm text-slate-500 mt-1">Record each item's condition and requirements in delivery and receiving classrooms. Enter 0 when none. To repair is part of Not working; Additional needed means new items beyond current stock. Include Idea Hub board counts in the matching smartboard inventory columns above.</p></div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <caption class="sr-only">Idea Hub equipment in delivery and receiving classrooms</caption>
                    <thead class="bg-slate-50"><tr><th scope="col" class="p-3 min-w-[140px]">Classroom</th><th scope="col" class="p-3 min-w-[180px]">Item</th>@foreach(Digital::CONDITIONS as $title)<th scope="col" class="p-3 min-w-[120px]">{{ $title }}</th>@endforeach</tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach(Digital::IDEA_HUB_ROOMS as $room => $roomLabel)
                    @foreach(Digital::ideaHubItems($room) as $item => $itemLabel)
                        <tr><td class="p-3 text-slate-500">{{ $roomLabel }}</td><th scope="row" class="p-3 font-semibold text-slate-700">{{ $itemLabel }}
                            @php($previousCount = data_get($report?->ideaHubEquipment, "$room.$item"))
                            @if(is_numeric($previousCount))<p class="text-xs font-normal text-amber-700 mt-1">Previously recorded total: {{ $previousCount }}. Enter its condition breakdown below.</p>@endif
                        </th>
                        @foreach(Digital::CONDITIONS as $condition => $title)
                            <td class="p-2">
                                <input type="number" min="0" max="100000" step="1" name="ideaHubEquipment[{{ $room }}][{{ $item }}][{{ $condition }}]" value="{{ $hubEquipment[$room][$item][$condition] }}" x-model="hubEquipment.{{ $room }}.{{ $item }}.{{ $condition }}" :required="ideaHubState === 'yes'" :disabled="ideaHubState !== 'yes'" aria-label="{{ $roomLabel }} — {{ $itemLabel }} — {{ $title }}" class="zems-input min-w-[90px]">
                                @error("ideaHubEquipment.$room.$item.$condition")<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
                            </td>
                        @endforeach
                        </tr>
                    @endforeach
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="font-semibold text-slate-700" aria-live="polite">Total Idea Hub boards owned (working + not working): <output x-text="[hubEquipment.delivery.boards.working, hubEquipment.delivery.boards.faulty, hubEquipment.receiving.boards.working, hubEquipment.receiving.boards.faulty].some(value => value === '' || value === null) ? 'Enter board condition counts' : Number(hubEquipment.delivery.boards.working) + Number(hubEquipment.delivery.boards.faulty) + Number(hubEquipment.receiving.boards.working) + Number(hubEquipment.receiving.boards.faulty)">{{ $report?->ideaHubBoardCount() ?? 'Not yet counted' }}</output></p>
        </section>

        <section class="zems-card-base p-4 sm:p-6 space-y-5" aria-labelledby="network-heading">
            <div><h2 id="network-heading" class="text-lg font-bold text-slate-900">03 · Network & internet</h2><p class="text-sm text-slate-500 mt-1">Record each installed connection separately, including inactive connections. Monthly fees are in LKR.</p></div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <x-digital-select name="internetStatus" label="Current internet connectivity" :value="$report?->internetStatus" :options="Digital::INTERNET" x-model="internetState" @change="if (['none', 'unknown'].includes(internetState)) connectionRows = []" />
                <x-digital-select name="lanStatus" label="Internal wired network (LAN)" :value="$report?->lanStatus" :options="Digital::NETWORK" />
                <x-digital-select name="wifiStatus" label="Wireless network (Wi-Fi)" :value="$report?->wifiStatus" :options="Digital::NETWORK" />
            </div>
            <div x-show="['active', 'inactive', 'intermittent'].includes(internetState)" class="space-y-4">
                <template x-for="(connection, index) in connectionRows" :key="index">
                    <fieldset class="border border-slate-200 rounded-xl p-4 space-y-3">
                        <legend class="px-2 font-semibold text-sm" x-text="'Connection ' + (index + 1)"></legend>
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3">
                            <label class="text-xs font-bold text-slate-600">Type *<select :name="'connections[' + index + '][type]'" x-model="connection.type" required class="zems-input mt-1"><option value="">Select type</option><option value="fibre">Fibre</option><option value="adsl">ADSL</option><option value="4g">4G</option><option value="5g">5G</option><option value="satellite">Satellite</option><option value="other">Other</option></select></label>
                            <label class="text-xs font-bold text-slate-600">Provider *<input :name="'connections[' + index + '][provider]'" x-model="connection.provider" required maxlength="100" placeholder="e.g. SLT / Dialog" class="zems-input mt-1"></label>
                            <label class="text-xs font-bold text-slate-600">Data allowance<input :name="'connections[' + index + '][capacity]'" x-model="connection.capacity" maxlength="100" placeholder="e.g. 100 GB / Unlimited" class="zems-input mt-1"></label>
                            <label class="text-xs font-bold text-slate-600">Monthly fee (LKR)<input type="number" min="0" max="99999999.99" step="0.01" :name="'connections[' + index + '][monthlyFee]'" x-model="connection.monthlyFee" class="zems-input mt-1"></label>
                            <label class="text-xs font-bold text-slate-600">Speed (Mbps)<input type="number" min="0" max="100000" step="0.01" :name="'connections[' + index + '][speedMbps]'" x-model="connection.speedMbps" class="zems-input mt-1"></label>
                        </div>
                        <button type="button" @click="connectionRows.splice(index, 1)" class="text-sm text-rose-700 font-semibold">Remove connection</button>
                    </fieldset>
                </template>
                <div class="flex flex-wrap items-center gap-3"><button type="button" @click="connectionRows.push({type: '', provider: '', capacity: '', monthlyFee: '', speedMbps: ''})" :disabled="connectionRows.length >= 10" class="zems-btn-secondary disabled:opacity-50">+ Add connection</button><span class="text-xs text-slate-500">Up to 10 connections · <span x-text="connectionRows.length"></span> entered</span></div>
            </div>
        </section>

        <section class="zems-card-base p-4 sm:p-6 space-y-5" aria-labelledby="needs-heading">
            <h2 id="needs-heading" class="text-lg font-bold text-slate-900">04 · Priorities & remarks</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label for="priorityNeeds" class="zems-input-label">Priority needs / planned improvements</label><textarea id="priorityNeeds" name="priorityNeeds" rows="4" maxlength="5000" class="zems-input" placeholder="Describe equipment, lab or connectivity priorities...">{{ old('priorityNeeds', $report?->priorityNeeds) }}</textarea></div>
                <div><label for="notes" class="zems-input-label">Additional remarks</label><textarea id="notes" name="notes" rows="4" maxlength="10000" class="zems-input" placeholder="Funding, maintenance issues, special circumstances...">{{ old('notes', $report?->notes) }}</textarea></div>
            </div>
        </section>
        <div class="zems-card-base p-4 sm:p-6 flex flex-col sm:flex-row gap-4 sm:items-center justify-between">
            <p class="text-sm text-slate-500">Review the counts and required answers, then save this school's current report.</p>
            <button type="submit" class="zems-btn-primary justify-center shrink-0">Save infrastructure report</button>
        </div>
    </form>
</div>
@endsection
