@extends('producer.layout.page-app')
@section('tab_title', __('label.sign_up'))

@section('content')
    <div class="dl-root">
        <div class="dl-left">
            <div class="dl-left-bg">
                <img src="{{ Login_Image() }}" alt="" oncontextmenu="return false;">
            </div>
            <div class="dl-left-overlay"></div>
            <div class="dl-left-glow"></div>
            <div class="dl-left-body">
                <h1 class="dl-left-headline">
                    Mashhad Moves.<br>
                    it's Dream and now<br>
                    <em>it'll be Real.</em>
                </h1>
                <p class="dl-left-sub">it's the Help Platform for a lot of people.</p>
            </div>
        </div>

        <div class="dl-right">
            <div class="dl-right-inner">
                <div class="dl-app-brand">
                    <div class="dl-topbar">
                        <div class="dl-brand-img-wrap">
                            <img src="{{ Tab_Icon() }}" alt="{{ App_Name() }}" oncontextmenu="return false;">
                        </div>
                    </div>
                    <div class="dl-app-brand-panel">{{ __('label.producer_panel') }}</div>
                </div>
                <div class="dl-brand-divider">
                    <div class="dl-brand-divider-line"></div>
                    <div class="dl-brand-divider-icon"><i class="fa-solid fa-user-plus"></i></div>
                    <div class="dl-brand-divider-line"></div>
                </div>
                <div class="dl-form-box">
                    <h2 class="dl-form-heading">{{ __('label.producer_signup') }}</h2>
                    <p class="dl-form-sub">{{ __('label.create_account') }}</p>

                    <form id="signup_form" autocomplete="off">
                        <div class="dl-field">
                            <label for="su_user_name">{{ __('label.user_name') }}</label>
                            <div class="dl-input-wrap">
                                <i class="fa-solid fa-user dl-input-ico"></i>
                                <input id="su_user_name" class="dl-input" name="user_name" type="text" placeholder="{{ __('label.user_name_here') }}" required>
                            </div>
                        </div>
                        <div class="dl-field">
                            <label for="su_full_name">{{ __('label.full_name') }}</label>
                            <div class="dl-input-wrap">
                                <i class="fa-solid fa-id-card dl-input-ico"></i>
                                <input id="su_full_name" class="dl-input" name="full_name" type="text" placeholder="{{ __('label.full_name_here') }}" required>
                            </div>
                        </div>
                        <div class="dl-field">
                            <label for="su_type">{{ __('label.type') }}</label>
                            <div class="dl-input-wrap">
                                <i class="fa-solid fa-clapperboard dl-input-ico"></i>
                                <select id="su_type" class="dl-input" name="type" required>
                                    <option value="">{{ __('label.select_type') }}</option>
                                    @foreach(producer_types() as $producerType)
                                        <option value="{{ $producerType }}" {{ old('type') == $producerType ? 'selected' : '' }}>{{ __('label.'.strtolower($producerType)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="dl-field">
                            <label for="su_mobile">{{ __('label.mobile_number') }}</label>
                            <div class="dl-input-wrap">
                                <i class="fa-solid fa-phone dl-input-ico"></i>
                                <input id="su_mobile" class="dl-input" name="mobile_number" type="tel" inputmode="numeric" placeholder="{{ __('label.mobile_number_here') }}" required>
                            </div>
                        </div>
                        <div class="dl-field">
                            <label for="su_email">{{ __('label.email') }}</label>
                            <div class="dl-input-wrap">
                                <i class="fa-solid fa-envelope dl-input-ico"></i>
                                <input id="su_email" class="dl-input" name="email" type="email" placeholder="{{ __('label.email_here') }}" required>
                            </div>
                        </div>
                        <div class="dl-field">
                            <label for="su_password">{{ __('label.password') }}</label>
                            <div class="dl-input-wrap">
                                <i class="fa-solid fa-lock dl-input-ico"></i>
                                <input id="su_password" class="dl-input" name="password" type="password" placeholder="{{ __('label.password_here') }}" required>
                                <button type="button" class="dl-pw-toggle" id="su_pw_toggle" aria-label="Toggle password visibility">
                                    <i class="fa-solid fa-eye" id="su_pw_icon"></i>
                                </button>
                            </div>
                        </div>
                        <div class="dl-field">
                            <label for="su_password_confirmation">{{ __('label.confirm_password') }}</label>
                            <div class="dl-input-wrap">
                                <i class="fa-solid fa-lock dl-input-ico"></i>
                                <input id="su_password_confirmation" class="dl-input" name="password_confirmation" type="password" placeholder="{{ __('label.confirm_password_here') }}" required>
                            </div>
                        </div>
                        <button class="dl-btn" type="button" id="su_submit" onclick="save_signup()">
                            <i class="fa-solid fa-user-plus mr-2"></i>
                            {{ __('label.sign_up') }}
                        </button>
                    </form>

                    <div class="dl-demo mt-3">
                        {{ __('label.already_have_account') }}
                        <a href="{{ route('producer.login') }}">{{ __('label.login') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('pagescript')
    <script>
        document.getElementById('su_pw_toggle').addEventListener('click', function () {
            var input = document.getElementById('su_password');
            var icon  = document.getElementById('su_pw_icon');
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'fa-solid fa-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'fa-solid fa-eye';
            }
        });

        function save_signup() {
            $("#dvloader").show();
            var formData = new FormData($("#signup_form")[0]);
            $.ajax({
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                type: 'POST',
                url: '{{ route("producer.save.signup") }}',
                data: formData,
                cache: false,
                contentType: false,
                processData: false,
                success: function (resp) {
                    $("#dvloader").hide();
                    get_responce_message(resp, 'signup_form', '{{ route("producer.dashboard") }}');
                },
                error: function (XMLHttpRequest, textStatus, errorThrown) {
                    $("#dvloader").hide();
                    toastr.error(errorThrown, textStatus);
                }
            });
        }

        $('#signup_form').keypress(function (e) {
            if (e.which === 13) { save_signup(); }
        });
    </script>
@endsection
