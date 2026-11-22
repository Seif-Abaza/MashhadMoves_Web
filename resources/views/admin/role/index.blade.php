@extends('admin.layout.page-app')
@section('page_title', __('label.roles'))
@section('tab_title', __('label.roles'))

@section('content')
    @include('admin.layout.sidebar')

    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            <h1 class="page-title-sm">{{ __('label.roles') }}</h1>

            <div class="row">
                <div class="col-sm-10">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{ __('label.dashboard') }}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ __('label.roles') }}</li>
                    </ol>
                </div>
                <div class="col-sm-2">
                    <a href="{{ route('admin.role.create') }}" class="btn btn-default-white mw-120">{{ __('label.add_role') }}</a>
                </div>
            </div>

            <div class="card custom-border-card">
                <div class="card-header"><i class="fa-solid fa-user-shield"></i>{{ __('label.roles') }}</div>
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
                                    <th>{{ __('label.role_name') }}</th>
                                    <th>{{ __('label.description') }}</th>
                                    <th>{{ __('label.system_users') }}</th>
                                    <th>{{ __('label.system_role') }}</th>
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
@endsection

@section('pagescript')
    <script>
        $(document).ready(function() {
            var table = $('#datatable').DataTable({
                ...dataTableDefaults,
                ajax: {
                    url: "{{ route('admin.role.index') }}",
                    data: function(d) {
                        d.input_search = $('#input_search').val();
                    },
                },
                columns: [
                    { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                    { data: 'name', name: 'name' },
                    { data: 'description', name: 'description', orderable: false },
                    { data: 'system_users', name: 'system_users', orderable: false, searchable: false },
                    { data: 'is_system_role', name: 'is_system_role', orderable: false, searchable: false },
                    { data: 'status', name: 'status', orderable: false, searchable: false },
                    { data: 'action', name: 'action', orderable: false, searchable: false },
                ],
            });

            $('#input_search').keyup(function() {
                table.draw();
            });
        });

        function change_status(id) {
            $("#dvloader").show();
            $.ajax({
                type: "GET",
                url: "{{ route('admin.role.show', '') }}" + "/" + id,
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
                },
                error: function(xhr, status, error) {
                    $("#dvloader").hide();
                    toastr.error(error, status);
                }
            });
        }
    </script>
@endsection
