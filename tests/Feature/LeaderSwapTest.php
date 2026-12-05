<?php

namespace Tests\Feature;

use App\Enums\EmployeeStatus;
use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\Job;
use App\Models\MasterShift;
use App\Models\Role;
use App\Models\ShiftRequest;
use App\Models\ShiftScheduleDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaderSwapTest extends TestCase
{
    use RefreshDatabase;

    private Role $supervisorRole;
    private Role $leaderRole;
    private MasterShift $pagi;
    private MasterShift $siang;
    private string $date;
    private Employee $spv;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supervisorRole = Role::create(['name' => Role::SUPERVISOR]);
        $this->leaderRole     = Role::create(['name' => Role::LEADER]);
        $this->pagi  = MasterShift::create(['name' => 'Pagi', 'start_date' => '09:00:00', 'end_date' => '15:00:00']);
        $this->siang = MasterShift::create(['name' => 'Siang', 'start_date' => '15:00:00', 'end_date' => '21:00:00']);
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

    private function schedule(Employee $employee, MasterShift $shift, bool $lead = false): void
    {
        $this->actingAs($this->spv->user)->post(route('jadwal.store'), array_filter([
            'employee_id' => $employee->id,
            'shift_id'    => $shift->id,
            'date'        => $this->date,
            'status_lead' => $lead ? 1 : null,
        ]));
    }

    private function detail(Employee $employee): ShiftScheduleDetail
    {
        return ShiftScheduleDetail::where('id_employee', $employee->id)->firstOrFail();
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

    public function test_leader_sedivisi_tanpa_tanda_leader_shift_bisa_tukar_shift(): void
    {
        $a = $this->makeEmployee($this->leaderRole, 'Cook', 'Fatah', 'a@example.com', '2');
        $b = $this->makeEmployee($this->leaderRole, 'Cook', 'Budi', 'b@example.com', '3');
        $this->schedule($a, $this->pagi);
        $this->schedule($b, $this->siang);

        $aSchedule = $this->detail($a)->id_schedule;
        $bSchedule = $this->detail($b)->id_schedule;

        $this->submitSwap($a, $b)->assertSessionHas('notice', 'Pengajuan berhasil dikirim.');

        $request = ShiftRequest::latest('id')->firstOrFail();
        $this->assertSame(RequestStatus::Menunggu, $request->status);

        // Pengaju Leader tidak perlu verifikasi Leader: setelah rekan setuju, giliran Supervisor.
        $this->decide($b->user, $request, 'setujui')->assertSessionHas('notice');
        $this->assertSame(RequestStatus::Menunggu, $request->fresh()->status);

        $this->decide($this->spv->user, $request, 'setujui')->assertSessionHas('notice');

        $this->assertSame(RequestStatus::Disetujui, $request->fresh()->status);
        $this->assertSame($bSchedule, $this->detail($a)->id_schedule);
        $this->assertSame($aSchedule, $this->detail($b)->id_schedule);
    }

    public function test_leader_pada_shift_yang_dipimpin_tidak_bisa_mengajukan_tukar(): void
    {
        $a = $this->makeEmployee($this->leaderRole, 'Cook', 'Fatah', 'a@example.com', '2');
        $b = $this->makeEmployee($this->leaderRole, 'Cook', 'Budi', 'b@example.com', '3');
        $this->schedule($a, $this->pagi, true); // Leader shift Pagi
        $this->schedule($b, $this->siang);

        $this->submitSwap($a, $b)
            ->assertSessionHas('error', 'Leader pada shift ini tidak bisa tukar shift.');

        $this->assertSame(0, ShiftRequest::count());
    }

    public function test_shift_yang_dipimpin_leader_tidak_bisa_dipilih_sebagai_rekan(): void
    {
        $a = $this->makeEmployee($this->leaderRole, 'Cook', 'Fatah', 'a@example.com', '2');
        $b = $this->makeEmployee($this->leaderRole, 'Cook', 'Budi', 'b@example.com', '3');
        $this->schedule($a, $this->pagi);
        $this->schedule($b, $this->siang, true); // Leader shift Siang

        $this->submitSwap($a, $b)
            ->assertSessionHas('error', 'Leader tidak bisa dipilih untuk tukar shift.');

        $this->assertSame(0, ShiftRequest::count());
    }

    public function test_leader_beda_divisi_tidak_bisa_tukar_shift(): void
    {
        $cook = $this->makeEmployee($this->leaderRole, 'Cook', 'Fatah', 'a@example.com', '2');
        $barista = $this->makeEmployee($this->leaderRole, 'Barista', 'Alfi', 'b@example.com', '3');
        $this->schedule($cook, $this->pagi);
        $this->schedule($barista, $this->siang);

        $this->submitSwap($cook, $barista)
            ->assertSessionHas('error', 'Rekan harus berasal dari divisi yang sama.');

        $this->assertSame(0, ShiftRequest::count());
    }
}
