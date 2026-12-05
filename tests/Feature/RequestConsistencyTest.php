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

// Kasus uji SHF_CHG_005: pengajuan di hari yang sama dan persetujuan yang macet di tahap Leader.
class RequestConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private Role $supervisorRole;
    private Role $leaderRole;
    private Role $karyawanRole;
    private MasterShift $pagi;
    private MasterShift $siang;
    private LeaveType $sakit;
    private string $date;
    private Employee $spv;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supervisorRole = Role::create(['name' => Role::SUPERVISOR]);
        $this->leaderRole     = Role::create(['name' => Role::LEADER]);
        $this->karyawanRole   = Role::create(['name' => Role::KARYAWAN]);
        $this->pagi  = MasterShift::create(['name' => 'Pagi', 'start_date' => '09:00:00', 'end_date' => '15:00:00']);
        $this->siang = MasterShift::create(['name' => 'Siang', 'start_date' => '15:00:00', 'end_date' => '21:00:00']);
        $this->sakit = LeaveType::create(['name' => 'Sakit']);
        $this->date  = today()->addDay()->toDateString();

        $this->spv = $this->makeEmployee($this->supervisorRole, 'Supervisor', 'Juandi', 'spv@example.com', '1');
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

    private function schedule(Employee $employee, MasterShift $shift): void
    {
        $this->actingAs($this->spv->user)->post(route('jadwal.store'), [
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

    private function submitSwap(Employee $from, Employee $with)
    {
        return $this->actingAs($from->user)->post(route('pengajuan.store'), [
            'jenis'             => 'tukar',
            'detail_id'         => $this->detail($from)->id,
            'partner_detail_id' => $this->detail($with)->id,
            'reason'            => 'Ada keperluan keluarga di pagi hari.',
        ]);
    }

    private function decide(User $user, ShiftRequest $request, string $keputusan)
    {
        return $this->actingAs($user)->post(route('pengajuan.decide', $request), ['keputusan' => $keputusan]);
    }

    public function test_pengajuan_kedua_di_jadwal_yang_sama_ditolak_saat_yang_pertama_menunggu(): void
    {
        $cook = $this->makeEmployee($this->karyawanRole, 'Cook', 'Kaisar', 'kaisar@example.com', '2');
        $this->schedule($cook, $this->pagi);

        $this->izin($cook)->assertSessionHas('notice', 'Pengajuan berhasil dikirim.');
        $this->izin($cook)->assertSessionHas('error', 'Jadwal ini sudah punya pengajuan yang menunggu.');

        $this->assertSame(1, ShiftRequest::count());
    }

    public function test_pengajuan_kedua_di_jadwal_yang_sama_ditolak_setelah_izin_disetujui(): void
    {
        // Izin Supervisor langsung disetujui, tetapi tetap tidak boleh diajukan dua kali untuk hari yang sama.
        $this->schedule($this->spv, $this->pagi);

        $this->izin($this->spv)->assertSessionHas('notice', 'Pengajuan izin berhasil dikirim dan langsung disetujui.');
        $this->izin($this->spv)->assertSessionHas('error', 'Jadwal ini sudah punya izin yang disetujui.');

        $this->assertSame(1, ShiftRequest::count());
    }

    public function test_rekan_yang_izinnya_sudah_disetujui_tidak_bisa_dipilih_untuk_tukar(): void
    {
        $a = $this->makeEmployee($this->karyawanRole, 'Cook', 'Kaisar', 'a@example.com', '2');
        $b = $this->makeEmployee($this->karyawanRole, 'Cook', 'Rahma', 'b@example.com', '3');
        $this->schedule($a, $this->pagi);
        $this->schedule($b, $this->siang);

        // Izin B disetujui Supervisor (tidak ada Leader di divisi ini, jadi langsung ke Supervisor).
        $this->izin($b);
        $izin = ShiftRequest::latest('id')->firstOrFail();
        $this->decide($this->spv->user, $izin, 'setujui');
        $this->assertSame(RequestStatus::Disetujui, $izin->fresh()->status);

        $this->submitSwap($a, $b)
            ->assertSessionHas('error', 'Rekan yang dipilih sudah punya izin yang disetujui pada tanggal itu.');

        $this->assertSame(1, ShiftRequest::count());
    }

    public function test_rekan_yang_satu_satunya_leader_tidak_membuat_persetujuan_macet(): void
    {
        $a = $this->makeEmployee($this->karyawanRole, 'Cook', 'Kaisar', 'a@example.com', '2');
        $leader = $this->makeEmployee($this->leaderRole, 'Cook', 'Fatah', 'leader@example.com', '3');
        $this->schedule($a, $this->pagi);
        $this->schedule($leader, $this->siang); // Leader tanpa tanda Leader shift, jadi boleh menjadi rekan

        $aSchedule = $this->detail($a)->id_schedule;
        $leaderSchedule = $this->detail($leader)->id_schedule;

        $this->submitSwap($a, $leader)->assertSessionHas('notice', 'Pengajuan berhasil dikirim.');
        $request = ShiftRequest::latest('id')->firstOrFail();

        // Rekan (satu-satunya Leader divisi) menyetujui, lalu giliran Supervisor, bukan menunggu Leader.
        $this->decide($leader->user, $request, 'setujui')->assertSessionHas('notice');
        $this->assertSame(RequestStatus::Menunggu, $request->fresh()->status);

        $this->decide($this->spv->user, $request, 'setujui')->assertSessionHas('notice');

        $this->assertSame(RequestStatus::Disetujui, $request->fresh()->status);
        $this->assertSame($leaderSchedule, $this->detail($a)->id_schedule);
        $this->assertSame($aSchedule, $this->detail($leader)->id_schedule);
    }
}
