@extends('layouts.master')

@section('title', 'Flush Inventory')

@section('content')
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <div>
      <h5 class="mb-0">Flush Inventory (Danger)</h5>
      <small class="text-muted">
        Permanently resets stock data. Products, Variants, and other master data are never touched.
      </small>
    </div>
  </div>

  <div class="card-body">

    @if(session('ok'))
      <div class="alert alert-success">{{ session('ok') }}</div>
    @endif
    @if(session('error'))
      <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @if($isProduction)
      <div class="alert alert-danger">
        <i class="fas fa-triangle-exclamation me-1"></i>
        This is the <strong>production</strong> environment. Anything deleted here is deleted for real.
      </div>
    @endif

    <div class="fw-semibold mb-2">1. Choose a mode</div>
    <div class="row g-3 mb-3" id="modeCards">
      @foreach($modes as $mode)
        <div class="col-md-4">
          <div class="card h-100 mode-card" data-mode="{{ $mode }}" style="cursor:pointer;">
            <div class="card-body">
              <div class="form-check mb-2">
                <input class="form-check-input mode-radio" type="radio" name="mode_select" id="mode_{{ $mode }}" value="{{ $mode }}">
                <label class="form-check-label fw-bold" for="mode_{{ $mode }}">{{ $modeLabels[$mode] }}</label>
              </div>
              <div class="small text-muted">{{ $modeDescs[$mode] }}</div>
            </div>
          </div>
        </div>
      @endforeach
    </div>

    <div class="d-flex gap-2 mb-3">
      <button class="btn btn-outline-secondary btn-sm" id="btnPreview" disabled>
        <i class="fas fa-search me-1"></i> Preview counts for selected mode
      </button>
      <span class="small text-muted align-self-center" id="previewHint">Select a mode above first.</span>
    </div>

    <div id="previewBox" class="border rounded p-3 mb-3 d-none">
      <div class="fw-semibold mb-2">Preview</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead>
            <tr><th>What</th><th class="text-end">Rows</th></tr>
          </thead>
          <tbody id="previewBody"></tbody>
        </table>
      </div>
    </div>

    <hr>

    @can('inventory.flush.execute')
    <div class="fw-semibold mb-2">2. Confirm and run</div>
    <form method="POST" action="{{ route('admin.inventory.flush.run') }}" class="mt-2" id="flushForm">
      @csrf
      <input type="hidden" name="mode" id="mode_input" value="">

      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">Type <code>FLUSH INVENTORY</code> to confirm</label>
          <input type="text" name="confirm_word" class="form-control" required>
        </div>

        <div class="col-md-4">
          <label class="form-label">Confirm your password</label>
          <input type="password" name="password" class="form-control" required>
        </div>

        <div class="col-md-4 d-flex flex-column justify-content-center">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="dry_run" value="1" id="dryRun">
            <label class="form-check-label" for="dryRun">Dry-run (do not delete)</label>
          </div>
        </div>
      </div>

      <div class="mt-3">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="backup_confirmed" value="1" id="backupConfirmed" required>
          <label class="form-check-label" for="backupConfirmed">
            I have taken a fresh database backup I can restore from if this goes wrong.
          </label>
        </div>
        @if($isProduction)
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="production_confirmed" value="1" id="productionConfirmed" required>
            <label class="form-check-label" for="productionConfirmed">
              I understand this is <strong>production</strong> and this action is permanent.
            </label>
          </div>
        @endif
      </div>

      <div class="mt-3">
        <button type="submit" class="btn btn-danger" id="btnSubmit" disabled
                onclick="return confirm('This will permanently delete inventory records. Continue?')">
          <i class="fas fa-trash-alt me-1"></i> Flush Inventory
        </button>
        <span class="small text-muted ms-2" id="submitHint">Preview the selected mode first.</span>
      </div>
    </form>
    @else
      <div class="alert alert-info mb-0">
        You don't have permission to flush inventory. (Needs <code>inventory.flush.execute</code>)
      </div>
    @endcan

  </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
  let selectedMode = null;
  let previewedMode = null;

  function updateSubmitState() {
    const ready = previewedMode !== null && previewedMode === selectedMode;
    $('#btnSubmit').prop('disabled', !ready);
    $('#submitHint').text(ready ? '' : 'Preview the selected mode first.');
  }

  $('.mode-card').on('click', function () {
    const mode = $(this).data('mode');
    $('#mode_' + mode).prop('checked', true);
    $('.mode-card').removeClass('border-primary');
    $(this).addClass('border-primary');

    selectedMode = mode;
    $('#mode_input').val(mode);
    $('#btnPreview').prop('disabled', false);
    $('#previewHint').text('Mode selected: ' + mode + '. Click preview to see exact counts.');
    $('#previewBox').addClass('d-none');
    updateSubmitState();
  });

  $('#btnPreview').on('click', function () {
    if (!selectedMode) return;

    $.post('{{ route("admin.inventory.flush.preview") }}', {
      _token: '{{ csrf_token() }}',
      mode: selectedMode
    }, function (res) {
      let rows = '';
      (res.always || []).forEach(function (r) {
        rows += `<tr><td>${r.label}</td><td class="text-end">${r.count}</td></tr>`;
      });
      (res.deletes || []).forEach(function (r) {
        rows += `<tr class="text-danger"><td><code>${r.table}</code> - ${r.label}</td><td class="text-end">${r.count}</td></tr>`;
      });
      $('#previewBody').html(rows || `<tr><td colspan="2" class="text-muted">Nothing to change</td></tr>`);
      $('#previewBox').removeClass('d-none');

      previewedMode = selectedMode;
      updateSubmitState();
    }).fail(function () {
      alert('Preview failed');
    });
  });
});
</script>
@endpush
