@extends('layouts.master')

@section('title', 'Bill of Quantities')

@section('content')
<div class="container-fluid">

  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
    <div>
      <h4 class="mb-1">{{ $boq->boq_no }} — {{ $boq->project_name }}</h4>
      <div class="text-muted small">
        Customer: <b>{{ $boq->customer->name ?? 'Not yet assigned' }}</b>
        &middot; Status: <span class="badge {{ $boq->status === 'issued' ? 'bg-success' : 'bg-secondary' }}">{{ strtoupper($boq->status) }}</span>
      </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      @can('sales.boqs.edit')
        @if($boq->status === 'draft')
          <a class="btn btn-outline-secondary" href="{{ route('admin.sales.boqs.edit', $boq->id) }}">
            <i class="fas fa-edit me-1"></i> Edit
          </a>
          <button class="btn btn-success" id="btnIssue"><i class="fas fa-check me-1"></i> Mark Issued</button>
        @endif
      @endcan

      @can('sales.boqs.reverse')
        @if($boq->status === 'issued')
          <button class="btn btn-outline-warning" id="btnReverse"><i class="fas fa-undo me-1"></i> Reverse to Draft</button>
        @endif
      @endcan

      <a class="btn btn-outline-dark" href="{{ route('admin.sales.boqs.preview', $boq->id) }}" target="_blank">
        <i class="fas fa-eye me-1"></i> Preview
      </a>
      <a class="btn btn-outline-primary" href="{{ route('admin.sales.boqs.pdf', $boq->id) }}" target="_blank">
        <i class="fas fa-file-pdf me-1"></i> PDF
      </a>
      <a class="btn btn-outline-success" href="{{ route('admin.sales.boqs.excel', $boq->id) }}">
        <i class="fas fa-file-excel me-1"></i> Excel
      </a>
      <a class="btn btn-outline-secondary" href="{{ route('admin.sales.boqs.index') }}">
        <i class="fas fa-arrow-left me-1"></i> Back
      </a>
    </div>
  </div>

  @if($boq->reversed_at)
    <div class="alert alert-warning">
      <i class="fas fa-undo me-1"></i>
      Reversed to draft on {{ $boq->reversed_at->format('d-m-Y H:i') }} by {{ $boq->reverser->name ?? '—' }}:
      {{ $boq->reversal_reason }}
    </div>
  @endif

  @include('sales.quotes.partials.company-preview')

  @php
    $grandTotal = 0;
    $ungrouped = $boq->lines->whereNull('section_id');
    $grandTotal += $ungrouped->sum('amount');
    // the markup line still counts toward every subtotal/grand total above
    // regardless of show_markup_line - hiding it only affects which rows
    // actually render below, never what's being charged
    $ungroupedRender = $boq->show_markup_line ? $ungrouped : $ungrouped->reject->is_markup_line;
  @endphp

  <div class="card">
    <div class="card-body">
      @if($ungrouped->isNotEmpty())
        <h6 class="fw-bold mb-2">Other Items</h6>
        <table class="table table-sm table-bordered mb-4">
          <thead class="table-light">
            <tr><th>#</th><th>Description</th><th>UoM</th><th class="text-end">Qty</th><th class="text-end">Unit Price</th><th class="text-end">Amount</th><th>Image</th></tr>
          </thead>
          <tbody>
            @foreach($ungroupedRender as $i => $l)
              @include('sales.boqs.partials.show-line-row', ['l' => $l, 'i' => $i + 1])
            @endforeach
          </tbody>
          <tfoot>
            <tr class="table-light fw-bold"><td colspan="5" class="text-end">Subtotal</td><td class="text-end">{{ number_format($ungrouped->sum('amount'), 2) }}</td><td></td></tr>
          </tfoot>
        </table>
      @endif

      @foreach($boq->sections as $section)
        @php
          $sectionLines = $boq->lines->where('section_id', $section->id)->sortBy('id')->values();
          $sectionSubtotal = $sectionLines->sum('amount');
          $grandTotal += $sectionSubtotal;
          $sectionLinesRender = $boq->show_markup_line ? $sectionLines : $sectionLines->reject->is_markup_line;
        @endphp
        <h6 class="fw-bold mb-2">{{ $section->code ? $section->code.' — ' : '' }}{{ $section->title }} @if($section->note)<span class="text-muted fw-normal">{{ $section->note }}</span>@endif</h6>
        <table class="table table-sm table-bordered mb-2">
          <thead class="table-light">
            <tr><th>#</th><th>Description</th><th>UoM</th><th class="text-end">Qty</th><th class="text-end">Unit Price</th><th class="text-end">Amount</th><th>Image</th></tr>
          </thead>
          <tbody>
            @foreach($sectionLinesRender as $i => $l)
              @include('sales.boqs.partials.show-line-row', ['l' => $l, 'i' => $i + 1])
            @endforeach
          </tbody>
          <tfoot>
            <tr class="table-light fw-bold"><td colspan="5" class="text-end">Subtotal</td><td class="text-end">{{ number_format($sectionSubtotal, 2) }}</td><td></td></tr>
          </tfoot>
        </table>
      @endforeach

      <div class="d-flex justify-content-end mt-3">
        <table class="table table-sm table-bordered" style="width:320px;">
          <tr class="table-primary fw-bold"><td>Grand Total</td><td class="text-end">{{ number_format($grandTotal, 2) }}</td></tr>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$.ajaxSetup({headers:{'X-CSRF-TOKEN':$('meta[name="csrf-token"]').attr('content')}});

$('#btnIssue').on('click', function(){
  Swal.fire({title:'Mark this BoQ as issued?', icon:'question', showCancelButton:true, confirmButtonText:'Mark Issued'})
    .then(r => {
      if (!r.isConfirmed) return;
      $.post(`{{ url('admin/sales/boqs/'.$boq->id.'/issue') }}`)
        .done(res => Swal.fire('Done', res.message, 'success').then(() => location.reload()))
        .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed', 'error'));
    });
});

$('#btnReverse').on('click', function(){
  Swal.fire({
    title: 'Reverse this BoQ to draft?',
    text: 'It will become editable again. Why is it being reversed?',
    icon: 'warning',
    input: 'text',
    inputPlaceholder: 'Reason for reversal',
    inputValidator: v => !v ? 'A reason is required.' : undefined,
    showCancelButton: true,
    confirmButtonText: 'Reverse'
  }).then(r => {
    if (!r.isConfirmed) return;
    $.post(`{{ url('admin/sales/boqs/'.$boq->id.'/reverse') }}`, {reason: r.value})
      .done(res => Swal.fire('Done', res.message, 'success').then(() => location.reload()))
      .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed', 'error'));
  });
});
</script>
@endpush
