@extends('Template::layouts.master')
@section('content')
    <div class="card custom--card">
        <div class="card-body">
            <p>@lang('To run your system, you must connect your device to it. To do this, you need to download the APK.')</p>
            @lang('Download the ') {{ gs('site_name') }} @lang('APK file from')
            <a class="text-primary" href="{{ apkUrl() }}" download>
                @lang('here') <i class="las la-download"></i>
            </a>
            <div class="mt-3">
                <p class="mb-1"><strong>@lang('SHA-256')</strong></p>
                <code>64EA8C6CCC93DE34DA1E4CEB9B5DF8158894C8D8AD20CE055EAF81ED50F69E05</code>
                <p class="mt-2 mb-0"><a class="text-primary" href="{{ asset('assets/files/apk/SpamrDevice-1.0.1.apk.sha256') }}" download>@lang('Download checksum file')</a></p>
            </div>
            <div class="mt-3">
                <h6 class="mb-1">@lang('How the APK Works')</h6>
                <p>@lang('1. Log in to the application.')</p>
                <p>@lang('2. Navigate to "Manage Device" → "Add Device" and scan the QR code.')</p>
                <p>@lang('3. Your device will be automatically connected to the system.')</p>
                <p>@lang('4. Disconnect the device once your task is complete.')</p>
            </div>
        </div>
    </div>
@endsection
