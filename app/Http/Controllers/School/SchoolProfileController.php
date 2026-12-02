<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SchoolProfileController extends Controller
{
    public function edit()
    {
        $user = Auth::user();
        $school = School::findOrFail($user->schoolId);

        return view('dashboard.school.edit', compact('school'));
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        $school = School::findOrFail($user->schoolId);

        $validated = $request->validate(School::profileValidationRules($school->id));

        $school->update($validated);

        return redirect()->route('dashboard')->with('success', 'School profile updated successfully!');
    }
}
