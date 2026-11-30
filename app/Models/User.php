<?php

namespace App\Models;

use App\Models\Employee;
use App\Models\Role;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    // Label tampilan untuk role Leader menurut jabatannya, mengikuti struktur organisasi
    // Kopi Nako Pamulang. Hanya untuk tampilan: role di database tetap Leader,
    // dan pengecekan akses memakai hasRole(). Jabatan lain tampil sebagai Leader.
    private const LEADER_LABELS = [
        'Barista' => 'Head',
        'Cook' => 'Lead',
    ];

    protected $table = 'users';
    public $timestamps = false;

    protected $fillable = ['name', 'email', 'password', 'id_role'];
    protected $hidden = ['password'];
    protected $casts = ['password' => 'hashed'];

    public function role()
    {
        return $this->belongsTo(Role::class, 'id_role');
    }

    public function employee()
    {
        return $this->hasOne(Employee::class, 'id_user');
    }

    public function hasRole(string $name): bool
    {
        return $this->role?->name === $name;
    }

    // Laporan hanya untuk Supervisor dan Leader
    public function canViewReports(): bool
    {
        return $this->hasRole(Role::SUPERVISOR) || $this->hasRole(Role::LEADER);
    }

    // Nama role untuk ditampilkan. Bila nama jabatan sudah diketahui view, kirim lewat $jobName
    // supaya tidak ada query tambahan; bila tidak, jabatan dibaca dari data karyawan.
    public function roleLabel(?string $jobName = null): ?string
    {
        $name = $this->role?->name;

        if ($name !== Role::LEADER) {
            return $name;
        }

        $jobName ??= $this->employee?->job?->name;

        return self::LEADER_LABELS[$jobName] ?? $name;
    }

    // Inisial nama untuk avatar (contoh: "Rizky Ramadhan" jadi "RR")
    public function getInitialsAttribute(): string
    {
        return collect(explode(' ', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');
    }
}
