@extends('layouts.master')

@section('title', 'Profile')

@section('content')
<div class="container-fluid">

    <div class="mb-3">
        <h1 class="h3 mb-0">My Profile</h1>
        <p class="text-muted mb-0">Account details and appearance preferences</p>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <h6 class="fw-semibold mb-3">Account</h6>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Name</span><b>{{ $user->name }}</b></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Email</span><b>{{ $user->email }}</b></div>
                    <div class="d-flex justify-content-between"><span class="text-muted">Role(s)</span><b>{{ $user->getRoleNames()->implode(', ') ?: '-' }}</b></div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <h6 class="fw-semibold mb-1">Appearance</h6>
                    <p class="text-muted small mb-3">Changes apply instantly and are saved automatically.</p>

                    @include('partials.theme-picker', [
                        'mode'     => $user->theme_mode,
                        'accent'   => $user->theme_accent ?? $user->company?->theme_accent ?? 'indigo',
                        'sidebar'  => $user->theme_sidebar ?? $user->company?->theme_sidebar ?? 'dark',
                        'idSuffix' => 'profile',
                        'autosave' => true,
                        'saveUrl'  => route('admin.profile.theme'),
                    ])
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <h6 class="fw-semibold mb-0">Active Sessions</h6>
                        @if($sessions->filter(fn ($s) => !$s['is_current'])->isNotEmpty())
                        <form method="POST" action="{{ route('admin.profile.sessions.destroy_others') }}" onsubmit="return confirm('Log out of every other device/browser you\'re signed into?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                <i class="fas fa-sign-out-alt me-1"></i> Log Out Other Sessions
                            </button>
                        </form>
                        @endif
                    </div>
                    <p class="text-muted small mb-3">Other browsers/devices currently signed in as you.</p>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Device</th><th>IP Address</th><th>Last Active</th><th class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($sessions as $s)
                                <tr>
                                    <td>
                                        {{ $s['device'] }}
                                        @if($s['is_current'])
                                            <span class="badge bg-success ms-1">This device</span>
                                        @endif
                                    </td>
                                    <td class="text-muted">{{ $s['ip_address'] ?? '—' }}</td>
                                    <td class="text-muted">{{ $s['last_activity']->diffForHumans() }}</td>
                                    <td class="text-end">
                                        @unless($s['is_current'])
                                        <form method="POST" action="{{ route('admin.profile.sessions.destroy', $s['id']) }}" onsubmit="return confirm('Log out this device?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Log Out</button>
                                        </form>
                                        @endunless
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>
@endsection
