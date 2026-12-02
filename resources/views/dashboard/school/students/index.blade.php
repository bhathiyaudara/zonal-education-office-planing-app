@extends('layouts.dashboard')

@section('title', 'Manage Students & Subject Analytics')

@section('content')
<div class="space-y-6 animate-fade-in">
    {{-- Header --}}
    <div class="zems-header">
        <div class="flex items-center justify-between w-full flex-wrap gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 bg-white/20 rounded-full flex items-center justify-center backdrop-blur-sm shrink-0">
                    <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                </div>
                <div>
                    <h1 class="zems-header-title">Student & Subject Analytics ({{ date('Y') }})</h1>
                    <p class="zems-header-subtitle">Manage grade-wise classes, O/L basket subjects, and A/L streams for {{ $school->name }}</p>
                </div>
            </div>

            <a href="{{ route('dashboard') }}" class="zems-btn-header">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                <span>Back to Overview</span>
            </a>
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

    @include('dashboard.partials.student-subject-analytics', [
        'countsUpdateUrl' => route('school.students.update'),
        'subjectStatsSaveUrl' => route('school.subject-statistics.save'),
    ])
</div>
@endsection
