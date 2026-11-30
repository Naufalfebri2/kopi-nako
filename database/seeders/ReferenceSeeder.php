<?php

namespace Database\Seeders;

use App\Models\Job;
use App\Models\LeaveType;
use App\Models\MasterShift;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReferenceSeeder extends Seeder
{
    private const JOBS = [
        'Supervisor', 'Accounting', 'Security', 'Barista', 'Service', 'Cook', 'Cook Helper',
    ];

    // Jabatan yang sudah tidak dipakai (revisi: hapus lead, head, senior, junior).
    private const REMOVED_JOBS = [
        'Head Barista', 'Lead Cook', 'Senior Barista', 'Junior Barista', 'Lead Service',
    ];

    // Nama role lama yang diganti namanya (revisi: "Leader/Head" menjadi "Leader").
    private const LEGACY_LEADER_ROLE = 'Leader/Head';

    public function run(): void
    {
        $this->renameLegacyLeaderRole();

        foreach ([Role::KARYAWAN, Role::LEADER, Role::SUPERVISOR] as $name) {
            Role::firstOrCreate(['name' => $name]);
        }

        foreach (self::JOBS as $name) {
            Job::firstOrCreate(['name' => $name]);
        }

        $this->removeObsoleteJobs();

        $shifts = [
            ['Pagi', '09:00', '15:00'],
            ['Siang', '15:00', '21:00'],
            ['Malam', '21:00', '03:30'],
        ];
        foreach ($shifts as [$name, $start, $end]) {
            MasterShift::firstOrCreate(['name' => $name], ['start_date' => $start, 'end_date' => $end]);
        }

        foreach (['Sakit', 'Izin Pribadi'] as $name) {
            LeaveType::firstOrCreate(['name' => $name]);
        }
    }

    /**
     * Ganti nama role lama pada barisnya sendiri (bukan buat baris baru),
     * supaya users.id_role yang sudah ada tetap menunjuk ke role yang benar.
     */
    private function renameLegacyLeaderRole(): void
    {
        $legacy = Role::where('name', self::LEGACY_LEADER_ROLE)->first();

        if ($legacy === null) {
            return;
        }

        if (Role::where('name', Role::LEADER)->exists()) {
            $this->command?->warn("Role '" . Role::LEADER . "' sudah ada, '" . self::LEGACY_LEADER_ROLE . "' tidak diganti. Periksa manual.");

            return;
        }

        $legacy->update(['name' => Role::LEADER]);
    }

    /**
     * Hapus jabatan lama hanya jika belum dipakai karyawan,
     * supaya relasi job_id di tabel employees tidak rusak.
     */
    private function removeObsoleteJobs(): void
    {
        foreach (Job::whereIn('name', self::REMOVED_JOBS)->get() as $job) {
            $inUse = DB::table('employees')->where('job_id', $job->id)->exists();

            if ($inUse) {
                $this->command?->warn("Jabatan '{$job->name}' masih dipakai karyawan, tidak dihapus.");
                continue;
            }

            $job->delete();
        }
    }
}