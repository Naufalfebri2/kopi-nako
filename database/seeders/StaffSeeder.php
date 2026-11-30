<?php

namespace Database\Seeders;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use App\Services\EmployeeCode;
use Illuminate\Database\Seeder;

class StaffSeeder extends Seeder
{
    // [nama, role akses, bagian depan email, jabatan]
    // Revisi: jabatan lead, head, senior, dan junior dihapus; Barista ditambahkan.
    private const STAFF = [
        ['Juandi', Role::SUPERVISOR, 'juandi', 'Supervisor'],
        ['Alfi Fatan', Role::LEADER, 'alfi', 'Barista'],
        ['Fatah', Role::LEADER, 'fatah', 'Cook'],
        ['Hendriansyah', Role::LEADER, 'hendri', 'Service'],
        ['M. Fikri', Role::KARYAWAN, 'fikri', 'Accounting'],
        ['Samsul', Role::KARYAWAN, 'samsul', 'Security'],
        ['Fajar M.', Role::KARYAWAN, 'fajar', 'Barista'],
        ['M. Haikal', Role::KARYAWAN, 'haikal', 'Barista'],
        ['Artie', Role::KARYAWAN, 'artie', 'Barista'],
        ['Inge', Role::KARYAWAN, 'inge', 'Barista'],
        ['Keanu', Role::KARYAWAN, 'keanu', 'Service'],
        ['Adam', Role::KARYAWAN, 'adam', 'Service'],
        ['Nayla', Role::KARYAWAN, 'nayla', 'Service'],
        ['Eliya', Role::KARYAWAN, 'eliya', 'Service'],
        ['Kaisar', Role::KARYAWAN, 'kaisar', 'Cook'],
        ['Rahma', Role::KARYAWAN, 'rahma', 'Cook Helper'],
        ['Anisa', Role::KARYAWAN, 'anisa', 'Cook Helper'],
        ['Ivone', Role::KARYAWAN, 'ivone', 'Cook Helper'],
        ['Wahyudi', Role::KARYAWAN, 'wahyudi', 'Cook Helper'],
    ];

    public function run(EmployeeCode $codes): void
    {
        $roles = Role::pluck('id', 'name');
        $jobs = Job::pluck('id', 'name');

        foreach (self::STAFF as $i => [$name, $role, $emailName, $job]) {
            $number = $i + 1;

            $user = User::firstOrCreate(
                ['email' => $emailName.'@kopinako.test'],
                ['name' => $name, 'password' => 'password123', 'id_role' => $roles[$role]],
            );

            // Kode karyawan (YYMM01B001) dibuat EmployeeCode, sama seperti form Tambah Karyawan.
            // Nomor telepon di bawah ini data contoh, bukan data asli.
            Employee::firstOrCreate(
                ['id_user' => $user->id],
                [
                    'nik' => $codes->next(),
                    'job_id' => $jobs[$job],
                    'no_phone' => sprintf('08000000%04d', $number),
                    'status' => EmployeeStatus::Aktif,
                ],
            );
        }
    }
}