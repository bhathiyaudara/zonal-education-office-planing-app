@extends('layouts.dashboard')

@section('title', 'Edit School Profile')

@section('content')
<div class="space-y-6 animate-fade-in">
    {{-- Header --}}
    <div class="zems-header">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 bg-white/20 rounded-full flex items-center justify-center backdrop-blur-sm shrink-0">
                <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
            </div>
            <div>
                <h1 class="zems-header-title">Edit School Information</h1>
                <p class="zems-header-subtitle">Update your school's details and contact information.</p>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 text-emerald-900 border border-emerald-200 p-4 rounded-xl flex items-center gap-3">
            <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <p class="text-sm font-medium">{{ session('success') }}</p>
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-50 text-red-900 border border-red-200 p-4 rounded-xl">
            <p class="text-sm font-bold mb-1">Please fix the following errors before saving:</p>
            <ul class="list-disc list-inside text-xs space-y-0.5 text-red-700">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $currentSchoolType = old('schoolType', $school->schoolType);
        $standardSchoolTypes = ['1AB', '1C', 'Type II', 'Type III'];
        $currentGnDivision = old('gnDivision', $school->gnDivision);
        $gnGroups = \App\Models\School::gnDivisionGroups();
        $knownGnValues = collect($gnGroups)->flatMap(fn($items) => array_keys($items))->all();
    @endphp

    {{-- Form --}}
    <form method="POST" action="{{ route('school.profile.update') }}" class="zems-card-base p-6 md:p-8 space-y-6">
        @csrf
        @method('PUT')

        <div>
            <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider mb-4 border-b border-slate-100 pb-2">Basic School Details & Classification</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="zems-input-label">School Name <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $school->name) }}" required class="zems-input">
                    @error('name') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="zems-input-label">CENSUS No</label>
                    <input type="text" name="censusNo" value="{{ old('censusNo', $school->censusNo) }}" class="zems-input">
                    @error('censusNo') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="zems-input-label">School Type (Classification)</label>
                    <select name="schoolType" id="schoolEditType" onchange="updateSchoolEditGradeRange()" class="zems-input cursor-pointer">
                        <option value="">Select Type</option>
                        @if($currentSchoolType && !in_array($currentSchoolType, $standardSchoolTypes, true))
                            <option value="{{ $currentSchoolType }}" selected>{{ $currentSchoolType }} (Current)</option>
                        @endif
                        <optgroup label="Senior Secondary Schools (A/L)">
                            <option value="1AB" {{ $currentSchoolType == '1AB' ? 'selected' : '' }}>Type 1AB - All Streams</option>
                            <option value="1C" {{ $currentSchoolType == '1C' ? 'selected' : '' }}>Type 1C - Arts & Commerce Only</option>
                        </optgroup>
                        <optgroup label="Junior Schools">
                            <option value="Type II" {{ $currentSchoolType == 'Type II' ? 'selected' : '' }}>Type II - Junior School (Grade 1-11)</option>
                        </optgroup>
                        <optgroup label="Primary Schools">
                            <option value="Type III" {{ $currentSchoolType == 'Type III' ? 'selected' : '' }}>Type III - Primary School (Grade 1-5)</option>
                        </optgroup>
                    </select>
                    @error('schoolType') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- Grade Range --}}
                <div class="md:col-span-2 p-4 bg-emerald-50 rounded-xl border border-emerald-200">
                    <label class="block text-sm font-bold text-emerald-800 mb-3">Grade Range</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Starting Grade</label>
                            <select name="gradeStart" id="schoolEditGradeStart" onchange="updateSchoolEditInfoText()" class="zems-input cursor-pointer">
                                @for($g = 1; $g <= 13; $g++)
                                    <option value="{{ $g }}" {{ old('gradeStart', $school->gradeStart ?? 1) == $g ? 'selected' : '' }}>Grade {{ $g }}</option>
                                @endfor
                            </select>
                            @error('gradeStart') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Ending Grade</label>
                            <select name="gradeEnd" id="schoolEditGradeEnd" onchange="updateSchoolEditInfoText()" class="zems-input cursor-pointer">
                                @for($g = 1; $g <= 13; $g++)
                                    <option value="{{ $g }}" {{ old('gradeEnd', $school->gradeEnd ?? 13) == $g ? 'selected' : '' }}>Grade {{ $g }}</option>
                                @endfor
                            </select>
                            @error('gradeEnd') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <p id="schoolEditInfoText" class="text-xs text-emerald-600 mt-2">
                        This school will show grades from <strong>Grade {{ old('gradeStart', $school->gradeStart ?? 1) }}</strong> to <strong>Grade {{ old('gradeEnd', $school->gradeEnd ?? 13) }}</strong>
                    </p>
                </div>

                {{-- Address & Land Area --}}
                <div>
                    <label class="zems-input-label">Address / ලිපිනය</label>
                    <input type="text" name="address" value="{{ old('address', $school->address) }}" class="zems-input">
                    @error('address') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">School Land Area / ඉඩම් ප්‍රමාණය</label>
                    <input type="text" name="landArea" value="{{ old('landArea', $school->landArea) }}" placeholder="e.g. 2 Acres 1 Rood 15 Perches" class="zems-input">
                    @error('landArea') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div>
            <h2 class="text-sm font-bold text-slate-800 uppercase tracking-wider mb-4 border-b border-slate-100 pb-2">Location, Divisions & Geographic Coordinates</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- School Difficulty & Education Division --}}
                <div>
                    <label class="zems-input-label">School Difficulty Category / දුෂ්කරතා වර්ගීකරණය</label>
                    <select name="difficultyCategory" class="zems-input cursor-pointer font-semibold">
                        <option value="">Select Difficulty Category</option>
                        <option value="Very Convenient" {{ old('difficultyCategory', $school->difficultyCategory) == 'Very Convenient' ? 'selected' : '' }}>Very Convenient (ඉතා පහසු)</option>
                        <option value="Convenient" {{ old('difficultyCategory', $school->difficultyCategory) == 'Convenient' ? 'selected' : '' }}>Convenient (පහසු)</option>
                        <option value="Difficult" {{ old('difficultyCategory', $school->difficultyCategory) == 'Difficult' ? 'selected' : '' }}>Difficult (දුෂ්කර)</option>
                        <option value="Very Difficult" {{ old('difficultyCategory', $school->difficultyCategory) == 'Very Difficult' ? 'selected' : '' }}>Very Difficult (ඉතා දුෂ්කර)</option>
                    </select>
                    @error('difficultyCategory') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">Education Division / අධ්‍යාපන කොට්ඨාසය</label>
                    <select name="eduDivision" class="zems-input cursor-pointer">
                        <option value="">Select Division</option>
                        <option value="Wilgamuwa" {{ old('eduDivision', $school->eduDivision) == 'Wilgamuwa' ? 'selected' : '' }}>Wilgamuwa (විල්ගමුව)</option>
                        <option value="Laggala" {{ old('eduDivision', $school->eduDivision) == 'Laggala' ? 'selected' : '' }}>Laggala (ලග්ගල)</option>
                    </select>
                    @error('eduDivision') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- DS Division & Grama Niladhari Division --}}
                <div>
                    <label class="zems-input-label">Divisional Secretariat (DSD) / ප්‍රාදේශීය ලේකම් කොට්ඨාසය</label>
                    <select name="dsDivision" class="zems-input cursor-pointer font-semibold">
                        <option value="">Select DS Division</option>
                        <option value="Wilgamuwa" {{ old('dsDivision', $school->dsDivision) == 'Wilgamuwa' ? 'selected' : '' }}>Wilgamuwa (විල්ගමුව)</option>
                        <option value="Laggala-Pallegama" {{ old('dsDivision', $school->dsDivision) == 'Laggala-Pallegama' ? 'selected' : '' }}>Laggala-Pallegama (ලග්ගල පල්ලේගම)</option>
                    </select>
                    @error('dsDivision') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">Grama Niladhari Division (GND) / ග්‍රාම නිලධාරී වසම</label>
                    <select name="gnDivision" class="zems-input cursor-pointer">
                        <option value="">Select GN Division</option>
                        @if($currentGnDivision && !in_array($currentGnDivision, $knownGnValues, true))
                            <option value="{{ $currentGnDivision }}" selected>{{ $currentGnDivision }}</option>
                        @endif
                        @foreach($gnGroups as $groupLabel => $divisions)
                            <optgroup label="{{ $groupLabel }}">
                                @foreach($divisions as $val => $label)
                                    <option value="{{ $val }}" {{ $currentGnDivision == $val ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('gnDivision') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- Geographic Coordinates --}}
                <div>
                    <label class="zems-input-label">Latitude / අක්ෂාංශය</label>
                    <input type="number" step="any" name="latitude" value="{{ old('latitude', $school->latitude) }}" placeholder="e.g. 7.7123456" class="zems-input">
                    @error('latitude') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">Longitude / දේශාංශය</label>
                    <input type="number" step="any" name="longitude" value="{{ old('longitude', $school->longitude) }}" placeholder="e.g. 80.9123456" class="zems-input">
                    @error('longitude') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div class="md:col-span-2">
                    <label class="zems-input-label">Education Zone / අධ්‍යාපන කලාපය</label>
                    <input type="text" name="eduZone" value="{{ old('eduZone', $school->eduZone ?? 'Wilgamuwa') }}" class="zems-input">
                    @error('eduZone') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div>
            <h2 class="text-sm font-bold text-blue-600 uppercase tracking-wider mb-4 border-b border-slate-100 pb-2">Contact & Principal Information</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="zems-input-label">School Email</label>
                    <input type="email" name="email" value="{{ old('email', $school->email) }}" class="zems-input">
                    @error('email') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">School Phone</label>
                    <input type="text" name="contactNumber" value="{{ old('contactNumber', $school->contactNumber) }}" class="zems-input">
                    @error('contactNumber') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">Principal's Name</label>
                    <input type="text" name="principalName" value="{{ old('principalName', $school->principalName) }}" class="zems-input">
                    @error('principalName') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">Principal's NIC</label>
                    <input type="text" name="principalNic" value="{{ old('principalNic', $school->principalNic) }}" class="zems-input">
                    @error('principalNic') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">Principal's Mobile</label>
                    <input type="text" name="principalMobile" value="{{ old('principalMobile', $school->principalMobile) }}" class="zems-input">
                    @error('principalMobile') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="zems-input-label">Sanctioned Positions</label>
                    <input type="number" name="sanctionedPositions" min="0" value="{{ old('sanctionedPositions', $school->sanctionedPositions) }}" class="zems-input">
                    @error('sanctionedPositions') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        <div class="pt-6 border-t border-slate-100 flex justify-end gap-3">
            <a href="{{ route('dashboard') }}" class="zems-btn-secondary">Cancel</a>
            <button type="submit" class="zems-btn-primary px-8">
                <svg class="w-4 h-4 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                Update Record
            </button>
        </div>
    </form>
</div>

<script>
    function updateSchoolEditGradeRange() {
        const type = document.getElementById('schoolEditType').value;
        const gradeStart = document.getElementById('schoolEditGradeStart');
        const gradeEnd = document.getElementById('schoolEditGradeEnd');

        if (type === '1AB' || type === '1C') {
            gradeEnd.value = 13;
        } else if (type === 'Type II') {
            gradeStart.value = 1;
            gradeEnd.value = 11;
        } else if (type === 'Type III') {
            gradeStart.value = 1;
            gradeEnd.value = 5;
        }
        updateSchoolEditInfoText();
    }

    function updateSchoolEditInfoText() {
        const startSelect = document.getElementById('schoolEditGradeStart');
        const endSelect = document.getElementById('schoolEditGradeEnd');
        const start = parseInt(startSelect.value, 10) || 1;
        let end = parseInt(endSelect.value, 10) || 13;

        if (end < start) {
            end = start;
            endSelect.value = String(start);
        }

        Array.from(endSelect.options).forEach(opt => {
            opt.disabled = parseInt(opt.value, 10) < start;
        });

        const textElement = document.getElementById('schoolEditInfoText');
        if (textElement) {
            textElement.innerHTML = `This school will show grades from <strong>Grade ${start}</strong> to <strong>Grade ${end}</strong> in Manage Students and Enter Student Counts.`;
        }
    }

    document.addEventListener('DOMContentLoaded', updateSchoolEditInfoText);
</script>
@endsection
