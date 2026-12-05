@extends('admin.layout.page-app')
@section('page_title', __('label.app_settings'))
@section('tab_title', __('label.app_settings'))

@section('content')
    @include('admin.layout.sidebar')

    <div class="right-content">
        @include('admin.layout.header')

        <div class="body-content">
            <!-- mobile title -->
            <h1 class="page-title-sm">{{__('label.app_settings')}}</h1>

            <div class="row">
                <div class="col-sm-12">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">{{__('label.dashboard')}}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{__('label.app_settings')}}</li>
                    </ol>
                </div>
            </div>

            <ul class="nav nav-pills custom-tabs inline-tabs mt-0" id="pills-tab" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active" id="app-tab" data-toggle="tab" href="#app" role="tab" aria-controls="app" aria-selected="true">{{__('label.app_settings')}}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="configrations-tab" data-toggle="tab" href="#configrations" role="tab" aria-controls="configrations" aria-selected="false">{{__('label.configrations')}}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="otp-tab" data-toggle="tab" href="#otp" role="tab" aria-controls="otp" aria-selected="false">{{__('label.otp_gateways')}}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="smtp-tab" data-toggle="tab" href="#smtp" role="tab" aria-controls="smtp" aria-selected="false">{{__('label.smtp')}}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="social-tab" data-toggle="tab" href="#social" role="tab" aria-controls="social" aria-selected="false">{{__('label.social_setting')}}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="onboarding-tab" data-toggle="tab" href="#onboarding" role="tab" aria-controls="onboarding" aria-selected="false">{{__('label.onboarding_screen')}}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="awss3-tab" data-toggle="tab" href="#awss3" role="tab" aria-controls="awss3" aria-selected="false">{{__('label.storage')}}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="ipfs-tab" data-toggle="tab" href="#ipfs" role="tab" aria-controls="ipfs" aria-selected="false">{{__('label.ipfs_configuration')}}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="landing-tab" data-toggle="tab" href="#landing" role="tab" aria-controls="landing" aria-selected="false">{{__('label.landing_page_settings')}}</a>
                </li>
            </ul>

            <div class="tab-content" id="pills-tabContent">
                <!-- App Setting -->
                <div class="tab-pane fade show active" id="app" role="tabpanel" aria-labelledby="app-tab">
                    <div class="card custom-border-card">
                        <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.app_settings')}}</div>
                        <form id="app_setting" enctype="multipart/form-data">
                            <div class="card-body pb-0">
                                <div class="form-row">
                                <input type="hidden" name="old_storage_type" value="{{$data['app_logo_storage_type']}}">
                                    <div class="col-md-9">
                                        <div class="form-row">
                                            <div class="form-group col-md-4">
                                                <label>{{__('label.app_name')}}</label>
                                                <input type="text" name="app_name" value="{{$data['app_name']}}" class="dl-input" placeholder="{{__('label.app_name_here')}}">
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>{{__('label.app_version')}}</label>
                                                <input type="text" name="app_version" value="{{$data['app_version']}}" class="dl-input" placeholder="{{__('label.app_version_here')}}">
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>{{__('label.author')}}</label>
                                                <input type="text" name="author" value="{{$data['author']}}" class="dl-input" placeholder="{{__('label.author_here')}}">
                                            </div>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group col-md-4">
                                                <label>{{__('label.email')}} </label>
                                                <input type="email" name="email"  value="{{$data['email']}}" class="dl-input" placeholder="{{__('label.email_here')}}">
                                            </div>
                                            <div class="form-group  col-md-4">
                                                <label> {{__('label.contact')}} </label>
                                                <input type="text" name="contact" value="{{$data['contact']}}" class="dl-input" placeholder="{{__('label.contact_here')}}">
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>{{__('label.website')}}</label>
                                                <input type="text" name="website" value="{{$data['website']}}" class="dl-input" placeholder="{{__('label.website_here')}}">
                                            </div>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group col-md-12">
                                                <label>{{__('label.app_description')}}</label>
                                                <textarea name="app_desripation" rows="2" class="dl-input" placeholder="{{__('label.description_here')}}">{{$data['app_desripation']}}</textarea>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group ml-5">
                                            <label>{{__('label.image')}}</label>
                                            <div class="avatar-upload my-2 image-upload-wrapper">
                                                <input type='file' name="app_logo" class="imageUpload" accept=".png, .jpg, .jpeg, .webp" hidden/>
                                                <label class="avatar-preview">
                                                    <img src="{{ $data['app_logo'] }}" class="imagePreview" />
                                                </label>
                                            </div>
                                            <input type="hidden" name="old_app_logo" value="{{$data['app_logo']}}">                                       
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer mt-0">
                                <button type="button" class="btn btn-default mw-120" onclick="app_setting()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            </div>
                        </form>
                    </div>
                    <div class="form-row">
                        <div class="col-6">
                            <!-- API Configrations -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.api_configrations')}}</div>
                                <div class="card-body">
                                    <div class="input-group">
                                        <input type="text" readonly value="{{url('/')}}/api/" name="api_path" class="dl-input" id="api_path">
                                        <button type="button" class="btn btn-default ml-2" style="border-radius: 10px;" onclick="Function_Api_path()" title="{{__('label.copy')}}">
                                            <i class="fa-solid fa-copy fa-xl"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <!-- TMDb Api Key -->
                            @if( env('DEMO_MODE') == 'OFF')
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.tmdb_api_key')}}</div>
                                    <form id="save_tmdb_api_key">
                                        <div class="card-body pb-0">
                                            <div class="form-row">
                                                <div class="col-4">
                                                    <div class="form-group">
                                                        <label>{{__('label.tmdb_active')}}<span class="text-danger">*</span></label>
                                                        <div class="radio-group">
                                                            <div class="custom-control custom-radio">
                                                                <input type="radio" name="tmdb_status" id="tmdb_status_yes" class="custom-control-input" value="1" {{$data['tmdb_status'] == 1 ? 'checked' : ''}}>
                                                                <label class="custom-control-label" for="tmdb_status_yes">{{__('label.yes')}}</label>
                                                            </div>
                                                            <div class="custom-control custom-radio">
                                                                <input type="radio" name="tmdb_status" id="tmdb_status_no" class="custom-control-input" value="0" {{$data['tmdb_status'] == 0 ? 'checked' : ''}}>
                                                                <label class="custom-control-label" for="tmdb_status_no">{{__('label.no')}}</label>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="form-group col-8 tmdb_api_key">
                                                    <label>{{__('label.tmdb_api_key')}}<span class="text-danger">*</span></label>
                                                    <input type="text" name="tmdb_api_key" class="dl-input" value="{{$data['tmdb_api_key']}}" placeholder="{{__('label.key_here')}}">
                                                    <label class="mt-1 text-gray">{{__('label.tmdb_notes')}} <a href="https://developer.themoviedb.org/docs/getting-started" target="_blank" class="btn-link">{{__('label.click_here')}}</a></label>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="card-footer mt-1">
                                            <button type="button" class="btn btn-default mw-120" onclick="save_tmdb_api_key()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        </div>
                                    </form>
                                </div>
                            @endif
                            <!-- Purchase Code -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.purchase_code')}}</div>
                                <div class="card-body pb-0">
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label>{{__('label.purchase_code')}}</label>
                                            <input type="text" class="dl-input" value="{{env('PURCHASE_CODE')}}" readonly>
                                        </div>
                                        <div class="form-group col-md-6">
                                            <label> {{__('label.envato_name')}}</label>
                                            <input type="text" class="dl-input" value="{{env('BUYER_USERNAME')}}" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.commission')}}</div>
                                <form id="commission_setting" enctype="multipart/form-data">
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="form-group col-12">
                                                <label>{{__('label.commission')}}(%)</label>
                                                <input type="number" value="{{ $data['commission'] }}" min="0" max="100" name="commission" class="dl-input" placeholder="{{__('label.commission_here')}}">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer mt-0">
                                        <button type="button" class="btn btn-default mw-120" onclick="commission_setting()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    </div>
                                </form>
                            </div>
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.vdocipher')}}</div>
                                <form id="save_vdocipher">
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-6">
                                                <div class="form-group">
                                                    <label>{{__('label.status')}}</label>
                                                    <div class="radio-group">
                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" name="vdocipher_status" id="vdocipher_status_dev" class="custom-control-input" value="0" {{ $data['vdocipher_status'] == 0 ? 'checked' : ''}}>
                                                            <label class="custom-control-label" for="vdocipher_status_dev">{{__('label.dev')}}</label>
                                                        </div>
                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" name="vdocipher_status" id="vdocipher_status_prod" class="custom-control-input" value="1" {{ $data['vdocipher_status'] == 1 ? 'checked' : ''}}>
                                                            <label class="custom-control-label" for="vdocipher_status_prod">{{__('label.prod')}}</label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group col-md-12">
                                                <label>{{__('label.api_secret_key')}}</label>
                                                <input type="text" name="vdocipher_api_secret_key" class="dl-input" value="{{ $data['vdocipher_api_secret_key'] }}" placeholder="{{__('label.key_here')}}">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer mt-0">
                                        <button type="button" class="btn btn-default mw-120" onclick="save_vdocipher()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    </div>
                                </form>
                            </div>
                            <!-- Refer & Earn Settings -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.refer_and_earn_settings')}}</div>
                                <form id="save_refer_and_earn" enctype="multipart/form-data">
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-6">
                                                <div class="form-group">
                                                    <label>{{__('label.refer_and_earn_status')}}</label>
                                                    <div class="radio-group">
                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" name="refer_and_earn_status" id="refer_and_earn_status_enable" class="custom-control-input" value="1" {{ $data['refer_and_earn_status'] == 1 ? 'checked' : ''}}>
                                                            <label class="custom-control-label" for="refer_and_earn_status_enable">{{__('label.enable')}}</label>
                                                        </div>
                                                        <div class="custom-control custom-radio">
                                                            <input type="radio" name="refer_and_earn_status" id="refer_and_earn_status_disable" class="custom-control-input" value="0" {{ $data['refer_and_earn_status'] == 0 ? 'checked' : ''}}>
                                                            <label class="custom-control-label" for="refer_and_earn_status_disable">{{__('label.disable')}}</label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="refer_earn_fields">
                                            <div class="form-row">
                                                <div class="form-group col-md-6">
                                                    <label>{{__('label.parent_user_earn')}}</label>
                                                    <input type="number" name="parent_user_earn" class="dl-input" value="{{$data['parent_user_earn']}}" min="0" placeholder="0">
                                                </div>
                                                <div class="form-group col-md-6">
                                                    <label>{{__('label.child_user_earn')}}</label>
                                                    <input type="number" name="child_user_earn" class="dl-input" value="{{$data['child_user_earn']}}" min="0" placeholder="0">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer mt-0">
                                        <button type="button" class="btn btn-default mw-120" onclick="save_refer_and_earn()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    </div>
                                </form>
                            </div>
                        </div>
                        <div class="col-6">
                            <!-- API Token -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.api_token')}}</div>
                                <div class="card-body">
                                    <form id="save_key">
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        @php
                                            $token = env('DEMO_MODE') == 'ON' ? 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx' : env('API_TOKEN');
                                        @endphp
                                        <div class="input-group">
                                            <input type="text" readonly value="{{ $token }}" name="api_token" class="dl-input" id="api_token">
                                            <button type="button" class="btn btn-default ml-2" style="border-radius: 10px;" onclick="Function_Api_token()" title="{{__('label.copy')}}">
                                                <i class="fa-solid fa-copy fa-xl"></i>
                                            </button>
                                            <button type="button" class="btn btn-default ml-2" style="border-radius: 10px;" id="generateBtn" title="{{__('label.reset')}}">
                                                <i class="fa-solid fa-rotate fa-xl"></i>
                                            </button>
                                            <button type="button" class="btn btn-default ml-2" style="border-radius: 10px;" onclick="save_key()">
                                                <i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.update')}}
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            <!-- Currency Settings -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.currency_settings')}}</div>
                                <form id="save_currency">
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="form-group col-md-6">
                                                <label>{{__('label.currency_name')}}</label>
                                                <input type="text" name="currency" class="dl-input" value="{{ $data['currency'] }}" placeholder="{{__('label.currency_name_here')}}">
                                            </div>
                                            <div class="form-group col-md-6">
                                                <label> {{__('label.currency_code')}}</label>
                                                <input type="text" name="currency_code" class="dl-input" value="{{ $data['currency_code'] }}" placeholder="{{__('label.currency_code_here')}}">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer mt-0">
                                        <button type="button" class="btn btn-default mw-120" onclick="save_currency()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    </div>
                                </form>
                            </div>
                            <!-- App Download Platform -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.app_download_platform')}}</div>
                                <form id="save_appdownload">
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="form-group col-md-12">
                                                <label>{{__('label.playstore_url')}}</label>
                                                <input type="text" name="playstore_url" class="dl-input" value="{{ $data['playstore_url'] }}" placeholder="{{__('label.playstore_url_here')}}">
                                            </div>
                                            <div class="form-group col-md-12">
                                                <label> {{__('label.appstore_url')}}</label>
                                                <input type="text" name="appstore_url" class="dl-input" value="{{ $data['appstore_url'] }}" placeholder="{{__('label.appstore_url_here')}}">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer mt-0">
                                        <button type="button" class="btn btn-default mw-120" onclick="save_appdownload()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    </div>
                                </form>
                            </div>
                            <!-- Web Client Id -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.web_client_id')}}</div>
                                <form id="save_web_client_id">
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="form-group col-md-12">
                                                <input type="text" name="web_client_id" class="dl-input" value="{{ $data['web_client_id'] }}" placeholder="{{__('label.id_here')}}">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer mt-0">
                                        <button type="button" class="btn btn-default mw-120" onclick="save_web_client_id()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    </div>
                                </form>
                            </div>
                            <!-- Vapid_key -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.vapid_key')}}</div>
                                <form id="save_vapid_key">
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="form-group col-md-12">
                                                <input type="text" name="vapid_key" class="dl-input" value="{{$data['vapid_key']}}" placeholder="{{__('label.key_here')}}">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer mt-0">
                                        <button type="button" class="btn btn-default mw-120" onclick="save_vapid_key()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    </div>
                                </form>
                            </div>
                            <!-- Withdrawal Amount -->
                            <div class="card custom-border-card">
                                <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.min_withdrawal_amount')}}</div>
                                <form id="save_min_withdrawal_amount">
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="form-group col-md-12">
                                                <input type="text" name="min_withdrawal_amount" class="dl-input" value="{{$data['min_withdrawal_amount']}}" placeholder="{{__('label.amount_here')}}">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card-footer mt-0">
                                        <button type="button" class="btn btn-default mw-120" onclick="save_min_withdrawal_amount()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Basic Configrations -->
                <div class="tab-pane fade" id="configrations" role="tabpanel" aria-labelledby="configrations-tab">
                    <form id="save_basic_configrations">
                        <div class="form-row">
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.app_login')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="app_login" id="app_login_yes" class="custom-control-input" value="1" {{ $data['app_login'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="app_login_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="app_login" id="app_login_no" class="custom-control-input" value="0" {{ $data['app_login'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="app_login_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.auto_play_trailer_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="auto_play_trailer" id="auto_play_trailer_yes" class="custom-control-input" value="1" {{ $data['auto_play_trailer'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="auto_play_trailer_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="auto_play_trailer" id="auto_play_trailer_no" class="custom-control-input" value="0" {{ $data['auto_play_trailer'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="auto_play_trailer_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.active_tv_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="active_tv_status" id="active_tv_status_yes" class="custom-control-input" value="1" {{ $data['active_tv_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="active_tv_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="active_tv_status" id="active_tv_status_no" class="custom-control-input" value="0" {{ $data['active_tv_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="active_tv_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.parent_control_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="parent_control_status" id="parent_control_status_yes" class="custom-control-input" value="1" {{ $data['parent_control_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="parent_control_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="parent_control_status" id="parent_control_status_no" class="custom-control-input" value="0" {{ $data['parent_control_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="parent_control_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.watchlist_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="watchlist_status" id="watchlist_status_yes" class="custom-control-input" value="1" {{ $data['watchlist_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="watchlist_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="watchlist_status" id="watchlist_status_no" class="custom-control-input" value="0" {{ $data['watchlist_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="watchlist_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.download_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="download_status" id="download_status_yes" class="custom-control-input" value="1" {{ $data['download_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="download_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="download_status" id="download_status_no" class="custom-control-input" value="0" {{ $data['download_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="download_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.continue_watching_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="continue_watching_status" id="continue_watching_status_yes" class="custom-control-input" value="1" {{ $data['continue_watching_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="continue_watching_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="continue_watching_status" id="continue_watching_status_no" class="custom-control-input" value="0" {{ $data['continue_watching_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="continue_watching_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.onboarding_screen_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="on_boarding_screen_status" id="on_boarding_screen_status_yes" class="custom-control-input" value="1" {{ $data['on_boarding_screen_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="on_boarding_screen_status_yes">Yes</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="on_boarding_screen_status" id="on_boarding_screen_status_no" class="custom-control-input" value="0" {{ $data['on_boarding_screen_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="on_boarding_screen_status_no">No</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.coupon_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="coupon_status" id="coupon_status_yes" class="custom-control-input" value="1" {{ $data['coupon_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="coupon_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="coupon_status" id="coupon_status_no" class="custom-control-input" value="0" {{ $data['coupon_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="coupon_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.rent_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="rent_status" id="rent_status_yes" class="custom-control-input" value="1" {{ $data['rent_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="rent_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="rent_status" id="rent_status_no" class="custom-control-input" value="0" {{ $data['rent_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="rent_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.multiple_device_sync')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-6 form-group">
                                                <label>Multiple Device Sync<span class="text-danger">*</span></label>
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="multiple_device_sync" id="multiple_device_sync_yes" class="custom-control-input" value="1" {{ $data['multiple_device_sync'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="multiple_device_sync_yes">Yes</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="multiple_device_sync" id="multiple_device_sync_no" class="custom-control-input" value="0" {{ $data['multiple_device_sync'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="multiple_device_sync_no">No</label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-6 form-group no_of_device_sync">
                                                <label>Number Of Device Sync<span class="text-danger">*</span></label>
                                                <input type="number" name="no_of_device_sync" value="@if($data && isset($data['no_of_device_sync'])){{$data['no_of_device_sync']}}@endif" min="0" class="dl-input" placeholder="Enter Number">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div> -->
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.video_player_ima_ads_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="video_player_ima_ads_status" id="video_player_ima_ads_status_yes" class="custom-control-input" value="1" {{ $data['video_player_ima_ads_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="video_player_ima_ads_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="video_player_ima_ads_status" id="video_player_ima_ads_status_no" class="custom-control-input" value="0" {{ $data['video_player_ima_ads_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="video_player_ima_ads_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.screen_recording_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="screen_recording_status" id="screen_recording_status_yes" class="custom-control-input" value="1" {{ $data['screen_recording_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="screen_recording_status_yes">{{__('label.enable')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="screen_recording_status" id="screen_recording_status_no" class="custom-control-input" value="0" {{ $data['screen_recording_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="screen_recording_status_no">{{__('label.disable')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.subscription_status')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="subscription_status" id="subscription_status_yes" class="custom-control-input" value="1" {{ $data['subscription_status'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="subscription_status_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="subscription_status" id="subscription_status_no" class="custom-control-input" value="0" {{ $data['subscription_status'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="subscription_status_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <label class="mb-1" style="color: var(--white-color);">{{__('label.subscription_status_notes')}}</label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="card custom-border-card">
                                    <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.auto_approve_reviews')}}<span class="text-danger">*</span></div>
                                    <div class="card-body pb-0">
                                        <div class="form-row">
                                            <div class="col-12">
                                                <div class="radio-group">
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="auto_approve_reviews" id="auto_approve_reviews_yes" class="custom-control-input" value="1" {{ $data['auto_approve_reviews'] == 1 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="auto_approve_reviews_yes">{{__('label.yes')}}</label>
                                                    </div>
                                                    <div class="custom-control custom-radio">
                                                        <input type="radio" name="auto_approve_reviews" id="auto_approve_reviews_no" class="custom-control-input" value="0" {{ $data['auto_approve_reviews'] == 0 ? 'checked' : ''}}>
                                                        <label class="custom-control-label" for="auto_approve_reviews_no">{{__('label.no')}}</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="border-top pt-3 text-right">
                            <button type="button" class="btn btn-default-white mw-120" onclick="save_basic_configrations()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        </div>
                    </form>
                </div>
                <!-- OTP & Messaging Gateways -->
                <div class="tab-pane fade" id="otp" role="tabpanel" aria-labelledby="otp-tab">
                    <div class="card custom-border-card">
                        <div class="card-header"><i class="fa-brands fa-telegram"></i>{{__('label.telegram_settings')}}</div>
                        <form id="messaging_setting">
                            <div class="card-body pb-0">
                                <div class="form-row">
                                    <div class="form-group col-md-4">
                                        <label>{{__('label.telegram_bot_token')}}</label>
                                        <input type="text" name="telegram_bot_token" class="dl-input" value="{{ $data['telegram_bot_token'] ?? '' }}" placeholder="{{__('label.telegram_bot_token')}}">
                                    </div>
                                    <div class="form-group col-md-4">
                                        <label>{{__('label.telegram_bot_name')}}</label>
                                        <input type="text" name="telegram_bot_name" class="dl-input" value="{{ $data['telegram_bot_name'] ?? '@mashhad_movies_bot' }}" placeholder="{{__('label.telegram_bot_name')}}">
                                    </div>
                                    <div class="form-group col-md-4">
                                        <label>{{__('label.telegram_user_id')}}</label>
                                        <input type="text" name="telegram_user_id" class="dl-input" value="{{ $data['telegram_user_id'] ?? '' }}" placeholder="{{__('label.telegram_user_id')}}">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group col-md-4">
                                        <label>{{__('label.telegram_api_url')}}</label>
                                        <input type="url" name="telegram_api_url" class="dl-input" value="{{ $data['telegram_api_url'] ?? '' }}">
                                    </div>
                                </div>
                                <div class="form-row">
                                <div class="form-group col-md-4">
                                    <label>{{__('label.telegram_otp')}}</label>
                                    <div class="custom-control custom-switch mt-2">
                                        <input type="hidden" name="telegram_enabled" value="0">
                                        <input type="checkbox" name="telegram_enabled" id="telegram_enabled" class="custom-control-input" value="1" {{ ($data['telegram_enabled'] ?? 0) == 1 ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="telegram_enabled">{{__('label.otp_channel_telegram')}}</label>
                                    </div>
                                </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                <!-- SMTP -->
                <div class="tab-pane fade" id="smtp" role="tabpanel" aria-labelledby="smtp-tab">
                    <div class="card custom-border-card">
                        <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.email_setting_smtp')}}</div>
                        <form id="smtp_setting">
                            <div class="card-body pb-0">
                                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                <input type="hidden" name="id" value="@if($smtp){{$smtp->id}}@endif">
                                <div class="form-row">
                                    <div class="form-group  col-md-3">
                                        <label>{{__('label.is_smtp_active')}}<span class="text-danger">*</span></label>
                                        <select name="status" class="dl-input">
                                            <option value="">{{__('label.select_status')}}</option>
                                            <option value="0" @if($smtp){{ $smtp->status == 0  ? 'selected' : ''}}@endif>{{__('label.no')}}</option>
                                            <option value="1" @if($smtp){{ $smtp->status == 1  ? 'selected' : ''}}@endif>{{__('label.yes')}}</option>
                                        </select>
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.host')}}<span class="text-danger">*</span></label>
                                        <input type="text" name="host" class="dl-input" value="@if($smtp){{$smtp->host}}@endif" placeholder="{{__('label.host_here')}}">
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.port')}}<span class="text-danger">*</span></label>
                                        <input type="text" name="port" class="dl-input" value="@if($smtp){{$smtp->port}}@endif" placeholder="{{__('label.port_here')}}">
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.protocol')}}<span class="text-danger">*</span></label>
                                        <input type="text" name="protocol" class="dl-input" value="@if($smtp){{$smtp->protocol}}@endif" placeholder="{{__('label.protocol_here')}}">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.user_name')}}<span class="text-danger">*</span></label>
                                        <input type="text" name="user" class="dl-input" value="@if($smtp){{$smtp->user}}@endif" placeholder="{{__('label.user_name_here')}}">
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.password')}}<span class="text-danger">*</span></label>
                                        <input type="password" name="pass" class="dl-input" value="@if($smtp){{$smtp->pass}}@endif" placeholder="{{__('label.password_here')}}">
                                        <label class="mt-1 text-gray">{{__('label.search_for_better_result')}} <a href="https://support.google.com/mail/answer/185833?hl=en" target="_blank" class="btn-link">{{__('label.click_here')}}</a></label>
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.from_name')}}<span class="text-danger">*</span></label>
                                        <input type="text" name="from_name" class="dl-input" value="@if($smtp){{$smtp->from_name}}@endif" placeholder="{{__('label.from_name_here')}}">
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.from_email')}}<span class="text-danger">*</span></label>
                                        <input type="text" name="from_email" class="dl-input" value="@if($smtp){{$smtp->from_email}}@endif" placeholder="{{__('label.from_email_here')}}">
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer mt-0">
                                <button type="button" class="btn btn-default mw-120" onclick="smtp_setting()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                            </div>
                        </form>
                    </div>
                </div>
                <!-- Social Links -->
                <div class="tab-pane fade" id="social" role="tabpanel" aria-labelledby="social-tab">
                    <div class="card custom-border-card">
                        <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.social_links')}}</div>
                        <form id="social_link" enctype="multipart/form-data">
                            <div class="card-body pb-0">
                                <input type="hidden" name="step_storage_type[]" value="">
                                <div class="row col-md-12">
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.name')}}</label>
                                        <input type="text" name="name[]" class="dl-input" placeholder="{{__('label.name_here')}}">
                                    </div>
                                    <div class="form-group col-md-4">
                                        <label>{{__('label.url')}}</label>
                                        <input type="url" name="url[]" class="dl-input" placeholder="{{__('label.url_here')}}">
                                    </div>  
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.icon')}}</label>
                                        <input type="file" name="image[]" class="dl-input social_img" id="social_img" accept=".png, .jpg, .jpeg, .webp">
                                        <input type="hidden" name="old_image[]" value="">
                                    </div>
                                    <div class="form-group col-md-1">
                                        <div class="custom-file">
                                            <img src="{{asset('assets/imgs/upload_img.png')}}" style="height: 90px; width: 90px;" id="link_img_social_img">
                                        </div>
                                    </div>
                                    <div class="col-md-1 mt-2">
                                        <div class="flex-grow-1 px-5 d-inline-flex">
                                            <div class="change mr-3 mt-4" id="add_btn" title="{{__('label.add_more')}}">
                                                <a class="btn btn-success add-more text-white" onclick="add_more_link()">+</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @for ($i=0; $i < count($social_link); $i++)
                                    <div class="social_part">
                                        <input type="hidden" name="step_storage_type[]" value="{{ $social_link[$i]['storage_type'] }}">
                                        <div class="row col-lg-12">
                                            <div class="form-group col-md-3">
                                                <label>{{__('label.name')}}</label>
                                                <input type="text" name="name[]" value="{{ $social_link[$i]['name'] }}" class="dl-input" placeholder="{{__('label.name_here')}}">
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>{{__('label.url')}}</label>
                                                <input type="url" name="url[]" value="{{ $social_link[$i]['url'] }}" class="dl-input" placeholder="{{__('label.url_here')}}">
                                            </div>
                                            <div class="form-group col-md-3">
                                                <label>{{__('label.icon')}}</label>
                                                <input type="file" name="image[]" class="dl-input social_img" id="social_img_{{$i}}" accept=".png, .jpg, .jpeg, .webp">
                                                <input type="hidden" name="old_image[]" value="{{ basename($social_link[$i]['image']) }}">
                                            </div>
                                            <div class="form-group col-md-1">
                                                <div class="custom-file">
                                                    <img src="{{$social_link[$i]['image']}}" style="height: 90px; width: 90px;" id="link_img_social_img_{{$i}}">
                                                </div>
                                            </div>
                                            <div class="col-md-1 mt-2">
                                                <div class="flex-grow-1 px-5 d-inline-flex">
                                                    <div class="change mr-3 mt-4" id="add_btn" title="{{__('label.remove')}}">
                                                        <a class="btn btn-danger text-white remove_link">-</a>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endfor               
                                
                                <div class="after-add-more"></div>
                            </div>
                            <div class="card-footer mt-1">
                                <button type="button" class="btn btn-default mw-120" onclick="social_link()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            </div>
                        </form>
                    </div>
                </div>
                <!-- Onboarding Screen -->
                <div class="tab-pane fade" id="onboarding" role="tabpanel" aria-labelledby="onboarding-tab">
                    <div class="card custom-border-card">
                        <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.onboarding_screen')}}</div>
                        <form id="onboarding_form" enctype="multipart/form-data">
                            <div class="card-body pb-0">
                                <input type="hidden" name="screen_storage_type[]" value="">
                                <div class="row col-md-12">
                                    <div class="form-group col-md-4">
                                        <label>{{__('label.title')}}</label>
                                        <input type="text" name="title[]" class="dl-input" placeholder="{{__('label.title_here')}}">
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.description')}}</label>
                                        <input type="text" name="description[]" class="dl-input" placeholder="{{__('label.description_here')}}">
                                    </div>
                                    <div class="form-group col-md-3">
                                        <label>{{__('label.image')}}</label>
                                        <input type="file" name="image[]" class="dl-input on_boarding_img" id="on_boarding_img" accept=".png, .jpg, .jpeg, .webp">
                                        <input type="hidden" name="old_image[]" value="">
                                    </div>
                                    <div class="form-group col-md-1">
                                        <div class="custom-file">
                                            <img src="{{asset('assets/imgs/upload_img.png')}}" style="height: 90px; width: 90px;" id="link_img_on_boarding_img">
                                        </div>
                                    </div>
                                    <div class="col-md-1 mt-2">
                                        <div class="flex-grow-1 px-5 d-inline-flex">
                                            <div class="change mr-3 mt-4" id="add_btn" title="{{__('label.add_more')}}">
                                                <a class="btn btn-success add-more text-white" onclick="add_more_screen()">+</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @for ($i=0; $i < count($onboarding_screen); $i++)
                                    <div class="onboarding_part">
                                        <input type="hidden" name="screen_storage_type[]" value="{{ $onboarding_screen[$i]['storage_type'] }}">
                                        <div class="row col-lg-12">
                                            <div class="form-group col-md-4">
                                                <label>{{__('label.title')}}</label>
                                                <input type="text" name="title[]" value="{{ $onboarding_screen[$i]['title'] }}" class="dl-input" placeholder="{{__('label.title_here')}}">
                                            </div>
                                            <div class="form-group col-md-3">
                                                <label>{{__('label.description')}}</label>
                                                <input type="text" name="description[]" value="{{ $onboarding_screen[$i]['description'] }}" class="dl-input" placeholder="{{__('label.description_here')}}">
                                            </div>
                                            <div class="form-group col-md-3">
                                                <label>{{__('label.image')}}</label>
                                                <input type="file" name="image[]" class="dl-input on_boarding_img" id="on_boarding_img{{$i}}" accept=".png, .jpg, .jpeg, .webp">
                                                <input type="hidden" name="old_image[]" value="{{ basename($onboarding_screen[$i]['image']) }}">
                                            </div>
                                            <div class="form-group col-md-1">
                                                <div class="custom-file">
                                                    <img src="{{$onboarding_screen[$i]['image']}}" style="height: 90px; width: 90px;" id="link_img_on_boarding_img{{$i}}">
                                                </div>
                                            </div>
                                            <div class="col-md-1 mt-2">
                                                <div class="flex-grow-1 px-5 d-inline-flex">
                                                    <div class="change mr-3 mt-4" id="add_btn" title="{{__('label.remove')}}">
                                                        <a class="btn btn-danger text-white remove_on_boarding">-</a>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endfor

                                <div class="after-add-more-on-boarding"></div>
                            </div>
                            <div class="card-footer mt-1">
                                <button type="button" class="btn btn-default mw-120" onclick="onboarding()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            </div>
                        </form>
                    </div>
                </div>
                <!-- Storage Setting -->
                <div class="tab-pane fade" id="awss3" role="tabpanel" aria-labelledby="awss3-tab">
                    <form id="storage_setting">
                        <div class="card custom-border-card">
                            <div class="card-header"><i class="fa-solid fa-cloud mr-2"></i>{{__('label.storage')}}</div>
                            <div class="card-body pb-0">
                                <div class="form-row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>{{__('label.storage_type')}}<span class="text-danger">*</span></label>
                                            <select class="dl-input" name="storage_type" id="storage_type">
                                                <option value="1" @if($storage){{ $storage['storage_type'] == "1" ? 'selected' : ''}}@endif>{{__('label.local_storage')}}</option>
                                                <option value="2" @if($storage){{ $storage['storage_type'] == "2" ? 'selected' : ''}}@endif>{{__('label.aws_s3_storage')}}</option>
                                                <option value="3" @if($storage){{ $storage['storage_type'] == "3" ? 'selected' : ''}}@endif>{{__('label.wasabi_storage')}}</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
   
                        <!-- AWS S3 -->
                        <div class="card custom-border-card s3-card mt-3">
                            <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.aws_s3_storage_credentials')}}</div>
                            <div class="card-body pb-0">
                                <div class="form-row">
                                    <div class="col-md-4 access_key">
                                        <div class="form-group">
                                            <label>{{__('label.access_key')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="s3_access_key" value="@if($storage){{$storage['s3_access_key']}}@endif"  class="dl-input" placeholder="{{__('label.key_here')}}">
                                        </div>
                                    </div>
                                    <div class="col-md-4 secret_key">
                                        <div class="form-group">
                                            <label>{{__('label.secret_key')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="s3_secret_key" value="@if($storage){{$storage['s3_secret_key']}}@endif"  class="dl-input" placeholder="{{__('label.key_here')}}">
                                        </div>
                                    </div>
                                    <div class="col-md-4 bucket_name">
                                        <div class="form-group">
                                            <label>{{__('label.bucket_name')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="s3_bucket_name" value="@if($storage){{$storage['s3_bucket_name']}}@endif"  class="dl-input" placeholder="{{__('label.bucket_name_here')}}">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="col-md-4 region">
                                        <div class="form-group">
                                            <label>{{__('label.region')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="s3_region" value="@if($storage){{$storage['s3_region']}}@endif"  class="dl-input" placeholder="{{__('label.region_here')}}">
                                        </div>
                                    </div>
                                    <div class="col-md-4 endpoint">
                                        <div class="form-group">
                                            <label>{{__('label.endpoint')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="s3_endpoint" value="@if($storage){{$storage['s3_endpoint']}}@endif"  class="dl-input" placeholder="{{__('label.endpoint_here')}}">
                                            <label class="mt-1 text-gray">{{__('label.aws_endpint_demo')}}</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Wasabi -->
                        <div class="card custom-border-card wasabi-card mt-3">
                            <div class="card-header"><i class="fa-solid fa-gear"></i>{{__('label.wasabi_storage_credentials')}}</div>
                            <div class="card-body pb-0">
                                <div class="form-row">
                                    <div class="col-md-4 access_key">
                                        <div class="form-group">
                                            <label>{{__('label.access_key')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="wasabi_access_key" value="@if($storage){{$storage['wasabi_access_key']}}@endif"  class="dl-input" placeholder="{{__('label.key_here')}}">
                                        </div>
                                    </div>
                                    <div class="col-md-4 secret_key">
                                        <div class="form-group">
                                            <label>{{__('label.secret_key')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="wasabi_secret_key" value="@if($storage){{$storage['wasabi_secret_key']}}@endif"  class="dl-input" placeholder="{{__('label.key_here')}}">
                                        </div>
                                    </div>
                                    <div class="col-md-4 bucket_name">
                                        <div class="form-group">
                                            <label>{{__('label.bucket_name')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="wasabi_bucket_name" value="@if($storage){{$storage['wasabi_bucket_name']}}@endif"  class="dl-input" placeholder="{{__('label.bucket_name_here')}}">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="col-md-4 region">
                                        <div class="form-group">
                                            <label>{{__('label.region')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="wasabi_region" value="@if($storage){{$storage['wasabi_region']}}@endif"  class="dl-input" placeholder="{{__('label.region_here')}}">
                                        </div>
                                    </div>
                                    <div class="col-md-4 endpoint">
                                        <div class="form-group">
                                            <label>{{__('label.endpoint')}}<span class="text-danger">*</span></label>
                                            <input type="text" name="wasabi_endpoint" value="@if($storage){{$storage['wasabi_endpoint']}}@endif"  class="dl-input" placeholder="{{__('label.endpoint_here')}}">
                                            <label class="mt-1 text-gray">{{__('label.wasabi_endpint_demo')}}</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 text-right">
                            <button type="button" class="btn btn-default-white mw-120" onclick="storage_setting()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                        </div>
                    </form>
                </div>

                <!-- IPFS Configuration -->
                <div class="tab-pane fade" id="ipfs" role="tabpanel" aria-labelledby="ipfs-tab">
                    <form id="ipfs_setting">
                        @csrf
                        <div class="card custom-border-card">
                            <div class="card-header"><i class="fa-solid fa-link"></i>{{__('label.ipfs_configuration')}}</div>
                            <div class="card-body">
                                <p class="text-gray">{{__('label.ipfs_config_hint')}}</p>
                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>{{__('label.ipfs_api_url')}}</label>
                                        <input type="url" name="ipfs_api_url" value="{{ $ipfs['ipfs_api_url'] ?? '' }}" class="dl-input" placeholder="http://127.0.0.1:5001">
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label>{{__('label.ipfs_gateway_url')}}</label>
                                        <input type="url" name="ipfs_gateway_url" value="{{ $ipfs['ipfs_gateway_url'] ?? '' }}" class="dl-input" placeholder="https://example.com/vp-ipfs">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>{{__('label.ipfs_gateway_path')}}</label>
                                        <input type="text" name="ipfs_gateway_path" value="{{ $ipfs['ipfs_gateway_path'] ?? '' }}" class="dl-input" placeholder="/vp-ipfs">
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label>{{__('label.ipfs_gateway_host')}}</label>
                                        <input type="text" name="ipfs_gateway_host" value="{{ $ipfs['ipfs_gateway_host'] ?? '' }}" class="dl-input" placeholder="ipfs.example.com">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>{{__('label.vp_ipfs_gateway_url')}}</label>
                                        <input type="url" name="vp_ipfs_gateway_url" value="{{ $ipfs['vp_ipfs_gateway_url'] ?? '' }}" class="dl-input" placeholder="https://example.com">
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label>{{__('label.vp_kubo_repo')}}</label>
                                        <input type="text" name="vp_kubo_repo" value="{{ $ipfs['vp_kubo_repo'] ?? '' }}" class="dl-input" placeholder="/var/lib/ipfs">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group col-md-6">
                                        <label>{{__('label.ipfs_id')}}</label>
                                        <input type="text" name="ipfs_id" value="{{ $ipfs['ipfs_id'] ?? '' }}" class="dl-input">
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label>{{__('label.ipfs_public_key')}}</label>
                                        <input type="text" name="ipfs_public_key" value="{{ $ipfs['ipfs_public_key'] ?? '' }}" class="dl-input">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="pt-2 text-right">
                            <button type="button" class="btn btn-default-white mw-120" onclick="saveIpfs()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                        </div>
                    </form>
                </div>

            <!-- Landing Page Settings -->
            <div class="tab-pane fade" id="landing" role="tabpanel" aria-labelledby="landing-tab">
                <div class="card custom-border-card">
                    <div class="card-header"><i class="fa-solid fa-globe mr-1"></i>{{__('label.landing_page_settings')}}</div>
                    <form id="landing_setting" enctype="multipart/form-data">
                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                        @php
                            $landingSections = [
                                'landing_general_seo' => ['seo_title','seo_description','seo_keywords','og_title','og_description','theme_color','footer_copyright'],
                                'landing_hero' => ['nav_brand','hero_title','hero_subline','hero_subline_ar','hero_cta_ios','hero_cta_android','store_ios_url','store_android_url'],
                                'landing_news' => ['news_heading','news_heading_ar','news_1_title','news_1_body','news_2_title','news_2_body','news_3_title','news_3_body'],
                                'landing_what' => ['what_heading','what_heading_ar','what_lead','what_1_title','what_1_body','what_2_title','what_2_body','what_3_title','what_3_body','what_4_title','what_4_body','what_5_title','what_5_body'],
                                'landing_plan' => ['plan_heading','plan_heading_ar','plan_1_title','plan_1_body','plan_2_title','plan_2_body','plan_3_title','plan_3_body','plan_4_title','plan_4_body'],
                                'landing_targets' => ['targets_heading','targets_heading_ar','targets_1_title','targets_1_body','targets_2_title','targets_2_body','targets_3_title','targets_3_body','targets_4_title','targets_4_body','targets_5_title','targets_5_body'],
                                'landing_download' => ['dl_heading','dl_subline','dl_cta_ios','dl_cta_android'],
                            ];
                            $landingLong = ['seo_description','seo_keywords','og_description','hero_subline','what_lead'];
                        @endphp
                        <div id="landing-accordion">
                            @foreach($landingSections as $sectionLabel => $keys)
                            <div class="card custom-border-card mb-2">
                                <div class="card-header" data-toggle="collapse" data-target="#landing-sec-{{ $loop->index }}" style="cursor:pointer">
                                    {{ __('label.'.$sectionLabel) }}
                                </div>
                                <div id="landing-sec-{{ $loop->index }}" class="collapse show">
                                    <div class="card-body">
                                        <div class="form-row">
                                            @foreach($keys as $key)
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>{{ ucwords(str_replace('_', ' ', $key)) }}</label>
                                                    @if(in_array($key, $landingLong, true) || str_ends_with($key, '_body'))
                                                        <textarea name="{{ $key }}" class="form-control" rows="3">{{ landing_setting($key) }}</textarea>
                                                    @else
                                                        <input type="text" name="{{ $key }}" value="{{ landing_setting($key) }}" class="form-control">
                                                    @endif
                                                </div>
                                            </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @endforeach

                            <div class="card custom-border-card mb-2">
                                <div class="card-header" data-toggle="collapse" data-target="#landing-sec-media" style="cursor:pointer">
                                    {{ __('label.landing_media') }}
                                </div>
                                <div id="landing-sec-media" class="collapse show">
                                    <div class="card-body">
                                        <div class="form-row">
                                            @foreach($landing_media as $key)
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label>{{ ucwords(str_replace('_', ' ', $key)) }}</label>
                                                    <input type="file" name="{{ $key }}" class="form-control-file">
                                                    @if(landing_setting($key))
                                                        @if($key === 'media_hero_video')
                                                            <video src="{{ landing_media_url($key) }}" controls style="max-width:100%; margin-top:6px;"></video>
                                                        @else
                                                            <img src="{{ landing_media_url($key) }}" style="max-width:100%; margin-top:6px;">
                                                        @endif
                                                        <div class="mt-1">
                                                            <label class="mr-2"><input type="checkbox" name="remove_{{ $key }}" value="1"> {{ __('label.landing_reset_default') }}</label>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="pt-2 text-right">
                            <button type="button" class="btn btn-default-white mw-120" onclick="saveLanding()"><i class="fa-solid fa-floppy-disk mr-1"></i>{{__('label.save')}}</button>
                        </div>
                    </form>
                </div>
            </div>

            </div>
        </div>
    </div>
@endsection

@section('pagescript')
    <script>
// Deep-link tabs: /admin/app-setting#smtp, #social, #onboarding, #awss3, #ipfs, etc.
(function () {
    function activateTabFromHash() {
        var hash = window.location.hash;
        if (!hash || hash === '#') {
            return;
        }
        var $link = $('#pills-tab a[data-toggle="tab"]').filter(function () {
            return $(this).attr('href') === hash;
        });
        if ($link.length && !$link.hasClass('active')) {
            $link.tab('show');
        }
    }

    $(function () {
        activateTabFromHash();
        $(window).on('hashchange', activateTabFromHash);

        // Keep the address bar in sync when a tab is clicked. A plain DOM
        // listener is used because this page loads both Bootstrap 4 and 5,
        // and their jQuery tab events do not always reach the same instance.
        Array.prototype.forEach.call(
            document.querySelectorAll('#pills-tab a[data-toggle="tab"]'),
            function (link) {
                link.addEventListener('click', function () {
                    var target = link.getAttribute('href');
                    if (target && window.location.hash !== target) {
                        if (window.history && window.history.replaceState) {
                            window.history.replaceState(null, '', target);
                        } else {
                            window.location.hash = target;
                        }
                    }
                });
            }
        );
    });
})();
    </script>
    <script>
// OTP & Messaging Gateways
function save_messaging() {
    if ('{{ Demo_Mode() }}' != 1) {
        showError();
        return;
    }
    $("#dvloader").show();
    var formData = new FormData($("#messaging_setting")[0]);
    $.ajax({
        type: 'POST',
        url: '{{ route("admin.appsetting.messaging") }}',
        data: formData,
        cache: false,
        contentType: false,
        processData: false,
        success: function(resp) {
            $("#dvloader").hide();
            get_responce_message(resp);
        },
        error: function(XMLHttpRequest, textStatus, errorThrown) {
            $("#dvloader").hide();
            toastr.error(errorThrown, textStatus);
        }
    });
}
    </script>
    <script>
        // API Key
        function Function_Api_path() {
            /* Get the text field */
            var copyText = document.getElementById("api_path");

            /* Select the text field */
            copyText.select();
            copyText.setSelectionRange(0, 99999); /* For mobile devices */

            document.execCommand('copy');

            /* Alert the copied text */
            alert("Copied the API Path: " + copyText.value);
        }

        $(document).ready(function() {
            var tmdb_status = "<?php echo $data['tmdb_status']; ?>";
            if(tmdb_status == 1){
                $(".tmdb_api_key").show();
            } else {
                $(".tmdb_api_key").hide();
            }
            $('input[type=radio][name=tmdb_status]').change(function() {
                if (this.value == 1) {
                    $(".tmdb_api_key").show();
                }
                else if (this.value == 0) {
                    $(".tmdb_api_key").hide();
                }
            });

            var multiple_device_sync = "<?php echo $data['multiple_device_sync']; ?>";
            if(multiple_device_sync == 1){
                $(".no_of_device_sync").show();
            } else {
                $(".no_of_device_sync").hide();
            }
            $('input[type=radio][name=multiple_device_sync]').change(function() {
                if (this.value == 1) {
                    $(".no_of_device_sync").show();
                }
                else if (this.value == 0) {
                    $(".no_of_device_sync").hide();
                }
            });

            var refer_and_earn_status = "<?php echo $data['refer_and_earn_status']; ?>";
            if (refer_and_earn_status == 1) {
                $(".refer_earn_fields").show();
            } else {
                $(".refer_earn_fields").hide();
            }
            $('input[type=radio][name=refer_and_earn_status]').change(function() {
                if (this.value == 1) {
                    $(".refer_earn_fields").show();
                } else {
                    $(".refer_earn_fields").hide();
                }
            });

            $(".s3-card").hide();
            $(".wasabi-card").hide();
            var storage_type = "<?php echo isset($storage['storage_type']) ? $storage['storage_type'] : 0; ?>";
            if (storage_type == 1) {
                $(".s3-card").hide();
                $(".wasabi-card").hide();
            } else if (storage_type == 2) {
                $(".s3-card").show();
            } else if (storage_type == 3) {
                $(".wasabi-card").show();
            }

            $('#storage_type').change(function() {
                var optionValue = $(this).val();
                if (optionValue == 1) {
                    $(".s3-card").hide();
                    $(".wasabi-card").hide();
                } else if (optionValue == 2) {
                    $(".s3-card").show();
                    $(".wasabi-card").hide();
                } else if (optionValue == 3) {
                    $(".s3-card").hide();
                    $(".wasabi-card").show();
                }
            });
        });

        // App Setting
        function app_setting() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            $("#dvloader").show();
            var formData = new FormData($("#app_setting")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.app") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    get_responce_message(resp, 'app_setting', '{{ route("admin.appsetting") }}');
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        // TMDb API Key
        function save_tmdb_api_key() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            $("#dvloader").show();
            var formData = new FormData($("#save_tmdb_api_key")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.tmdbkey") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({ scrollTop: 0 }, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        function commission_setting() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            var formData = new FormData($("#commission_setting")[0]);
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.commission") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({ scrollTop: 0 }, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        function save_min_withdrawal_amount() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            var formData = new FormData($("#save_min_withdrawal_amount")[0]);
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.withdrawal") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({ scrollTop: 0 }, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        function save_vdocipher() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            var formData = new FormData($("#save_vdocipher")[0]);
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.vdocipher") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({ scrollTop: 0 }, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }

        // Currency Setting
        function save_currency() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            var formData = new FormData($("#save_currency")[0]);
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.currency") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({scrollTop: 0}, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        // AWS S3 storage
        function storage_setting() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            $("#dvloader").show();
            var formData = new FormData($("#storage_setting")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.storage.save") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    get_responce_message(resp, 'storage_setting', '{{ route("admin.appsetting") }}');
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        // IPFS configuration
        function saveIpfs() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }
            $("#dvloader").show();
            var formData = new FormData($("#ipfs_setting")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.ipfs") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function (resp) {
                    $("#dvloader").hide();
                    get_responce_message(resp, 'ipfs_setting', '{{ route("admin.appsetting") }}');
                },
                error: function (xhr, status, error) {
                    $("#dvloader").hide();
                    toastr.error(error, status);
                }
            });
        }
        function saveLanding() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }
            $("#dvloader").show();
            var formData = new FormData($("#landing_setting")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.landing") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function (resp) {
                    $("#dvloader").hide();
                    get_responce_message(resp, 'landing_setting', '{{ route("admin.appsetting") }}');
                },
                error: function (xhr, status, error) {
                    $("#dvloader").hide();
                    toastr.error(error, status);
                }
            });
        }
        // Basic Configrations
        function save_basic_configrations() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            $("#dvloader").show();
            var formData = new FormData($("#save_basic_configrations")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.basicconfigrations") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({ scrollTop: 0 }, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        // SMTP
        function smtp_setting() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            $("#dvloader").show();
            var formData = new FormData($("#smtp_setting")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.smtp") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({scrollTop: 0}, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }

        // Multipal Img Show 
        $(document).on('change', '.social_img', function(){
            readURL(this, this.id);
        });
        $(document).on('change', '.on_boarding_img', function(){
            readURL(this, this.id);
        });
        function readURL(input, id) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                 
                reader.onload = function (e) {
                    $('#link_img_'+id).attr('src', e.target.result);
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Social Link Add-Remove Link Part
        var i = -1;
        function add_more_link(){

            var data = '<div class="social_part">';
                data +='<input type="hidden" name="step_storage_type[]" value="">';
                data += '<div class="row col-md-12">';
                data += '<div class="form-group col-md-3">';
                data += '<label>{{__("label.name")}}</label>';
                data += '<input type="text" name="name[]" class="dl-input" placeholder="{{__("label.name_here")}}">';
                data += '</div>';
                data += '<div class="form-group col-md-4">';
                data += '<label>{{__("label.url")}}</label>';
                data += '<input type="url" name="url[]" class="dl-input" placeholder="{{__("label.url_here")}}">';
                data += '</div>';
                data += '<div class="form-group col-lg-3">';
                data += '<label>{{__("label.icon")}}</label>';
                data += '<input type="file" name="image[]" class="dl-input social_img" id="social_img_'+i+'" accept=".png, .jpg, .jpeg, .webp">';
                data += '<input type="hidden" name="old_image[]" value="">';
                data += '</div>';
                data += '<div class="form-group col-md-1">';
                data += '<div class="custom-file">';
                data += '<img src="{{asset("assets/imgs/upload_img.png")}}" style="height: 90px; width: 90px;" id="link_img_social_img_'+i+'">';
                data += '</div>';
                data += '</div>';
                data += '<div class="col-md-1 mt-2">';
                data += '<div class="flex-grow-1 px-5 d-inline-flex">';
                data += '<div class="change mr-3 mt-4" id="add_btn" title="{{__("label.remove")}}">';
                data += '<a class="btn btn-danger add-more text-white remove_link">-</a>';
                data += '</div>';
                data += '</div>';
                data += '</div>';
                data += '</div>';
                data += '</div>';

            $('.after-add-more').append(data);
            i--;
            $("html, body").animate({ scrollTop: $(document).height() }, "slow");
        }
        $("body").on("click", ".remove_link", function(e) {
            $(this).parents('.social_part').remove();
        });
        // Social Link Save
        function social_link() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            $("#dvloader").show();
            var formData = new FormData($("#social_link")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.sociallink") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    get_responce_message(resp, 'app_setting', '{{ route("admin.appsetting") }}');
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }

        // OnBoarding Screen Add-Remove Link Part
        var i = -1;
        function add_more_screen(){

            var data = '<div class="onboarding_part">';
                data += '<input type="hidden" name="screen_storage_type[]" value="">';
                data += '<div class="row col-md-12">';
                data += '<div class="form-group col-md-4">';
                data += '<label>{{__("label.title")}}</label>';
                data += '<input type="text" name="title[]" class="dl-input" placeholder="{{__("label.title_here")}}">';
                data += '</div>';
                data += '<div class="form-group col-md-3">';
                data += '<label>{{__("label.description")}}</label>';
                data += '<input type="text" name="description[]" class="dl-input" placeholder="{{__("label.description_here")}}">';
                data += '</div>';
                data += '<div class="form-group col-lg-3">';
                data += '<label>{{__("label.image")}}</label>';
                data += '<input type="file" name="image[]" class="dl-input on_boarding_img" id="on_boarding_img_'+i+'" accept=".png, .jpg, .jpeg, .webp">';
                data += '<input type="hidden" name="old_image[]" value="">';
                data += '</div>';
                data += '<div class="form-group col-md-1">';
                data += '<div class="custom-file">';
                data += '<img src="{{asset("assets/imgs/upload_img.png")}}" style="height: 90px; width: 90px;" id="link_img_on_boarding_img_'+i+'">';
                data += '</div>';
                data += '</div>';
                data += '<div class="col-md-1 mt-2">';
                data += '<div class="flex-grow-1 px-5 d-inline-flex">';
                data += '<div class="change mr-3 mt-4" id="add_btn" title="{{__("label.remove")}}">';
                data += '<a class="btn btn-danger add-more text-white remove_on_boarding">-</a>';
                data += '</div>';
                data += '</div>';
                data += '</div>';
                data += '</div>';
                data += '</div>';

            $('.after-add-more-on-boarding').append(data);
            i--;
            $("html, body").animate({ scrollTop: $(document).height() }, "slow");
        }
        $("body").on("click", ".remove_on_boarding", function(e) {
            $(this).parents('.onboarding_part').remove();
        });
        // OnBoarding Screen Save
        function onboarding() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            $("#dvloader").show();
            var formData = new FormData($("#onboarding_form")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.onboardingscreen") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    get_responce_message(resp, 'onboarding_form', '{{ route("admin.appsetting") }}');
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }

        // Vapid Key
        function save_vapid_key() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            var formData = new FormData($("#save_vapid_key")[0]);
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.vapidkey") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({scrollTop: 0}, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        // Web Client Id
        function save_web_client_id() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            var formData = new FormData($("#save_web_client_id")[0]);
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.webclientid") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({scrollTop: 0}, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }

        // API Token
        function Function_Api_token() {
            /* Get the text field */
            var copyText = document.getElementById("api_token");

            /* Select the text field */
            copyText.select();
            copyText.setSelectionRange(0, 99999); /* For mobile devices */

            document.execCommand('copy');

            /* Alert the copied text */
            alert("Copied the API Token: " + copyText.value);
        }
        $('#generateBtn').click(function() {
            const icon = $(this).find('i');
            const length = 32;
            const charset = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

            // Generate secure random token
            const randomValues = crypto.getRandomValues(new Uint32Array(length));
            let token = '';
            for (let i = 0; i < length; i++) {
                token += charset[randomValues[i] % charset.length];
            }

            // Set token value in input
            $('#api_token').val(token);

            // Rotate icon on each click
            icon.removeClass('rotate');
            void icon[0].offsetWidth; // Forces reflow so animation restarts
            icon.addClass('rotate');
        });
        function save_key() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            $("#dvloader").show();
            var formData = new FormData($("#save_key")[0]);
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.apitoken") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    get_responce_message(resp, 'save_key', '{{ route("admin.appsetting") }}');
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }

        // App Download
        function save_appdownload() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            var formData = new FormData($("#save_appdownload")[0]);
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.appdownload") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({scrollTop: 0}, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
        // Refer & Earn Setting
        function save_refer_and_earn() {
            if ('{{ Demo_Mode() }}' != 1) {
                showError();
                return;
            }

            var formData = new FormData($("#save_refer_and_earn")[0]);
            $("#dvloader").show();
            $.ajax({
                type: 'POST',
                url: '{{ route("admin.appsetting.referandearn") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function(resp) {
                    $("#dvloader").hide();
                    $("html, body").animate({ scrollTop: 0 }, "swing");
                    get_responce_message(resp);
                },
                error: function(XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }
    </script>
@endsection