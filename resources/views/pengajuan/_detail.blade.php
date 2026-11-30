@php
    $fmt = fn($date, $format = 'j M Y') => $date ? $date->copy()->locale('id')->translatedFormat($format) : '—';

    $isPartnerViewer = $req->partner_id !== null && auth()->user()->employee?->id === $req->partner_id;

    // Pengaju Supervisor: persetujuan rekan tukar langsung final (tidak ada tahap Supervisor).
    $requesterIsSupervisor = $req->employee->user->hasRole(\App\Models\Role::SUPERVISOR);

    $confirmApprove = match ($awaiting) {
        'partner' => $requesterIsSupervisor
            ? 'Setujui tukar shift ini? Jadwal kedua Supervisor akan langsung ditukar.'
            : 'Setujui tukar shift ini? Pengajuan akan diteruskan ke tahap berikutnya.',
        'leader' => 'Verifikasi pengajuan ini dan teruskan ke Supervisor?',
        default => 'Setujui pengajuan ini?',
    };

    $confirmReject =
        $awaiting === 'partner' ? 'Tolak tukar shift ini? Pengajuan akan langsung ditolak.' : 'Tolak pengajuan ini?';

    $approveLabel = match ($awaiting) {
        'partner' => 'Setuju Tukar',
        'leader' => 'Verifikasi',
        default => 'Setujui',
    };
@endphp

<div class="modal-body">
    <div class="d-flex align-items-center gap-3 mb-4">
        <span class="kn-avatar kn-avatar-lg">{{ $req->employee->user->initials }}</span>
        <div>
            <div class="fw-semibold">{{ $req->employee->user->name }}</div>
            <div class="kn-muted small">{{ $req->employee->user->roleLabel($req->employee->job?->name) }}</div>
        </div>
    </div>

    @if ($isPartnerViewer && $awaiting === 'partner')
        <div class="alert kn-alert small mb-4" role="status">
            {{ $req->employee->user->name }} meminta Anda menukar shift pada
            {{ $fmt($req->shift_date, 'l, j M Y') }}.
            @if ($requesterIsSupervisor)
                Jadwal langsung ditukar setelah Anda setuju.
            @else
                Pengajuan baru diteruskan ke Leader dan Supervisor setelah Anda setuju.
            @endif
        </div>
    @endif

    <div class="kn-info mb-4">
        <div class="kn-info-row"><span>Jenis Pengajuan</span><span>{{ $req->type_label }}</span></div>
        @if ($req->leaveType)
            <div class="kn-info-row"><span>Jenis Izin</span><span>{{ $req->leaveType->name }}</span></div>
        @endif
        <div class="kn-info-row"><span>Diajukan</span><span>{{ $fmt($req->created_at, 'j M Y, H.i') }}</span></div>
        <div class="kn-info-row"><span>Tanggal Shift</span><span>{{ $fmt($req->shift_date, 'l, j M Y') }}</span></div>
        <div class="kn-info-row"><span>Shift Asal</span><span>{{ $req->source_shift_name }}</span></div>
        @if ($req->partner_id)
            <div class="kn-info-row"><span>Tukar dengan</span><span>{{ $req->partner?->user?->name }}</span></div>
            <div class="kn-info-row"><span>Shift Tujuan</span><span>{{ $req->target_shift_name }}</span></div>
        @endif
        <div class="kn-info-row"><span>Status</span><span><x-status-dot :status="$req->status" /></span></div>
    </div>

    @if ($showStepper)
        <div class="kn-section-label small fw-semibold mb-2">Proses Persetujuan</div>
        <div class="kn-stepper mb-4">
            @foreach ($steps as $step)
                <div class="kn-step">
                    <span class="kn-step-dot kn-step-{{ $step['state'] }}">
                        @switch($step['state'])
                            @case('done')
                                <i class="fa-solid fa-check"></i>
                            @break

                            @case('rejected')
                                <i class="fa-solid fa-xmark"></i>
                            @break

                            @case('skipped')
                                <i class="fa-solid fa-minus"></i>
                            @break
                        @endswitch
                    </span>
                    <div>
                        <div class="kn-step-title">
                            {{ $step['title'] }}
                            @if ($step['state'] === 'active')
                                <span class="kn-step-badge">Berjalan</span>
                            @endif
                        </div>
                        <div class="kn-step-meta">{{ $step['meta'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="kn-note">
        <div class="kn-note-label">Alasan Pengajuan</div>
        {{ $req->reason }}
    </div>
</div>

<div class="modal-footer border-0 pt-0">
    @if ($canDecide)
        <form method="POST" action="{{ route('pengajuan.decide', $req) }}" class="flex-fill"
            onsubmit="return confirm('{{ $confirmReject }}')">
            @csrf
            <input type="hidden" name="keputusan" value="tolak">
            <button type="submit" class="btn-kn-outline w-100" style="color: var(--accent-deep);">Tolak</button>
        </form>
        <form method="POST" action="{{ route('pengajuan.decide', $req) }}" class="flex-fill"
            onsubmit="return confirm('{{ $confirmApprove }}')">
            @csrf
            <input type="hidden" name="keputusan" value="setujui">
            <button type="submit" class="btn-kn w-100">{{ $approveLabel }}</button>
        </form>
    @else
        <button type="button" class="btn-kn-outline flex-fill" data-bs-dismiss="modal">Tutup</button>
    @endif
</div>
