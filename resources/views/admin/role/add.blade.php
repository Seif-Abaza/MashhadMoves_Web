@extends('admin.layout.page-app')
@section('page_title', $role ? __('label.edit_role') : __('label.add_role'))
@section('tab_title', $role ? __('label.edit_role') : __('label.add_role'))

@section('content')
    @include('admin.layout.sidebar')

    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{ $role ? __('label.edit_role') : __('label.add_role') }}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('label.dashboard') }}</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('admin.role.index') }}">{{ __('label.roles') }}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ $role ? __('label.edit_role') : __('label.add_role') }}</li>
                    </ol>
                </div>
            </div>

            <form id="role_form" method="POST" action="{{ $role ? route('admin.role.update', $role->id) : route('admin.role.store') }}">
                @csrf
                @if($role) @method('PUT') @endif

                <div class="card custom-border-card">
                    <div class="card-header"><i class="fa-solid fa-user-shield"></i>{{ __('label.role_details') }}</div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label>{{ __('label.role_name') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="name" value="{{ old('name', $role->name ?? '') }}" placeholder="{{ __('label.name_here') }}" required>
                            </div>
                            <div class="form-group col-md-6">
                                <label>{{ __('label.description') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="description" value="{{ old('description', $role->description ?? '') }}" placeholder="{{ __('label.description_here') }}" required>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label>{{ __('label.status') }}</label>
                                <select class="form-control" name="status">
                                    <option value="1" {{ (string) old('status', $role->status ?? 1) === '1' ? 'selected' : '' }}>{{ __('label.active') }}</option>
                                    <option value="0" {{ (string) old('status', $role->status ?? 1) === '0' ? 'selected' : '' }}>{{ __('label.inactive') }}</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card custom-border-card">
                    <div class="card-header"><i class="fa-solid fa-key"></i>{{ __('label.assign_permissions') }}</div>
                    <div class="card-body">
                        <div class="row">
                            @foreach($modules as $moduleKey => $moduleActions)
                                <div class="col-md-6 mb-3">
                                    <div class="border rounded h-100 p-3">
                                        <div class="form-check mb-2">
                                            <input class="form-check-input perm-select-all" type="checkbox" id="all_{{ $moduleKey }}" data-module="{{ $moduleKey }}">
                                            <label class="form-check-label font-weight-bold" for="all_{{ $moduleKey }}">{{ __('label.module_' . $moduleKey) }}</label>
                                        </div>
                                        <div class="d-flex flex-wrap" style="gap: 10px;">
                                            @foreach($permissionActions as $action)
                                                @if(in_array($action, $moduleActions))
                                                    @php
                                                        $enabled = isset($selected[$moduleKey]) && (int) $selected[$moduleKey]->{$action} === 1;
                                                    @endphp
                                                    <div class="form-check">
                                                        <input class="form-check-input perm-checkbox" type="checkbox" data-module="{{ $moduleKey }}"
                                                               name="permissions[{{ $moduleKey }}][{{ $action }}]" value="1"
                                                               id="perm_{{ $moduleKey }}_{{ $action }}" {{ $enabled ? 'checked' : '' }}>
                                                        <label class="form-check-label" for="perm_{{ $moduleKey }}_{{ $action }}">
                                                            {{ $moduleKey === 'video' && $action === 'can_approve' ? __('label.movie_approval') : __('label.' . $action) }}
                                                        </label>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="form-group mb-4">
                    <button type="submit" class="btn btn-primary">{{ $role ? __('label.update') : __('label.submit') }}</button>
                    <a href="{{ route('admin.role.index') }}" class="btn btn-secondary">{{ __('label.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('pagescript')
    <script>
        $(document).ready(function() {
            $('.perm-select-all').on('change', function() {
                $('.perm-checkbox[data-module="' + $(this).data('module') + '"]').prop('checked', $(this).is(':checked'));
            });

            $('.perm-checkbox').on('change', function() {
                var module = $(this).data('module');
                var all = $('.perm-checkbox[data-module="' + module + '"]');
                $('#all_' + module).prop('checked', all.length === all.filter(':checked').length);
            });

            @foreach($modules as $moduleKey => $moduleActions)
                (function() {
                    var all = $('.perm-checkbox[data-module="{{ $moduleKey }}"]');
                    $('#all_{{ $moduleKey }}').prop('checked', all.length > 0 && all.filter(':checked').length === all.length);
                })();
            @endforeach

            $('#role_form').on('submit', function(e) {
                e.preventDefault();
                $("#dvloader").show();
                $.ajax({
                    type: "POST",
                    url: $(this).attr('action'),
                    data: $(this).serialize(),
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(resp) {
                        $("#dvloader").hide();
                        if (resp.status == 200) {
                            toastr.success(resp.success);
                            setTimeout(function() { window.location = "{{ route('admin.role.index') }}"; }, 700);
                        } else {
                            toastr.error(resp.errors);
                        }
                    },
                    error: function(xhr, status, error) {
                        $("#dvloader").hide();
                        toastr.error(error, status);
                    }
                });
            });
        });
    </script>
@endsection
