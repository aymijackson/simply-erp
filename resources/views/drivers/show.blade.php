@extends('layouts.master')

@section('title', $driver->full_name)

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 text-primary mb-0">{{ $driver->full_name }}</h1>
        <a href="{{ route('admin.drivers.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Overview</h6></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><div class="text-muted small">Status</div><div><span class="badge bg-{{ $driver->is_active ? 'success' : 'secondary' }}">{{ $driver->is_active ? 'Active' : 'Inactive' }}</span></div></div>
                <div class="col-md-3"><div class="text-muted small">Phone</div><div>{{ $driver->phone ?: '—' }}</div></div>
                <div class="col-md-3"><div class="text-muted small">License No.</div><div>{{ $driver->license_no ?: '—' }}</div></div>
                <div class="col-md-3">
                    <div class="text-muted small">Linked User Account</div>
                    <div><x-entity-link :href="$driver->user ? route('admin.users.show', $driver->user->id) : null">{{ $driver->user->name ?? '—' }}</x-entity-link></div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Company</div>
                    <div><x-entity-link :href="$driver->company ? route('admin.companies.show', $driver->company->id) : null">{{ $driver->company->name ?? '—' }}</x-entity-link></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-5">
            <div class="card shadow mb-4">
                <div class="card-header bg-white"><h6 class="mb-0 text-primary">Vehicles</h6></div>
                <ul class="list-group list-group-flush">
                    @forelse($driver->vehicles as $vehicle)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <x-entity-link :href="route('admin.vehicles.show', $vehicle->id)">{{ $vehicle->registration_no }}</x-entity-link>
                            @if($vehicle->pivot->is_primary)<span class="badge bg-primary">Primary</span>@endif
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No vehicles assigned.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="col-md-7">
            <div class="card shadow mb-4">
                <div class="card-header bg-white"><h6 class="mb-0 text-primary">Recent Deliveries</h6></div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                        <thead class="bg-light">
                            <tr><th>Delivery No.</th><th>Ship Date</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                        @forelse($deliveries as $delivery)
                            <tr>
                                <td><x-entity-link :href="route('admin.sales.deliveries.show', $delivery->id)">{{ $delivery->delivery_no }}</x-entity-link></td>
                                <td>{{ optional($delivery->ship_date)->format('d M Y') ?? '—' }}</td>
                                <td><span class="badge bg-secondary">{{ strtoupper($delivery->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-3">No deliveries yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
