@extends('layouts.master')
@section('title','Stock Issue #'.$issue->issue_no)

@section('content')
@php
  $type = $issue->issue_type; // 'normal' | 'bom' | 'sales'
  $typeMeta = [
    'normal' => ['label' => 'Normal Issue', 'icon' => 'fa-dolly',          'class' => 'secondary'],
    'bom'    => ['label' => 'BOM Issue',    'icon' => 'fa-diagram-project','class' => 'info'],
    'sales'  => ['label' => 'Sales Issue',  'icon' => 'fa-truck',          'class' => 'warning'],
  ][$type] ?? ['label'=>'Issue','icon'=>'fa-dolly','class'=>'secondary'];
@endphp
<div class="container-fluid">
  {{-- Header ---------------------------------------------------------------- --}}
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <h1 class="h3 mb-0 text-primary">
      <i class="fas {{ $typeMeta['icon'] }} me-2"></i>
      Stock Issue <small>#{{ $issue->issue_no }}</small>
    </h1>
    <div class="d-print-none d-flex flex-wrap gap-2">
          <span class="text-white btn btn-{{ $issue->status=='posted'?'success':'secondary' }}">
            {{ ucfirst($issue->status) }}
          </span>
          @if(true)
            <button id="editBtn"  class="btn btn-warning"><i class="fas fa-edit me-1"></i> Edit</button>
            <button id="saveBtn"  class="btn btn-success d-none"><i class="fas fa-save me-1"></i> Save</button>
            <button id="cancelBtn"class="btn btn-secondary d-none">Cancel</button>
          @endif
          @can('inventory.stock.issues.acknowledge')
            @if($issue->status !== 'draft' && !$issue->isAcknowledged())
              <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#acknowledgeModal">
                  <i class="fas fa-hand-holding me-1"></i> Acknowledge Receipt
              </button>
            @endif
          @endcan
          <button onclick="window.print()" class="btn btn-outline-secondary">
              <i class="fas fa-print me-1"></i> Print
          </button>
          <a href="{{ route('admin.production.boms.index') }}"
              class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
      </div>
    </div>
   {{-- header block --}}
   <div class="card mb-4 shadow-sm">
     <div class="card-body row g-3">
        <div class="col-6 col-md-3">
            <strong>From Store</strong><br>{{ $issue->fromStore->name }}
        </div>
        <div class="col-6 col-md-3">
          <strong>Issue Type</strong><br>
          <span class="badge bg-{{ $typeMeta['class'] }} text-white">
            <i class="fas {{ $typeMeta['icon'] }} me-1"></i> {{ $typeMeta['label'] }}
          </span>
        </div>
        @if($issue->bomHeader)
          <div class="col-6 col-md-3">
            <strong>Linked BOM</strong><br>
            {{ ('#'.$issue->bomHeader->bom_code .' - '.$issue->bomHeader->name ) ?? '—' }}
          </div>
        @endif

        @if($issue->salesDelivery)
          <div class="col-6 col-md-3">
            <strong>Sales Delivery</strong><br>
            {{ $issue->salesDelivery->reference ?? ('#'.$issue->sales_delivery_id) }}
          </div>
        @endif

        <div class="col-6 col-md-3">
          <strong>Posted&nbsp;at</strong><br>
          {{ optional($issue->posted_at)->format('d M Y H:i') ?? '—' }}
        </div>
        <div class="col-6 col-md-3">
            <strong>Reference</strong><br>{{ $issue->reference ?? '—' }}
        </div>
        @if($issue->project)
          <div class="col-6 col-md-3">
            <strong>Project</strong><br>
            {{ trim(($issue->project->project_code ?? '').' - '.($issue->project->project_name ?? '')) }}
          </div>
        @endif
        @if($issue->projectComponent)
          <div class="col-6 col-md-3">
            <strong>Component</strong><br>
            {{ trim(($issue->projectComponent->code ? $issue->projectComponent->code.' - ' : '').$issue->projectComponent->name) }}
          </div>
        @endif
        <div class="col-md-9">
            <strong>Reason</strong><br>{{ $issue->reason ?? '—' }}
        </div>
        @if($issue->isAcknowledged())
          <div class="col-12">
            <hr>
            <strong>Receipt Acknowledgement</strong><br>
            Received by <strong>{{ $issue->recipient?->full_name ?? '—' }}</strong>
            @if($issue->ack_method === 'proxy')
              <span class="badge bg-warning text-dark">Entered by storekeeper {{ $issue->acknowledgedByUser?->name }} on their behalf</span>
            @elseif($issue->ack_method === 'signature')
              <span class="badge bg-success">Self-acknowledged via signature</span>
            @elseif($issue->ack_method === 'password')
              <span class="badge bg-success">Self-acknowledged via password</span>
            @endif
            on {{ $issue->acknowledged_at->format('d M Y H:i') }}
            @if($issue->ack_method === 'signature' && $issue->ack_signature_path)
              <br>
              <img src="{{ Illuminate\Support\Facades\Storage::disk('uploads')->url($issue->ack_signature_path) }}"
                   alt="Signature" style="max-height:80px; border:1px solid #ddd; border-radius:4px; margin-top:4px;">
            @endif
          </div>
        @endif
     </div>
   </div>

   {{-- lines table --}}
   <div class="card shadow-sm">
     <div class="card-body">
        <table id="lineTbl" class="table table-bordered w-100">
           <thead class="table-light">
             <tr>
               <th>SKU</th><th>Product</th>
               <th class="text-end">Qty</th>
               <th class="text-end">Unit Cost</th>
               <th class="text-end">Value</th>
               <th>Loan / Return</th>
               <th class="d-print-none"></th>
             </tr>
           </thead>
        </table>
     </div>
   </div>

   @can('inventory.stock.issues.acknowledge')
   @if($issue->status !== 'draft' && !$issue->isAcknowledged())
   {{-- Acknowledge Receipt modal --}}
   <div class="modal fade" id="acknowledgeModal" tabindex="-1" aria-hidden="true">
     <div class="modal-dialog">
       <form id="acknowledgeForm" class="modal-content">
         <div class="modal-header">
           <h5 class="modal-title"><i class="fas fa-hand-holding me-2"></i>Acknowledge Receipt</h5>
           <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
         </div>
         <div class="modal-body">
           <div class="mb-3">
             <label class="form-label">Recipient <span class="text-danger">*</span></label>
             <select id="ackRecipient" class="form-select" required></select>
           </div>

           <div class="mb-3">
             <label class="form-label">Acknowledgement method <span class="text-danger">*</span></label>
             <select id="ackMethod" class="form-select" required>
               <option value="signature">Recipient signs (signature)</option>
               <option value="password">Recipient enters their password</option>
               <option value="proxy">Storekeeper enters on recipient's behalf</option>
             </select>
           </div>

           <div id="ackSignatureSection">
             @include('partials.signature-pad', ['id' => 'ackSignaturePad'])
           </div>

           <div id="ackPasswordSection" class="d-none">
             <label class="form-label">Recipient's password <span class="text-danger">*</span></label>
             <input type="password" id="ackPassword" class="form-control" autocomplete="off">
           </div>

           <div id="ackProxySection" class="d-none">
             <div class="alert alert-warning small mb-0">
               <i class="fas fa-exclamation-triangle me-1"></i>
               This will be clearly recorded as entered by you, the storekeeper, on the recipient's behalf -
               not as the recipient's own acknowledgement.
             </div>
           </div>
         </div>
         <div class="modal-footer">
           <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
           <button type="submit" class="btn btn-primary">Confirm Receipt</button>
         </div>
       </form>
     </div>
   </div>
   @endif
   @endcan

</div>
@endsection

@push('scripts')
<script>
$(function(){
   const lineTbl = $('#lineTbl').DataTable({
       paging:false, searching:false, ordering:false, info:false,
       ajax: "{{ route('admin.inventory.stock_issues.lines',$issue) }}",
       columns:[
          {data:'sku'},
          {data:'name'},
          {data:'qty',   className:'text-end'},
          {data:'u_cost',className:'text-end'},
          {data:'value', className:'text-end'},
          {data:'loan_status'},
          {data:'loan_action', className:'d-print-none'}
       ],
       responsive:true
   });

   $('#lineTbl').on('click', '.mark-returned', function(){
       const id = $(this).data('id');
       Swal.fire({
           title: 'Mark as returned?',
           icon: 'question',
           showCancelButton: true,
           confirmButtonText: 'Yes, returned'
       }).then(r => {
           if (!r.isConfirmed) return;
           $.post(`/admin/inventory/stock-issues/lines/${id}/return`)
               .done(res => { Swal.fire('Done', res.message, 'success'); lineTbl.ajax.reload(null, false); })
               .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed', 'error'));
       });
   });

   @can('inventory.stock.issues.acknowledge')
   const $ackRecipient = $('#ackRecipient');
   $ackRecipient.select2({
       dropdownParent: $('#acknowledgeModal'), width: '100%',
       placeholder: '-- search employee --', minimumInputLength: 0,
       ajax: {
           url: "{{ route('admin.inventory.stock_issues.employees_lookup') }}",
           dataType: 'json', delay: 250,
           data: p => ({ q: p.term || '' }),
           processResults: d => ({ results: d })
       }
   });

   function toggleAckMethod(){
       const method = $('#ackMethod').val();
       $('#ackSignatureSection').toggleClass('d-none', method !== 'signature');
       $('#ackPasswordSection').toggleClass('d-none', method !== 'password');
       $('#ackProxySection').toggleClass('d-none', method !== 'proxy');
       if (method === 'signature') {
           setTimeout(() => window.resizeSignaturePad && window.resizeSignaturePad('ackSignaturePad'), 150);
       }
   }
   $('#ackMethod').on('change', toggleAckMethod);

   $('#acknowledgeModal').on('shown.bs.modal', function(){
       toggleAckMethod();
       window.resizeSignaturePad && window.resizeSignaturePad('ackSignaturePad');
   });

   $('#acknowledgeForm').on('submit', function(e){
       e.preventDefault();

       const method = $('#ackMethod').val();
       const recipientId = $ackRecipient.val();

       if (!recipientId) {
           Swal.fire('Select a recipient', '', 'warning');
           return;
       }

       const payload = { ack_method: method, recipient_employee_id: recipientId };

       if (method === 'signature') {
           if (window.isSignaturePadEmpty('ackSignaturePad')) {
               Swal.fire('Signature required', 'Please draw a signature first.', 'warning');
               return;
           }
           payload.signature = window.getSignatureDataUrl('ackSignaturePad');
       }

       if (method === 'password') {
           const pw = $('#ackPassword').val();
           if (!pw) {
               Swal.fire('Password required', '', 'warning');
               return;
           }
           payload.password = pw;
       }

       $.post("{{ route('admin.inventory.stock_issues.acknowledge', $issue) }}", payload)
           .done(res => { Swal.fire('Success', res.message, 'success').then(() => location.reload()); })
           .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to acknowledge', 'error'));
   });
   @endcan
});
</script>
@endpush
