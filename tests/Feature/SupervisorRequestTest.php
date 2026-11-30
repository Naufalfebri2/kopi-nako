<?php

namespace Tests\Feature;

use App\Enums\EmployeeStatus;
use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\Job;
use App\Models\LeaveType;
use App\Models\MasterShift;
use App\Models\Role;
use App\Models\ShiftRequest;
use App\Models\ShiftScheduleDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupervisorRequestTest extends TestCase
{
    use RefreshDatabase;

    private Role $supervisorRole;
    private Role $karyawanRole;
    private MasterShift $pagi;
    private MasterShift $siang;
    private LeaveType $sakit;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supervisorRole = Role::create(['name' => Role::SUPERVISOR]);
        $this->karyawanRole   = Role::create(['name' => Role::KARYAWAN]);
        $this->pagi  = MasterShift::create(['name' => 'Pagi', 'start_date' => '09:00:00', 'end_date' => '15:00:00']);
        $this->siang = MasterShift::create(['name' => 'Siang', 'start_date' => '15:00:00', 'end_date' => '21:00:00']);
        $this->sakit = LeaveType::create(['name' => 'Sakit']);
        $this->date  = today()->addDay()->toDateString();
    }

    private function makeEmployee(Role $role, string $job, string $name, string $email, string $nik): Employee
    {
        $user = User::create([
            'name' => $name, 'email' => $email, 'password' => 'password123', 'id_role' => $role->id,
        ]);

        return Employee::create([
            'nik' => $nik, 'id_user' => $user->id,
            'job_id' => Job::firstOrCreate(['name' => $job])->id,
            'no_phone' => '081200000000', 'status' => EmployeeStatus::Aktif,
        ]);
    }

    private function schedule(Employee $by, Employee $employee, MasterShift $shift): void
    {
        $this->actingAs($by->user)->post(route('jadwal.store'), [
            'employee_id' => $employee->id,
            'shift_id'    => $shift->id,
            'date'        => $this->date,
        ]);
    }

    private function detail(Employee $employee): ShiftScheduleDetail
    {
        return ShiftScheduleDetail::where('id_employee', $employee->id)->firstOrFail();
    }

    private function izin(Employee $employee)
    {
        return $this->actingAs($employee->user)->post(route('pengajuan.store'), [
            'jenis'     => 'izin',
            'detail_id' => $this->detail($employee)->id,
            'leave_id'  => $this->sakit->id,
            'reason'    => 'Ada keperluan keluarga di pagi hari.',
        ]);
    }

    public function test_izin_supervisor_langsung_disetujui(): void
    {
        $spv = $this->makeEmployee($this->supervisorRole, 'Supervisor', 'Juandi', 'spv@example.com', '1');
        $this->schedule($spv, $spv, $this->pagi);

        $this->izin($spv)->assertSessionHas('notice', 'Pengajuan izin berhasil dikirim dan langsung disetujui.');

        $request = ShiftRequest::latest('id')->firstOrFail();

        $this->assertSame(RequestStatus::Disetujui, $request->status);
        $this->assertSame(1, $request->logs()->count());
        $this->assertSame($spv->user->id, (int) $request->logs()->first()->approve_by);
    }

    public function test_izin_karyawan_tetap_menunggu(): void
    {
        $spv = $this->makeEmployee($this->supervisorRole, 'Supervisor', 'Juandi', 'spv@example.com', '1');
        $cook = $this->makeEmployee($this->karyawanRole, 'Cook', 'Kaisar', 'kaisar@example.com', '2');
        $this->schedule($spv, $cook, $this->pagi);

        $this->izin($cook)->assertSessionHas('notice', 'Pengajuan berhasil dikirim.');

        $this->assertSame(RequestStatus::Menunggu, ShiftRequest::latest('id')->firstOrFail()->status);
    }

    public function test_supervisor_tunggal_tidak_bisa_tukar_shift(): void
    {
        $spv = $this->makeEmployee($this->supervisorRole, 'Supervisor', 'Juandi', 'spv@example.com', '1');
        $this->schedule($spv, $spv, $this->pagi);

        $this->actingAs($spv->user)->get(route('pengajuan.index'))
            ->assertOk()
            ->assertViewHas('swapAvailable', false);

        // Dikirim manual pun ditolak oleh server.
        $this->post(route('pengajuan.store'), [
            'jenis'             => 'tukar',
            'detail_id'         => $this->detail($spv)->id,
            'partner_detail_id' => 999,
            'reason'            => 'Ada keperluan keluarga di pagi hari.',
        ])->assertSessionHas('error', 'Tukar shift belum tersedia karena hanya ada satu Supervisor aktif.');

        $this->assertSame(0, ShiftRequest::count());
    }

    public function test_tukar_shift_antar_supervisor_final_setelah_rekan_setuju(): void
    {
        $a = $this->makeEmployee($this->supervisorRole, 'Supervisor', 'Juandi', 'a@example.com', '1');
        $b = $this->makeEmployee($this->supervisorRole, 'Supervisor', 'Budi', 'b@example.com', '2');
        $this->schedule($a, $a, $this->pagi);
        $this->schedule($a, $b, $this->siang);

        $aSchedule = $this->detail($a)->id_schedule;
        $bSchedule = $this->detail($b)->id_schedule;

        $this->actingAs($a->user)->get(route('pengajuan.index'))->assertViewHas('swapAvailable', true);

        $this->post(route('pengajuan.store'), [
            'jenis'             => 'tukar',
            'detail_id'         => $this->detail($a)->id,
            'partner_detail_id' => $this->detail($b)->id,
            'reason'            => 'Ada keperluan keluarga di pagi hari.',
        ])->assertSessionHas('notice', 'Pengajuan berhasil dikirim.');

        $request = ShiftRequest::latest('id')->firstOrFail();
        $this->assertSame(RequestStatus::Menunggu, $request->status);

        // Pengaju tidak bisa memutuskan sendiri.
        $this->post(route('pengajuan.decide', $request), ['keputusan' => 'setujui'])->assertForbidden();

        // Persetujuan rekan Supervisor langsung final: jadwal tertukar dan status Disetujui.
        $this->actingAs($b->user)->post(route('pengajuan.decide', $request), ['keputusan' => 'setujui'])
            ->assertSessionHas('notice');

        $this->assertSame(RequestStatus::Disetujui, $request->fresh()->status);
        $this->assertSame($bSchedule, $this->detail($a)->id_schedule);
        $this->assertSame($aSchedule, $this->detail($b)->id_schedule);

        // Stepper: tahap Keputusan Supervisor dilewati.
        $steps = $this->actingAs($a->user)->get(route('pengajuan.show', $request))->viewData('steps');
        $this->assertSame('skipped', end($steps)['state']);
    }
}
