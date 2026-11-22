@extends('admin.layout.page-app')
@section('page_title', __('label.system_users'))
@section('tab_title', __('label.system_users'))

@section('content')
    @include('admin.layout.sidebar')

    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{ __('label.system_users') }}</h1>

            <div class="row">
                <div class="col-sm-10">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('label.dashboard') }}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ __('label.system_users') }}</li>
                    </ol>
                </div>
                <div class="col-sm-2">
                    <button type="button" class="btn btn-default-white mw-120" id="add_system_user">{{ __('label.add_system_user') }}</button>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header"><i class="fa-solid fa-users"></i>{{ __('label.system_users') }}</div>
                <div class="card-body">
                    <div class="page-search p-0">
                        <div class="input-group">
                            <input type="text" id="input_search" class="form-control" placeholder="{{ __('label.search') }}" aria-label="Search">
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered" id="datatable">
                            <thead>
                                <tr>
                                    <th>{{ __('label.#') }}</th>
                                    <th>{{ __('label.user_name') }}</th>
                                    <th>{{ __('label.email') }}</th>
                                    <th>{{ __('label.role_name') }}</th>
                                    <th>{{ __('label.status') }}</th>
                                    <th>{{ __('label.action') }}</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="systemUserModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="systemUserModalTitle">{{ __('label.add_system_user') }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <form id="system_user_form" method="POST">
                    @csrf
                    <input type="hidden" name="_method" id="form_method" value="POST">
                    <div class="modal-body">
                        <div class="form-group">
                            <label>{{ __('label.user_name') }} <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="user_name" id="su_user_name" required>
                        </div>
                        <div class="form-group">
                            <label>{{ __('label.email') }} <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" name="email" id="su_email" required>
                        </div>
                        <div class="form-group">
                            <label>{{ __('label.password') }} <span class="text-danger">*</span></label>
                            <input type="password" class="form-control" name="password" id="su_password" autocomplete="new-password">
                            <small class="form-text text-muted" id="password_hint">{{ __('label.leave_blank_password') }}</small>
                        </div>
                        <div class="form-group">
                            <label>{{ __('label.assign_role') }} <span class="text-danger">*</span></label>
                            <select class="form-control" name="role_id" id="su_role_id" required>
                                @foreach($roles as $role)
                                    <option value="{{ $role->id }}">{{ $role->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label>{{ __('label.status') }}</label>
                            <select class="form-control" name="status" id="su_status">
                                <option value="1">{{ __('label.active') }}</option>
                                <option value="0">{{ __('label.inactive') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('label.cancel') }}</button>
                        <button type="submit" class="btn btn-primary">{{ __('label.submit') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('pagescript')
    <script>
        var storeUrl = "{{ route('admin.system-user.store') }}";
        var editUrl = "{{ route('admin.system-user.edit', '') }}";
        var updateUrl = "{{ route('admin.system-user.update', '') }}";

        $(document).ready(function() {
            var table = $('#datatable').DataTable({
                ...dataTableDefaults,
                ajax: {
                    url: "{{ route('admin.system-user.index') }}",
                    data: function(d) {
                        d.input_search = $('#input_search').val();
                    },
                },
                columns: [
                    { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                    { data: 'user_name', name: 'user_name' },
                    { data: 'email', name: 'email' },
                    { data: 'role_name', name: 'role_name', orderable: false, searchable: false },
                    { data: 'status', name: 'status', orderable: false, searchable: false },
                    { data: 'action', name: 'action', orderable: false, searchable: false },
                ],
            });

            $('#input_search').keyup(function() {
                table.draw();
            });

            $('#add_system_user').on('click', function() {
                $('#system_user_form')[0].reset();
                $('#form_method').val('POST');
                $('#system_user_form').attr('action', storeUrl);
                $('#systemUserModalTitle').text('{{ __("label.add_system_user") }}');
                $('#su_password').prop('required', true);
                $('#password_hint').hide();
                $('#systemUserModal').modal('show');
            });

            $(document).on('click', '.edit_system_user', function() {
                var id = $(this).data('id');
                $.ajax({
                    type: "GET",
                    url: editUrl + '/' + id,
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(resp) {
                        if (resp.status != 200) { toastr.error(resp.errors); return; }
                        var item = resp.data;
                        $('#system_user_form')[0].reset();
                        $('#su_user_name').val(item.user_name);
                        $('#su_email').val(item.email);
                        $('#su_role_id').val(item.role_id);
                        $('#su_status').val(item.status);
                        $('#form_method').val('PUT');
                        $('#system_user_form').attr('action', updateUrl + '/' + id);
                        $('#systemUserModalTitle').text('{{ __("label.edit_system_user") }}');
                        $('#su_password').prop('required', false);
                        $('#password_hint').show();
                        $('#systemUserModal').modal('show');
                    }
                });
            });

            $('#system_user_form').on('submit', function(e) {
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
                            $('#systemUserModal').modal('hide');
                            toastr.success(resp.success);
                            table.draw(false);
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

        function change_status(id) {
            $("#dvloader").show();
            $.ajax({
                type: "GET",
                url: "{{ route('admin.system-user.show', '') }}" + "/" + id,
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(resp) {
                    $("#dvloader").hide();
                    if (resp.status == 200) {
                        if (resp.status_code == 1) {
                            $('#' + id).removeClass('status-off').addClass('status-on');
                            $('#text_' + id).text('{{ __("label.active") }}').removeClass('text-danger').addClass('text-success');
                        } else {
                            $('#' + id).removeClass('status-on').addClass('status-off');
                            $('#text_' + id).text('{{ __("label.inactive") }}').removeClass('text-success').addClass('text-danger');
                        }
                        toastr.success(resp.success);
                    } else {
                        toastr.error(resp.errors);
                    }
                }
            });
        }
    </script>
@endsection
