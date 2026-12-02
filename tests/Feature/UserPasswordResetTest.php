<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserPasswordResetTest extends TestCase
{
    protected User $superAdmin;
    protected User $zonalAdmin;
    protected User $schoolAdmin;
    protected User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('school', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->boolean('isActive')->default(true);
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('user', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->string('schoolId')->nullable();
            $table->boolean('isActive')->default(true);
            $table->string('image')->nullable();
            $table->timestamp('createdAt')->nullable();
            $table->timestamp('updatedAt')->nullable();
        });

        Schema::create('auditlog', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('userId');
            $table->string('userEmail');
            $table->string('action');
            $table->string('resourceType');
            $table->string('resourceId');
            $table->text('details');
            $table->timestamp('createdAt')->nullable();
        });

        $this->superAdmin = User::create([
            'id' => 'u-super-1',
            'name' => 'Main Super Admin',
            'email' => 'super@zeowilgamuwa.lk',
            'password' => Hash::make('oldpass1'),
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $this->zonalAdmin = User::create([
            'id' => 'u-zonal-1',
            'name' => 'Zonal Admin',
            'email' => 'zonal@zeowilgamuwa.lk',
            'password' => Hash::make('oldpass2'),
            'role' => User::ROLE_ZONAL_ADMIN,
        ]);

        $this->schoolAdmin = User::create([
            'id' => 'u-school-1',
            'name' => 'School Principal',
            'email' => 'principal@zeowilgamuwa.lk',
            'password' => Hash::make('oldpass3'),
            'role' => User::ROLE_SCHOOL_ADMIN,
        ]);

        $this->teacher = User::create([
            'id' => 'u-teacher-1',
            'name' => 'Teacher One',
            'email' => 'teacher@zeowilgamuwa.lk',
            'password' => Hash::make('oldpass4'),
            'role' => User::ROLE_TEACHER,
        ]);
    }

    public function test_generate_secure_password_meets_complexity_requirements(): void
    {
        $password = User::generateSecurePassword(12);

        $this->assertSame(12, strlen($password));
        $this->assertMatchesRegularExpression('/[A-Z]/', $password);
        $this->assertMatchesRegularExpression('/[a-z]/', $password);
        $this->assertMatchesRegularExpression('/[0-9]/', $password);
        $this->assertMatchesRegularExpression('/[@#$%&*!]/', $password);
    }

    public function test_super_admin_can_manually_reset_and_auto_generate_passwords_for_anyone(): void
    {
        $this->actingAs($this->superAdmin);

        // Manual reset for teacher
        $resManual = $this->post(route('zonal.users.reset-password', $this->teacher->id), [
            'mode' => 'manual',
            'password' => 'CustomPass#2026',
        ]);
        $resManual->assertRedirect();
        $resManual->assertSessionHas('success');
        $resManual->assertSessionHas('password_reset_result', function ($cred) {
            return $cred['email'] === 'teacher@zeowilgamuwa.lk' && $cred['password'] === 'CustomPass#2026';
        });
        $this->assertTrue(Hash::check('CustomPass#2026', $this->teacher->fresh()->password));

        // Auto-generate reset for school admin and another super admin
        foreach ([$this->schoolAdmin, $this->zonalAdmin, $this->superAdmin] as $target) {
            $resGen = $this->postJson(route('zonal.users.reset-password', $target->id), [
                'mode' => 'generate',
            ]);
            $resGen->assertOk()->assertJson(['success' => true]);
            $generated = $resGen->json('password');
            $this->assertNotEmpty($generated);
            $this->assertGreaterThanOrEqual(8, strlen($generated));
            $this->assertTrue(Hash::check($generated, $target->fresh()->password));

            // Audit log must record RESET_USER_PASSWORD without storing plaintext password
            $log = AuditLog::where('action', 'RESET_USER_PASSWORD')
                ->where('resourceId', $target->id)
                ->latest('createdAt')
                ->first();
            $this->assertNotNull($log);
            $this->assertStringNotContainsString($generated, json_encode($log->details));
        }
    }

    public function test_zonal_admin_can_reset_non_super_users_but_cannot_reset_super_admin(): void
    {
        $this->actingAs($this->zonalAdmin);

        $resAllowed = $this->postJson(route('zonal.users.reset-password', $this->schoolAdmin->id), [
            'mode' => 'generate',
        ]);
        $resAllowed->assertOk()->assertJson(['success' => true]);
        $this->assertTrue(Hash::check($resAllowed->json('password'), $this->schoolAdmin->fresh()->password));

        $resForbidden = $this->postJson(route('zonal.users.reset-password', $this->superAdmin->id), [
            'mode' => 'generate',
        ]);
        $resForbidden->assertForbidden();
        $this->assertTrue(Hash::check('oldpass1', $this->superAdmin->fresh()->password));
    }

    public function test_non_admin_users_cannot_reset_passwords(): void
    {
        foreach ([$this->schoolAdmin, $this->teacher] as $actor) {
            $this->actingAs($actor);
            $res = $this->post(route('zonal.users.reset-password', $this->teacher->id), [
                'mode' => 'generate',
            ]);
            $res->assertRedirect(route('dashboard'));
            $this->assertTrue(Hash::check('oldpass4', $this->teacher->fresh()->password));
        }
    }

    public function test_users_index_page_renders_reset_password_ui_and_role_filter(): void
    {
        $this->actingAs($this->superAdmin);

        $res = $this->get(route('zonal.users'));
        $res->assertOk();
        $res->assertSee('Reset Password');
        $res->assertSee('Reset / Generate Password');
        $res->assertSee('Auto-Generate &amp; Reset Now', false);
        $res->assertSee('All Roles');
    }
}
