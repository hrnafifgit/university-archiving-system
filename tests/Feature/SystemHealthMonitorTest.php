<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SystemHealthMonitorTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_can_view_system_health_run_tasks_and_manage_failed_jobs(): void
    {
        $this->actingAsSuperAdmin();

        $this->get(route('maintenance.system.index'))
            ->assertStatus(200)
            ->assertSee('مراقب صحة النظام')
            ->assertSee('pg_trgm')
            ->assertSee('uas:alerts-scan');

        // تشغيل مهام الصيانة المسموحة
        $this->post(route('maintenance.system.run'), ['task' => 'clear_cache'])
            ->assertRedirect(route('maintenance.system.index'))
            ->assertSessionHas('success');

        $this->post(route('maintenance.system.run'), ['task' => 'alerts_scan'])
            ->assertRedirect(route('maintenance.system.index'))
            ->assertSessionHas('success');

        // محاكاة سجل مهمة فاشلة وإفراغها
        DB::table('failed_jobs')->insert([
            'uuid' => Str::uuid()->toString(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\SampleTestJob']),
            'exception' => "RuntimeException: Simulated failure\nStack trace",
            'failed_at' => now(),
        ]);

        $this->get(route('maintenance.system.index'))
            ->assertStatus(200)
            ->assertSee('Simulated failure');

        $this->post(route('maintenance.system.flush_failed'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals(0, DB::table('failed_jobs')->count());
    }

    public function test_non_system_admin_cannot_access_system_health_monitor(): void
    {
        $univAdmin = $this->createScopedUser('university', 'ACADEMIC_AFFAIRS_MANAGER');
        $this->actingAsAppUser($univAdmin);

        $this->get(route('maintenance.system.index'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');

        $this->getJson(route('maintenance.system.index'))
            ->assertStatus(403);
    }
}
