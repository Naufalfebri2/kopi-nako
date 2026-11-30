<?php

use App\Models\Job;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Migrasi data: jabatan lead, head, senior, dan junior dihapus, role "Leader/Head" menjadi "Leader".
// Aman dijalankan ulang, dan tidak melakukan apa-apa pada database kosong.
return new class extends Migration
{
    private const JOB_MAP = [
        'Head Barista' => 'Barista',
        'Senior Barista' => 'Barista',
        'Junior Barista' => 'Barista',
        'Lead Cook' => 'Cook',
        'Lead Service' => 'Service',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $this->moveJobs();
            $this->renameLeaderRole();
        });
    }

    // Data tidak dikembalikan: jabatan lama sudah digabung ke jabatan baru.
    public function down(): void
    {
    }

    private function moveJobs(): void
    {
        foreach (self::JOB_MAP as $oldName => $newName) {
            $old = Job::where('name', $oldName)->first();

            if ($old === null) {
                continue;
            }

            // Jabatan baru dibuat hanya bila memang ada jabatan lama yang dipindahkan.
            $new = Job::firstOrCreate(['name' => $newName]);

            DB::table('employees')->where('job_id', $old->id)->update(['job_id' => $new->id]);

            $old->delete();
        }
    }

    private function renameLeaderRole(): void
    {
        $legacy = Role::where('name', 'Leader/Head')->first();

        if ($legacy === null) {
            return;
        }

        $leader = Role::where('name', 'Leader')->first();

        if ($leader === null) {
            $legacy->update(['name' => 'Leader']);

            return;
        }

        // Kedua role sudah ada: pindahkan akun ke Leader, lalu hapus role lama.
        DB::table('users')->where('id_role', $legacy->id)->update(['id_role' => $leader->id]);
        $legacy->delete();
    }
};
