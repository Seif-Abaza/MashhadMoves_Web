@php
    $approval = (int) $approval;
@endphp
@if($approval === \App\Models\Video::APPROVAL_APPROVED)
    <span class="badge badge-success p-2" style="font-size:12px;">{{ __('label.approved') }}</span>
@elseif($approval === \App\Models\Video::APPROVAL_REJECTED)
    <span class="badge badge-danger p-2" style="font-size:12px;">{{ __('label.rejected') }}</span>
@else
    <span class="badge badge-warning text-dark p-2" style="font-size:12px;">{{ __('label.pending') }}</span>
@endif
