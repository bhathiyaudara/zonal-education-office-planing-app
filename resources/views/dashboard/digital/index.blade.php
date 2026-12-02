@extends('layouts.dashboard')
@section('title', 'Digital Infrastructure Overview')
@section('content')
@php
    use App\Models\DigitalInfrastructure as Digital;
    $contextQuery = array_filter($filters, fn($value, $key) => $key !== 'need' && $value !== '' && $value !== null, ARRAY_FILTER_USE_BOTH);
    $cards = ['all' => 'Schools in view', 'unreported' => 'Not yet reported', 'no_smartboards' => 'No smartboards', 'no_devices' => 'No digital devices', 'insufficient' => 'Insufficient devices', 'needs_lab' => 'Labs required', 'no_internet' => 'Without active internet', 'fibre' => 'Fibre connected'];
@endphp
<div class="space-y-6 min-w-0">
    <div class="zems-header">
        <div class="min-w-0"><p class="text-xs uppercase tracking-wider font-bold text-blue-100 mb-2">Zonal planning · school technology census</p><h1 class="zems-header-title">Digital Infrastructure</h1><p class="zems-header-subtitle">Find equipment gaps, plan computer labs, and track connectivity across your schools.</p></div>
        <div class="flex flex-wrap gap-2 shrink-0">
            <a href="{{ route('zonal.digital.export', array_merge($filters, ['format' => 'detail'])) }}" class="zems-btn-header">Export school data</a>
            <a href="{{ route('zonal.digital.export', array_merge($contextQuery, ['format' => 'summary'])) }}" class="zems-btn-header">Export grade summary</a>
        </div>
    </div>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        @foreach($cards as $key => $label)
        <a href="{{ route('zonal.digital.index', array_merge($contextQuery, ['need' => $key])) }}" class="zems-card-base p-4 sm:p-5 hover:border-blue-400 transition {{ $filters['need'] === $key ? 'ring-2 ring-blue-500' : '' }}" @if($filters['need'] === $key) aria-current="page" @endif>
            <p class="text-xs font-semibold text-slate-500">{{ $label }}</p><p class="text-3xl font-black text-slate-900 mt-2">{{ $counts[$key] }}</p><p class="text-xs text-blue-600 mt-2 font-semibold">View schools →</p>
        </a>
        @endforeach
    </div>
    <div class="rounded-xl bg-blue-50 border border-blue-100 p-4 text-sm text-blue-900">
        <strong>{{ $counts['all'] - $counts['unreported'] }} of {{ $counts['all'] }} schools reported.</strong> Missing submissions are tracked separately and never counted as zero equipment. “No digital devices” means no desktops, laptops, all-in-ones, tablets, smartboards or projectors, working or faulty.
    </div>

    <form method="GET" action="{{ route('zonal.digital.index') }}" class="zems-card-base p-4 sm:p-6 space-y-4">
        <h2 class="font-bold text-slate-900">Find schools & collection priorities</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
            <div><label for="digital-search" class="zems-input-label">School name / census number</label><input id="digital-search" type="search" name="search" value="{{ $filters['search'] }}" maxlength="191" placeholder="Search schools..." class="zems-input"></div>
            <div><label for="division" class="zems-input-label">Education division</label><select id="division" name="division" class="zems-input"><option value="">All divisions</option>@foreach($divisions as $division)<option value="{{ $division }}" @selected($filters['division'] === $division)>{{ $division }}</option>@endforeach</select></div>
            <div><label for="schoolType" class="zems-input-label">School type</label><select id="schoolType" name="schoolType" class="zems-input"><option value="">All school types</option>@foreach($schoolTypes as $type)<option value="{{ $type }}" @selected($filters['schoolType'] === $type)>{{ $type }}</option>@endforeach</select></div>
            <div><label for="gradeBand" class="zems-input-label">Grade range</label><select id="gradeBand" name="gradeBand" class="zems-input"><option value="">All grade ranges</option>@foreach(\App\Http\Controllers\DigitalInfrastructureController::GRADE_BANDS as $band)<option value="{{ $band }}" @selected($filters['gradeBand'] === $band)>{{ $band === 'other' ? 'Other / not recorded' : 'Grades '.$band }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label for="need" class="zems-input-label">Infrastructure filter</label><select id="need" name="need" class="zems-input">@foreach(Digital::FILTERS as $key => $label)<option value="{{ $key }}" @selected($filters['need'] === $key)>{{ $label }}</option>@endforeach</select></div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <label class="flex gap-2 text-sm items-center text-slate-600"><input type="checkbox" name="include_inactive" value="1" @checked($filters['include_inactive']) class="rounded border-slate-300">Include inactive schools</label>
            <div class="flex gap-2"><a href="{{ route('zonal.digital.index') }}" class="zems-btn-secondary">Clear filters</a><button type="submit" class="zems-btn-primary">Apply filters</button></div>
        </div>
    </form>

    <section class="zems-card-base overflow-hidden" aria-labelledby="school-list-heading">
        <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-wrap gap-2 items-center justify-between"><div><h2 id="school-list-heading" class="font-bold text-lg text-slate-900">{{ Digital::FILTERS[$filters['need']] }}</h2><p class="text-sm text-slate-500 mt-1">{{ $schools->total() }} schools · Open a school to collect or update its report.</p></div><span class="text-xs text-slate-500">Device figures below show working units</span></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th scope="col" class="p-4 min-w-[240px]">School</th><th scope="col" class="p-4">Devices</th><th scope="col" class="p-4">Smartboards</th><th scope="col" class="p-4 min-w-[140px]">Idea Hub boards (owned)</th><th scope="col" class="p-4">Sufficiency</th><th scope="col" class="p-4 min-w-[140px]">Lab / requirement</th><th scope="col" class="p-4 min-w-[150px]">Internet</th><th scope="col" class="p-4 min-w-[125px]">Report</th><th scope="col" class="p-4">Action</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($schools as $school)
                    @php($r = $school->digitalInfrastructure)
                    <tr class="hover:bg-slate-50/60">
                        <th scope="row" class="p-4 font-normal"><a href="{{ route('zonal.digital.edit', $school->id) }}" class="font-bold text-slate-900 hover:text-blue-700">{{ $school->name }}</a><p class="text-xs text-slate-500 mt-1">{{ $school->censusNo ?: 'No census number' }} · {{ $school->eduDivision }} · {{ $school->schoolType }}</p></th>
                        <td class="p-4">@if($r)<span class="font-bold text-lg">{{ $r->deviceCount('working') }}</span><p class="text-xs text-slate-400">{{ $r->deviceCount() }} owned</p>@else<span class="text-slate-400">—</span>@endif</td>
                        <td class="p-4">@if($r)<span class="font-bold">{{ $r->smartboardCount('working') }}</span><p class="text-xs text-slate-400">{{ $r->smartboardCount('faulty') }} faulty</p>@else<span class="text-slate-400">—</span>@endif</td>
                        <td class="p-4">@if($r && $r->ideaHubBoardCount() !== null)<span class="font-bold">{{ $r->ideaHubBoardCount() }}</span><p class="text-xs text-slate-500">Delivery: {{ data_get($r->ideaHubEquipment, 'delivery.boards', 0) }}</p><p class="text-xs text-slate-500">Receiving: {{ data_get($r->ideaHubEquipment, 'receiving.boards', 0) }}</p>@else<span class="text-xs text-slate-400">Not counted</span>@endif</td>
                        <td class="p-4">@if($r)<span class="text-xs font-bold rounded-lg px-2 py-1 {{ $r->deviceSufficiency === 'sufficient' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">{{ ucfirst($r->deviceSufficiency) }}</span>@else<span class="text-slate-400">—</span>@endif</td>
                        <td class="p-4">@if($r)<span>{{ Digital::LAB[$r->labStatus] }}</span>@if($r->labNeeded)<p class="text-xs text-amber-800 font-bold mt-1">Lab required</p>@endif @else<span class="text-slate-400">—</span>@endif</td>
                        <td class="p-4">@if($r)<span>{{ Digital::INTERNET[$r->internetStatus] }}</span>@if($r->hasFibre())<p class="text-xs text-blue-700 font-semibold mt-1">Fibre connection</p>@endif @else<span class="text-slate-400">—</span>@endif</td>
                        <td class="p-4">@if($r)<span class="text-xs font-semibold text-emerald-700">Reported</span><p class="text-xs text-slate-500 mt-1">{{ $r->surveyDate->format('d M Y') }}</p>@else<span class="text-xs font-semibold text-amber-800">Not yet reported</span>@endif</td>
                        <td class="p-4"><a href="{{ route('zonal.digital.edit', $school->id) }}" class="zems-btn-secondary whitespace-nowrap">{{ $r ? 'View / edit' : 'Collect data' }}</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="p-10 text-center text-slate-500">No schools match these filters. <a href="{{ route('zonal.digital.index') }}" class="text-blue-700 underline">Clear filters</a></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($schools->hasPages())<div class="p-4 border-t border-slate-100">{{ $schools->links() }}</div>@endif
    </section>

    <section class="zems-card-base overflow-hidden" aria-labelledby="summary-heading">
        <div class="p-4 sm:p-6 border-b border-slate-100"><h2 id="summary-heading" class="font-bold text-lg text-slate-900">Planning summary by grade range</h2><p class="text-sm text-slate-500 mt-1">Uses the school, division, type and grade filters above. Infrastructure filters apply to the school list and school export; this summary compares all needs within that school selection.</p></div>
        <div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-slate-50 text-xs text-slate-500"><tr><th scope="col" class="p-3">Grades</th><th scope="col" class="p-3">Schools</th><th scope="col" class="p-3">Reported</th><th scope="col" class="p-3">No smartboards</th><th scope="col" class="p-3">No devices</th><th scope="col" class="p-3">Insufficient</th><th scope="col" class="p-3">Labs required</th><th scope="col" class="p-3">No lab</th><th scope="col" class="p-3">No active internet</th><th scope="col" class="p-3">Faulty smartboards</th><th scope="col" class="p-3">1 working board</th><th scope="col" class="p-3">2+ working boards</th><th scope="col" class="p-3">Fibre</th></tr></thead><tbody class="divide-y divide-slate-100">
            @foreach($summary as $row)<tr><th scope="row" class="p-3 font-semibold whitespace-nowrap">{{ $row['gradeBand'] === 'other' ? 'Other / unknown' : $row['gradeBand'] }}</th>@foreach(array_slice($row, 1) as $value)<td class="p-3">{{ $value }}</td>@endforeach</tr>@endforeach
        </tbody></table></div>
    </section>
</div>
@endsection
