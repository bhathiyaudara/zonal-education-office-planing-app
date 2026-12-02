<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class School extends Model
{
    protected $table = 'school';
    protected $keyType = 'string';
    public $incrementing = false;

    const CREATED_AT = 'createdAt';
    const UPDATED_AT = 'updatedAt';

    protected $fillable = [
        'id', 'name', 'nameSinhala', 'category', 'censusNo', 'address',
        'landArea', 'difficultyCategory',
        'contactNumber', 'email', 'schoolType', 'eduZone', 'eduDivision',
        'dsDivision', 'gnDivision', 'latitude', 'longitude',
        'gradeStart', 'gradeEnd', 'sanctionedPositions', 'principalName',
        'principalNic', 'principalMobile', 'isActive',
    ];

    protected $casts = [
        'gradeStart' => 'integer',
        'gradeEnd' => 'integer',
        'sanctionedPositions' => 'integer',
        'latitude' => 'float',
        'longitude' => 'float',
        'isActive' => 'boolean',
    ];

    public function teachers()
    {
        return $this->hasMany(Teacher::class, 'schoolId');
    }

    public function users()
    {
        return $this->hasMany(User::class, 'schoolId');
    }

    public function studentCounts()
    {
        return $this->hasMany(StudentCount::class, 'schoolId');
    }



    public function buildings()
    {
        return $this->hasMany(Building::class, 'schoolId');
    }

    public function sanitation()
    {
        return $this->hasOne(SchoolSanitation::class, 'schoolId');
    }

    public function digitalInfrastructure()
    {
        return $this->hasOne(DigitalInfrastructure::class, 'schoolId');
    }

    public function getBilingualDifficultyAttribute(): ?string
    {
        $d = trim($this->difficultyCategory ?? '');
        if (!$d) return null;

        if (stripos($d, 'Very Difficult') !== false || stripos($d, 'ඉතා දුෂ්කර') !== false) {
            return 'Very Difficult (ඉතා දුෂ්කර)';
        }
        if (stripos($d, 'Very Convenient') !== false || stripos($d, 'ඉතා පහසු') !== false) {
            return 'Very Convenient (ඉතා පහසු)';
        }
        if (stripos($d, 'Difficult') !== false || stripos($d, 'දුෂ්කර') !== false) {
            return 'Difficult (දුෂ්කර)';
        }
        if (stripos($d, 'Convenient') !== false || stripos($d, 'පහසු') !== false) {
            return 'Convenient (පහසු)';
        }
        return $d;
    }

    public function getDifficultyBadgeClassAttribute(): string
    {
        $d = trim($this->difficultyCategory ?? '');
        if (stripos($d, 'Very Difficult') !== false || stripos($d, 'ඉතා දුෂ්කර') !== false) {
            return 'bg-rose-50 text-rose-700 border-rose-200';
        }
        if (stripos($d, 'Very Convenient') !== false || stripos($d, 'ඉතා පහසු') !== false) {
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        }
        if (stripos($d, 'Difficult') !== false || stripos($d, 'දුෂ්කර') !== false) {
            return 'bg-amber-50 text-amber-700 border-amber-200';
        }
        if (stripos($d, 'Convenient') !== false || stripos($d, 'පහසු') !== false) {
            return 'bg-blue-50 text-blue-700 border-blue-200';
        }
        return 'bg-slate-50 text-slate-700 border-slate-200';
    }

    public function getMaleTeachersCountAttribute(): int
    {
        return $this->teachers->filter(fn($t) => $t->is_male)->count();
    }

    public function getFemaleTeachersCountAttribute(): int
    {
        return $this->teachers->filter(fn($t) => $t->is_female)->count();
    }

    /**
     * Active numeric grade list (1..13) configured for this school.
     */
    public function gradeRange(): array
    {
        $start = max(1, min(13, (int) ($this->gradeStart ?: 1)));
        $end = max($start, min(13, (int) ($this->gradeEnd ?: 13)));

        return range($start, $end);
    }

    /**
     * Validation rules shared by Zonal Admin and School Admin school update forms.
     */
    public static function profileValidationRules(?string $ignoreSchoolId = null): array
    {
        $censusUniqueRule = 'nullable|string|max:191|unique:school,censusNo';
        if ($ignoreSchoolId) {
            $censusUniqueRule .= ',' . $ignoreSchoolId;
        }

        return [
            'name' => 'required|string|max:191',
            'censusNo' => $censusUniqueRule,
            'address' => 'nullable|string|max:191',
            'landArea' => 'nullable|string|max:191',
            'difficultyCategory' => 'nullable|string|max:100',
            'contactNumber' => 'nullable|string|max:191',
            'email' => 'nullable|email|max:191',
            'schoolType' => 'nullable|string|max:191',
            'eduZone' => 'nullable|string|max:191',
            'eduDivision' => 'nullable|string|max:191',
            'dsDivision' => 'nullable|string|max:191',
            'gnDivision' => 'nullable|string|max:191',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'principalName' => 'nullable|string|max:191',
            'principalNic' => 'nullable|string|max:191',
            'principalMobile' => 'nullable|string|max:191',
            'gradeStart' => 'nullable|integer|min:1|max:13',
            'gradeEnd' => [
                'nullable',
                'integer',
                'min:1',
                'max:13',
                function ($attribute, $value, $fail) {
                    $start = request()->input('gradeStart');
                    if ($start !== null && $start !== '' && $value !== null && $value !== '' && (int) $value < (int) $start) {
                        $fail('The ending grade must be greater than or equal to the starting grade.');
                    }
                },
            ],
            'sanctionedPositions' => 'nullable|integer|min:0',
        ];
    }

    /**
     * Grouped Grama Niladhari Divisions (GND) for Wilgamuwa Education Zone.
     */
    public static function gnDivisionGroups(): array
    {
        return [
            'Wilgamuwa DS Division (39 GN Divisions)' => [
                '80 Yaya' => '80 Yaya (E393D)',
                'Aliyawala' => 'Aliyawala (E395L)',
                'Aliwanguwa' => 'Aliwanguwa (E398G)',
                'Bathgampola' => 'Bathgampola (E395D)',
                'Dewagiriya' => 'Dewagiriya (E394F)',
                'Dunuvilapitiya' => 'Dunuvilapitiya (E398F)',
                'Gemburuoya' => 'Gemburuoya (E395K)',
                'Guruwelayaya' => 'Guruwelayaya (E394D)',
                'Handungamuwa' => 'Handungamuwa (E398)',
                'Hettipola' => 'Hettipola (E394A)',
                'Karawgahawewa' => 'Karawgahawewa (E395B)',
                'Kumbukandana' => 'Kumbukandana (E398B)',
                'Kumbukoya' => 'Kumbukoya (E398I)',
                'Lediyangala' => 'Lediyangala (E395A)',
                'Malgammana' => 'Malgammana (E395J)',
                'Maraka' => 'Maraka (E395H)',
                'Medakanda' => 'Medakanda (E398A)',
                'Mewaobey' => 'Mewaobey (E393B)',
                'Moragahaulpatha' => 'Moragahaulpatha (E395F)',
                'Nagolla' => 'Nagolla (E395E)',
                'Naminigama' => 'Naminigama (E393B)',
                'Naminioya' => 'Naminioya (E394C)',
                'Nugagolla' => 'Nugagolla (E393A)',
                'Palupitiya' => 'Palupitiya (E398H)',
                'Perakanaththa' => 'Perakanaththa (E395C)',
                'Piduruwalla' => 'Piduruwalla (E394E)',
                'Radunnewewa' => 'Radunnewewa (E395I)',
                'Rattotayaya' => 'Rattotayaya (E398E)',
                'Sonuththa' => 'Sonuththa (E393)',
                'Sulugune' => 'Sulugune (E398L)',
                'Thunhiriyawewa' => 'Thunhiriyawewa (E398C)',
                'Topwalapitiya' => 'Topwalapitiya (E398J)',
                'Uduwelwala' => 'Uduwelwala (E393C)',
                'Veheragala' => 'Veheragala (E398D)',
                'Viharagama' => 'Viharagama (E398K)',
                'Wanarawa' => 'Wanarawa (E395G)',
                'Wilgamuwa' => 'Wilgamuwa (E395)',
            ],
            'Laggala-Pallegama DS Division (37 GN Divisions)' => [
                'Akarahadiya' => 'Akarahadiya (E396B)',
                'Atanwala' => 'Atanwala',
                'Dammanthenna' => 'Dammanthenna',
                'Dasgiriya' => 'Dasgiriya',
                'Dewaladeniya' => 'Dewaladeniya',
                'Diwulgaspathana' => 'Diwulgaspathana',
                'Galgedawala' => 'Galgedawala (E396A)',
                'Gangahenwala' => 'Gangahenwala',
                'Gangala Puwakpitiya' => 'Gangala Puwakpitiya',
                'Gonawala' => 'Gonawala (E397B)',
                'Guruwela' => 'Guruwela (E397E)',
                'Halminiya' => 'Halminiya',
                'Haththotaamuna' => 'Haththotaamuna',
                'Himbiliyakada' => 'Himbiliyakada (E396C)',
                'Ilukkumbura' => 'Ilukkumbura',
                'Imaduwa' => 'Imaduwa',
                'Kahagala' => 'Kahagala',
                'Kaluganga' => 'Kaluganga',
                'Kandepitawala' => 'Kandepitawala',
                'Karandamulla' => 'Karandamulla (E397C)',
                'Kiyulewadiya' => 'Kiyulewadiya',
                'Laggala Pallegama' => 'Laggala Pallegama (E397)',
                'Lakegala' => 'Lakegala',
                'Leloya' => 'Leloya (E396)',
                'Mada Ela' => 'Mada Ela',
                'Mahalakotuwa' => 'Mahalakotuwa',
                'Maoya' => 'Maoya',
                'Miniranketiya' => 'Miniranketiya (E397D)',
                'Morathenna' => 'Morathenna',
                'Narangamuwa' => 'Narangamuwa',
                'Pitawala' => 'Pitawala',
                'Poththatawela' => 'Poththatawela',
                'Rambukoluwa' => 'Rambukoluwa',
                'Ranamure' => 'Ranamure',
                'Rathninda' => 'Rathninda',
                'Rawanagama' => 'Rawanagama (E397A)',
                'Waliwaranagolla' => 'Waliwaranagolla',
                'Wallewala' => 'Wallewala',
            ],
        ];
    }

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::ulid();
            }
        });
    }
}
